<?php
/**
 * Copyright (c) Spring Edge. All rights reserved.
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Glue between events, the template, the API and the log.
 *
 * A message is logged before it is sent and never sent twice: a lost reply leaves
 * the row as "unknown" and nothing retries it.
 */
class SpringedgeSmsSender
{
    /** @var callable|null Returns a unix time; replaced in tests */
    public static $clock = null;

    public static function now()
    {
        return is_callable(self::$clock) ? (int) call_user_func(self::$clock) : time();
    }

    /**
     * Placeholders available in slots, name => description.
     */
    public static function placeholders()
    {
        return array(
            'firstname' => 'Customer first name',
            'lastname' => 'Customer last name',
            'reference' => 'Order reference',
            'total' => 'Total paid with currency',
            'tracking_number' => 'Tracking number',
            'carrier' => 'Carrier name',
            'shop_name' => 'Shop name',
            'order_date' => 'Order date',
            'status' => 'Order status name',
        );
    }

    /**
     * Whether the sender header is Promotional (from the cached header list).
     */
    public static function isPromo($sender)
    {
        foreach (SpringedgeSmsApi::cachedHeaders() as $h) {
            if (0 === strcasecmp($h['name'], (string) $sender)) {
                return 0 === strcasecmp($h['type'], 'Promotional');
            }
        }

        return false;
    }

    /**
     * Promotional SMS may only go out between 9 AM and 9 PM India time.
     */
    public static function insidePromoWindow()
    {
        $d = new DateTime('@' . self::now());
        $d->setTimezone(new DateTimeZone('Asia/Kolkata'));
        $h = (int) $d->format('G');

        return $h >= 9 && $h < 21;
    }

    /**
     * Build the final text for an event (no sending).
     *
     * @return string '' when the event has no template
     */
    public static function composeFor(array $spec, array $values)
    {
        if ('' === $spec['template']) {
            return '';
        }
        $slots = array();
        $n = SpringedgeSmsTemplate::slotCount($spec['template']);
        for ($i = 0; $i < $n; $i++) {
            $raw = isset($spec['slots'][$i]) ? $spec['slots'][$i] : '';
            $slots[] = SpringedgeSmsTemplate::substitute($raw, $values);
        }

        return trim(SpringedgeSmsTemplate::compose($spec['template'], $slots));
    }

    /**
     * Send the configured message of one event, on the event's channel:
     * sms (default, exactly as before WhatsApp existed), whatsapp, whatsapp_sms (SMS only when WhatsApp
     * certainly did not send it), or both.
     *
     * @param string $eventKey state_<id>, admin_new_order, welcome
     * @param string $phone Normalised phone
     * @param array $values Placeholder values
     * @param array $opts force (skip duplicate check), event (log name), spec (override)
     *
     * @return array ok, status (sent|failed|skipped|disabled|duplicate|unknown), error, log_id, channel (what went: sms|whatsapp|both|'')
     */
    public static function sendEvent($eventKey, $phone, array $values, $idOrder = 0, $idCustomer = 0, array $opts = array())
    {
        $spec = isset($opts['spec']) ? $opts['spec'] : SpringedgeSmsSettings::event($eventKey);
        $channel = isset($spec['channel']) ? $spec['channel'] : 'sms';
        if ('sms' === $channel) {
            $r = self::sendSms($eventKey, $phone, $values, $idOrder, $idCustomer, $opts);
            $r['channel'] = $r['ok'] ? 'sms' : '';

            return $r;
        }
        $res = array('ok' => false, 'status' => 'disabled', 'error' => '', 'log_id' => 0, 'channel' => '');
        if (!SpringedgeSmsSettings::isActive($spec)) {
            return $res;
        }
        $logEvent = isset($opts['event']) ? $opts['event'] : $eventKey;
        $force = !empty($opts['force']);
        if ('whatsapp_sms' === $channel && !$force && '' !== $phone && SpringedgeSmsLog::alreadySent($logEvent, $idOrder, $idCustomer, $phone)) {
            // The SMS fallback already went for this event: do not try WhatsApp again.
            $res['status'] = 'duplicate';

            return $res;
        }
        $wa = SpringedgeSmsWhatsApp::sendEvent($logEvent, $phone, $values, $spec, $idOrder, $idCustomer, $opts);
        if ('whatsapp' === $channel || ('whatsapp_sms' === $channel && ($wa['ok'] || !$wa['fallback_ok']))) {
            $wa['channel'] = $wa['ok'] ? 'whatsapp' : '';
            unset($wa['fallback_ok']);

            return $wa;
        }
        $sms = self::sendSms($eventKey, $phone, $values, $idOrder, $idCustomer, $opts);
        if ('both' === $channel) {
            $sms['ok'] = $wa['ok'] && $sms['ok'];
            $sms['channel'] = $wa['ok'] && 'sent' === $sms['status'] ? 'both' : ($wa['ok'] ? 'whatsapp' : ('sent' === $sms['status'] ? 'sms' : ''));
            if ('' !== $wa['error']) {
                $sms['error'] = trim('WhatsApp: ' . $wa['error'] . ' ' . $sms['error']);
            }

            return $sms;
        }
        $sms['channel'] = $sms['ok'] ? 'sms' : '';
        $sms['error'] = trim('WhatsApp not sent (' . $wa['error'] . '), SMS instead. ' . $sms['error']);

        return $sms;
    }

    /**
     * The SMS of an event (unchanged behaviour of the 0.1 module).
     */
    private static function sendSms($eventKey, $phone, array $values, $idOrder = 0, $idCustomer = 0, array $opts = array())
    {
        $spec = isset($opts['spec']) ? $opts['spec'] : SpringedgeSmsSettings::event($eventKey);
        $logEvent = isset($opts['event']) ? $opts['event'] : $eventKey;
        $res = array('ok' => false, 'status' => 'disabled', 'error' => '', 'log_id' => 0);
        if (empty($spec['enabled']) || '' === $spec['template']) {
            return $res;
        }
        if ('' === $phone) {
            return self::skip($res, '', $logEvent, $idOrder, $idCustomer, 'The phone number is missing or invalid.');
        }
        if (empty($opts['force']) && SpringedgeSmsLog::alreadySent($logEvent, $idOrder, $idCustomer, $phone)) {
            $res['status'] = 'duplicate';

            return $res;
        }
        $sender = SpringedgeSmsSettings::sender();
        $approved = '' !== $sender ? SpringedgeSmsApi::cachedTemplates($sender) : array();
        if ($approved && !in_array(SpringedgeSmsTemplate::normalize($spec['template']), array_map(array('SpringedgeSmsTemplate', 'normalize'), $approved), true)) {
            return self::skip($res, $phone, $logEvent, $idOrder, $idCustomer, 'The chosen template is no longer in the approved list for sender ' . $sender . '.');
        }
        $message = self::composeFor($spec, $values);
        if ('' === $message) {
            return self::skip($res, $phone, $logEvent, $idOrder, $idCustomer, 'The message is empty.');
        }
        $promo = '' !== $sender && self::isPromo($sender);
        if ($promo && !self::insidePromoWindow()) {
            return self::skip($res, $phone, $logEvent, $idOrder, $idCustomer, 'Promotional header: not sent outside 9 AM to 9 PM India time.');
        }

        $logId = SpringedgeSmsLog::insert($phone, $logEvent, $idOrder, $idCustomer);
        $api = SpringedgeSmsApi::send(array(
            'to' => $phone,
            'message' => $message,
            'label' => (string) $logId,
            'promo' => $promo,
            'callback' => SpringedgeSmsSettings::callbackWanted(),
        ));
        if ($api['ok']) {
            $status = '' !== $api['status'] ? $api['status'] : 'AWAITED-DLR';
            SpringedgeSmsLog::updateSend($logId, $status, $api['message_id'], 'HTTP 200 ' . $status);
        } elseif ('network' === $api['scope'] || 'unknown' === $api['scope']) {
            // The reply was lost or unreadable: the SMS may have gone out. Never resend.
            SpringedgeSmsLog::updateSend($logId, 'unknown', '', $api['error'] . ' Not resent: check the SpringEdge report before sending again.');
        } else {
            SpringedgeSmsLog::updateSend($logId, 'failed', '', $api['error']);
        }
        $res['ok'] = $api['ok'];
        $res['status'] = $api['ok'] ? 'sent' : 'failed';
        $res['error'] = $api['error'];
        $res['log_id'] = $logId;
        SpringedgeSmsLog::cleanupIfDue();

        return $res;
    }

    private static function skip(array $res, $phone, $event, $idOrder, $idCustomer, $why)
    {
        $id = SpringedgeSmsLog::insert($phone, $event, $idOrder, $idCustomer);
        SpringedgeSmsLog::updateSend($id, 'skipped', '', $why);
        $res['status'] = 'skipped';
        $res['error'] = $why;
        $res['log_id'] = $id;

        return $res;
    }
}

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

require_once dirname(__FILE__) . '/../lib/whatsapp/load.php';

use Springedgesms\WhatsApp\Client as SpringedgesmsWaClient;
use Springedgesms\WhatsApp\Idempotency as SpringedgesmsWaIdempotency;
use Springedgesms\WhatsApp\Templates as SpringedgesmsWaTemplates;
use Springedgesms\WhatsApp\WhatsAppException as SpringedgesmsWaException;

/**
 * WhatsApp templates for the same events, through the bundled SpringEdge WhatsApp library.
 *
 * Off by default: an event stays on SMS until its channel is changed. Same API key as SMS.
 * WhatsApp rows go into the same log with the event name prefixed "wa_", so SMS and WhatsApp
 * of one event never block each other and nothing in the table changes.
 */
class SpringedgeSmsWhatsApp
{
    const CACHE_TTL = 21600;

    /** @var object|null Transport used instead of curl/streams; set by tests */
    public static $transport = null;

    public static function configured()
    {
        return '' !== SpringedgeSmsSettings::apiKey() && '' !== SpringedgeSmsSettings::waPhoneNumberId() && '' !== SpringedgeSmsSettings::waWabaId();
    }

    /**
     * Client, or null when WhatsApp is not set up. No automatic wait on HTTP 429 (a shop hook must not
     * hang): the send fails as "not sent" and the SMS fallback, if chosen, goes at once.
     */
    public static function client()
    {
        if (!self::configured()) {
            return null;
        }
        $cfg = array(
            'apiKey' => SpringedgeSmsSettings::apiKey(),
            'phoneNumberId' => SpringedgeSmsSettings::waPhoneNumberId(),
            'wabaId' => SpringedgeSmsSettings::waWabaId(),
            'timeoutMs' => 15000,
            'maxRetries' => 0,
            'userAgent' => 'springedge-prestashop/' . (defined('_PS_VERSION_') ? _PS_VERSION_ : ''),
        );
        if ('' !== SpringedgeSmsSettings::waBaseUrl()) {
            $cfg['baseUrl'] = SpringedgeSmsSettings::waBaseUrl();
        }
        if (null !== self::$transport) {
            $cfg['transport'] = self::$transport;
        }

        return new SpringedgesmsWaClient($cfg);
    }

    private static function cacheKey()
    {
        return md5(SpringedgeSmsSettings::apiKey() . '|' . SpringedgeSmsSettings::waWabaId() . '|' . SpringedgeSmsSettings::waBaseUrl());
    }

    /**
     * Approved templates from the cache (6 hours, tied to the key and WABA ID); [] when unknown.
     *
     * @return array list of templates as SpringEdge returns them
     */
    public static function cachedTemplates()
    {
        $c = json_decode((string) Configuration::get(SpringedgeSmsSettings::K_CACHE_WA), true);
        if (!is_array($c) || !isset($c['k'], $c['t'], $c['list']) || $c['k'] !== self::cacheKey() || time() - (int) $c['t'] > self::CACHE_TTL) {
            return array();
        }

        return is_array($c['list']) ? $c['list'] : array();
    }

    /**
     * Approved templates; asks SpringEdge when the cache is empty or $refresh.
     *
     * @return array ok, templates, error
     */
    public static function templates($refresh = false)
    {
        $cached = self::cachedTemplates();
        if ($cached && !$refresh) {
            return array('ok' => true, 'templates' => $cached, 'error' => '');
        }
        $client = self::client();
        if (!$client) {
            return array('ok' => false, 'templates' => array(), 'error' => 'WhatsApp is not set up (API key, Phone number ID, WABA ID).');
        }
        try {
            $list = $client->listTemplates(array('status' => 'APPROVED'));
        } catch (SpringedgesmsWaException $e) {
            return array('ok' => false, 'templates' => array(), 'error' => self::errorText($e));
        }
        $keep = array();
        foreach ($list as $t) {
            if (isset($t['name'], $t['language'])) {
                $keep[] = array('name' => (string) $t['name'], 'language' => (string) $t['language'], 'category' => isset($t['category']) ? (string) $t['category'] : '',
                    'status' => isset($t['status']) ? (string) $t['status'] : '', 'components' => isset($t['components']) && is_array($t['components']) ? $t['components'] : array());
            }
        }
        Configuration::updateValue(SpringedgeSmsSettings::K_CACHE_WA, json_encode(array('k' => self::cacheKey(), 't' => time(), 'list' => $keep)));

        return array('ok' => true, 'templates' => $keep, 'error' => '');
    }

    /**
     * The template "name|language" from the approved list, or null.
     */
    /** @var string Why the last findTemplate() could not read the template list ('' when it could) */
    public static $lastTemplateError = '';

    public static function findTemplate($ref)
    {
        self::$lastTemplateError = '';
        $parts = explode('|', (string) $ref, 2);
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            return null;
        }
        $r = self::templates();
        self::$lastTemplateError = $r['ok'] ? '' : (string) $r['error'];
        foreach ($r['templates'] as $t) {
            if ($t['name'] === $parts[0] && $t['language'] === $parts[1]) {
                return $t;
            }
        }

        return null;
    }

    /**
     * One line for the template picker: name, language, category and what it needs.
     */
    public static function describe(array $t)
    {
        try {
            $req = SpringedgesmsWaTemplates::requirements($t);
        } catch (SpringedgesmsWaException $e) {
            return $t['name'] . ' (' . $t['language'] . ')';
        }
        $need = array();
        $n = count($req['body']['variables']);
        $need[] = $n ? ($req['body']['named'] ? implode(', ', $req['body']['variables']) : $n . ' value' . (1 === $n ? '' : 's')) : 'no values';
        if (null !== $req['header']) {
            $need[] = strtolower($req['header']['format']) . ' header';
        }
        $b = 0;
        foreach ($req['buttons'] as $btn) {
            $b += $btn['needsValue'] ? 1 : 0;
        }
        if ($b && 'AUTHENTICATION' !== $req['category']) {
            $need[] = $b . ' button value' . (1 === $b ? '' : 's');
        }

        return $t['name'] . ' (' . $t['language'] . ', ' . strtolower((string) $req['category']) . ': ' . implode(', ', $need) . ')';
    }

    /**
     * Values for the library from an event's settings, with {placeholders} filled.
     * Body: one line per {{1}}, {{2}}... in order, or "name=value" lines for named variables.
     * Buttons: one line per button that takes a value, in the order the buttons appear.
     */
    public static function buildValues(array $template, array $spec, array $values)
    {
        $req = SpringedgesmsWaTemplates::requirements($template);
        $fill = function ($text) use ($values) {
            return SpringedgeSmsTemplate::substitute($text, $values);
        };
        $out = array();
        if ($req['body']['variables']) {
            $body = array();
            foreach ($spec['wa_values'] as $i => $line) {
                if ($req['body']['named'] && preg_match('/^\s*([A-Za-z0-9_]+)\s*=\s?(.*)$/s', $line, $m) && in_array($m[1], $req['body']['variables'], true)) {
                    $body[$m[1]] = $fill($m[2]);
                } else {
                    $body[(string) ($i + 1)] = $fill($line);
                }
            }
            $out['body'] = $body;
        }
        if (null !== $req['header'] && '' !== $spec['wa_header']) {
            $h = $fill($spec['wa_header']);
            if ('TEXT' === $req['header']['format']) {
                $out['header'] = array('text' => $h);
            } elseif (preg_match('#^https://#i', $h)) {
                $out['header'] = array('link' => $h);
            } else {
                $out['header'] = array('id' => $h);
            }
        }
        if ('AUTHENTICATION' !== $req['category'] && $spec['wa_buttons']) {
            $slots = array();
            foreach ($req['buttons'] as $b) {
                if ($b['needsValue']) {
                    $slots[] = $b['index'];
                }
            }
            if (count($spec['wa_buttons']) > count($slots)) {
                throw new SpringedgesmsWaException('The template has ' . count($slots) . ' button(s) that take a value, but ' . count($spec['wa_buttons']) . ' button values are set.', 'invalid', null, null, 'The template has ' . count($slots) . ' button(s) that take a value, but ' . count($spec['wa_buttons']) . ' button values are set.');
            }
            foreach ($spec['wa_buttons'] as $i => $line) {
                $out['buttons'][$slots[$i]] = $fill($line);
            }
        }

        return $out;
    }

    /**
     * Send the WhatsApp template of an event and log it as "wa_<event>".
     *
     * @param array $opts force (skip the duplicate check)
     *
     * @return array ok, status (sent|failed|unknown|skipped|duplicate), error, log_id,
     *               fallback_ok (true when the message certainly did not go out, so an SMS cannot double up)
     */
    public static function sendEvent($logEvent, $phone, array $values, array $spec, $idOrder, $idCustomer, array $opts = array())
    {
        $event = 'wa_' . $logEvent;
        $res = array('ok' => false, 'status' => 'skipped', 'error' => '', 'log_id' => 0, 'fallback_ok' => true);
        if ('' === $phone) {
            return self::skip($res, '', $event, $idOrder, $idCustomer, 'The phone number is missing or invalid.');
        }
        if (empty($opts['force']) && SpringedgeSmsLog::alreadySent($event, $idOrder, $idCustomer, $phone)) {
            $res['status'] = 'duplicate';
            $res['fallback_ok'] = false;

            return $res;
        }
        $client = self::client();
        if (!$client) {
            return self::skip($res, $phone, $event, $idOrder, $idCustomer, 'WhatsApp is not set up (API key, Phone number ID, WABA ID).');
        }
        $template = self::findTemplate($spec['wa_template']);
        if (null === $template) {
            return self::skip($res, $phone, $event, $idOrder, $idCustomer, '' !== self::$lastTemplateError
                ? 'Could not read the WhatsApp templates: ' . self::$lastTemplateError
                : 'The WhatsApp template ' . $spec['wa_template'] . ' is not in the approved list.');
        }
        try {
            $built = self::buildValues($template, $spec, $values);
            SpringedgesmsWaTemplates::build($template, $built);
        } catch (SpringedgesmsWaException $e) {
            return self::skip($res, $phone, $event, $idOrder, $idCustomer, self::errorText($e));
        }

        $logId = SpringedgeSmsLog::insert($phone, $event, $idOrder, $idCustomer);
        $res['log_id'] = $logId;
        try {
            $r = $client->sendTemplateWithValues($phone, $template, $built, array(
                'idempotencyKey' => self::idempotencyKey($event, $idOrder, $idCustomer, $phone, !empty($opts['force']) ? (string) $logId : ''),
                'reference' => 'ps-log-' . $logId,
            ));
            $status = '' !== (string) $r['messageStatus'] ? strtolower((string) $r['messageStatus']) : 'sent';
            SpringedgeSmsLog::updateSend($logId, $status, $r['messageId'], 'WhatsApp ' . $status);
            $res['ok'] = true;
            $res['status'] = 'sent';
            $res['fallback_ok'] = false;
        } catch (SpringedgesmsWaException $e) {
            $unknown = !$e->canFallBackToSms();
            $res['error'] = self::errorText($e);
            $res['status'] = $unknown ? 'unknown' : 'failed';
            $res['fallback_ok'] = !$unknown;
            SpringedgeSmsLog::updateSend($logId, $res['status'], '', $res['error'] . ($unknown ? ' Not resent: it may have gone out.' : ''));
        }

        return $res;
    }

    /**
     * Same key for the same event, order or customer and number on this shop: a repeat is never sent or charged twice.
     * A manual send ($extra = its log row) gets its own key.
     */
    public static function idempotencyKey($event, $idOrder, $idCustomer, $phone, $extra = '')
    {
        $parts = array('ps', substr(md5(_COOKIE_KEY_ . '|' . (int) Context::getContext()->shop->id), 0, 8), $event, (int) $idOrder, (int) $idCustomer, preg_replace('/\D+/', '', (string) $phone));
        if ('' !== $extra) {
            $parts[] = 'm' . $extra;
        }

        return SpringedgesmsWaIdempotency::key(...$parts);
    }

    public static function errorText(SpringedgesmsWaException $e)
    {
        $t = null !== $e->getDetails() ? (string) $e->getDetails() : $e->getMessage();

        return null !== $e->getErrorCode() ? $t . ' (code ' . $e->getErrorCode() . ')' : $t;
    }

    /**
     * Check the key and IDs without sending anything; refreshes the template cache.
     *
     * @return array ok, text
     */
    public static function check()
    {
        $client = self::client();
        if (!$client) {
            return array('ok' => false, 'text' => 'Enter the API key, the Phone number ID and the WABA ID first.');
        }
        try {
            $c = $client->testConnection();
        } catch (SpringedgesmsWaException $e) {
            return array('ok' => false, 'text' => self::errorText($e));
        }
        if (!$c['phoneNumberFound']) {
            return array('ok' => false, 'text' => 'The key works, but this Phone number ID is not one of the ' . (int) $c['numbers'] . ' number(s) of the WABA.');
        }
        $t = self::templates(true);

        return array('ok' => $t['ok'], 'text' => $t['ok']
            ? 'WhatsApp connected: ' . $c['displayPhoneNumber'] . ' (' . $c['verifiedName'] . '), quality ' . $c['qualityRating'] . '. ' . count($t['templates']) . ' approved template(s).'
            : $t['error']);
    }

    /**
     * Refresh WhatsApp rows that are not final yet. Stops at the first rate limit.
     *
     * @return array checked, updated, error
     */
    public static function refreshStatus($limit = 30)
    {
        $out = array('checked' => 0, 'updated' => 0, 'error' => '');
        $client = self::client();
        if (!$client) {
            return $out;
        }
        foreach (SpringedgeSmsLog::whatsappOpen($limit) as $row) {
            try {
                $st = $client->getStatus($row['message_id']);
            } catch (SpringedgesmsWaException $e) {
                $out['error'] = self::errorText($e);
                if ('retry' === $e->getKind()) {
                    break;
                }
                continue;
            }
            ++$out['checked'];
            if (null !== $st['status'] && strtolower($st['status']) !== $row['status']) {
                $why = '';
                if ('failed' === strtolower($st['status']) && !empty($st['errors'][0])) {
                    $err = $st['errors'][0];
                    $why = (isset($err['title']) ? $err['title'] : (isset($err['message']) ? $err['message'] : 'failed')) . (isset($err['code']) ? ' (code ' . $err['code'] . ')' : '');
                }
                SpringedgeSmsLog::setWhatsAppStatus((int) $row['id_springedgesms_log'], $st['status'], $why);
                ++$out['updated'];
            }
        }

        return $out;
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

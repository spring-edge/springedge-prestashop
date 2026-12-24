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
 * One row per SMS. The message text is never stored, so one-time codes and
 * personal text do not end up in the database.
 */
class SpringedgeSmsLog
{
    const TABLE = 'springedgesms_log';

    public static function install()
    {
        return Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            `id_springedgesms_log` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `id_shop` int(11) unsigned NOT NULL DEFAULT 0,
            `created_at` datetime NOT NULL,
            `updated_at` datetime NOT NULL,
            `phone` varchar(20) NOT NULL DEFAULT \'\',
            `event` varchar(40) NOT NULL DEFAULT \'\',
            `id_order` int(11) unsigned NOT NULL DEFAULT 0,
            `id_customer` int(11) unsigned NOT NULL DEFAULT 0,
            `status` varchar(40) NOT NULL DEFAULT \'\',
            `message_id` varchar(100) NOT NULL DEFAULT \'\',
            `response` varchar(1000) NOT NULL DEFAULT \'\',
            PRIMARY KEY (`id_springedgesms_log`),
            KEY `created_at` (`created_at`),
            KEY `message_id` (`message_id`),
            KEY `event_order` (`event`, `id_order`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
        );
    }

    public static function uninstall()
    {
        return Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    private static function now()
    {
        return gmdate('Y-m-d H:i:s');
    }

    private static function cleanStatus($s)
    {
        return substr(strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $s)), 0, 40);
    }

    /**
     * Insert a row (status "queued") and return its id; it is the label sent to SpringEdge.
     */
    public static function insert($phone, $event, $idOrder = 0, $idCustomer = 0)
    {
        $now = self::now();
        $ok = Db::getInstance()->insert(self::TABLE, array(
            'id_shop' => (int) Context::getContext()->shop->id,
            'created_at' => $now,
            'updated_at' => $now,
            'phone' => pSQL(substr(preg_replace('/\D+/', '', (string) $phone), 0, 20)),
            'event' => pSQL(substr(preg_replace('/[^a-z0-9_]/', '', strtolower((string) $event)), 0, 40)),
            'id_order' => (int) $idOrder,
            'id_customer' => (int) $idCustomer,
            'status' => 'queued',
            'message_id' => '',
            'response' => '',
        ));

        return $ok ? (int) Db::getInstance()->Insert_ID() : 0;
    }

    public static function updateSend($id, $status, $messageId, $response)
    {
        return Db::getInstance()->update(self::TABLE, array(
            'updated_at' => self::now(),
            'status' => pSQL(strtolower($status) === $status ? substr($status, 0, 40) : self::cleanStatus($status)),
            'message_id' => pSQL(substr(preg_replace('~[^A-Za-z0-9_.=+/-]~', '', (string) $messageId), 0, 100)),
            'response' => pSQL(substr(strip_tags((string) $response), 0, 1000)),
        ), 'id_springedgesms_log = ' . (int) $id);
    }

    public static function setStatus($id, $status)
    {
        return Db::getInstance()->update(self::TABLE, array(
            'updated_at' => self::now(),
            'status' => self::cleanStatus($status),
        ), 'id_springedgesms_log = ' . (int) $id);
    }

    /**
     * Apply a delivery report. Row is found by label (our row id), else by message id.
     *
     * @return bool True when a row was updated
     */
    public static function updateDelivery($id, $recipient, $status, $messageId = '')
    {
        $id = (int) $id;
        $messageId = substr(preg_replace('~[^A-Za-z0-9_.=+/-]~', '', (string) $messageId), 0, 100);
        $db = Db::getInstance();
        if ($id > 0) {
            $row = $db->getRow('SELECT id_springedgesms_log, phone, message_id FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id_springedgesms_log = ' . $id);
        } elseif ('' !== $messageId) {
            $row = $db->getRow('SELECT id_springedgesms_log, phone, message_id FROM `' . _DB_PREFIX_ . self::TABLE . "` WHERE message_id = '" . pSQL($messageId) . "' ORDER BY id_springedgesms_log DESC");
        } else {
            $row = false;
        }
        if (!$row) {
            return false;
        }
        $digits = preg_replace('/\D+/', '', (string) $recipient);
        if ('' !== $digits && substr($digits, -10) !== substr((string) $row['phone'], -10)) {
            return false;
        }
        $data = array('updated_at' => self::now(), 'status' => self::cleanStatus($status));
        if ('' !== $messageId && '' === (string) $row['message_id']) {
            $data['message_id'] = $messageId;
        }

        return (bool) $db->update(self::TABLE, $data, 'id_springedgesms_log = ' . (int) $row['id_springedgesms_log']);
    }

    /**
     * Whether this event was already sent (or is in flight / unknown) for the order or customer.
     * Failed and skipped rows do not block a later attempt.
     */
    public static function alreadySent($event, $idOrder, $idCustomer, $phone)
    {
        $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . "` WHERE event = '" . pSQL($event) . "'"
            . ' AND id_order = ' . (int) $idOrder . ' AND id_customer = ' . (int) $idCustomer
            . " AND phone = '" . pSQL(preg_replace('/\D+/', '', (string) $phone)) . "'"
            . " AND status NOT IN ('failed', 'skipped')";

        return (int) Db::getInstance()->getValue($sql) > 0;
    }

    public static function awaiting($limit = 30)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT id_springedgesms_log, message_id FROM `' . _DB_PREFIX_ . self::TABLE . "` WHERE status = 'AWAITED-DLR' AND message_id <> ''"
            . ' ORDER BY id_springedgesms_log DESC LIMIT ' . (int) $limit
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * Ask SpringEdge about rows still AWAITED-DLR. Stops at the first rate limit or account error.
     *
     * @return array checked, updated, error
     */
    public static function refreshAwaiting($limit = 30)
    {
        $checked = 0;
        $updated = 0;
        $error = '';
        foreach (self::awaiting($limit) as $row) {
            $res = SpringedgeSmsApi::messageStatus($row['message_id']);
            if (!$res['ok']) {
                $error = $res['error'];
                if ($res['retry_after'] > 0 || 0 === $checked) {
                    break;
                }
                continue;
            }
            ++$checked;
            if ('AWAITED-DLR' !== $res['status'] && '' !== $res['status']) {
                self::setStatus((int) $row['id_springedgesms_log'], $res['status']);
                ++$updated;
            }
        }

        return array('checked' => $checked, 'updated' => $updated, 'error' => $error);
    }

    /**
     * WhatsApp rows that can still change (accepted, sent, delivered), newest first.
     */
    public static function whatsappOpen($limit = 30)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT id_springedgesms_log, message_id, status FROM `' . _DB_PREFIX_ . self::TABLE . "` WHERE SUBSTR(event, 1, 3) = 'wa_' AND message_id <> ''"
            . " AND status IN ('accepted', 'sent', 'delivered') ORDER BY id_springedgesms_log DESC LIMIT " . (int) $limit
        );

        return is_array($rows) ? $rows : array();
    }

    /**
     * WhatsApp statuses are kept in lower case (sent, delivered, read, failed), apart from SMS reports.
     */
    public static function setWhatsAppStatus($id, $status, $why = '')
    {
        $data = array('updated_at' => self::now(), 'status' => pSQL(substr(strtolower(preg_replace('/[^A-Za-z_]/', '', (string) $status)), 0, 40)));
        if ('' !== $why) {
            $data['response'] = pSQL(substr(strip_tags('WhatsApp ' . $why), 0, 1000));
        }

        return Db::getInstance()->update(self::TABLE, $data, 'id_springedgesms_log = ' . (int) $id);
    }

    public static function forOrder($idOrder, $limit = 10)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id_order = ' . (int) $idOrder . ' ORDER BY id_springedgesms_log DESC LIMIT ' . (int) $limit
        );

        return is_array($rows) ? $rows : array();
    }

    public static function forCustomer($idCustomer)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT created_at, event, id_order, status FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE id_customer = ' . (int) $idCustomer . ' ORDER BY id_springedgesms_log'
        );

        return is_array($rows) ? $rows : array();
    }

    public static function deleteForCustomer($idCustomer)
    {
        return Db::getInstance()->delete(self::TABLE, 'id_customer = ' . (int) $idCustomer);
    }

    /**
     * Delete rows older than the retention setting, at most once a day.
     */
    public static function cleanupIfDue()
    {
        $days = SpringedgeSmsSettings::retentionDays();
        $last = (int) Configuration::get(SpringedgeSmsSettings::K_LAST_CLEANUP);
        if ($days < 1 || time() - $last < 86400) {
            return 0;
        }
        Configuration::updateValue(SpringedgeSmsSettings::K_LAST_CLEANUP, (string) time());

        return (int) Db::getInstance()->delete(self::TABLE, "created_at < '" . pSQL(gmdate('Y-m-d H:i:s', time() - $days * 86400)) . "'");
    }
}

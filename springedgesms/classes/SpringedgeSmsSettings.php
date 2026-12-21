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
 * Reads and writes the module's Configuration values (per shop context).
 */
class SpringedgeSmsSettings
{
    const K_API_KEY = 'SPRINGEDGESMS_API_KEY';
    const K_BASE_URL = 'SPRINGEDGESMS_BASE_URL';
    const K_SENDER = 'SPRINGEDGESMS_SENDER';
    const K_COUNTRY = 'SPRINGEDGESMS_COUNTRY';
    const K_ADMIN_PHONES = 'SPRINGEDGESMS_ADMIN_PHONES';
    const K_EVENTS = 'SPRINGEDGESMS_EVENTS';
    const K_SECRET = 'SPRINGEDGESMS_SECRET';
    const K_CALLBACK = 'SPRINGEDGESMS_CALLBACK';
    const K_RETENTION = 'SPRINGEDGESMS_RETENTION';
    const K_HALT = 'SPRINGEDGESMS_HALT';
    const K_CACHE_HEADERS = 'SPRINGEDGESMS_C_HEADERS';
    const K_CACHE_TEMPLATES = 'SPRINGEDGESMS_C_TPL';
    const K_LAST_CLEANUP = 'SPRINGEDGESMS_LAST_CLEANUP';
    const K_WA_PNID = 'SPRINGEDGESMS_WA_PNID';
    const K_WA_WABA = 'SPRINGEDGESMS_WA_WABA';
    const K_WA_BASE_URL = 'SPRINGEDGESMS_WA_BASE_URL';
    const K_CACHE_WA = 'SPRINGEDGESMS_C_WA_TPL';

    /** Channels of an event. SMS unless changed, so an update never changes what a shop sends. */
    const CHANNELS = array('sms', 'whatsapp', 'whatsapp_sms', 'both');

    const DEFAULT_BASE_URL = 'https://web.springedge.com/api/';

    /** Event keys that are not order statuses. */
    const EVENT_ADMIN = 'admin_new_order';
    const EVENT_WELCOME = 'welcome';

    public static function allKeys()
    {
        return array(
            self::K_API_KEY, self::K_BASE_URL, self::K_SENDER, self::K_COUNTRY, self::K_ADMIN_PHONES,
            self::K_EVENTS, self::K_SECRET, self::K_CALLBACK, self::K_RETENTION, self::K_HALT,
            self::K_CACHE_HEADERS, self::K_CACHE_TEMPLATES, self::K_LAST_CLEANUP,
            self::K_WA_PNID, self::K_WA_WABA, self::K_WA_BASE_URL, self::K_CACHE_WA,
        );
    }

    public static function apiKey()
    {
        return trim((string) Configuration::get(self::K_API_KEY));
    }

    /**
     * Base URL of the API with a trailing slash.
     */
    public static function baseUrl()
    {
        $u = trim((string) Configuration::get(self::K_BASE_URL));

        return rtrim('' !== $u ? $u : self::DEFAULT_BASE_URL, '/') . '/';
    }

    public static function sender()
    {
        return trim((string) Configuration::get(self::K_SENDER));
    }

    public static function country()
    {
        $c = preg_replace('/\D+/', '', (string) Configuration::get(self::K_COUNTRY));

        return '' === $c ? '91' : $c;
    }

    /**
     * @return string[] Normalised admin numbers
     */
    public static function adminPhones()
    {
        $out = array();
        foreach (preg_split('/[,;\s]+/', (string) Configuration::get(self::K_ADMIN_PHONES), -1, PREG_SPLIT_NO_EMPTY) as $raw) {
            $n = SpringedgeSmsPhone::normalize($raw, self::country());
            if ('' !== $n) {
                $out[$n] = $n;
            }
        }

        return array_values($out);
    }

    public static function retentionDays()
    {
        $v = Configuration::get(self::K_RETENTION);

        return false === $v || '' === $v ? 30 : max(0, (int) $v);
    }

    public static function callbackMode()
    {
        $m = (string) Configuration::get(self::K_CALLBACK);

        return in_array($m, array('auto', 'on', 'off'), true) ? $m : 'auto';
    }

    /**
     * Secret for the delivery callback URL (shared by all shops).
     */
    public static function secret()
    {
        return (string) Configuration::getGlobalValue(self::K_SECRET);
    }

    /**
     * @return array event key => array(enabled, template, slots[])
     */
    public static function events()
    {
        $raw = json_decode((string) Configuration::get(self::K_EVENTS), true);
        $out = array();
        if (is_array($raw)) {
            foreach ($raw as $k => $e) {
                if (is_array($e)) {
                    $out[(string) $k] = self::cleanEvent($e);
                }
            }
        }

        return $out;
    }

    public static function event($key)
    {
        $all = self::events();

        return isset($all[$key]) ? $all[$key] : self::cleanEvent(array());
    }

    public static function cleanEvent(array $e)
    {
        $slots = array();
        if (isset($e['slots']) && is_array($e['slots'])) {
            foreach ($e['slots'] as $s) {
                $slots[] = substr(trim(strip_tags((string) $s)), 0, 200);
            }
        }

        $channel = isset($e['channel']) ? (string) $e['channel'] : 'sms';

        return array(
            'enabled' => empty($e['enabled']) ? 0 : 1,
            'template' => substr(trim((string) (isset($e['template']) ? $e['template'] : '')), 0, 2000),
            'slots' => $slots,
            'channel' => in_array($channel, self::CHANNELS, true) ? $channel : 'sms',
            'wa_template' => substr(trim((string) (isset($e['wa_template']) ? $e['wa_template'] : '')), 0, 600),
            'wa_values' => self::cleanLines(isset($e['wa_values']) ? $e['wa_values'] : array(), 20),
            'wa_header' => substr(trim(strip_tags((string) (isset($e['wa_header']) ? $e['wa_header'] : ''))), 0, 1000),
            'wa_buttons' => self::cleanLines(isset($e['wa_buttons']) ? $e['wa_buttons'] : array(), 10),
        );
    }

    /**
     * A list of short values from an array or from text with one value per line (blank lines dropped).
     */
    public static function cleanLines($v, $max)
    {
        if (!is_array($v)) {
            $v = preg_split('/\r\n|\r|\n/', (string) $v);
        }
        $out = array();
        foreach ($v as $line) {
            $line = substr(trim(strip_tags((string) $line)), 0, 200);
            if ('' !== $line && count($out) < $max) {
                $out[] = $line;
            }
        }

        return $out;
    }

    public static function usesSms($spec)
    {
        return 'whatsapp' !== $spec['channel'];
    }

    public static function usesWhatsApp($spec)
    {
        return 'sms' !== $spec['channel'];
    }

    /**
     * Whether an event will send something: on, and every channel it uses has its template.
     */
    public static function isActive($spec)
    {
        return !empty($spec['enabled'])
            && (!self::usesSms($spec) || '' !== $spec['template'])
            && (!self::usesWhatsApp($spec) || '' !== $spec['wa_template']);
    }

    public static function waPhoneNumberId()
    {
        return trim((string) Configuration::get(self::K_WA_PNID));
    }

    public static function waWabaId()
    {
        return trim((string) Configuration::get(self::K_WA_WABA));
    }

    /**
     * WhatsApp API address; empty means the library's default (https://web.springedge.com/api/whatsapp/v1).
     */
    public static function waBaseUrl()
    {
        return trim((string) Configuration::get(self::K_WA_BASE_URL));
    }

    public static function saveEvents(array $events)
    {
        $clean = array();
        foreach ($events as $k => $e) {
            if (is_array($e)) {
                $clean[(string) $k] = self::cleanEvent($e);
            }
        }

        return Configuration::updateValue(self::K_EVENTS, json_encode($clean), true);
    }

    /**
     * URL SpringEdge calls with delivery reports. The secret is a query parameter.
     */
    public static function callbackUrl()
    {
        return Context::getContext()->link->getModuleLink(
            'springedgesms',
            'callback',
            array('token' => self::secret()),
            true
        );
    }

    /**
     * Whether to send callbackurl with each SMS: on, off, or auto (only when the shop address looks public).
     */
    public static function callbackWanted()
    {
        $mode = self::callbackMode();
        if ('on' === $mode) {
            return true;
        }
        if ('off' === $mode) {
            return false;
        }
        $host = strtolower((string) parse_url(self::callbackUrl(), PHP_URL_HOST));

        return '' !== $host
            && 'localhost' !== $host
            && !preg_match('/\.(localhost|local|test|example|invalid|internal|lan)$/', $host)
            && false !== strpos($host, '.')
            && (!filter_var($host, FILTER_VALIDATE_IP)
                || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }
}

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
 * The only class that talks to the SpringEdge API. Every call is a form-encoded POST
 * to {base}/{endpoint} with apikey and format=json. Errors usually arrive as HTTP 200
 * with an "error" key or a plain string, so the body is always inspected.
 *
 * HTTP 429 means the request was not processed, so it is retried exactly once when
 * Retry-After is short; a send is never retried for any other reason (a lost reply
 * could mean the SMS went out).
 */
class SpringedgeSmsApi
{
    const PATH_SEND = 'web/send';
    const PATH_CREDIT = 'status/credit';
    const PATH_STATUS = 'status/message';
    const PATH_HEADERS = 'web/get_headers';
    const PATH_TEMPLATES = 'web/get_templates';

    /** Longest Retry-After (seconds) we wait for before the single retry. */
    const MAX_RETRY_WAIT = 5;
    const HALT_SECONDS = 600;
    const CACHE_SECONDS = 3600;

    /** @var callable|null Replaces sleep() in tests */
    public static $sleeper = null;

    public static function statuses()
    {
        return array('DELIVRD', 'AWAITED-DLR', 'EXPIRED-DLR', 'UNDELIV', 'FAILED', 'EXPIRED', 'REJECTD', 'DNDNUMB', 'INVLD-NUM');
    }

    /**
     * Known error strings: lowercase => array(scope, text). Scope "account" stops all sending.
     */
    public static function errorMap()
    {
        return array(
            'invalid api key' => array('account', 'Invalid API key. Check the key in the module settings.'),
            'insufficent funds' => array('account', 'Insufficient funds on your SpringEdge account. Top up your credits.'),
            'insufficient funds' => array('account', 'Insufficient funds on your SpringEdge account. Top up your credits.'),
            'invalid sender id' => array('account', 'Invalid sender ID. Pick an approved header in the module settings.'),
            'invalid credentials or inactive account' => array('account', 'Invalid credentials or inactive account (a zero credit balance also returns this).'),
            'invalid input data' => array('message', 'Invalid input data.'),
            'invalid template match' => array('message', 'The message does not match any approved template for this sender.'),
            'invalid mobile numbers' => array('message', 'Invalid mobile number.'),
            'promo time exceeded' => array('message', 'Promotional messages can only be sent between 9 AM and 9 PM.'),
            'invalid label' => array('message', 'Invalid label.'),
            'invalid callback url' => array('message', 'Invalid callback URL.'),
        );
    }

    public static function classifyError($text)
    {
        $norm = rtrim(strtolower(trim((string) $text)), ". \t");
        $map = self::errorMap();
        if (isset($map[$norm])) {
            return array('scope' => $map[$norm][0], 'message' => $map[$norm][1]);
        }

        return array('scope' => 'unknown', 'message' => 'SpringEdge returned an error: ' . substr(strip_tags((string) $text), 0, 200));
    }

    const GSM_CHARS = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";

    /**
     * Whether a message needs unicode (any character outside the GSM 7-bit set).
     */
    public static function needsUnicode($message)
    {
        $chars = preg_split('//u', (string) $message, -1, PREG_SPLIT_NO_EMPTY);
        if (false === $chars) {
            return true;
        }
        $gsm = preg_split('//u', self::GSM_CHARS, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($chars as $ch) {
            if (!in_array($ch, $gsm, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why sending is paused right now, or '' when it is not.
     */
    public static function halted()
    {
        $h = json_decode((string) Configuration::get(SpringedgeSmsSettings::K_HALT), true);
        if (is_array($h) && isset($h['until']) && (int) $h['until'] > time() && !empty($h['message'])) {
            return (string) $h['message'];
        }

        return '';
    }

    public static function halt($message, $seconds)
    {
        Configuration::updateValue(SpringedgeSmsSettings::K_HALT, json_encode(array('until' => time() + max(1, (int) $seconds), 'message' => (string) $message)), true);
    }

    public static function resume()
    {
        Configuration::updateValue(SpringedgeSmsSettings::K_HALT, '');
    }

    private static function pause($seconds)
    {
        if (is_callable(self::$sleeper)) {
            call_user_func(self::$sleeper, $seconds);

            return;
        }
        sleep((int) $seconds);
    }

    /**
     * One HTTP attempt.
     *
     * @return array code, body, retry_after, error
     */
    private static function post($url, array $body)
    {
        $out = array('code' => 0, 'body' => '', 'retry_after' => 0, 'error' => '');
        if (!function_exists('curl_init')) {
            $out['error'] = 'The PHP curl extension is not available.';

            return $out;
        }
        $ch = curl_init($url);
        $headers = array();
        curl_setopt_array($ch, array(
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($body, '', '&'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$headers) {
                $p = explode(':', $line, 2);
                if (2 === count($p)) {
                    $headers[strtolower(trim($p[0]))] = trim($p[1]);
                }

                return strlen($line);
            },
        ));
        $raw = curl_exec($ch);
        if (false === $raw) {
            $out['error'] = 'Could not reach SpringEdge: ' . curl_error($ch);
        } else {
            $out['body'] = (string) $raw;
        }
        $out['code'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $out['retry_after'] = isset($headers['retry-after']) ? (int) $headers['retry-after'] : 0;
        curl_close($ch);

        return $out;
    }

    /**
     * One API call. Never throws. A 429 is retried once if Retry-After is short.
     *
     * @return array ok, http, data, error, scope, retry_after, raw
     */
    private static function request($path, array $fields, $key)
    {
        $out = array('ok' => false, 'http' => 0, 'data' => null, 'error' => '', 'scope' => '', 'retry_after' => 0, 'raw' => '');
        if ('' === $key) {
            $out['error'] = 'API key is not set.';
            $out['scope'] = 'config';

            return $out;
        }
        $url = SpringedgeSmsSettings::baseUrl() . $path;
        $body = array_merge(array('apikey' => $key, 'format' => 'json'), $fields);
        $res = self::post($url, $body);
        if (429 === $res['code'] && $res['retry_after'] <= self::MAX_RETRY_WAIT) {
            self::pause(max(1, $res['retry_after']));
            $res = self::post($url, $body);
        }
        if ('' !== $res['error']) {
            $out['error'] = $res['error'];
            $out['raw'] = $res['error'];
            $out['scope'] = 'network';

            return $out;
        }
        $code = $res['code'];
        $raw = $res['body'];
        $out['http'] = $code;
        $out['raw'] = 'HTTP ' . $code . ' ' . substr($raw, 0, 500);
        if (429 === $code) {
            $wait = $res['retry_after'] > 0 ? min($res['retry_after'], 3600) : 60;
            $out['retry_after'] = $wait;
            $out['scope'] = 'rate_limit';
            $out['error'] = 'Rate limited by SpringEdge (HTTP 429). Try again after ' . $wait . ' seconds.';

            return $out;
        }
        $json = json_decode($raw, true);
        $err = '';
        if (is_array($json) && isset($json['error'])) {
            $err = is_scalar($json['error']) ? (string) $json['error'] : json_encode($json['error']);
        } elseif (is_string($json)) {
            $err = $json;
        } elseif (null === $json && '' !== trim($raw)) {
            $err = trim(strip_tags($raw));
        } elseif (null === $json) {
            $err = 'Empty reply from SpringEdge.';
        }
        if ('' === $err && ($code < 200 || $code > 299)) {
            $err = 'HTTP ' . $code;
        }
        if ('' !== $err) {
            $class = self::classifyError($err);
            $out['error'] = $class['message'];
            $out['scope'] = $class['scope'];

            return $out;
        }
        $out['ok'] = true;
        $out['data'] = $json;

        return $out;
    }

    /**
     * Send one SMS. Never retried except for a 429 (see class note).
     *
     * @param array $args to, message, label, promo (bool), api_key, sender, callback (bool)
     *
     * @return array ok, error, scope, message_id, status, retry_after, raw, unicode
     */
    public static function send(array $args)
    {
        $args = array_merge(array('to' => '', 'message' => '', 'label' => '', 'api_key' => '', 'sender' => '', 'promo' => false, 'callback' => false), $args);
        $fail = array('ok' => false, 'error' => '', 'scope' => '', 'message_id' => '', 'status' => '', 'retry_after' => 0, 'raw' => '', 'unicode' => false);
        $key = '' !== $args['api_key'] ? (string) $args['api_key'] : SpringedgeSmsSettings::apiKey();
        if ('' === $key) {
            $fail['error'] = 'API key is not set.';
            $fail['scope'] = 'config';

            return $fail;
        }
        $sender = '' !== $args['sender'] ? (string) $args['sender'] : SpringedgeSmsSettings::sender();
        if ('' === $sender) {
            $fail['error'] = 'Sender ID is not set.';
            $fail['scope'] = 'config';

            return $fail;
        }
        $paused = self::halted();
        if ('' !== $paused) {
            $fail['error'] = 'Sending is paused: ' . $paused;
            $fail['scope'] = 'paused';

            return $fail;
        }
        $unicode = self::needsUnicode($args['message']);
        $fields = array('sender' => $sender, 'to' => (string) $args['to'], 'message' => (string) $args['message']);
        if ($unicode) {
            $fields['unicode'] = '1';
        }
        if ($args['promo']) {
            $fields['promo'] = '1';
        }
        if ('' !== (string) $args['label']) {
            $fields['label'] = (string) $args['label'];
            if ($args['callback']) {
                $fields['callbackurl'] = SpringedgeSmsSettings::callbackUrl();
            }
        }
        $res = self::request(self::PATH_SEND, $fields, $key);
        $out = array_merge($fail, array_intersect_key($res, $fail));
        $out['unicode'] = $unicode;
        if ($res['ok']) {
            $data = is_array($res['data']) ? $res['data'] : array();
            $id = isset($data['MessageIDs']) && is_scalar($data['MessageIDs']) ? (string) $data['MessageIDs'] : '';
            if ('' === $id || !isset($data['status'])) {
                $out['ok'] = false;
                $out['scope'] = 'unknown';
                $out['error'] = 'SpringEdge did not confirm the message (no MessageIDs in the reply).';

                return $out;
            }
            $out['message_id'] = $id;
            $out['status'] = strtoupper((string) $data['status']);

            return $out;
        }
        if ('account' === $res['scope']) {
            self::halt($res['error'], self::HALT_SECONDS);
        } elseif ('rate_limit' === $res['scope']) {
            self::halt($res['error'], $res['retry_after']);
        }

        return $out;
    }

    /**
     * @return array ok, error, balance
     */
    public static function balance($keyOverride = '')
    {
        $res = self::request(self::PATH_CREDIT, array(), '' !== $keyOverride ? $keyOverride : SpringedgeSmsSettings::apiKey());
        if (!$res['ok']) {
            return array('ok' => false, 'error' => $res['error'], 'balance' => '');
        }
        if (is_array($res['data']) && isset($res['data']['credits']) && is_scalar($res['data']['credits'])) {
            return array('ok' => true, 'error' => '', 'balance' => (string) $res['data']['credits']);
        }

        return array('ok' => false, 'error' => 'The balance reply did not contain a credits value.', 'balance' => '');
    }

    /**
     * Delivery status of one message.
     *
     * @return array ok, error, status, retry_after
     */
    public static function messageStatus($messageId)
    {
        $res = self::request(self::PATH_STATUS, array('messageid' => (string) $messageId), SpringedgeSmsSettings::apiKey());
        $out = array('ok' => false, 'error' => $res['error'], 'status' => '', 'retry_after' => $res['retry_after']);
        if (!$res['ok']) {
            return $out;
        }
        $data = $res['data'];
        if (is_array($data) && isset($data[0]) && is_array($data[0])) {
            $data = $data[0];
        }
        if (is_array($data) && isset($data['status']) && is_scalar($data['status'])) {
            $out['ok'] = true;
            $out['error'] = '';
            $out['status'] = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $data['status']));

            return $out;
        }
        $out['error'] = 'The status reply did not contain a status.';

        return $out;
    }

    /**
     * Sender headers, cached for an hour.
     *
     * @return array ok, error, headers: [{name, type, templates}]
     */
    public static function headers($refresh = false)
    {
        $cached = self::cacheGet(SpringedgeSmsSettings::K_CACHE_HEADERS);
        if ($cached && (!$refresh || time() - (int) $cached['at'] < 10)) {
            return array('ok' => true, 'error' => '', 'headers' => $cached['items']);
        }
        $res = self::request(self::PATH_HEADERS, array(), SpringedgeSmsSettings::apiKey());
        if (!$res['ok']) {
            return array('ok' => false, 'error' => $res['error'], 'headers' => $cached ? $cached['items'] : array());
        }
        $list = is_array($res['data']) && isset($res['data']['headers']) && is_array($res['data']['headers']) ? $res['data']['headers'] : array();
        $items = array();
        foreach ($list as $h) {
            if (!is_array($h) || empty($h['header_name'])) {
                continue;
            }
            $items[] = array(
                'name' => substr(trim(strip_tags((string) $h['header_name'])), 0, 40),
                'type' => isset($h['type']) ? substr(strip_tags((string) $h['type']), 0, 20) : '',
                'templates' => isset($h['templates']) ? (int) $h['templates'] : 0,
            );
        }
        self::cacheSet(SpringedgeSmsSettings::K_CACHE_HEADERS, $items);

        return array('ok' => true, 'error' => '', 'headers' => $items);
    }

    /**
     * Approved templates of one header, cached for an hour (per header).
     *
     * @return array ok, error, templates: string[]
     */
    public static function templates($sender, $refresh = false)
    {
        $sender = (string) $sender;
        $cached = self::cacheGet(SpringedgeSmsSettings::K_CACHE_TEMPLATES, $sender);
        if ($cached && (!$refresh || time() - (int) $cached['at'] < 10)) {
            return array('ok' => true, 'error' => '', 'templates' => $cached['items']);
        }
        $res = self::request(self::PATH_TEMPLATES, array('sender' => $sender), SpringedgeSmsSettings::apiKey());
        if (!$res['ok']) {
            return array('ok' => false, 'error' => $res['error'], 'templates' => $cached ? $cached['items'] : array());
        }
        $list = is_array($res['data']) && isset($res['data']['templates']) && is_array($res['data']['templates']) ? $res['data']['templates'] : array();
        $items = array();
        foreach ($list as $t) {
            $text = is_array($t) && isset($t['template_text']) ? (string) $t['template_text'] : (is_string($t) ? $t : '');
            $text = trim(strip_tags($text));
            if ('' !== $text) {
                $items[] = $text;
            }
        }
        self::cacheSet(SpringedgeSmsSettings::K_CACHE_TEMPLATES, $items, $sender);

        return array('ok' => true, 'error' => '', 'templates' => $items);
    }

    /**
     * Cached templates without any API call.
     */
    public static function cachedTemplates($sender)
    {
        $c = self::cacheGet(SpringedgeSmsSettings::K_CACHE_TEMPLATES, (string) $sender);

        return $c ? $c['items'] : array();
    }

    public static function cachedHeaders()
    {
        $c = self::cacheGet(SpringedgeSmsSettings::K_CACHE_HEADERS);

        return $c ? $c['items'] : array();
    }

    /**
     * Cache is bound to the key and base URL: changing either starts fresh.
     */
    private static function fingerprint()
    {
        return substr(md5(SpringedgeSmsSettings::apiKey() . '|' . SpringedgeSmsSettings::baseUrl()), 0, 12);
    }

    private static function cacheGet($name, $sub = null)
    {
        $raw = json_decode((string) Configuration::get($name), true);
        if (!is_array($raw) || !isset($raw['fp']) || self::fingerprint() !== $raw['fp'] || !isset($raw['data']) || !is_array($raw['data'])) {
            return false;
        }
        $d = $raw['data'];
        if (null !== $sub) {
            $d = isset($d[$sub]) ? $d[$sub] : null;
        }
        if (!is_array($d) || !isset($d['items'], $d['at']) || time() - (int) $d['at'] > self::CACHE_SECONDS) {
            return false;
        }

        return $d;
    }

    private static function cacheSet($name, array $items, $sub = null)
    {
        $raw = json_decode((string) Configuration::get($name), true);
        if (!is_array($raw) || !isset($raw['fp']) || self::fingerprint() !== $raw['fp'] || !isset($raw['data']) || !is_array($raw['data'])) {
            $raw = array('fp' => self::fingerprint(), 'data' => array());
        }
        $entry = array('at' => time(), 'items' => $items);
        if (null === $sub) {
            $raw['data'] = $entry;
        } else {
            $raw['data'][$sub] = $entry;
        }
        Configuration::updateValue($name, json_encode($raw), true);
    }

    public static function clearCache()
    {
        Configuration::updateValue(SpringedgeSmsSettings::K_CACHE_HEADERS, '');
        Configuration::updateValue(SpringedgeSmsSettings::K_CACHE_TEMPLATES, '');
    }
}

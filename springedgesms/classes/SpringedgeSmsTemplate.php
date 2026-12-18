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
 * DLT template helpers: {#var#} slots, composing, structure check.
 */
class SpringedgeSmsTemplate
{
    const VAR_TOKEN = '{#var#}';

    public static function normalize($text)
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    }

    /**
     * @return string[] Fixed pieces around the slots (slot count + 1)
     */
    public static function parts($template)
    {
        return explode(self::VAR_TOKEN, self::normalize($template));
    }

    public static function slotCount($template)
    {
        return count(self::parts($template)) - 1;
    }

    /**
     * Fill the slots in order.
     */
    public static function compose($template, array $slots)
    {
        $parts = self::parts($template);
        $out = '';
        foreach ($parts as $i => $part) {
            $out .= $part;
            if ($i < count($parts) - 1) {
                $out .= isset($slots[$i]) ? (string) $slots[$i] : '';
            }
        }

        return $out;
    }

    /**
     * Whether a message has the structure of a template (fixed text in order, only slots differ).
     */
    public static function matches($template, $message)
    {
        $parts = array_map(function ($p) {
            return preg_quote($p, '/');
        }, self::parts($template));
        $regex = '/^' . implode('.*?', $parts) . '$/su';

        return 1 === preg_match($regex, self::normalize($message));
    }

    public static function matchesAny(array $templates, $message)
    {
        foreach ($templates as $t) {
            if (self::matches($t, $message)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Replace {placeholders} with cleaned values (single line, no tags).
     */
    public static function substitute($text, array $values)
    {
        $map = array();
        foreach ($values as $k => $v) {
            $v = strip_tags((string) $v);
            $v = preg_replace('/[\r\n\t]+/', ' ', $v);
            $map['{' . $k . '}'] = trim((string) $v);
        }

        return trim(strtr((string) $text, $map));
    }
}

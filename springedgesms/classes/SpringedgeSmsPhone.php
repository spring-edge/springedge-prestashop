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
 * Phone number helpers: digits-only international format.
 */
class SpringedgeSmsPhone
{
    /**
     * @param string $raw Phone as typed by the customer
     * @param string $countryCode Default country code (digits) for 10-digit numbers
     *
     * @return string Digits like 919876543210, or '' when invalid
     */
    public static function normalize($raw, $countryCode = '91')
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if (null === $digits || '' === $digits) {
            return '';
        }
        if (0 === strpos($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (11 === strlen($digits) && '0' === $digits[0]) {
            $digits = substr($digits, 1);
        }
        if (10 === strlen($digits)) {
            $cc = preg_replace('/\D+/', '', (string) $countryCode);
            $digits = ('' === $cc ? '91' : $cc) . $digits;
        }
        $len = strlen($digits);

        return ($len >= 11 && $len <= 15) ? $digits : '';
    }

    /**
     * First usable number out of several candidates (mobile before landline).
     *
     * @param array $candidates Raw phone strings
     * @param string $countryCode Default country code
     *
     * @return string
     */
    public static function firstValid(array $candidates, $countryCode = '91')
    {
        foreach ($candidates as $raw) {
            $n = self::normalize($raw, $countryCode);
            if ('' !== $n) {
                return $n;
            }
        }

        return '';
    }

    /**
     * Mask a phone for display, e.g. 91******3210.
     *
     * @param string $phone Normalised phone
     *
     * @return string
     */
    public static function mask($phone)
    {
        $phone = (string) $phone;
        $len = strlen($phone);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }

        return substr($phone, 0, 2) . str_repeat('*', $len - 6) . substr($phone, -4);
    }
}

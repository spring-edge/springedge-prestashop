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
 * Placeholder values and phone numbers taken from orders and customers.
 */
class SpringedgeSmsValues
{
    /**
     * @param Order $order
     * @param string $statusName Name of the order status (current language) or ''
     *
     * @return array placeholder => value
     */
    public static function forOrder($order, $statusName = '')
    {
        $customer = new Customer((int) $order->id_customer);
        $currency = new Currency((int) $order->id_currency);
        $carrier = new Carrier((int) $order->id_carrier);
        $tracking = '';
        $idOrderCarrier = method_exists($order, 'getIdOrderCarrier') ? (int) $order->getIdOrderCarrier() : 0;
        if ($idOrderCarrier > 0) {
            $oc = new OrderCarrier($idOrderCarrier);
            $tracking = (string) $oc->tracking_number;
        }
        if ('' === $tracking && !empty($order->shipping_number)) {
            $tracking = (string) $order->shipping_number;
        }
        $shopName = (string) Configuration::get('PS_SHOP_NAME', null, null, (int) $order->id_shop);

        return array(
            'firstname' => (string) $customer->firstname,
            'lastname' => (string) $customer->lastname,
            'reference' => (string) $order->reference,
            'total' => trim((string) $currency->iso_code . ' ' . number_format((float) $order->total_paid, 2, '.', '')),
            'tracking_number' => $tracking,
            'carrier' => (string) $carrier->name,
            'shop_name' => $shopName,
            'order_date' => substr((string) $order->date_add, 0, 10),
            'status' => (string) $statusName,
        );
    }

    public static function forCustomer($customer)
    {
        return array(
            'firstname' => (string) $customer->firstname,
            'lastname' => (string) $customer->lastname,
            'reference' => '',
            'total' => '',
            'tracking_number' => '',
            'carrier' => '',
            'shop_name' => (string) Configuration::get('PS_SHOP_NAME'),
            'order_date' => '',
            'status' => '',
        );
    }

    /**
     * Customer's phone: delivery address first, then invoice address; mobile before landline.
     *
     * @return string Normalised or ''
     */
    public static function orderPhone($order)
    {
        $cands = array();
        foreach (array((int) $order->id_address_delivery, (int) $order->id_address_invoice) as $idAddress) {
            if ($idAddress > 0) {
                $a = new Address($idAddress);
                $cands[] = $a->phone_mobile;
                $cands[] = $a->phone;
            }
        }

        return SpringedgeSmsPhone::firstValid($cands, SpringedgeSmsSettings::country());
    }

    /**
     * Phone of a freshly created customer from their most recent address, if any (usually none at sign-up).
     */
    public static function customerPhone($customer)
    {
        $cands = array();
        foreach ($customer->getAddresses((int) Configuration::get('PS_LANG_DEFAULT')) as $a) {
            $cands[] = isset($a['phone_mobile']) ? $a['phone_mobile'] : '';
            $cands[] = isset($a['phone']) ? $a['phone'] : '';
        }

        return SpringedgeSmsPhone::firstValid($cands, SpringedgeSmsSettings::country());
    }
}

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
 * Row of the SMS log table (used by the back-office list).
 */
class SpringedgeSmsLogEntry extends ObjectModel
{
    public $id_shop;
    public $created_at;
    public $updated_at;
    public $phone;
    public $event;
    public $id_order;
    public $id_customer;
    public $status;
    public $message_id;
    public $response;

    public static $definition = array(
        'table' => 'springedgesms_log',
        'primary' => 'id_springedgesms_log',
        'fields' => array(
            'id_shop' => array('type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'),
            'created_at' => array('type' => self::TYPE_DATE, 'validate' => 'isDate'),
            'updated_at' => array('type' => self::TYPE_DATE, 'validate' => 'isDate'),
            'phone' => array('type' => self::TYPE_STRING, 'size' => 20),
            'event' => array('type' => self::TYPE_STRING, 'size' => 40),
            'id_order' => array('type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'),
            'id_customer' => array('type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'),
            'status' => array('type' => self::TYPE_STRING, 'size' => 40),
            'message_id' => array('type' => self::TYPE_STRING, 'size' => 100),
            'response' => array('type' => self::TYPE_STRING, 'size' => 1000),
        ),
    );
}

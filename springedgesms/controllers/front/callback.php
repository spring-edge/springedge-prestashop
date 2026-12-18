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
 * Delivery report endpoint: SpringEdge calls it with GET status, label, recipient, messageid.
 * The secret token in the URL is the only credential.
 */
class SpringedgeSmsCallbackModuleFrontController extends ModuleFrontController
{
    public $auth = false;
    public $guestAllowed = true;
    public $display_header = false;
    public $display_footer = false;

    public function postProcess()
    {
        $secret = SpringedgeSmsSettings::secret();
        $token = (string) Tools::getValue('token');
        if ('' === $secret || '' === $token || !hash_equals($secret, $token)) {
            $this->respond(403, array('ok' => false, 'error' => 'Invalid token'));
        }
        $label = (int) preg_replace('/\D+/', '', (string) Tools::getValue('label'));
        $status = (string) Tools::getValue('status');
        $messageId = (string) Tools::getValue('messageid');
        $recipient = (string) Tools::getValue('recipient');
        if (('' === $status) || (0 === $label && '' === $messageId)) {
            $this->respond(400, array('ok' => false, 'error' => 'status and a label or messageid are required'));
        }
        if (!SpringedgeSmsLog::updateDelivery($label, $recipient, $status, $messageId)) {
            $this->respond(404, array('ok' => false, 'error' => 'No matching log entry'));
        }
        $this->respond(200, array('ok' => true));
    }

    protected function respond($code, array $body)
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body);
        exit;
    }
}

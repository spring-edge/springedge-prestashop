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
 * SMS log list, status refresh and the "send from the order page" action.
 * All actions are POST or token-protected links (AdminController checks the token).
 */
class AdminSpringedgeSmsLogController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'springedgesms_log';
        $this->identifier = 'id_springedgesms_log';
        $this->className = 'SpringedgeSmsLogEntry';
        $this->lang = false;
        $this->list_no_link = true;
        $this->_defaultOrderBy = 'id_springedgesms_log';
        $this->_defaultOrderWay = 'DESC';
        parent::__construct();
        $this->fields_list = array(
            'id_springedgesms_log' => array('title' => $this->module->l('ID'), 'class' => 'fixed-width-xs', 'align' => 'center'),
            'created_at' => array('title' => $this->module->l('Date (UTC)'), 'type' => 'datetime'),
            'phone' => array('title' => $this->module->l('Phone'), 'callback' => 'maskPhone', 'search' => false),
            'event' => array('title' => $this->module->l('Message')),
            'id_order' => array('title' => $this->module->l('Order'), 'class' => 'fixed-width-xs', 'align' => 'center'),
            'status' => array('title' => $this->module->l('Status')),
            'message_id' => array('title' => $this->module->l('SpringEdge message ID')),
            'response' => array('title' => $this->module->l('Note'), 'search' => false),
        );
    }

    public function maskPhone($value)
    {
        return SpringedgeSmsPhone::mask($value);
    }

    public function initToolbar()
    {
        parent::initToolbar();
        unset($this->toolbar_btn['new']);
    }

    public function postProcess()
    {
        if (Tools::isSubmit('submitSpringedgeRefresh')) {
            $r = SpringedgeSmsLog::refreshAwaiting(30);
            $w = SpringedgeSmsWhatsApp::refreshStatus(30);
            $flash = array('ok' => sprintf($this->module->l('Checked %1$d messages, %2$d changed.'), $r['checked'] + $w['checked'], $r['updated'] + $w['updated']));
            $errors = array_filter(array($r['error'], '' !== $w['error'] ? 'WhatsApp: ' . $w['error'] : ''));
            if ($errors) {
                $flash['error'] = implode(' ', $errors);
            }
            $this->flashAndRedirect($flash);

            return;
        }
        if (Tools::isSubmit('submitSpringedgeOrderSms')) {
            $this->flashAndRedirect($this->sendFromOrder((int) Tools::getValue('id_order'), (string) Tools::getValue('event')));

            return;
        }
        parent::postProcess();
    }

    /**
     * Post/redirect/get: keep the message in the employee cookie so the list is not re-submitted.
     */
    private function flashAndRedirect(array $flash)
    {
        $this->context->cookie->__set('springedgesms_flash', json_encode($flash));
        $this->context->cookie->write();
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminSpringedgeSmsLog'));
    }

    /**
     * @return array ok or error message
     */
    private function sendFromOrder($idOrder, $event)
    {
        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order) || !preg_match('/^state_[0-9]{1,10}$/', $event)) {
            return array('error' => $this->module->l('Unknown order or message.'));
        }
        $state = new OrderState((int) substr($event, 6), (int) $this->context->language->id);
        $values = SpringedgeSmsValues::forOrder($order, isset($state->name) ? (string) $state->name : '');
        $r = SpringedgeSmsSender::sendEvent($event, SpringedgeSmsValues::orderPhone($order), $values, $idOrder, 0, array('force' => true, 'event' => 'manual'));
        if ('both' === $r['channel']) {
            return array('ok' => $this->module->l('WhatsApp and SMS sent.'));
        }
        if ('whatsapp' === $r['channel']) {
            return 'sent' === $r['status'] || $r['ok']
                ? array('ok' => $this->module->l('WhatsApp sent.'))
                : array('error' => $this->module->l('WhatsApp sent, SMS not sent:') . ' ' . $r['error']);
        }
        if ('sent' === $r['status']) {
            return array('ok' => '' !== $r['error'] ? $this->module->l('SMS sent.') . ' ' . $r['error'] : $this->module->l('SMS sent.'));
        }

        return array('error' => $this->module->l('Not sent:') . ' ' . ('' !== $r['error'] ? $r['error'] : $r['status']));
    }

    public function initContent()
    {
        $flash = json_decode((string) $this->context->cookie->__get('springedgesms_flash'), true);
        if (is_array($flash)) {
            $this->context->cookie->__unset('springedgesms_flash');
            $this->context->cookie->write();
            if (!empty($flash['ok'])) {
                $this->confirmations[] = Tools::safeOutput($flash['ok']);
            }
            if (!empty($flash['error'])) {
                $this->errors[] = Tools::safeOutput($flash['error']);
            }
        }
        parent::initContent();
        $refresh = $this->context->link->getAdminLink('AdminSpringedgeSmsLog');
        $this->context->smarty->assign(array('se_refresh_action' => $refresh));
        $this->content = $this->context->smarty->fetch($this->module->getLocalPath() . 'views/templates/admin/log_toolbar.tpl') . $this->content;
        $this->context->smarty->assign('content', $this->content);
    }
}

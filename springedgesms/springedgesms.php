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

require_once dirname(__FILE__) . '/classes/SpringedgeSmsPhone.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsTemplate.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsSettings.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsApi.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsLogEntry.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsLog.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsSender.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsValues.php';
require_once dirname(__FILE__) . '/classes/SpringedgeSmsWhatsApp.php';

class SpringedgeSms extends Module
{
    public function __construct()
    {
        $this->name = 'springedgesms';
        $this->tab = 'emailing';
        $this->version = '0.2.0';
        $this->author = 'Spring Edge';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '8.1.0', 'max' => _PS_VERSION_);
        $this->tabs = array(
            array(
                'name' => 'SpringEdge SMS log',
                'class_name' => 'AdminSpringedgeSmsLog',
                'visible' => true,
                'parent_class_name' => 'AdminParentOrders',
            ),
        );
        parent::__construct();
        $this->displayName = $this->l('SpringEdge SMS');
        $this->description = $this->l('Send order status, new order alert and welcome messages by SMS (DLT templates) or WhatsApp through your SpringEdge account.');
        $this->confirmUninstall = $this->l('Remove the module settings and the SMS log?');
    }

    public function install()
    {
        if (!parent::install()
            || !SpringedgeSmsLog::install()
            || !$this->registerHook('actionValidateOrder')
            || !$this->registerHook('actionOrderStatusPostUpdate')
            || !$this->registerHook('actionCustomerAccountAdd')
            || !$this->registerHook('actionObjectAddressAddAfter')
            || !$this->registerHook('displayAdminOrder')
            || !$this->registerHook('actionAdminControllerSetMedia')
            || !$this->registerHook('actionDeleteGDPRCustomer')
            || !$this->registerHook('actionExportGDPRData')
        ) {
            return false;
        }
        Configuration::updateGlobalValue(SpringedgeSmsSettings::K_SECRET, Tools::passwdGen(32));
        Configuration::updateGlobalValue(SpringedgeSmsSettings::K_COUNTRY, '91');
        Configuration::updateGlobalValue(SpringedgeSmsSettings::K_RETENTION, '30');
        Configuration::updateGlobalValue(SpringedgeSmsSettings::K_CALLBACK, 'auto');

        return true;
    }

    public function uninstall()
    {
        foreach (SpringedgeSmsSettings::allKeys() as $key) {
            Configuration::deleteByName($key);
        }

        return SpringedgeSmsLog::uninstall() && parent::uninstall();
    }

    public function getContent()
    {
        $out = '';
        $token = $this->csrfToken();
        if (Tools::isSubmit('submitSpringedgeSms')) {
            if (!hash_equals($token, (string) Tools::getValue('springedgesms_token'))) {
                $out .= $this->displayError($this->l('Invalid security token. Reload the page and try again.'));
            } else {
                $out .= $this->processForm();
            }
        }
        $this->context->smarty->assign($this->configVars($token));

        return $out . $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /**
     * Form token bound to the signed-in employee. PrestaShop 9 admin tokens change on every
     * call, so the module makes its own; the back office also checks its own token on the URL.
     */
    private function csrfToken()
    {
        $e = $this->context->employee;

        return hash_hmac('sha256', 'springedgesms|' . (int) (isset($e->id) ? $e->id : 0) . '|' . (isset($e->passwd) ? $e->passwd : ''), _COOKIE_KEY_);
    }

    /**
     * Save the form; the button pressed says whether to also refresh from SpringEdge or send a test.
     */
    private function processForm()
    {
        $errors = array();
        $notes = array();
        $action = (string) Tools::getValue('springedgesms_action');

        $key = trim((string) Tools::getValue('api_key'));
        $base = trim((string) Tools::getValue('base_url'));
        $sender = trim((string) Tools::getValue('sender'));
        if ('' !== $base && !preg_match('#^https?://[^\s/]+#i', $base)) {
            $errors[] = $this->l('The API address must start with http:// or https://');
            $base = '';
        }
        if ('' !== $sender && !preg_match('/^[A-Za-z0-9_\-]{1,20}$/', $sender)) {
            $errors[] = $this->l('The sender header may only contain letters, digits, - and _.');
            $sender = '';
        }
        $cc = preg_replace('/\D+/', '', (string) Tools::getValue('country'));
        $cc = '' === $cc || strlen($cc) > 3 ? '91' : $cc;
        $phones = array();
        foreach (preg_split('/[,;\s]+/', (string) Tools::getValue('admin_phones'), -1, PREG_SPLIT_NO_EMPTY) as $raw) {
            $n = SpringedgeSmsPhone::normalize($raw, $cc);
            if ('' === $n) {
                $errors[] = sprintf($this->l('"%s" is not a valid phone number.'), Tools::safeOutput($raw));
            } else {
                $phones[$n] = $n;
            }
        }
        $cb = (string) Tools::getValue('callback_mode');
        $cb = in_array($cb, array('auto', 'on', 'off'), true) ? $cb : 'auto';
        $waPnid = trim((string) Tools::getValue('wa_phone_number_id'));
        $waWaba = trim((string) Tools::getValue('wa_waba_id'));
        $waBase = trim((string) Tools::getValue('wa_base_url'));
        if ('' !== $waPnid && !preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $waPnid)) {
            $errors[] = $this->l('The WhatsApp Phone number ID may only contain letters, digits, - and _.');
            $waPnid = '';
        }
        if ('' !== $waWaba && !preg_match('/^[A-Za-z0-9_\-]{1,40}$/', $waWaba)) {
            $errors[] = $this->l('The WhatsApp WABA ID may only contain letters, digits, - and _.');
            $waWaba = '';
        }
        if ('' !== $waBase && !preg_match('#^https?://[^\s/]+#i', $waBase)) {
            $errors[] = $this->l('The WhatsApp API address must start with http:// or https://');
            $waBase = '';
        }

        $keyChanged = $key !== SpringedgeSmsSettings::apiKey() || $base !== trim((string) Configuration::get(SpringedgeSmsSettings::K_BASE_URL));
        Configuration::updateValue(SpringedgeSmsSettings::K_API_KEY, $key);
        Configuration::updateValue(SpringedgeSmsSettings::K_BASE_URL, $base);
        Configuration::updateValue(SpringedgeSmsSettings::K_SENDER, $sender);
        Configuration::updateValue(SpringedgeSmsSettings::K_COUNTRY, $cc);
        Configuration::updateValue(SpringedgeSmsSettings::K_ADMIN_PHONES, implode(', ', $phones));
        Configuration::updateValue(SpringedgeSmsSettings::K_CALLBACK, $cb);
        Configuration::updateValue(SpringedgeSmsSettings::K_RETENTION, (string) max(0, min(3650, (int) Tools::getValue('retention'))));
        Configuration::updateValue(SpringedgeSmsSettings::K_WA_PNID, $waPnid);
        Configuration::updateValue(SpringedgeSmsSettings::K_WA_WABA, $waWaba);
        Configuration::updateValue(SpringedgeSmsSettings::K_WA_BASE_URL, $waBase);
        if ($keyChanged) {
            SpringedgeSmsApi::resume();
            SpringedgeSmsApi::clearCache();
        }

        $events = array();
        $posted = Tools::getValue('ev');
        if (is_array($posted)) {
            foreach ($posted as $k => $e) {
                if (is_array($e) && preg_match('/^[a-z0-9_]{1,40}$/', (string) $k)) {
                    $events[(string) $k] = array(
                        'enabled' => !empty($e['enabled']),
                        'template' => isset($e['template']) ? (string) $e['template'] : '',
                        'slots' => isset($e['slots']) && is_array($e['slots']) ? array_values($e['slots']) : array(),
                        'channel' => isset($e['channel']) ? (string) $e['channel'] : 'sms',
                        'wa_template' => isset($e['wa_template']) ? (string) $e['wa_template'] : '',
                        'wa_values' => isset($e['wa_values']) ? (string) $e['wa_values'] : '',
                        'wa_header' => isset($e['wa_header']) ? (string) $e['wa_header'] : '',
                        'wa_buttons' => isset($e['wa_buttons']) ? (string) $e['wa_buttons'] : '',
                    );
                }
            }
            SpringedgeSmsSettings::saveEvents($events);
        }

        if ('check' === $action || 'test' === $action) {
            if ('' === $key) {
                $errors[] = $this->l('Enter your API key first.');
            } else {
                $bal = SpringedgeSmsApi::balance();
                if ($bal['ok']) {
                    SpringedgeSmsApi::resume();
                    $notes[] = sprintf($this->l('Connected. Credit balance: %s.'), Tools::safeOutput($bal['balance']));
                    $h = SpringedgeSmsApi::headers(true);
                    if (!$h['ok']) {
                        $errors[] = $h['error'];
                    }
                    if ('' !== $sender) {
                        $t = SpringedgeSmsApi::templates($sender, true);
                        if ($t['ok']) {
                            $notes[] = sprintf($this->l('%d approved templates for %s.'), count($t['templates']), Tools::safeOutput($sender));
                        } else {
                            $errors[] = $t['error'];
                        }
                    }
                } else {
                    $errors[] = $bal['error'];
                }
            }
        }
        if ('wa_check' === $action || 'wa_test' === $action) {
            $chk = SpringedgeSmsWhatsApp::check();
            if ($chk['ok']) {
                $notes[] = $chk['text'];
            } else {
                $errors[] = $this->l('WhatsApp:') . ' ' . $chk['text'];
            }
        }
        if ('wa_test' === $action) {
            $res = $this->sendWhatsAppTest(
                (string) Tools::getValue('test_wa_phone'),
                (string) Tools::getValue('test_wa_template'),
                (string) Tools::getValue('test_wa_values')
            );
            if ($res['ok']) {
                $notes[] = $this->l('Test WhatsApp sent. See the SMS log for its status.');
            } else {
                $errors[] = $this->l('Test WhatsApp not sent:') . ' ' . Tools::safeOutput($res['error']);
            }
        }
        if ('test' === $action) {
            $res = $this->sendTest(
                (string) Tools::getValue('test_phone'),
                (string) Tools::getValue('test_template'),
                preg_split('/\r\n|\r|\n/', (string) Tools::getValue('test_values'))
            );
            if ($res['ok']) {
                $notes[] = $this->l('Test SMS sent. See the SMS log for its delivery status.');
            } else {
                $errors[] = $this->l('Test SMS not sent:') . ' ' . Tools::safeOutput($res['error']);
            }
        }

        $out = '';
        foreach ($errors as $e) {
            $out .= $this->displayError($e);
        }
        foreach ($notes as $n) {
            $out .= $this->displayConfirmation($n);
        }
        if (!$errors && 'save' === $action) {
            $out .= $this->displayConfirmation($this->l('Settings saved.'));
        }

        return $out;
    }

    private function sendTest($rawPhone, $template, array $values)
    {
        $phone = SpringedgeSmsPhone::normalize($rawPhone, SpringedgeSmsSettings::country());
        if ('' === $phone) {
            return array('ok' => false, 'error' => $this->l('Enter a valid test phone number.'));
        }
        if ('' === trim($template)) {
            return array('ok' => false, 'error' => $this->l('Choose a template for the test.'));
        }
        $spec = SpringedgeSmsSettings::cleanEvent(array('enabled' => 1, 'template' => $template, 'slots' => $values));
        $r = SpringedgeSmsSender::sendEvent('test', $phone, array(), 0, 0, array('spec' => $spec, 'force' => true));

        return array('ok' => $r['ok'], 'error' => $r['error']);
    }

    private function sendWhatsAppTest($rawPhone, $template, $values)
    {
        $phone = SpringedgeSmsPhone::normalize($rawPhone, SpringedgeSmsSettings::country());
        if ('' === $phone) {
            return array('ok' => false, 'error' => $this->l('Enter a valid test phone number.'));
        }
        if ('' === trim($template)) {
            return array('ok' => false, 'error' => $this->l('Choose a WhatsApp template for the test.'));
        }
        $spec = SpringedgeSmsSettings::cleanEvent(array('enabled' => 1, 'channel' => 'whatsapp', 'wa_template' => $template, 'wa_values' => $values));
        $r = SpringedgeSmsSender::sendEvent('test', $phone, array(), 0, 0, array('spec' => $spec, 'force' => true));

        return array('ok' => $r['ok'], 'error' => $r['error']);
    }

    private function configVars($token)
    {
        $sender = SpringedgeSmsSettings::sender();
        $headers = SpringedgeSmsApi::cachedHeaders();
        $templates = '' !== $sender ? SpringedgeSmsApi::cachedTemplates($sender) : array();
        $saved = SpringedgeSmsSettings::events();
        $rows = array();
        $langId = (int) $this->context->language->id;
        $rows[] = $this->rowVars(SpringedgeSmsSettings::EVENT_ADMIN, $this->l('New order alert to the admin numbers'), $saved);
        $rows[] = $this->rowVars(SpringedgeSmsSettings::EVENT_WELCOME, $this->l('Welcome SMS when a customer registers'), $saved);
        foreach (OrderState::getOrderStates($langId) as $st) {
            $rows[] = $this->rowVars('state_' . (int) $st['id_order_state'], sprintf($this->l('Order status: %s'), $st['name']), $saved);
        }
        $cb = SpringedgeSmsSettings::callbackMode();
        $waTemplates = array();
        foreach (SpringedgeSmsWhatsApp::cachedTemplates() as $t) {
            $waTemplates[] = array('ref' => $t['name'] . '|' . $t['language'], 'label' => SpringedgeSmsWhatsApp::describe($t));
        }

        return array(
            'se_token' => $token,
            'se_api_key' => SpringedgeSmsSettings::apiKey(),
            'se_base_url' => trim((string) Configuration::get(SpringedgeSmsSettings::K_BASE_URL)),
            'se_default_base' => SpringedgeSmsSettings::DEFAULT_BASE_URL,
            'se_sender' => $sender,
            'se_headers' => $headers,
            'se_templates' => $templates,
            'se_country' => SpringedgeSmsSettings::country(),
            'se_admin_phones' => implode(', ', SpringedgeSmsSettings::adminPhones()),
            'se_callback_mode' => $cb,
            'se_retention' => SpringedgeSmsSettings::retentionDays(),
            'se_rows' => $rows,
            'se_placeholders' => SpringedgeSmsSender::placeholders(),
            'se_halted' => SpringedgeSmsApi::halted(),
            'se_callback_url' => SpringedgeSmsSettings::callbackUrl(),
            'se_log_url' => $this->context->link->getAdminLink('AdminSpringedgeSmsLog'),
            'se_signup_url' => 'https://www.springedge.com/signup',
            'se_wa_pnid' => SpringedgeSmsSettings::waPhoneNumberId(),
            'se_wa_waba' => SpringedgeSmsSettings::waWabaId(),
            'se_wa_base_url' => SpringedgeSmsSettings::waBaseUrl(),
            'se_wa_default_base' => 'https://web.springedge.com/api/whatsapp/v1',
            'se_wa_templates' => $waTemplates,
            'se_channels' => array(
                'sms' => $this->l('SMS'),
                'whatsapp' => $this->l('WhatsApp'),
                'whatsapp_sms' => $this->l('WhatsApp, SMS if WhatsApp refuses'),
                'both' => $this->l('WhatsApp and SMS'),
            ),
        );
    }

    private function rowVars($key, $label, array $saved)
    {
        $spec = isset($saved[$key]) ? $saved[$key] : SpringedgeSmsSettings::cleanEvent(array());
        $n = '' !== $spec['template'] ? SpringedgeSmsTemplate::slotCount($spec['template']) : 0;
        $slots = array();
        for ($i = 0; $i < $n; $i++) {
            $slots[] = isset($spec['slots'][$i]) ? $spec['slots'][$i] : '';
        }

        return array(
            'key' => $key, 'label' => $label, 'enabled' => $spec['enabled'], 'template' => $spec['template'], 'slots' => $slots,
            'channel' => $spec['channel'], 'wa_template' => $spec['wa_template'], 'wa_values' => implode("\n", $spec['wa_values']),
            'wa_header' => $spec['wa_header'], 'wa_buttons' => implode("\n", $spec['wa_buttons']),
        );
    }

    public function hookActionAdminControllerSetMedia()
    {
        if ('AdminModules' === Tools::getValue('controller') && $this->name === Tools::getValue('configure')) {
            $this->context->controller->addJS($this->_path . 'views/js/admin.js');
        }
    }

    /**
     * New order: alert to the admin numbers. Never lets an SMS problem break checkout.
     */
    public function hookActionValidateOrder($params)
    {
        try {
            if (empty($params['order']) || !Validate::isLoadedObject($params['order'])) {
                return;
            }
            $order = $params['order'];
            $values = SpringedgeSmsValues::forOrder($order, isset($params['orderStatus']->name) ? $this->stateName($params['orderStatus']->name) : '');
            foreach (SpringedgeSmsSettings::adminPhones() as $phone) {
                SpringedgeSmsSender::sendEvent(SpringedgeSmsSettings::EVENT_ADMIN, $phone, $values, (int) $order->id, 0);
            }
        } catch (Exception $e) {
            $this->logError($e);
        }
    }

    /**
     * Order status changed (including the first status of a new order).
     */
    public function hookActionOrderStatusPostUpdate($params)
    {
        try {
            $state = $params['newOrderStatus'];
            $order = new Order((int) $params['id_order']);
            if (!Validate::isLoadedObject($order) || !Validate::isLoadedObject($state)) {
                return;
            }
            $key = 'state_' . (int) $state->id;
            $spec = SpringedgeSmsSettings::event($key);
            if (!SpringedgeSmsSettings::isActive($spec)) {
                return;
            }
            $values = SpringedgeSmsValues::forOrder($order, $this->stateName($state->name));
            SpringedgeSmsSender::sendEvent($key, SpringedgeSmsValues::orderPhone($order), $values, (int) $order->id, 0);
        } catch (Exception $e) {
            $this->logError($e);
        }
    }

    public function hookActionCustomerAccountAdd($params)
    {
        if (!empty($params['newCustomer'])) {
            $this->welcome($params['newCustomer']);
        }
    }

    /**
     * The registration form has no phone field, so the welcome SMS usually goes out
     * when the customer's first address is saved.
     */
    public function hookActionObjectAddressAddAfter($params)
    {
        if (empty($params['object']) || (int) $params['object']->id_customer < 1) {
            return;
        }
        $customer = new Customer((int) $params['object']->id_customer);
        // Only new sign-ups: an old customer adding an address later is not "welcomed".
        if (Validate::isLoadedObject($customer) && strtotime((string) $customer->date_add) > time() - 86400) {
            $this->welcome($customer, SpringedgeSmsPhone::firstValid(array($params['object']->phone_mobile, $params['object']->phone), SpringedgeSmsSettings::country()));
        }
    }

    private function welcome($customer, $phone = null)
    {
        try {
            if (!empty($customer->is_guest)) {
                return;
            }
            $spec = SpringedgeSmsSettings::event(SpringedgeSmsSettings::EVENT_WELCOME);
            if (!SpringedgeSmsSettings::isActive($spec)) {
                return;
            }
            if (null === $phone) {
                $phone = SpringedgeSmsValues::customerPhone($customer);
            }
            if ('' === $phone) {
                return; // No phone yet; the first address will trigger it.
            }
            SpringedgeSmsSender::sendEvent(SpringedgeSmsSettings::EVENT_WELCOME, $phone, SpringedgeSmsValues::forCustomer($customer), 0, (int) $customer->id);
        } catch (Exception $e) {
            $this->logError($e);
        }
    }

    /**
     * Panel on the order page: send one of the configured messages again, by hand.
     */
    public function hookDisplayAdminOrder($params)
    {
        $idOrder = (int) (isset($params['id_order']) ? $params['id_order'] : 0);
        if ($idOrder < 1) {
            return '';
        }
        $saved = SpringedgeSmsSettings::events();
        $choices = array();
        $langId = (int) $this->context->language->id;
        foreach (OrderState::getOrderStates($langId) as $st) {
            $k = 'state_' . (int) $st['id_order_state'];
            if (isset($saved[$k]) && SpringedgeSmsSettings::isActive(array_merge($saved[$k], array('enabled' => 1)))) {
                $choices[] = array('key' => $k, 'label' => $st['name']);
            }
        }
        $log = array();
        foreach (SpringedgeSmsLog::forOrder($idOrder) as $r) {
            $log[] = array(
                'date' => $r['created_at'],
                'event' => $r['event'],
                'status' => $r['status'],
                'phone' => SpringedgeSmsPhone::mask($r['phone']),
            );
        }
        $this->context->smarty->assign(array(
            'se_choices' => $choices,
            'se_id_order' => $idOrder,
            'se_action' => $this->context->link->getAdminLink('AdminSpringedgeSmsLog'),
            'se_order_log' => $log,
            'se_configured' => '' !== SpringedgeSmsSettings::apiKey() && ('' !== SpringedgeSmsSettings::sender() || SpringedgeSmsWhatsApp::configured()),
        ));

        return $this->display(__FILE__, 'views/templates/hook/admin_order.tpl');
    }

    public function hookActionExportGDPRData($customer)
    {
        $id = $this->gdprCustomerId($customer);
        if ($id < 1) {
            return json_encode($this->l('No SMS records.'));
        }
        $rows = SpringedgeSmsLog::forCustomer($id);

        return $rows ? json_encode($rows) : json_encode($this->l('No SMS records.'));
    }

    public function hookActionDeleteGDPRCustomer($customer)
    {
        $id = $this->gdprCustomerId($customer);
        if ($id > 0) {
            SpringedgeSmsLog::deleteForCustomer($id);
        }

        return json_encode(true);
    }

    private function gdprCustomerId($customer)
    {
        if (is_array($customer) && !empty($customer['id'])) {
            return (int) $customer['id'];
        }
        if (is_array($customer) && !empty($customer['email'])) {
            $c = Customer::getCustomersByEmail($customer['email']);

            return $c ? (int) $c[0]['id_customer'] : 0;
        }

        return 0;
    }

    private function stateName($name)
    {
        if (is_array($name)) {
            $lang = (int) $this->context->language->id;

            return isset($name[$lang]) ? (string) $name[$lang] : (string) reset($name);
        }

        return (string) $name;
    }

    private function logError($e)
    {
        PrestaShopLogger::addLog('SpringEdge SMS: ' . $e->getMessage(), 3, null, 'Module', (int) $this->id, true);
    }
}

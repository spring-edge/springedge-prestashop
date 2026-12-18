<?php
// Unit tests: the module's classes against PrestaShop stand-ins (stubs.php) and a stand-in SpringEdge server. No SMS is sent.
error_reporting(E_ALL);
set_error_handler(function ($no, $msg, $file, $line) { if (!(error_reporting() & $no)) { return false; } throw new ErrorException($msg, 0, $no, $file, $line); });
$dir = sys_get_temp_dir() . '/se-ps-' . getmypid(); mkdir($dir); putenv('SE_TEST_DIR=' . $dir);
require __DIR__ . '/stubs.php';
$root = __DIR__ . '/../springedgesms';
require $root . '/springedgesms.php';
require $root . '/controllers/front/callback.php';

$port = 8597;
$server = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/server.php'), array(array('pipe', 'r'), array('file', '/dev/null', 'w'), array('file', '/dev/null', 'w')), $pipes);
register_shutdown_function(function () use ($server, $dir) { proc_terminate($server); foreach (glob($dir . '/*') as $f) { unlink($f); } @rmdir($dir); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) { usleep(100000); }
$logf = $dir . '/springedge-ps.log';
function calls() { global $logf; $r = is_file($logf) ? array_map(function ($l) { return json_decode($l, true); }, file($logf)) : array(); if (is_file($logf)) { unlink($logf); } return $r; }
function sends($c) { return array_values(array_filter($c, function ($x) { return strpos($x['path'], 'web/send') !== false; })); }
$n = 0; $bad = 0;
function ok($name, $cond, $info = null) { global $n, $bad; $n++; if (!$cond) { $bad++; } echo ($cond ? 'ok   ' : 'FAIL ') . $name . ($cond ? '' : ' ' . var_export($info, true)) . "\n"; }

$sleeps = array(); SpringedgeSmsApi::$sleeper = function ($s) use (&$sleeps) { $sleeps[] = $s; };
$db = Db::getInstance();
function resetAll($port) {
	Configuration::$v = array(); Configuration::$g = array(); Tools::$in = array(); PrestaShopLogger::$log = array();
	Db::getInstance()->execute('DROP TABLE IF EXISTS ps_springedgesms_log');
	Db::getInstance()->execute('CREATE TABLE ps_springedgesms_log (id_springedgesms_log INTEGER PRIMARY KEY AUTOINCREMENT, id_shop INT, created_at TEXT, updated_at TEXT, phone TEXT, event TEXT, id_order INT, id_customer INT, status TEXT, message_id TEXT, response TEXT)');
	Configuration::$g['SPRINGEDGESMS_SECRET'] = 'sekret123';
	Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'GOOD');
	Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:' . $port . '/api');
	Configuration::updateValue('SPRINGEDGESMS_SENDER', 'SEDEMO');
	Configuration::updateValue('SPRINGEDGESMS_CALLBACK', 'off');
	SpringedgeSmsSender::$clock = null;
	calls();
}
function rowsOf() { return Db::getInstance()->executeS('SELECT * FROM ps_springedgesms_log ORDER BY id_springedgesms_log'); }
$T1 = 'Hello {#var#}, This is a {#var#} message from spring edge.';
function spec($t, $slots) { return array('enabled' => 1, 'template' => $t, 'slots' => $slots); }

// ---- phone
ok('phone: 10 digits get 91', SpringedgeSmsPhone::normalize('98765 43210') === '919876543210');
ok('phone: +91 and dashes', SpringedgeSmsPhone::normalize('+91-98765-43210') === '919876543210');
ok('phone: leading 0', SpringedgeSmsPhone::normalize('09876543210') === '919876543210');
ok('phone: 00 prefix', SpringedgeSmsPhone::normalize('0091 98765 43210') === '919876543210');
ok('phone: too short is empty', SpringedgeSmsPhone::normalize('12345') === '');
ok('phone: other country code', SpringedgeSmsPhone::normalize('5551234567', '1') === '15551234567');
ok('phone: mobile tried first, bad landline skipped', SpringedgeSmsPhone::firstValid(array('', '123', '9876543210', '9999999999')) === '919876543210');
ok('phone: mask', SpringedgeSmsPhone::mask('919876543210') === '91******3210');

// ---- template
ok('template: slots counted', SpringedgeSmsTemplate::slotCount($T1) === 2);
ok('template: compose', SpringedgeSmsTemplate::compose($T1, array('Asha', 'PrestaShop')) === 'Hello Asha, This is a PrestaShop message from spring edge.');
ok('template: matches', SpringedgeSmsTemplate::matches($T1, 'Hello Asha, This is a PrestaShop message from spring edge.'));
ok('template: other text does not match', !SpringedgeSmsTemplate::matches($T1, 'Hello Asha, this is different'));
ok('template: whitespace differences ignored', SpringedgeSmsTemplate::matches($T1, "Hello  Asha,\nThis is a X message from spring edge."));
ok('template: substitute cleans tags and line breaks', SpringedgeSmsTemplate::substitute('{a} / {b}', array('a' => "<b>Raj</b>\nKumar", 'b' => 'x')) === 'Raj Kumar / x');

// ---- unicode
ok('unicode: plain text is GSM', !SpringedgeSmsApi::needsUnicode('Order #12 total INR 1,234.50 (paid) @ shop'));
ok('unicode: Hindi needs unicode', SpringedgeSmsApi::needsUnicode('आपका ऑर्डर'));
ok('unicode: rupee sign needs unicode', SpringedgeSmsApi::needsUnicode('Rs ₹500'));

// ---- api
resetAll($port);
$r = SpringedgeSmsApi::balance(); $c = calls();
ok('balance: ok, credits read', $r['ok'] && $r['balance'] === '101' && $c[0]['post']['format'] === 'json' && $c[0]['post']['apikey'] === 'GOOD', $r);
Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'BAD'); $r = SpringedgeSmsApi::balance(); calls();
ok('balance: wrong key is a clear error', !$r['ok'] && strpos($r['error'], 'Invalid API key') === 0, $r);
Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'GOOD');
$h = SpringedgeSmsApi::headers(true); calls(); $h2 = SpringedgeSmsApi::headers(); $c = calls();
ok('headers: parsed with type', $h['ok'] && $h['headers'][0]['name'] === 'SEDEMO' && $h['headers'][1]['type'] === 'Promotional', $h);
ok('headers: second read comes from the cache', $h2['ok'] && !$c, $c);
$t = SpringedgeSmsApi::templates('SEDEMO', true); calls();
ok('templates: listed per header', $t['ok'] && count($t['templates']) === 2 && $t['templates'][0] === $T1, $t);
ok('templates: cached read makes no call', SpringedgeSmsApi::cachedTemplates('SEDEMO') === $t['templates'] && !calls());
ok('templates: other header has its own cache', SpringedgeSmsApi::cachedTemplates('624262') === array());
Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'OTHER');
ok('cache: changing the key invalidates it', SpringedgeSmsApi::cachedTemplates('SEDEMO') === array() && SpringedgeSmsApi::cachedHeaders() === array());
Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'GOOD');

$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'Hello Asha', 'label' => '77')); $c = sends(calls());
ok('send: fields', $r['ok'] && $c[0]['post']['sender'] === 'SEDEMO' && $c[0]['post']['to'] === '919876543210' && $c[0]['post']['label'] === '77' && !isset($c[0]['post']['unicode']) && !isset($c[0]['post']['promo']) && $r['message_id'] !== '', array($r, $c));
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'शुल्क ₹500')); $c = sends(calls());
ok('send: Hindi goes with unicode=1', $c[0]['post']['unicode'] === '1' && $r['unicode'], $c);
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'x', 'label' => '5', 'callback' => true)); $c = sends(calls());
ok('send: callbackurl carries the secret and needs a label', strpos($c[0]['post']['callbackurl'], 'controller=callback&token=sekret123') !== false, $c);
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'x', 'callback' => true)); $c = sends(calls());
ok('send: no label, no callbackurl', !isset($c[0]['post']['callbackurl']), $c);
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'MISMATCH')); $c = sends(calls());
ok('send: template mismatch is a message error, sending continues', !$r['ok'] && $r['scope'] === 'message' && SpringedgeSmsApi::halted() === '', $r);
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'NOFUNDS')); calls();
$r2 = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'again')); $c = sends(calls());
ok('send: insufficient funds pauses sending, next send makes no request', !$r['ok'] && $r['scope'] === 'account' && !$r2['ok'] && $r2['scope'] === 'paused' && !$c, array($r, $r2, $c));
SpringedgeSmsApi::resume();
$sleeps = array(); @unlink($dir . '/springedge-ps.limit');
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'LIMITONCE')); $c = sends(calls());
ok('429: retried once after Retry-After, then sent', $r['ok'] && count($c) === 2 && $sleeps === array(1), array($r, count($c), $sleeps));
$sleeps = array();
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'LIMITALWAYS')); $c = sends(calls());
ok('429 twice: exactly two requests, then paused', !$r['ok'] && $r['scope'] === 'rate_limit' && count($c) === 2 && SpringedgeSmsApi::halted() !== '', array($r, count($c)));
SpringedgeSmsApi::resume(); $sleeps = array();
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'LIMIT2')); $c = sends(calls());
ok('429 with a long Retry-After: one request, no wait', !$r['ok'] && count($c) === 1 && !$sleeps && $r['retry_after'] === 100, array($r, $sleeps));
SpringedgeSmsApi::resume();
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'HTML')); $c = sends(calls());
ok('broken reply: one request, not ok', !$r['ok'] && count($c) === 1, $r);
Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:1/api');
$r = SpringedgeSmsApi::send(array('to' => '919876543210', 'message' => 'x'));
ok('no connection: network error', !$r['ok'] && $r['scope'] === 'network' && strpos($r['error'], 'Could not reach SpringEdge') === 0, $r);
Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:' . $port . '/api'); SpringedgeSmsApi::resume();
$r = SpringedgeSmsApi::messageStatus('DLV1'); calls(); ok('status: DELIVRD read', $r['ok'] && $r['status'] === 'DELIVRD', $r);
ok('settings: default base url ends with a slash', (function () { Configuration::updateValue('SPRINGEDGESMS_BASE_URL', ''); $u = SpringedgeSmsSettings::baseUrl(); return $u === 'https://web.springedge.com/api/'; })());

// ---- sender
resetAll($port); SpringedgeSmsApi::headers(true); SpringedgeSmsApi::templates('SEDEMO', true); SpringedgeSmsApi::templates('624262', true); calls();
$vals = array('firstname' => 'Asha', 'reference' => 'ABCDEFGHI');
$s = spec($T1, array('{firstname}', 'PrestaShop'));
Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array('state_4' => $s)), true);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 12); $c = sends(calls()); $rows = rowsOf();
ok('event: sent with composed text and the log id as label', $r['ok'] && $c[0]['post']['message'] === 'Hello Asha, This is a PrestaShop message from spring edge.' && $c[0]['post']['label'] === (string) $rows[0]['id_springedgesms_log'], array($r, $c));
ok('event: log row has status, message id and no message text', $rows[0]['status'] === 'AWAITED-DLR' && $rows[0]['message_id'] !== '' && $rows[0]['id_order'] == 12 && strpos(json_encode($rows), 'Asha') === false, $rows);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 12); $c = sends(calls());
ok('event: same order and event is never sent twice', $r['status'] === 'duplicate' && !$c && count(rowsOf()) === 1, $r);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543211', $vals, 13); calls(); ok('event: another order sends', $r['ok']);
$r = SpringedgeSmsSender::sendEvent('state_9', '919876543210', $vals, 14); $c = calls(); ok('event: a status with no row sends nothing and logs nothing', $r['status'] === 'disabled' && !$c && count(rowsOf()) === 2);
$r = SpringedgeSmsSender::sendEvent('state_4', '', $vals, 15); $rows = rowsOf(); $last = end($rows);
ok('event: missing phone is logged as skipped, no request', $r['status'] === 'skipped' && $last['status'] === 'skipped' && !calls(), $r);
Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array('state_4' => spec('Old template {#var#}', array('x')))), true);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 16); ok('event: template no longer approved is skipped, never sent', $r['status'] === 'skipped' && !calls() && strpos($r['error'], 'no longer') !== false, $r);
Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array('state_4' => spec($T1, array('MISMATCH', 'x')))), true);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 17); calls();
$r2 = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 17); sends(calls());
ok('event: a rejected send is logged failed and may be tried again later', $r['status'] === 'failed' && $r2['status'] !== 'duplicate', array($r, $r2));
// lost reply
SpringedgeSmsApi::resume(); Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array('state_4' => spec($T1, array('HTML', 'x')))), true);
Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:1/api');
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 18); $rows = rowsOf(); $last = end($rows);
Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:' . $port . '/api'); calls();
$r2 = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 18); $c = sends(calls());
ok('lost reply: logged "unknown" and never resent', $r['status'] === 'failed' && $last['status'] === 'unknown' && $r2['status'] === 'duplicate' && !$c, array($last, $r2));
// Hindi
Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array('state_5' => spec($T1, array('{firstname}', 'ऑर्डर')))), true);
SpringedgeSmsApi::cachedTemplates('SEDEMO'); $r = SpringedgeSmsSender::sendEvent('state_5', '919876543210', array('firstname' => 'आशा'), 19); $c = sends(calls());
ok('event: Hindi text goes as unicode', $c[0]['post']['unicode'] === '1' && strpos($c[0]['post']['message'], 'आशा') !== false, $c);
// callback param
Configuration::updateValue('SPRINGEDGESMS_CALLBACK', 'on');
Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array('state_4' => $s)), true);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 20); $c = sends(calls());
ok('event: callbackurl sent when switched on', isset($c[0]['post']['callbackurl']) && strpos($c[0]['post']['callbackurl'], 'token=sekret123') !== false, $c);
Configuration::updateValue('SPRINGEDGESMS_CALLBACK', 'auto');
ok('callback auto: a public host sends it, off never does', SpringedgeSmsSettings::callbackWanted() && (Configuration::updateValue('SPRINGEDGESMS_CALLBACK', 'off') && !SpringedgeSmsSettings::callbackWanted()));
// promo
Configuration::updateValue('SPRINGEDGESMS_CALLBACK', 'off'); Configuration::updateValue('SPRINGEDGESMS_SENDER', '624262');
Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array('state_4' => spec('Offer for {#var#}', array('{firstname}')))), true);
SpringedgeSmsSender::$clock = function () { return gmmktime(16, 30, 0, 12, 10, 2026); }; // 22:00 IST
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 30); $c = sends(calls());
ok('promo: 22:00 India time is skipped and logged, no request', $r['status'] === 'skipped' && !$c && strpos($r['error'], '9 AM to 9 PM') !== false, $r);
SpringedgeSmsSender::$clock = function () { return gmmktime(6, 30, 0, 12, 10, 2026); }; // 12:00 IST
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 31); $c = sends(calls());
ok('promo: 12:00 India time sends with promo=1', $r['ok'] && $c[0]['post']['promo'] === '1', $c);
SpringedgeSmsSender::$clock = function () { return gmmktime(15, 29, 0, 12, 10, 2026); }; ok('promo window: 20:59 IST inside', SpringedgeSmsSender::insidePromoWindow());
SpringedgeSmsSender::$clock = function () { return gmmktime(15, 30, 0, 12, 10, 2026); }; ok('promo window: 21:00 IST outside', !SpringedgeSmsSender::insidePromoWindow());
SpringedgeSmsSender::$clock = function () { return gmmktime(3, 29, 0, 12, 10, 2026); }; ok('promo window: 08:59 IST outside', !SpringedgeSmsSender::insidePromoWindow());
SpringedgeSmsSender::$clock = null;

// ---- log
resetAll($port);
$id = SpringedgeSmsLog::insert('919876543210', 'state_4', 5); SpringedgeSmsLog::updateSend($id, 'AWAITED-DLR', 'M1-1', 'ok');
ok('callback: wrong recipient is refused', !SpringedgeSmsLog::updateDelivery($id, '919999999999', 'DELIVRD', 'M1-1'));
ok('callback: by label', SpringedgeSmsLog::updateDelivery($id, '919876543210', 'DELIVRD', 'M1-1') && rowsOf()[0]['status'] === 'DELIVRD');
SpringedgeSmsLog::setStatus($id, 'AWAITED-DLR');
ok('callback: by message id when there is no label', SpringedgeSmsLog::updateDelivery(0, '', 'DNDNUMB', 'M1-1') && rowsOf()[0]['status'] === 'DNDNUMB');
ok('callback: unknown id', !SpringedgeSmsLog::updateDelivery(999, '', 'DELIVRD', ''));
$i2 = SpringedgeSmsLog::insert('919876543210', 'state_4', 6); SpringedgeSmsLog::updateSend($i2, 'AWAITED-DLR', 'DLVabc-1', 'ok');
$i3 = SpringedgeSmsLog::insert('919876543210', 'state_4', 7); SpringedgeSmsLog::updateSend($i3, 'AWAITED-DLR', 'WAITx-1', 'ok'); calls();
$r = SpringedgeSmsLog::refreshAwaiting(); $rows = rowsOf();
ok('refresh: asks per message and updates only those that changed', $r['checked'] === 2 && $r['updated'] === 1 && $rows[1]['status'] === 'DELIVRD' && $rows[2]['status'] === 'AWAITED-DLR', array($r, $rows));
Db::getInstance()->pdo->exec("UPDATE ps_springedgesms_log SET created_at = '2020-01-01 00:00:00' WHERE id_springedgesms_log = 1");
Configuration::updateValue('SPRINGEDGESMS_RETENTION', '30'); Configuration::updateValue('SPRINGEDGESMS_LAST_CLEANUP', '0');
ok('retention: old rows deleted, once a day', SpringedgeSmsLog::cleanupIfDue() === 1 && count(rowsOf()) === 2 && SpringedgeSmsLog::cleanupIfDue() === 0);
SpringedgeSmsLog::insert('919876543210', 'welcome', 0, 44);
ok('privacy: export and delete by customer', count(SpringedgeSmsLog::forCustomer(44)) === 1 && SpringedgeSmsLog::deleteForCustomer(44) && !SpringedgeSmsLog::forCustomer(44));

// ---- hooks with a stand-in shop
resetAll($port); SpringedgeSmsApi::headers(true); SpringedgeSmsApi::templates('SEDEMO', true); calls();
$GLOBALS['OBJ']['Customer'][7] = array('firstname' => 'Asha', 'lastname' => 'Rao', 'date_add' => gmdate('Y-m-d H:i:s'), 'is_guest' => 0);
$GLOBALS['OBJ']['Currency'][1] = array('iso_code' => 'INR');
$GLOBALS['OBJ']['Carrier'][3] = array('name' => 'BlueDart');
$GLOBALS['OBJ']['OrderCarrier'][8] = array('tracking_number' => 'TRK123');
$GLOBALS['OBJ']['Address'][21] = array('phone' => '011 2345 6789', 'phone_mobile' => '98765 43210');
$GLOBALS['OBJ']['Order'][100] = array('id_customer' => 7, 'id_currency' => 1, 'id_carrier' => 3, 'reference' => 'XKBKNABJK', 'total_paid' => 1234.5, 'date_add' => '2026-12-10 10:00:00', 'id_shop' => 1, 'id_address_delivery' => 21, 'id_address_invoice' => 21, 'id_order_carrier' => 8);
$T2 = 'Order {#var#} total {#var#} shipped, tracking {#var#}';
Configuration::updateValue('SPRINGEDGESMS_EVENTS', json_encode(array(
	'state_4' => spec($T2, array('{reference}', '{total}', '{tracking_number}')),
	'admin_new_order' => spec($T1, array('Admin', '{reference} by {firstname} {lastname} via {carrier} on {order_date} at {shop_name}')),
	'welcome' => spec($T1, array('{firstname}', 'welcome')),
)), true);
Configuration::updateValue('PS_SHOP_NAME', 'Demo Shop'); Configuration::updateValue('SPRINGEDGESMS_ADMIN_PHONES', '9000000001, +91 9000000002');
$mod = new SpringedgeSms();
ok('module: metadata', $mod->name === 'springedgesms' && $mod->ps_versions_compliancy['min'] === '8.1.0' && $mod->tabs[0]['class_name'] === 'AdminSpringedgeSmsLog');
ok('module: install registers every hook it implements', (function () use ($mod) { $mod->install(); foreach ($mod->hooks as $h) { if (!method_exists($mod, 'hook' . $h)) { return false; } } return count($mod->hooks) === 8 && Configuration::getGlobalValue('SPRINGEDGESMS_SECRET') !== ''; })());
$mod->hookActionOrderStatusPostUpdate(array('newOrderStatus' => (object) array('id' => 4, 'name' => array(1 => 'Shipped')), 'id_order' => 100)); $c = sends(calls());
ok('status hook: message built from the order and sent to the mobile number', count($c) === 1 && $c[0]['post']['to'] === '919876543210' && $c[0]['post']['message'] === 'Order XKBKNABJK total INR 1234.50 shipped, tracking TRK123', $c);
$mod->hookActionOrderStatusPostUpdate(array('newOrderStatus' => (object) array('id' => 4, 'name' => 'Shipped'), 'id_order' => 100)); ok('status hook: the same status again sends nothing', !sends(calls()));
$mod->hookActionOrderStatusPostUpdate(array('newOrderStatus' => (object) array('id' => 99, 'name' => 'Other'), 'id_order' => 100)); ok('status hook: status without a message sends nothing', !calls());
$mod->hookActionValidateOrder(array('order' => new Order(100), 'orderStatus' => (object) array('name' => 'Pending')));
$c = sends(calls());
ok('new order alert: one SMS per admin number with order fields filled', count($c) === 2 && $c[0]['post']['to'] === '919000000001' && $c[1]['post']['to'] === '919000000002' && $c[0]['post']['message'] === 'Hello Admin, This is a XKBKNABJK by Asha Rao via BlueDart on 2026-12-10 at Demo Shop message from spring edge.', $c);
$mod->hookActionCustomerAccountAdd(array('newCustomer' => new Customer(7))); ok('welcome: no phone at sign-up, nothing sent, nothing logged', !calls() && count(array_filter(rowsOf(), function ($r) { return $r['event'] === 'welcome'; })) === 0);
$mod->hookActionObjectAddressAddAfter(array('object' => (object) array('id_customer' => 7, 'phone' => '', 'phone_mobile' => '9123456789'))); $c = sends(calls());
ok('welcome: sent when the first address brings a phone', count($c) === 1 && $c[0]['post']['to'] === '919123456789' && strpos($c[0]['post']['message'], 'Hello Asha') === 0, $c);
$mod->hookActionObjectAddressAddAfter(array('object' => (object) array('id_customer' => 7, 'phone' => '', 'phone_mobile' => '9123456789'))); ok('welcome: only once per customer', !sends(calls()));
$GLOBALS['OBJ']['Customer'][8] = array('firstname' => 'Old', 'lastname' => 'Timer', 'date_add' => '2019-01-01 00:00:00', 'is_guest' => 0);
$mod->hookActionObjectAddressAddAfter(array('object' => (object) array('id_customer' => 8, 'phone' => '', 'phone_mobile' => '9123456780'))); ok('welcome: an old customer adding an address is not welcomed', !calls());
$GLOBALS['OBJ']['Customer'][9] = array('firstname' => 'Guest', 'lastname' => 'G', 'date_add' => gmdate('Y-m-d H:i:s'), 'is_guest' => 1);
$mod->hookActionObjectAddressAddAfter(array('object' => (object) array('id_customer' => 9, 'phone' => '', 'phone_mobile' => '9123456781'))); ok('welcome: guests are skipped', !calls());
Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:1/api'); SpringedgeSmsApi::resume();
$GLOBALS['OBJ']['Order'][101] = $GLOBALS['OBJ']['Order'][100];
$threw = false; try { $mod->hookActionOrderStatusPostUpdate(array('newOrderStatus' => (object) array('id' => 4, 'name' => 'Shipped'), 'id_order' => 101)); } catch (Throwable $e) { $threw = true; }
ok('API down: the hook does not throw, so checkout and status changes are not blocked', !$threw);
Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:' . $port . '/api');

// ---- callback controller
class TCallback extends SpringedgeSmsCallbackModuleFrontController { public $out; protected function respond($code, array $body) { $this->out = array($code, $body); throw new Exception('done'); } }
function hit($in) { Tools::$in = $in; $c = new TCallback(); try { $c->postProcess(); } catch (Exception $e) {} return $c->out; }
Configuration::$g['SPRINGEDGESMS_SECRET'] = 'sekret123';
SpringedgeSmsLog::insert('919876543210', 'state_4', 1); $lid = (int) Db::getInstance()->getValue('SELECT MAX(id_springedgesms_log) FROM ps_springedgesms_log');
Db::getInstance()->pdo->exec('UPDATE ps_springedgesms_log SET status = "AWAITED-DLR" WHERE id_springedgesms_log = ' . $lid);
ok('callback endpoint: no token is 403', hit(array('status' => 'DELIVRD', 'label' => $lid))[0] === 403);
ok('callback endpoint: wrong token is 403', hit(array('token' => 'nope', 'status' => 'DELIVRD', 'label' => $lid))[0] === 403);
ok('callback endpoint: missing fields is 400', hit(array('token' => 'sekret123', 'status' => 'DELIVRD'))[0] === 400);
ok('callback endpoint: unknown label is 404', hit(array('token' => 'sekret123', 'status' => 'DELIVRD', 'label' => 99999))[0] === 404);
ok('callback endpoint: good request is 200 and updates the row', hit(array('token' => 'sekret123', 'status' => 'DELIVRD', 'label' => $lid, 'recipient' => '919876543210', 'messageid' => 'Z-1'))[0] === 200 && Db::getInstance()->getValue('SELECT status FROM ps_springedgesms_log WHERE id_springedgesms_log = ' . $lid) === 'DELIVRD');
Configuration::$g['SPRINGEDGESMS_SECRET'] = ''; ok('callback endpoint: an empty secret never matches an empty token', hit(array('token' => '', 'status' => 'X', 'label' => 1))[0] === 403); Configuration::$g['SPRINGEDGESMS_SECRET'] = 'sekret123';

// ---- settings form
resetAll($port); Configuration::updateValue('SPRINGEDGESMS_API_KEY', ''); $mod = new SpringedgeSms();
$TOK = hash_hmac('sha256', 'springedgesms|1|x', _COOKIE_KEY_);
Tools::$in = array('submitSpringedgeSms' => 1, 'springedgesms_token' => 'wrong', 'api_key' => 'GOOD');
$out = $mod->getContent(); ok('form: wrong token saves nothing', strpos($out, 'Invalid security token') !== false && Configuration::get('SPRINGEDGESMS_API_KEY') === '');
Tools::$in = array('submitSpringedgeSms' => 1, 'springedgesms_token' => $TOK, 'springedgesms_action' => 'check', 'api_key' => ' GOOD ', 'base_url' => 'http://127.0.0.1:' . $port . '/api', 'sender' => 'SEDEMO', 'country' => '91', 'admin_phones' => '9000000001', 'retention' => '45', 'callback_mode' => 'off',
	'ev' => array('state_4' => array('enabled' => '1', 'template' => $T1, 'slots' => array('{firstname}', 'PrestaShop')), 'bad key!' => array('enabled' => '1')));
$out = $mod->getContent();
ok('form: save and refresh shows the balance and template count', strpos($out, 'Credit balance: 101') !== false && strpos($out, '2 approved templates for SEDEMO') !== false, $out);
ok('form: values saved and trimmed', Configuration::get('SPRINGEDGESMS_API_KEY') === 'GOOD' && Configuration::get('SPRINGEDGESMS_RETENTION') === '45' && Configuration::get('SPRINGEDGESMS_ADMIN_PHONES') === '919000000001');
$e = SpringedgeSmsSettings::events(); ok('form: status row saved, bad key ignored', $e['state_4']['enabled'] === 1 && $e['state_4']['slots'] === array('{firstname}', 'PrestaShop') && count($e) === 1, $e);
$vars = (function () use ($mod) { $m = new ReflectionMethod($mod, 'configVars'); $m->setAccessible(true); return $m->invoke($mod, 'T'); })();
ok('form: pickers filled from the cache, one row per status plus alert and welcome', count($vars['se_headers']) === 2 && count($vars['se_templates']) === 2 && count($vars['se_rows']) === 4 && $vars['se_rows'][2]['slots'] === array('{firstname}', 'PrestaShop'), $vars['se_rows']);
Tools::$in = array('submitSpringedgeSms' => 1, 'springedgesms_token' => $TOK, 'springedgesms_action' => 'save', 'api_key' => 'GOOD', 'sender' => 'bad sender!', 'admin_phones' => '123, 9000000001', 'base_url' => 'ftp://x');
$out = $mod->getContent();
ok('form: invalid sender, phone and address are reported', strpos($out, 'sender header may only') !== false && strpos($out, '"123" is not a valid') !== false && strpos($out, 'must start with http') !== false && Configuration::get('SPRINGEDGESMS_SENDER') === '' && Configuration::get('SPRINGEDGESMS_BASE_URL') === '', $out);
Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:' . $port . '/api'); Configuration::updateValue('SPRINGEDGESMS_SENDER', 'SEDEMO'); calls();
Tools::$in = array('submitSpringedgeSms' => 1, 'springedgesms_token' => $TOK, 'springedgesms_action' => 'test', 'api_key' => 'GOOD', 'base_url' => 'http://127.0.0.1:' . $port . '/api', 'sender' => 'SEDEMO', 'test_phone' => '98765 43210', 'test_template' => $T1, 'test_values' => "Asha\nPrestaShop");
$out = $mod->getContent(); $c = sends(calls());
ok('test send: one SMS with the typed values, logged as "test"', strpos($out, 'Test SMS sent') !== false && count($c) === 1 && $c[0]['post']['message'] === 'Hello Asha, This is a PrestaShop message from spring edge.' && rowsOf()[0]['event'] === 'test', array($out, $c));
Tools::$in['test_template'] = ''; $out = $mod->getContent(); ok('test send: no template, no request', strpos($out, 'Choose a template') !== false && !sends(calls()));
ok('uninstall: removes every setting', (function () use ($mod) { Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS x(a)'); $mod->uninstall(); return Configuration::get('SPRINGEDGESMS_API_KEY') === false; })());

echo PHP_VERSION . ': ' . ($n - $bad) . " of $n passed\n"; exit($bad ? 1 : 0);

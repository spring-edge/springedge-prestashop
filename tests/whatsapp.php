<?php
// WhatsApp channel: the module against PrestaShop stand-ins, the SMS stand-in (server.php) and the SpringEdge
// WhatsApp stand-in (tests/wa-mock, Node; its address comes in SE_WA_BASE). Run by tests/run-whatsapp.sh. No real message is sent.
error_reporting(E_ALL);
set_error_handler(function ($no, $msg, $file, $line) { if (!(error_reporting() & $no)) { return false; } throw new ErrorException($msg, 0, $no, $file, $line); });
$WA = getenv('SE_WA_BASE'); if (!$WA) { fwrite(STDERR, "SE_WA_BASE not set (use tests/run-whatsapp.sh)\n"); exit(2); }
$dir = sys_get_temp_dir() . '/se-psw-' . getmypid(); mkdir($dir); putenv('SE_TEST_DIR=' . $dir);
require __DIR__ . '/stubs.php';
$root = __DIR__ . '/../springedgesms';
require $root . '/springedgesms.php';

$port = 8598;
$server = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/server.php'), array(array('pipe', 'r'), array('file', '/dev/null', 'w'), array('file', '/dev/null', 'w')), $pipes);
register_shutdown_function(function () use ($server, $dir) { proc_terminate($server); foreach (glob($dir . '/*') as $f) { unlink($f); } @rmdir($dir); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) { usleep(100000); }
$logf = $dir . '/springedge-ps.log';
function smsSends() { global $logf; $r = is_file($logf) ? array_map(function ($l) { return json_decode($l, true); }, file($logf)) : array(); if (is_file($logf)) { unlink($logf); } return array_values(array_filter($r, function ($x) { return strpos($x['path'], 'web/send') !== false; })); }
function mock($path, $body = null) { global $WA; $ctx = stream_context_create(array('http' => $body === null ? array('method' => 'GET') : array('method' => 'POST', 'header' => "content-type: application/json\r\n", 'content' => json_encode($body)))); return json_decode(file_get_contents($WA . $path, false, $ctx), true); }
$n = 0; $bad = 0;
function ok($name, $cond, $info = null) { global $n, $bad; $n++; if (!$cond) { $bad++; } echo ($cond ? 'ok   ' : 'FAIL ') . $name . ($cond ? '' : ' ' . var_export($info, true)) . "\n"; }
function rowsOf() { return Db::getInstance()->executeS('SELECT * FROM ps_springedgesms_log ORDER BY id_springedgesms_log'); }
function lastRow() { $r = rowsOf(); return end($r); }
$T1 = 'Hello {#var#}, This is a {#var#} message from spring edge.';
function resetAll() {
	global $port, $WA;
	Configuration::$v = array(); Configuration::$g = array(); Tools::$in = array(); PrestaShopLogger::$log = array();
	Db::getInstance()->execute('DROP TABLE IF EXISTS ps_springedgesms_log');
	Db::getInstance()->execute('CREATE TABLE ps_springedgesms_log (id_springedgesms_log INTEGER PRIMARY KEY AUTOINCREMENT, id_shop INT, created_at TEXT, updated_at TEXT, phone TEXT, event TEXT, id_order INT, id_customer INT, status TEXT, message_id TEXT, response TEXT)');
	Configuration::$g['SPRINGEDGESMS_SECRET'] = 'sekret123';
	Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'test-key');
	Configuration::updateValue('SPRINGEDGESMS_BASE_URL', 'http://127.0.0.1:' . $port . '/api');
	Configuration::updateValue('SPRINGEDGESMS_SENDER', 'SEDEMO');
	Configuration::updateValue('SPRINGEDGESMS_CALLBACK', 'off');
	Configuration::updateValue('SPRINGEDGESMS_WA_PNID', 'PNID-MOCK');
	Configuration::updateValue('SPRINGEDGESMS_WA_WABA', 'WABA-MOCK');
	Configuration::updateValue('SPRINGEDGESMS_WA_BASE_URL', $WA);
	SpringedgeSmsApi::resume(); SpringedgeSmsApi::headers(true); SpringedgeSmsApi::templates('SEDEMO', true);
	SpringedgeSmsWhatsApp::$transport = null;
	mock('/__mock/reset', array()); smsSends();
}
function ev($channel, $wa, $extra = array()) { global $T1; return array_merge(array('enabled' => 1, 'template' => $T1, 'slots' => array('{firstname}', 'PrestaShop'), 'channel' => $channel, 'wa_template' => $wa, 'wa_values' => array('{firstname}', '{reference}')), $extra); }
function setEvents(array $e) { SpringedgeSmsSettings::saveEvents($e); }
$vals = array('firstname' => 'Asha', 'reference' => 'XKBKNABJK');

// ---- settings: old saved events are SMS, nothing changes for them
$old = SpringedgeSmsSettings::cleanEvent(array('enabled' => 1, 'template' => $T1, 'slots' => array('a', 'b')));
ok('settings: an event saved by 0.1 is SMS', $old['channel'] === 'sms' && $old['wa_template'] === '' && $old['wa_values'] === array() && SpringedgeSmsSettings::isActive($old));
ok('settings: unknown channel becomes SMS', SpringedgeSmsSettings::cleanEvent(array('channel' => 'telegram'))['channel'] === 'sms');
ok('settings: values from text, one per line, blanks dropped', SpringedgeSmsSettings::cleanEvent(array('wa_values' => "a\r\n\r\n b \n<b>c</b>"))['wa_values'] === array('a', 'b', 'c'));
ok('settings: WhatsApp-only needs no SMS template', SpringedgeSmsSettings::isActive(array('enabled' => 1, 'template' => '', 'channel' => 'whatsapp', 'wa_template' => 'x|en')));
ok('settings: both needs both templates', !SpringedgeSmsSettings::isActive(array('enabled' => 1, 'template' => '', 'channel' => 'both', 'wa_template' => 'x|en')));

// ---- connection check and templates
resetAll();
$c = SpringedgeSmsWhatsApp::check();
ok('check: number, quality and template count', $c['ok'] && strpos($c['text'], '+91 98000 00000') !== false && strpos($c['text'], 'GREEN') !== false && strpos($c['text'], '5 approved') !== false, $c);
$cached = SpringedgeSmsWhatsApp::cachedTemplates();
ok('check: approved templates cached (no pending ones)', count($cached) === 5 && !in_array('draft_offer', array_column($cached, 'name'), true), array_column($cached, 'name'));
$d = SpringedgeSmsWhatsApp::describe($cached[array_search('festive_offer', array_column($cached, 'name'))]);
ok('describe: what a template needs', strpos($d, 'image header') !== false && strpos($d, '2 button values') !== false, $d);
Configuration::updateValue('SPRINGEDGESMS_WA_WABA', 'OTHER');
ok('cache: tied to the WABA ID', SpringedgeSmsWhatsApp::cachedTemplates() === array());
$c = SpringedgeSmsWhatsApp::check(); ok('check: unknown WABA is a clear error', !$c['ok'] && strpos($c['text'], 'Unknown WABA_ID') !== false, $c);
Configuration::updateValue('SPRINGEDGESMS_WA_WABA', 'WABA-MOCK'); Configuration::updateValue('SPRINGEDGESMS_WA_PNID', 'OTHER');
$c = SpringedgeSmsWhatsApp::check(); ok('check: wrong phone number ID', !$c['ok'] && strpos($c['text'], 'not one of the 1') !== false, $c);
Configuration::updateValue('SPRINGEDGESMS_WA_PNID', 'PNID-MOCK'); Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'GOOD');
$c = SpringedgeSmsWhatsApp::check(); ok('check: SMS-only key gets error 190 in plain words', !$c['ok'] && strpos($c['text'], '190') !== false, $c);

// ---- channel whatsapp
resetAll(); setEvents(array('state_4' => ev('whatsapp', 'order_update|en', array('template' => ''))));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 100);
$last = mock('/__mock/stats')['last']; $row = lastRow();
ok('whatsapp: sent with the order values, no SMS', $r['ok'] && $r['channel'] === 'whatsapp' && $last['template']['name'] === 'order_update' && array_column($last['template']['components'][0]['parameters'], 'text') === array('Asha', 'XKBKNABJK') && !smsSends(), array($r, $last));
ok('whatsapp: logged as wa_state_4 with the wamid, no message text', $row['event'] === 'wa_state_4' && $row['status'] === 'accepted' && strpos($row['message_id'], 'wamid.') === 0 && strpos(json_encode(rowsOf()), 'Asha') === false, $row);
ok('whatsapp: reference is the log row', $last['biz_opaque_callback_data'] === 'ps-log-' . $row['id_springedgesms_log']);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 100);
ok('whatsapp: the same order and status never twice', $r['status'] === 'duplicate' && mock('/__mock/stats')['sends'] === 1);
Db::getInstance()->execute('DELETE FROM ps_springedgesms_log');
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 100);
ok('whatsapp: even with the log row gone, the Idempotency-Key stops a second send', $r['ok'] && mock('/__mock/stats')['sends'] === 1, mock('/__mock/stats'));

// ---- whatsapp_sms fallback
resetAll(); setEvents(array('state_4' => ev('whatsapp_sms', 'order_update|en')));
$r = SpringedgeSmsSender::sendEvent('state_4', '919999999999', $vals, 101); $s = smsSends(); $rows = rowsOf();
ok('fallback: not on WhatsApp (131026) -> the SMS goes at once', $r['ok'] && $r['channel'] === 'sms' && count($s) === 1 && $s[0]['post']['message'] === 'Hello Asha, This is a PrestaShop message from spring edge.', array($r, $s));
ok('fallback: two log rows, WhatsApp failed with the reason', $rows[0]['event'] === 'wa_state_4' && $rows[0]['status'] === 'failed' && strpos($rows[0]['response'], '131026') !== false && $rows[1]['event'] === 'state_4' && $rows[1]['status'] === 'AWAITED-DLR', $rows);
$r = SpringedgeSmsSender::sendEvent('state_4', '919999999999', $vals, 101);
ok('fallback: once the SMS went, neither is tried again', $r['status'] === 'duplicate' && !smsSends() && count(rowsOf()) === 2, $r);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 102);
ok('fallback: WhatsApp works -> no SMS', $r['ok'] && $r['channel'] === 'whatsapp' && !smsSends());
// no clear answer: never an SMS
mock('/__mock/fail-next', array('status' => 503, 'body' => array()));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 103); $row = lastRow();
ok('unknown: 503 -> logged unknown, no SMS fallback', !$r['ok'] && $r['status'] === 'unknown' && $row['status'] === 'unknown' && !smsSends(), array($r, $row));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 103);
ok('unknown: never resent', $r['status'] === 'duplicate' && !smsSends());
// 429: not sent, no waiting in the shop hook, SMS instead
$t0 = microtime(true); mock('/__mock/fail-next', array('status' => 429, 'headers' => array('retry-after' => '30'), 'body' => array('error' => array('code' => 130429, 'message' => 'Rate limit'))));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 104);
ok('429: no wait, SMS instead', $r['ok'] && $r['channel'] === 'sms' && count(smsSends()) === 1 && microtime(true) - $t0 < 5, $r);
// template problems: SMS instead; WhatsApp only: skipped
setEvents(array('state_4' => ev('whatsapp_sms', 'draft_offer|en'), 'state_5' => ev('whatsapp', 'order_update|en', array('wa_values' => array('{firstname}')))));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 105);
ok('fallback: template not approved -> skipped row, SMS instead', $r['ok'] && $r['channel'] === 'sms' && rowsOf()[count(rowsOf()) - 2]['status'] === 'skipped' && count(smsSends()) === 1);
ok('fallback: the row says the template is not approved', strpos(rowsOf()[count(rowsOf()) - 2]['response'], 'not in the approved list') !== false, rowsOf()[count(rowsOf()) - 2]);
// template list unreadable (WhatsApp unreachable, no cached list): the row says why, the SMS goes (nothing was sent)
$wab = Configuration::get('SPRINGEDGESMS_WA_BASE_URL'); Configuration::updateValue('SPRINGEDGESMS_WA_BASE_URL', 'http://127.0.0.1:1/v1');
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 115); $wrow = rowsOf()[count(rowsOf()) - 2];
ok('unreachable, no cached templates: row names the real reason, SMS instead', $r['ok'] && $r['channel'] === 'sms' && $wrow['status'] === 'skipped' && strpos($wrow['response'], 'Could not read the WhatsApp templates') === 0, $wrow);
Configuration::updateValue('SPRINGEDGESMS_WA_BASE_URL', $wab); smsSends();
$r = SpringedgeSmsSender::sendEvent('state_5', '919876543210', $vals, 105); $row = lastRow();
ok('whatsapp only: a missing value is refused before sending, nothing else goes', !$r['ok'] && $r['status'] === 'skipped' && $row['event'] === 'wa_state_5' && strpos($row['response'], '2') !== false && !smsSends() && mock('/__mock/stats')['sends'] === 1, array($r, $row));
// SMS-only key: whatsapp_sms still delivers by SMS
Configuration::updateValue('SPRINGEDGESMS_API_KEY', 'GOOD'); setEvents(array('state_4' => ev('whatsapp_sms', 'order_update|en')));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 106);
ok('190 key: the SMS goes instead', $r['ok'] && $r['channel'] === 'sms' && count(smsSends()) === 1, $r);

// ---- both
resetAll(); setEvents(array('state_4' => ev('both', 'order_update|en')));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 110);
ok('both: WhatsApp and SMS', $r['ok'] && $r['channel'] === 'both' && count(smsSends()) === 1 && mock('/__mock/stats')['sends'] === 1, $r);
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 110);
ok('both: not again', !smsSends() && mock('/__mock/stats')['sends'] === 1);
Db::getInstance()->execute("DELETE FROM ps_springedgesms_log WHERE event = 'state_4'");
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 110);
ok('both: a missing SMS is sent later, WhatsApp not again', count(smsSends()) === 1 && mock('/__mock/stats')['sends'] === 1, $r);

// ---- header and buttons
resetAll(); setEvents(array('state_4' => ev('whatsapp', 'festive_offer|en', array('wa_values' => array('{firstname}'), 'wa_header' => 'https://x.example/o.jpg', 'wa_buttons' => array('offers/{reference}', 'SAVE20')))));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 120); $comps = mock('/__mock/stats')['last']['template']['components'];
$btn = array(); foreach ($comps as $cp) { if ($cp['type'] === 'button') { $btn[$cp['sub_type']] = $cp['parameters'][0]; } }
ok('buttons: link and copy code filled in button order, image header', $r['ok'] && $btn['url']['text'] === 'offers/XKBKNABJK' && $btn['copy_code']['coupon_code'] === 'SAVE20' && $comps[0]['parameters'][0]['image']['link'] === 'https://x.example/o.jpg', $comps);
setEvents(array('state_4' => ev('whatsapp', 'festive_offer|en', array('wa_values' => array('{firstname}'), 'wa_header' => 'https://x.example/o.jpg', 'wa_buttons' => array('a', 'b', 'c')))));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 121);
ok('buttons: too many values refused, nothing sent', !$r['ok'] && strpos($r['error'], '2 button(s) that take a value, but 3') !== false && mock('/__mock/stats')['sends'] === 1, $r);
setEvents(array('state_4' => ev('whatsapp', 'appointment_reminder|en', array('wa_values' => array('date=1 Jan', 'first_name={firstname}')))));
$r = SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 122); $p = mock('/__mock/stats')['last']['template']['components'][0]['parameters'];
ok('named variables by name=value in any order', $r['ok'] && $p[0]['parameter_name'] === 'first_name' && $p[0]['text'] === 'Asha' && $p[1]['text'] === '1 Jan', $p);

$tpl = array('name' => 't', 'language' => 'en', 'category' => 'UTILITY', 'components' => array(array('type' => 'BODY', 'text' => 'Hi'),
	array('type' => 'BUTTONS', 'buttons' => array(array('type' => 'QUICK_REPLY', 'text' => 'Stop'), array('type' => 'URL', 'text' => 'Pay', 'url' => 'https://p.example/{{1}}'), array('type' => 'PHONE_NUMBER', 'text' => 'Call', 'phone_number' => '+911'), array('type' => 'COPY_CODE', 'text' => 'Code')))));
$b = SpringedgeSmsWhatsApp::buildValues($tpl, SpringedgeSmsSettings::cleanEvent(array('wa_buttons' => array('{reference}', 'SAVE'))), $vals);
ok('buttons: values skip buttons that take none (quick reply, phone)', $b['buttons'] === array(1 => 'XKBKNABJK', 3 => 'SAVE'), $b);
$tpl['category'] = 'AUTHENTICATION';
ok('buttons: authentication templates fill their own button', !isset(SpringedgeSmsWhatsApp::buildValues($tpl, SpringedgeSmsSettings::cleanEvent(array('wa_buttons' => array('x'))), $vals)['buttons']));

// ---- status refresh
resetAll(); setEvents(array('state_4' => ev('whatsapp', 'order_update|en')));
SpringedgeSmsSender::sendEvent('state_4', '919876543210', $vals, 130); SpringedgeSmsSender::sendEvent('state_4', '919876543211', $vals, 131);
mock('/__mock/fail-next', array('status' => 200, 'body' => array('id' => 'x', 'status' => 'failed', 'errors' => array(array('code' => 131049, 'title' => 'Not delivered')))));
$w = SpringedgeSmsWhatsApp::refreshStatus(); $rows = rowsOf();
ok('refresh: newest first, failed with reason, other delivered', $w['checked'] === 2 && $w['updated'] === 2 && $rows[1]['status'] === 'failed' && strpos($rows[1]['response'], '131049') !== false && $rows[0]['status'] === 'delivered', array($w, $rows));
$w = SpringedgeSmsWhatsApp::refreshStatus(); ok('refresh: final rows are not asked again', $w['checked'] === 1, $w);
ok('refresh: SMS rows untouched by the WhatsApp refresh', SpringedgeSmsLog::awaiting() === array());

// ---- hooks and the order page
resetAll();
$GLOBALS['OBJ']['Customer'][7] = array('firstname' => 'Asha', 'lastname' => 'Rao', 'date_add' => gmdate('Y-m-d H:i:s'), 'is_guest' => 0);
$GLOBALS['OBJ']['Currency'][1] = array('iso_code' => 'INR'); $GLOBALS['OBJ']['Carrier'][3] = array('name' => 'BlueDart'); $GLOBALS['OBJ']['OrderCarrier'][8] = array('tracking_number' => 'TRK123');
$GLOBALS['OBJ']['Address'][21] = array('phone' => '', 'phone_mobile' => '98765 43210');
$GLOBALS['OBJ']['Order'][100] = array('id_customer' => 7, 'id_currency' => 1, 'id_carrier' => 3, 'reference' => 'XKBKNABJK', 'total_paid' => 1234.5, 'date_add' => '2026-12-10 10:00:00', 'id_shop' => 1, 'id_address_delivery' => 21, 'id_address_invoice' => 21, 'id_order_carrier' => 8);
setEvents(array('state_4' => ev('whatsapp', 'order_update|en', array('template' => ''))));
$mod = new SpringedgeSms();
$mod->hookActionOrderStatusPostUpdate(array('newOrderStatus' => (object) array('id' => 4, 'name' => 'Shipped'), 'id_order' => 100));
ok('hook: WhatsApp-only status (no SMS template) sends WhatsApp', mock('/__mock/stats')['sends'] === 1 && !smsSends() && lastRow()['event'] === 'wa_state_4');
$mod->hookDisplayAdminOrder(array('id_order' => 100)); $a = Context::getContext()->smarty->a;
ok('order page: WhatsApp-only status offered for a manual send', $a['se_choices'] && $a['se_choices'][0]['key'] === 'state_4' && $a['se_configured'], $a);

// ---- settings form
resetAll(); $mod = new SpringedgeSms(); $TOK = hash_hmac('sha256', 'springedgesms|1|x', _COOKIE_KEY_);
Tools::$in = array('submitSpringedgeSms' => 1, 'springedgesms_token' => $TOK, 'springedgesms_action' => 'wa_check', 'api_key' => 'test-key', 'base_url' => 'http://127.0.0.1:' . $port . '/api', 'sender' => 'SEDEMO',
	'wa_phone_number_id' => ' PNID-MOCK ', 'wa_waba_id' => 'WABA-MOCK', 'wa_base_url' => $WA,
	'ev' => array('state_4' => array('enabled' => '1', 'channel' => 'whatsapp_sms', 'template' => $T1, 'slots' => array('{firstname}', 'X'), 'wa_template' => 'order_update|en', 'wa_values' => "{firstname}\n{reference}", 'wa_header' => '', 'wa_buttons' => '')));
$out = $mod->getContent();
ok('form: WhatsApp IDs saved and checked', strpos($out, 'WhatsApp connected') !== false && Configuration::get('SPRINGEDGESMS_WA_PNID') === 'PNID-MOCK', $out);
$e = SpringedgeSmsSettings::events();
ok('form: channel and WhatsApp mapping saved', $e['state_4']['channel'] === 'whatsapp_sms' && $e['state_4']['wa_values'] === array('{firstname}', '{reference}'), $e);
$vars = (function () use ($mod) { $m = new ReflectionMethod($mod, 'configVars'); $m->setAccessible(true); return $m->invoke($mod, 'T'); })();
ok('form: WhatsApp template picker and row values for the page', count($vars['se_wa_templates']) === 5 && $vars['se_rows'][2]['channel'] === 'whatsapp_sms' && $vars['se_rows'][2]['wa_values'] === "{firstname}\n{reference}" && isset($vars['se_channels']['both']), $vars['se_rows'][2]);
Tools::$in = array('submitSpringedgeSms' => 1, 'springedgesms_token' => $TOK, 'springedgesms_action' => 'save', 'api_key' => 'test-key', 'wa_phone_number_id' => 'bad id!', 'wa_waba_id' => 'WABA-MOCK', 'wa_base_url' => 'ftp://x');
$out = $mod->getContent();
ok('form: bad ID and address reported, not saved', strpos($out, 'Phone number ID may only') !== false && strpos($out, 'WhatsApp API address must start') !== false && Configuration::get('SPRINGEDGESMS_WA_PNID') === '', $out);
Configuration::updateValue('SPRINGEDGESMS_WA_PNID', 'PNID-MOCK'); Configuration::updateValue('SPRINGEDGESMS_WA_BASE_URL', $WA);
Tools::$in = array('submitSpringedgeSms' => 1, 'springedgesms_token' => $TOK, 'springedgesms_action' => 'wa_test', 'api_key' => 'test-key', 'base_url' => 'http://127.0.0.1:' . $port . '/api', 'sender' => 'SEDEMO',
	'wa_phone_number_id' => 'PNID-MOCK', 'wa_waba_id' => 'WABA-MOCK', 'wa_base_url' => $WA, 'test_wa_phone' => '98765 43210', 'test_wa_template' => 'order_update|en', 'test_wa_values' => "Asha\n#1");
$before = mock('/__mock/stats')['sends']; $out = $mod->getContent();
ok('test WhatsApp: one message, logged as wa_test', strpos($out, 'Test WhatsApp sent') !== false && mock('/__mock/stats')['sends'] === $before + 1 && lastRow()['event'] === 'wa_test', $out);
$out = $mod->getContent();
ok('test WhatsApp: a second test is sent too (own key per test)', strpos($out, 'Test WhatsApp sent') !== false && mock('/__mock/stats')['sends'] === $before + 2, $out);
ok('uninstall: removes the WhatsApp settings', (function () use ($mod) { $mod->uninstall(); return Configuration::get('SPRINGEDGESMS_WA_PNID') === false && Configuration::get('SPRINGEDGESMS_C_WA_TPL') === false; })());

echo PHP_VERSION . ' WhatsApp: ' . ($n - $bad) . " of $n passed\n"; exit($bad ? 1 : 0);

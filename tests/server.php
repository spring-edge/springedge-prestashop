<?php
// Stand-in for https://web.springedge.com/api. Errors come back as HTTP 200 like the real API. Every request is appended to a log file.
$dir = getenv('SE_TEST_DIR') ?: sys_get_temp_dir(); $log = $dir . '/springedge-ps.log';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$rec = array('path' => $path, 'method' => $_SERVER['REQUEST_METHOD'], 'post' => $_POST, 'get' => $_GET);
file_put_contents($log, json_encode($rec) . "\n", FILE_APPEND);
$m = isset($_POST['message']) ? $_POST['message'] : ''; $id = isset($_POST['messageid']) ? $_POST['messageid'] : '';
$limitMark = $dir . '/springedge-ps.limit';
if (strpos($path, 'control/') !== false) { exit; }
if (!isset($_POST['apikey']) || !in_array($_POST['apikey'], array('GOOD', 'test-key'), true)) { echo '{"error":"Invalid API Key"}'; return; }
if (strpos($path, 'status/credit') !== false) { echo '{"credits":101}'; return; }
if (strpos($path, 'get_headers') !== false) { echo '{"headers":[{"header_name":"SEDEMO","type":"Transactional","templates":2},{"header_name":"624262","type":"Promotional","templates":1}]}'; return; }
if (strpos($path, 'get_templates') !== false) {
	echo $_POST['sender'] === 'SEDEMO'
		? json_encode(array('header_name' => 'SEDEMO', 'templates' => array(array('template_text' => 'Hello {#var#}, This is a {#var#} message from spring edge.'), array('template_text' => 'Order {#var#} total {#var#} shipped, tracking {#var#}'))))
		: json_encode(array('header_name' => '624262', 'templates' => array(array('template_text' => 'Offer for {#var#}'))));
	return;
}
if (strpos($path, 'status/message') !== false) {
	echo json_encode(array('id' => $id, 'Recipient' => '919876543210', 'status' => strpos($id, 'DLV') === 0 ? 'DELIVRD' : 'AWAITED-DLR', 'UpdatedTime' => '2026-12-10 16:29:06'));
	return;
}
if (strpos($m, 'MISMATCH') !== false) { echo '{"error":"Invalid Template Match"}'; return; }
if (strpos($m, 'NOFUNDS') !== false) { echo '{"error":"Insufficent Funds"}'; return; }
if (strpos($m, 'HTML') !== false) { http_response_code(502); echo '<html>Bad gateway</html>'; return; }
if (strpos($m, 'SLOW') !== false) { sleep(14); echo '{}'; return; }
if (strpos($m, 'LIMIT2') !== false) { http_response_code(429); header('Retry-After: 100'); echo '{"error":"Too many requests"}'; return; }
if (strpos($m, 'LIMITONCE') !== false) {
	if (!is_file($limitMark)) { touch($limitMark); http_response_code(429); header('Retry-After: 1'); echo '{"error":"Too many requests"}'; return; }
}
if (strpos($m, 'LIMITALWAYS') !== false) { http_response_code(429); header('Retry-After: 1'); echo '{}'; return; }
$mid = (strpos($m, 'DELIVERED') !== false ? 'DLV' : '') . uniqid() . '-1';
echo json_encode(array('groupID' => 10, 'MessageIDs' => $mid, 'status' => 'AWAITED-DLR'));

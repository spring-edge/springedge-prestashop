<?php
// Minimal stand-ins for the PrestaShop classes the module touches. Not PrestaShop: the real thing is tested separately in Docker.
define('_PS_VERSION_', '8.2.0');
define('_DB_PREFIX_', 'ps_');
define('_COOKIE_KEY_', 'test-cookie-key');
define('_MYSQL_ENGINE_', 'InnoDB');

function pSQL($s, $html = false) { return str_replace("'", "''", (string) $s); }

class Configuration {
	public static $v = array(); public static $g = array();
	public static function get($k, $l = null, $g = null, $s = null) { return isset(self::$v[$k]) ? self::$v[$k] : (isset(self::$g[$k]) ? self::$g[$k] : false); }
	public static function updateValue($k, $v, $html = false) { self::$v[$k] = (string) $v; return true; }
	public static function updateGlobalValue($k, $v) { self::$g[$k] = (string) $v; return true; }
	public static function getGlobalValue($k) { return isset(self::$g[$k]) ? self::$g[$k] : (isset(self::$v[$k]) ? self::$v[$k] : false); }
	public static function deleteByName($k) { unset(self::$v[$k], self::$g[$k]); return true; }
}
class Tools {
	public static $in = array();
	public static function getValue($k, $d = false) { return isset(self::$in[$k]) ? self::$in[$k] : $d; }
	public static function isSubmit($k) { return isset(self::$in[$k]); }
	public static function getAdminTokenLite($c) { return 'TOKEN-' . $c; }
	public static function passwdGen($n = 8) { return substr(str_repeat('abcdEFGH1234', 5), 0, $n); }
	public static function safeOutput($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
}
class Db {
	private static $i; public $pdo;
	public static function getInstance() { if (!self::$i) { self::$i = new Db(); self::$i->pdo = new PDO('sqlite::memory:'); self::$i->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); } return self::$i; }
	public function execute($sql) { if (strpos($sql, 'CREATE TABLE IF NOT EXISTS `ps_springedgesms') === 0) { return true; } $this->pdo->exec($sql); return true; }
	// Like PrestaShop's Db::insert/update, values are NOT escaped here: the caller must pSQL() them.
	public function insert($t, $d) { $this->pdo->exec('INSERT INTO ' . _DB_PREFIX_ . $t . ' (' . implode(',', array_keys($d)) . ") VALUES ('" . implode("','", array_values($d)) . "')"); return true; }
	public function update($t, $d, $w) { $s = array(); foreach ($d as $k => $v) { $s[] = "$k = '$v'"; } $this->pdo->exec('UPDATE ' . _DB_PREFIX_ . $t . ' SET ' . implode(',', $s) . ' WHERE ' . $w); return true; }
	public function delete($t, $w) { return $this->pdo->exec('DELETE FROM ' . _DB_PREFIX_ . $t . ' WHERE ' . $w) !== false; }
	public function Insert_ID() { return (int) $this->pdo->lastInsertId(); }
	public function getRow($sql) { $r = $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC); return $r ?: false; }
	public function getValue($sql) { $r = $this->pdo->query($sql)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : false; }
	public function executeS($sql) { return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
}
class Link {
	public function getModuleLink($m, $c, $p = array(), $ssl = null) { return 'https://shop.example.org/index.php?fc=module&module=' . $m . '&controller=' . $c . '&' . http_build_query($p); }
	public function getAdminLink($c) { return 'http://admin.test/' . $c . '?token=t'; }
}
class Context {
	private static $c; public $link; public $shop; public $language; public $controller; public $smarty; public $employee;
	public static function getContext() { if (!self::$c) { self::$c = new Context(); self::$c->link = new Link(); self::$c->employee = (object) array('id' => 1, 'passwd' => 'x'); self::$c->shop = (object) array('id' => 1); self::$c->language = (object) array('id' => 1); self::$c->smarty = new class { public $a = array(); public function assign($x) { $this->a = $x; } }; } return self::$c; }
}
class ObjectModel { const TYPE_INT = 1; const TYPE_STRING = 3; const TYPE_DATE = 5; }
class Validate { public static function isLoadedObject($o) { return is_object($o) && !empty($o->id); } }
class PrestaShopLogger { public static $log = array(); public static function addLog($m) { self::$log[] = $m; } }
class Module {
	public $name; public $tab; public $version; public $author; public $need_instance; public $bootstrap; public $ps_versions_compliancy; public $tabs; public $displayName; public $description; public $confirmUninstall; public $id = 9; public $context; public $hooks = array();
	public function __construct() { $this->context = Context::getContext(); }
	public function l($s) { return $s; }
	public function install() { return true; } public function uninstall() { return true; }
	public function registerHook($h) { $this->hooks[] = $h; return true; }
	public function display($f, $t) { return 'TPL:' . $t; }
	public function displayError($e) { return 'ERR:' . $e . "\n"; }
	public function displayConfirmation($e) { return 'OK:' . $e . "\n"; }
}
class ModuleFrontController { public $module; public $auth; public $guestAllowed; public $display_header; public $display_footer; }
class ModuleAdminController {}
$GLOBALS['OBJ'] = array();
#[AllowDynamicProperties]
class StubModel { public $id = 0; public function __construct($id = 0) { $r = isset($GLOBALS['OBJ'][static::class][$id]) ? $GLOBALS['OBJ'][static::class][$id] : array(); if ($r) { foreach ($r as $k => $v) { $this->$k = $v; } $this->id = $id; } } }
class Customer extends StubModel { public static $byEmail = array(); public function getAddresses($l) { return isset($GLOBALS['OBJ']['addr_of'][$this->id]) ? $GLOBALS['OBJ']['addr_of'][$this->id] : array(); } public static function getCustomersByEmail($e) { return isset(self::$byEmail[$e]) ? array(array('id_customer' => self::$byEmail[$e])) : array(); } }
class Currency extends StubModel {} class Carrier extends StubModel {} class Address extends StubModel {} class OrderCarrier extends StubModel {} class OrderState extends StubModel {
	public static function getOrderStates($l) { return array(array('id_order_state' => 4, 'name' => 'Shipped'), array('id_order_state' => 5, 'name' => 'Delivered')); }
}
class Order extends StubModel { public function getIdOrderCarrier() { return isset($this->id_order_carrier) ? $this->id_order_carrier : 0; } }

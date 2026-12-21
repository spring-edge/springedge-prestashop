<?php
/**
 * Loads the bundled SpringEdge WhatsApp library (copied by vendor-whatsapp.sh; do not edit here).
 *
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/MIT MIT
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

foreach (array('WhatsAppException', 'ValidationException', 'Util', 'Phone', 'Idempotency', 'Templates', 'Webhook', 'Transport/TransportInterface', 'Transport/CurlTransport', 'Transport/StreamTransport', 'Client') as $springedgesmsWaFile) {
    require_once dirname(__FILE__) . '/' . $springedgesmsWaFile . '.php';
}
unset($springedgesmsWaFile);

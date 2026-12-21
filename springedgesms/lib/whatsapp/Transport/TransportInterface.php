<?php
/**
 * SpringEdge WhatsApp library, bundled with the SpringEdge SMS module (copied by vendor-whatsapp.sh; do not edit here).
 *
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/MIT MIT
 */

namespace Springedgesms\WhatsApp\Transport;

if (!defined('_PS_VERSION_')) {
    exit;
}

interface TransportInterface
{
    /**
     * Sends one HTTP request. Throw an exception on network failure or timeout.
     *
     * @param array<string,string> $headers
     * @return array{status:int, headers:array<string,string>, body:string} header names in lower case
     */
    public function request($method, $url, array $headers, $body, $timeoutMs);
}

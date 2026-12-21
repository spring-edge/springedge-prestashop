<?php
/**
 * SpringEdge WhatsApp library, bundled with the SpringEdge SMS module (copied by vendor-whatsapp.sh; do not edit here).
 *
 * @author    Spring Edge
 * @copyright Spring Edge
 * @license   https://opensource.org/licenses/MIT MIT
 */

namespace Springedgesms\WhatsApp;

if (!defined('_PS_VERSION_')) {
    exit;
}

class ValidationException extends WhatsAppException
{
    public function __construct($message)
    {
        parent::__construct($message, 'invalid', null, null, $message, null);
    }
}

# Security

Please report security problems privately to **contact@springedge.com**, not in a public issue. We reply within a few working days.

How the module handles your data:

- The API key is stored in PrestaShop's configuration table and sent only to `https://web.springedge.com/api/` over HTTPS as a POST field, so it never appears in a URL or web server log.
- The settings form has its own HMAC token; log actions use PrestaShop's admin controller token. All input goes through `Tools::getValue`, SQL values through `pSQL`/`(int)`, and template output is escaped.
- The delivery callback URL carries a random secret generated at install, compared with `hash_equals`.
- The SMS log keeps phone numbers partly hidden and never stores the message text. Rows are deleted after the retention period and on uninstall.

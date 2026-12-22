# SpringEdge Messaging for PrestaShop

[![Tests](https://github.com/spring-edge/springedge-prestashop/actions/workflows/ci.yml/badge.svg)](https://github.com/spring-edge/springedge-prestashop/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/spring-edge/springedge-prestashop)](https://github.com/spring-edge/springedge-prestashop/releases/latest)
[![License: AFL-3.0](https://img.shields.io/badge/license-AFL--3.0-blue.svg)](LICENSE)

**SMS and WhatsApp messaging for [PrestaShop](https://www.prestashop-project.org) 8 and 9**, through your [SpringEdge](https://www.springedge.com) account. Send a DLT-compliant message when an order reaches a status you choose, an alert to you for every new order, and a welcome message for new customers, with a delivery log in the back office. Each message can go by SMS, WhatsApp (optional, from 0.2.0) or both.

The module installs as **SpringEdge SMS** (folder `springedgesms`) in the PrestaShop back office.

## Features

- **One message per order status**, including statuses you created yourself.
- **Approved templates only:** pick your sender header and DLT template from lists loaded from your SpringEdge account, then fill each `{#var#}` blank with fixed text or an order field: `{firstname}` `{lastname}` `{reference}` `{total}` `{tracking_number}` `{carrier}` `{shop_name}` `{order_date}` `{status}`. Text outside the blanks is sent exactly as approved, so it always matches.
- **New-order alert** to one or more admin numbers.
- **Welcome SMS** when a new customer saves their first address (PrestaShop's sign-up form has no phone field).
- **SMS log** under Orders > SpringEdge SMS log, with delivery status, filters and a **Refresh delivery status** button. Phone numbers are partly hidden and the message text is never stored.
- **Send again from the order page:** a SpringEdge SMS box on every order.
- **Test send** and credit balance on the settings page.
- Hindi and other languages are sent as Unicode automatically; promotional headers only send between 9 AM and 9 PM India time.
- **Safe by design:** each event is sent once per order and number; a send is never repeated after a lost reply; an SMS problem never blocks checkout or a status change.
- **WhatsApp (optional, from 0.2.0):** per message, choose SMS (default), WhatsApp, WhatsApp with SMS only if WhatsApp refuses, or both. Approved WhatsApp templates with values, header (text, image or PDF link) and button values. WhatsApp rows appear in the same log and **Refresh delivery status** updates them. A repeat is never sent or charged twice, and after an unclear answer no fallback SMS is sent.
- Supports PrestaShop's customer data export and delete (GDPR hooks).

## Requirements

| | |
|---|---|
| PrestaShop | 8.1 or newer. Tested on **8.2.9** and **9.0.3** |
| PHP | 7.4 or newer (as required by your PrestaShop version), with `curl` |
| Network | Outgoing HTTPS to `web.springedge.com` |
| SpringEdge | An account with SMS credits, an approved sender ID (DLT header) and approved DLT templates. [Sign up](https://www.springedge.com/signup) |
| WhatsApp (optional) | WhatsApp turned on for the same SpringEdge account, with approved WhatsApp templates |

## Installation

1. Download `springedgesms-<version>.zip` from the [latest release](https://github.com/spring-edge/springedge-prestashop/releases/latest). Do not unzip it.
2. In the back office open **Modules > Module Manager > Upload a module** and choose the zip.
3. When it says "Module installed", click **Configure**.

## Quick start

1. Paste your **API key** (developer section of [web.springedge.com](https://web.springedge.com)) and click **Save and refresh from SpringEdge**: you should see your credit balance.
2. Choose your **Sender header**, then **Save and refresh from SpringEdge** again to load your approved templates.
3. Add your own number under **Admin alert numbers**.
4. Under **Messages**, tick each event you want, pick its template and fill the blanks. Save.
5. Send a test from the bottom of the page, then check **Orders > SpringEdge SMS log**.
6. Optional: enter your WhatsApp **Phone number ID** and **WABA ID**, click **Save and check WhatsApp**, then change **Send by** on the messages that should go by WhatsApp.

The full step-by-step guide, with a troubleshooting table and FAQ, is in **[docs/GUIDE.md](docs/GUIDE.md)**.

## Known limitations

- Multistore and multi-language back offices have not been tested.
- Delivery statuses arrive by themselves only when the shop address is public (the module does not send a callback address for `localhost`). **Refresh delivery status** works everywhere.
- WhatsApp statuses are updated by **Refresh delivery status**; the module has no WhatsApp webhook yet.
- The welcome SMS goes to customers created in the last 24 hours who save an address; older customers are not welcomed.

## Development

```
springedgesms/     the module (the zip's top folder must be springedgesms/)
springedgesms/lib/whatsapp/  the SpringEdge WhatsApp PHP library, bundled (namespace Springedgesms\WhatsApp)
tests/run.php      unit tests: PrestaShop stand-in classes (tests/stubs.php) and a local SpringEdge stand-in (tests/server.php)
tests/whatsapp.php WhatsApp tests against the SpringEdge API stand-in (tests/wa-mock, Node); run with tests/run-whatsapp.sh
tests/real/        a real PrestaShop in Docker, driven with Playwright through the back office and shop front
build.sh           builds dist/springedgesms-<version>.zip
```

Unit tests (nothing is sent to SpringEdge):

```sh
php tests/run.php
# or, without PHP installed:
docker run --rm -v "$PWD":/w:ro php:8.4-cli php /w/tests/run.php
```

End-to-end on a real shop (needs Docker; uses the stand-in API, no real SMS):

```sh
./build.sh
tests/real/up.sh 9.0 8190      # MariaDB, stand-in and PrestaShop 9.0; wait for the install (docker logs -f se-ps-90-shop)
tests/real/e2e.sh 9.0 8190     # upload, configure, register and buy, ship, log, callback, unreachable API, uninstall, reinstall
```

WhatsApp tests (needs Docker and Node 18+; nothing is sent):

```sh
tests/run-whatsapp.sh          # PHP 7.4, 8.2 and 8.4
tests/real/wa-e2e.sh 9.0 8190  # on the real shop, after e2e.sh
```

The same runs pass on PrestaShop 8.2 (`up.sh 8.2 8182`, `e2e.sh 8.2 8182`, `wa-e2e.sh 8.2 8182`). CI runs `php -l`, the unit tests and the WhatsApp tests on PHP 7.4, 8.2 and 8.4.

## Support

- Email: [contact@springedge.com](mailto:contact@springedge.com)
- Bugs and feature requests: [GitHub issues](https://github.com/spring-edge/springedge-prestashop/issues)
- Security issues: see [SECURITY.md](SECURITY.md)

## License

[Academic Free License 3.0](LICENSE) © Spring Edge

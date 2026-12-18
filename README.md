# SpringEdge SMS for PrestaShop

[![Tests](https://github.com/spring-edge/springedge-sms-prestashop/actions/workflows/ci.yml/badge.svg)](https://github.com/spring-edge/springedge-sms-prestashop/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/spring-edge/springedge-sms-prestashop)](https://github.com/spring-edge/springedge-sms-prestashop/releases/latest)
[![License: AFL-3.0](https://img.shields.io/badge/license-AFL--3.0-blue.svg)](LICENSE)

Send DLT-compliant SMS from your [PrestaShop](https://www.prestashop-project.org) store through your [SpringEdge](https://www.springedge.com) account: a message when an order reaches a status you choose, an alert to you for every new order, and a welcome SMS for new customers, with a delivery log in the back office.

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
- Supports PrestaShop's customer data export and delete (GDPR hooks).

## Requirements

| | |
|---|---|
| PrestaShop | 8.1 or newer. Tested on **8.2.9** and **9.0.3** |
| PHP | 7.4 or newer (as required by your PrestaShop version), with `curl` |
| Network | Outgoing HTTPS to `web.springedge.com` |
| SpringEdge | An account with SMS credits, an approved sender ID (DLT header) and approved DLT templates. [Sign up](https://www.springedge.com/signup) |

## Installation

1. Download `springedgesms-<version>.zip` from the [latest release](https://github.com/spring-edge/springedge-sms-prestashop/releases/latest). Do not unzip it.
2. In the back office open **Modules > Module Manager > Upload a module** and choose the zip.
3. When it says "Module installed", click **Configure**.

## Quick start

1. Paste your **API key** (developer section of [web.springedge.com](https://web.springedge.com)) and click **Save and refresh from SpringEdge**: you should see your credit balance.
2. Choose your **Sender header**, then **Save and refresh from SpringEdge** again to load your approved templates.
3. Add your own number under **Admin alert numbers**.
4. Under **Messages**, tick each event you want, pick its template and fill the blanks. Save.
5. Send a test from the bottom of the page, then check **Orders > SpringEdge SMS log**.

The full step-by-step guide, with a troubleshooting table and FAQ, is in **[docs/GUIDE.md](docs/GUIDE.md)**.

## Known limitations

- Multistore and multi-language back offices have not been tested.
- Delivery statuses arrive by themselves only when the shop address is public (the module does not send a callback address for `localhost`). **Refresh delivery status** works everywhere.
- The welcome SMS goes to customers created in the last 24 hours who save an address; older customers are not welcomed.

## Development

```
springedgesms/     the module (the zip's top folder must be springedgesms/)
tests/run.php      unit tests: PrestaShop stand-in classes (tests/stubs.php) and a local SpringEdge stand-in (tests/server.php)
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

The same run passes on PrestaShop 8.2 (`up.sh 8.2 8182`, `e2e.sh 8.2 8182`). CI runs `php -l` and the unit tests on PHP 7.4, 8.2 and 8.4.

## Support

- Email: [contact@springedge.com](mailto:contact@springedge.com)
- Bugs and feature requests: [GitHub issues](https://github.com/spring-edge/springedge-sms-prestashop/issues)
- Security issues: see [SECURITY.md](SECURITY.md)

## License

[Academic Free License 3.0](LICENSE) © Spring Edge

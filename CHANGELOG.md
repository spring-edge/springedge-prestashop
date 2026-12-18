# Changelog

## 0.1.0 (2026-12-15)

First release.

- SMS for any order status (custom statuses included), new-order alert to admin numbers, welcome SMS.
- Sender header and approved-template pickers from the SpringEdge API; template blanks filled from order fields.
- SMS log in the back office with delivery status, delivery callback and a **Refresh delivery status** button.
- Manual send from the order page; test send on the settings page.
- Unicode for Hindi and other languages; promotional headers limited to 9 AM to 9 PM India time.
- One retry on HTTP 429; a send is never repeated after a lost reply; each event sent once per order and number.
- Customer data export and delete hooks.
- Tested on PrestaShop 8.2.9 and 9.0.3.

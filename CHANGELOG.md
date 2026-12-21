# Changelog

## 0.2.0 (2026-12-20)

- **WhatsApp per message** (off by default; a 0.1 shop keeps sending exactly what it sent before): send by SMS, WhatsApp, WhatsApp with SMS only if WhatsApp refuses, or both.
- WhatsApp settings panel (Phone number ID, WABA ID) with **Save and check WhatsApp**, and a **Send a test WhatsApp** panel.
- Approved WhatsApp templates with values, header (text or an `https://` image/PDF link) and one value per button, using the same `{placeholders}` as SMS.
- WhatsApp rows in the SMS log (`wa_<event>`, no table change); **Refresh delivery status** also updates them.
- Idempotency key per event, order or customer and number, so a repeat is never sent or charged twice. SMS fallback only when WhatsApp certainly did not send; after an unclear answer nothing else is sent. No waiting in shop hooks.
- Bundles the SpringEdge WhatsApp PHP library (`lib/whatsapp`, curl or PHP streams).
- Tested on PrestaShop 8.2.9 and 9.0.3.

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

# SpringEdge Messaging for PrestaShop: setup guide

Send SMS and WhatsApp messages from your PrestaShop store through your SpringEdge account: a message when an order reaches a status you choose (paid, shipped, delivered, cancelled, your own statuses), an alert to you for every new order, and a welcome message for new customers. You install one module from the back office; WhatsApp is optional and covered in section 7.

Works with PrestaShop 8.1, 8.2 and 9.0. Tested on 8.2 and 9.0.

## What you can do
- Send a different message for each order status, including statuses you created yourself.
- Fill the blanks of your approved template from the order: customer name, order reference, total paid with currency, tracking number, carrier, shop name, order date.
- Get an SMS on your own phone for each new order.
- Welcome new customers.
- See every SMS in Orders > SpringEdge SMS log with its delivery status, and send a message again by hand from the order page.
- Hindi and other languages are sent as Unicode automatically.

## Before you start
- A SpringEdge account with SMS credits, an approved sender ID (DLT header) and approved DLT templates.
- Your SpringEdge API key (developer section of https://web.springedge.com).
- Your shop must be able to make outgoing HTTPS calls to web.springedge.com (most hosts allow it).

## 1. Install the module
1. In the back office open **Modules > Module Manager**.
2. Click **Upload a module** and choose the `springedgesms-<version>.zip` file from the [latest release](https://github.com/spring-edge/springedge-prestashop/releases/latest) (do not unzip it).
3. When it says "Module installed", click **Configure**.

## 2. Connect your account
1. Paste your **API key**.
2. Click **Save and refresh from SpringEdge**. You should see "Connected. Credit balance: ...".
3. Choose your **Sender header** from the list, then click **Save and refresh from SpringEdge** again. This loads your approved templates.
4. Enter your own mobile number(s) under **Admin alert numbers**, separated by commas.

Indian numbers can be typed in any usual form (98765 43210, +91 98765 43210). Other country codes: change **Default country code** only if most of your customers are outside India.

## 3. DLT templates: how the blanks work
SpringEdge delivers an SMS only if it matches a template you registered on DLT. A template looks like:

`Hello {#var#}, your order {#var#} has been shipped.`

Each `{#var#}` is a blank. In the module you pick the template and then fill each blank with fixed text or with a field from the order:

| Field | Filled with |
|---|---|
| `{firstname}` `{lastname}` | Customer name |
| `{reference}` | Order reference (for example XKBKNABJK) |
| `{total}` | Total paid with currency (INR 1234.50) |
| `{tracking_number}` | Tracking number of the order's carrier |
| `{carrier}` | Carrier name |
| `{shop_name}` | Shop name |
| `{order_date}` | Date the order was placed |
| `{status}` | Name of the status |

Everything outside the blanks is sent exactly as in the template, so it always matches. You cannot send text that is not one of your approved templates.

## 4. Set up the messages
Under **Messages** each line is one event:
- **New order alert to the admin numbers**
- **Welcome SMS when a customer registers**
- **Order status: ...** one line for every status of your shop, including your own.

For each line you want: tick it, pick the template, fill the blanks, and click **Save**. Lines that are not ticked send nothing.

Example for "Shipped" with the template `Hello {#var#}, your order {#var#} has been shipped.`: blank 1 = `{firstname}`, blank 2 = `{reference}`.

Notes:
- Each message is sent once per order and status. If an order goes back to a status it already had, no second SMS is sent.
- The customer's number is taken from the delivery address (mobile number first, then phone), otherwise from the invoice address. If there is none, nothing is sent and the log says why.
- The welcome SMS is sent when the customer saves their first address, because PrestaShop's sign-up form has no phone field. Customers who registered long ago are not welcomed when they add an address.
- Your shop does not wait for SpringEdge for long. If SpringEdge cannot be reached, the order and the status change still go through, and the SMS is logged as failed.

## 5. Send a test
At the bottom of the settings: enter your own number, pick a template, type the values of the blanks (one per line) and click **Save and send test**. This sends a real SMS and uses one credit.

## 6. Check delivery
Open **Orders > SpringEdge SMS log**. Each SMS shows its status:
- **AWAITED-DLR**: sent, waiting for the phone company's report.
- **DELIVRD**: delivered.
- Other codes (DNDNUMB, UNDELIV, EXPIRED, REJECTD, INVLD-NUM) mean the phone did not get it.
- **failed**: SpringEdge refused it; the Note column says why.
- **skipped**: not sent on purpose (no phone number, template not approved any more, promotional message outside 9 AM to 9 PM).
- **unknown**: SpringEdge did not answer. The SMS may have been sent, so the module never sends it again by itself. Check your SpringEdge reports.

Statuses fill in by themselves when your shop address is public. Click **Refresh delivery status** to ask SpringEdge about the latest waiting messages.

On any order page there is a **SpringEdge SMS** box: choose a message and click the button to send it to the customer now.

The log shows phone numbers partly hidden, and never stores the message text. Rows are deleted after the number of days you set (30 by default).

## 7. WhatsApp (optional, from version 0.2.0)
Your SpringEdge account must have WhatsApp turned on (same API key). Every message keeps going by SMS until you change it.
1. In **WhatsApp (optional)**, enter the **Phone number ID** and **WABA ID** (SpringEdge panel: WhatsApp > Connections) and click **Save and check WhatsApp**. You see your WhatsApp number and how many approved templates you have.
2. In **Messages**, change **Send by** for a row:
   - **WhatsApp**: WhatsApp only.
   - **WhatsApp, SMS if WhatsApp refuses**: the SMS goes only when WhatsApp did not send it (for example the number is not on WhatsApp). Never both.
   - **WhatsApp and SMS**: both.
3. Choose the **WhatsApp template**. Under it, type the values one per line, in the order of the template's variables (`{firstname}`, `{reference}` and the other fields work here too). If the template has a header, type its text or an `https://` link to the image or PDF. If it has buttons that end in a value (a link or a coupon code), type one value per line, in button order.
4. Save, then send yourself a test from **Send a test WhatsApp**.

WhatsApp messages appear in the SMS log as `wa_...` rows; **Refresh delivery status** updates them (sent, delivered, read, failed).

## If an SMS fails

| Message | Do this |
|---|---|
| Invalid template match | The template changed on DLT. Click Save and refresh, pick the template again |
| Invalid API key, or Invalid credentials | Check the key and that your credit balance is not zero |
| Invalid sender ID | Choose a header that is approved on your SpringEdge account |
| Insufficient funds | Top up credits. Sending is paused for 10 minutes after this error and starts again by itself, or when you save the key again |
| Rate limited (HTTP 429) | You sent too many in a minute. The module waits once and tries again, then pauses |
| Promotional message outside 9 AM to 9 PM | Promotional headers cannot send at night. Use a transactional header for order messages |
| Could not reach SpringEdge | Ask your host to allow outgoing HTTPS to web.springedge.com |
| Phone number is missing or invalid | Correct the number in the customer's address |

### If a WhatsApp message fails

| Problem | Do this |
|---|---|
| Phone number ID or WABA ID is wrong | Copy both again from the SpringEdge panel (WhatsApp > Connections), then **Save and check WhatsApp** |
| Template is not in the approved list | Click **Save and check WhatsApp** to load your approved templates again, then pick the template |
| A value is missing | Type one value per line for every variable of the template (and for every button that ends in a value) |
| The number is not on WhatsApp | Use **WhatsApp, SMS if WhatsApp refuses** so the customer gets an SMS instead |
| Status `unknown` | SpringEdge did not answer clearly (timeout or server error). Nothing else is sent, so the customer is never charged twice; click **Refresh delivery status** later |
| Could not read the WhatsApp templates | SpringEdge could not be reached. Orders still go through; check outgoing HTTPS to web.springedge.com |

## FAQ
**Does it cost anything?** The module is free. Each SMS uses credits from your SpringEdge account.

**Can I use my own order statuses?** Yes. They appear in the list as soon as you create them.

**Is my customers' data safe?** Only the phone number and the message text go to SpringEdge. The log keeps no message text. The module supports PrestaShop's customer data export and delete.

**Does it work with several shops (multistore)?** Settings are saved per shop when you pick a shop in the back office. This has not been tested.

**How do I remove it?** Modules > Module Manager > SpringEdge SMS > Uninstall. This deletes the settings and the SMS log.

Help: contact@springedge.com

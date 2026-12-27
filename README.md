# Order Alerts for WooCommerce

A WordPress plugin that tells you about every paid order and low stock, in Slack, Telegram or your own app.

![The settings page inside WooCommerce, after a test message](docs/settings.webp)

A message looks like this:

> **New order 1042: $56.00**
> 2 × Large mug
> Sara Khan, PK
> Note: Please wrap it as a gift.
> [Open the order](#order-alerts-for-woocommerce)

## Install it

1. Click **Code** at the top of this page, then **Download ZIP**
2. In WordPress, open **Plugins**, **Add**, **Upload plugin**, and choose the file
3. Switch it on, and click **Settings** beside its name
4. Fill in Slack, Telegram or your own app, and click **Save and send a test message**

You need WordPress 6.8, WooCommerce 10.0 and PHP 8.1, or newer.

## What it takes care of

Each point has a test.

- **The checkout stays fast.** Messages go out in the background. The customer never waits for Slack.
- **One message per order,** also when the status changes ten times.
- **Every way to pay.** A bank transfer counts when the money is there, not when the order comes in.
- **A service that is down.** It tries again after 1, 10 and 60 minutes. The other places do not get the message twice.
- **Customers who write strange things.** `<!channel>` in the order note is only text, and does not call your whole team.
- **Your own app can check the sender.** Each message has a signature, so your app can refuse false orders.

## For developers

Your own app gets this, for example in n8n:

```json
{
  "event": "order.paid",
  "text": "New order 1042: $56.00",
  "url": "https://shop.example.com/wp-admin/admin.php?page=wc-orders&action=edit&id=1042",
  "data": {
    "id": 1042,
    "number": "1042",
    "total": 56,
    "currency": "USD",
    "customer": "Sara Khan",
    "email": "sara@example.com",
    "country": "PK",
    "items": [{ "name": "Large mug", "quantity": 2 }]
  }
}
```

The header `X-Signature` is `sha256=` and the HMAC of the body with your secret.

```
order-alerts.php   starts the plugin
src/Alerts.php     decides what is worth an alert
src/Queue.php      sends in the background, and tries again
src/Message.php    writes the text
src/Channels/      Slack, Telegram and your own app
src/Settings.php   the page in WooCommerce
tests/             15 tests in a real shop
```

The tests run on every change in two new shops: the newest WordPress and WooCommerce, and the oldest ones that the plugin supports. Each time with both ways WooCommerce can save orders. In your own test shop:

```bash
wp eval-file wp-content/plugins/order-alerts/tests/run.php
```

## Need something else in your shop?

I build WooCommerce plugins, stores and automations.

**Muhammad Hammad**, full stack developer: [Fiverr](https://www.fiverr.com/hammadwebexpert) · [CodesKitchen](https://codeskitchen.com) · [more projects](https://github.com/MMHFS-Hub)

## License

[GPL 2.0](LICENSE) or newer, like WordPress.

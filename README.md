# Ghanti: order alerts for WooCommerce

A WordPress plugin that rings when it matters. Your own rules decide which orders reach your team in Slack, Telegram or your own app.

**[Try it in a real shop](https://mmhfs-hub.github.io/woocommerce-order-alerts/)**: WordPress, WooCommerce and this plugin run inside the page, with nothing to install.

[![Somebody orders, the bell rings and the phone shows the message. At night only a big order rings, and in the morning one message tells about the whole night](docs/ghanti.webp)](https://mmhfs-hub.github.io/woocommerce-order-alerts/)

> My own project, not on WordPress.org. Ghanti (گھنٹی) is Urdu for bell. The shop, its orders and its customers are made up.

## What it does

- **Rules like sentences.** "When an order is paid and the total is at least $150, tell Slack and Telegram, also at night." Conditions are the total, the country, the category, the way to pay, a first order, and a note from the customer
- **Your own words.** Each rule has its message. A line disappears when its fact is not known, so nobody reads "Note:" without a note
- **Try it before you save.** The page shows for how many of your last 50 orders a rule would have rung, and how the message looks
- **Quiet nights.** Alerts wait, and come as one message in the morning: "While you slept: 7 orders, $812.00". A rule for big orders can ring all the same
- **Quiet sales.** The first order rings at once. When a hundred more come in the same minute, they arrive as one message
- **Nothing gets lost.** All alerts are in a list, with the reason when one did not arrive, and a button to send it again
- Paid, failed, cancelled and refunded orders, and products that are almost sold out

![A rule in the settings: when an order from $150 comes from one of three countries, tell Slack and Telegram, also at night](docs/rules.webp)

## Install it

1. Click **Code** at the top of this page, then **Download ZIP**
2. In WordPress, open **Plugins**, **Add**, **Upload plugin**, and choose the file
3. Switch it on, and open **WooCommerce**, **Order alerts**
4. Fill in Slack, Telegram or your own app, and send a test message

You need WordPress 6.8, WooCommerce 10.0 and PHP 8.1, or newer.

## What makes it hard

**A whole shop in one page.** [WordPress Playground](https://wordpress.org/playground/) runs PHP in the browser. The page puts WooCommerce, the pottery and this plugin into it, catches every message on its way to Slack or Telegram, and shows it on the phone. See [`demo/`](demo).

**The checkout stays fast.** The order only writes a line into a table. A job in the background reads it, so the customer never waits for Slack.

**Two servers never send the same alert.** A job takes its lines with one single `UPDATE`. When a server stops in the middle, the lines are free again after 10 minutes. See [`src/Letters.php`](src/Letters.php).

**A service that is down.** It tries again after 1, 10 and 60 minutes, and only at the place that did not answer. When a new order gets through before that, it takes all the waiting ones with it. See [`src/Queue.php`](src/Queue.php).

**Night in every time zone.** The night goes over midnight and over the change to summer time, in the time zone of the shop.

**Customers who write strange things.** `<!channel>` in the order note does not call your whole team, and somebody who calls himself `{email}` does not get to see one. See [`src/Message.php`](src/Message.php).

**Secrets stay on the server.** The settings page only gets the last four signs of a token. Customer data goes only to addresses with https.

## For your own app

It gets this, for example in n8n:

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

When several alerts arrive together, the event is `many`, and `data.alerts` is a list of these. The header `X-Signature` is `sha256=` and the HMAC of the body with your secret, so your app can refuse false orders.

## The tests

36 tests run on every change in two new shops with a MySQL database: the newest WordPress and WooCommerce, and the oldest ones that the plugin supports. Each time with both ways WooCommerce can save orders. In your own test shop:

```bash
wp eval-file wp-content/plugins/order-alerts/tests/run.php
```

```
src/Alerts.php     listens to the shop and asks the rules
src/Rule.php       knows if an order fits
src/Rules.php      loads and saves them, and trusts nobody
src/Letters.php    the table with every alert
src/Queue.php      sends in the background, and tries again
src/Message.php    puts facts into words
src/Channels/      Slack, Telegram and your own app
src/Api.php        what the settings page talks to
assets/            the settings page
demo/              the shop you can try, with the bell and the phone
```

## License

[GPL 2.0](LICENSE) or newer, like WordPress.

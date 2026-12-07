# Morning Coffee — Laravel + Telegram Mini App

A Laravel 12 project for pickup orders. It includes the Morning Coffee menu in English and Khmer, S/M/L drink sizes, sweetness from 0% to 100% in 25% steps, cart, order history, a Telegram bot, and a password-protected admin dashboard for orders, menu items, posters, and promotions. Customers pay at pickup. The shop name, location, prices, and images are sample data.

## Run locally on Windows

Install **PHP 8.2 or newer** and **Composer 2**. Enable the Laravel PHP extensions, including cURL, DOM/XML, Fileinfo, Mbstring, OpenSSL, and PDO SQLite. Use `php --ini` to find the active configuration file if an extension is missing. You do not need Node.js or a separately installed database server.

Extract the ZIP. In PowerShell, open the folder containing `artisan` and run:

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
New-Item database/database.sqlite -ItemType File
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

On macOS or Linux use `cp .env.example .env` for the first command. Composer downloads the pinned PHP dependencies and requires internet access. Create an empty `database/database.sqlite` before migrating. On macOS or Linux, use `touch database/database.sqlite`.

Open **http://127.0.0.1:8000**. Try a drink, choose size and sweetness, select a pickup time, and place an order. Use the bottom **Order History** tab to see it. Local order history belongs to the browser session, and staff can still see stored orders using the commands below. Test orders are saved to the SQLite file.

## Connect your Telegram bot

1. In Telegram, open [@BotFather](https://t.me/BotFather). Run `/newbot` to create a bot and copy its token directly into your local `.env`.
2. For phone testing, start a public HTTPS tunnel that forwards to `http://127.0.0.1:8000`. For customer use, configure a permanent HTTPS Laravel host that serves the project's **public** directory and keeps the database on persistent storage. Laravel's local development server is for testing.
3. Set the variables below. Use the same HTTPS root URL for both URL fields, without adding `/telegram/webhook` yourself. Generate a separate random webhook secret with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-https-host.example
SESSION_SECURE_COOKIE=true
SHOP_LOCAL_CHECKOUT=false
TELEGRAM_BOT_TOKEN=your_bot_token
TELEGRAM_BOT_USERNAME=MorningCafe8Bot
TELEGRAM_WEBHOOK_SECRET=your_random_secret
TELEGRAM_MINI_APP_URL=https://your-https-host.example
```

4. Restart the local server after saving `.env`. In a second terminal in the project folder, run:

```sh
php artisan config:clear
php artisan telegram:webhook
php artisan telegram:webhook-info
```

5. Enable the Main Mini App in BotFather as described below, then send `/start` in your bot’s private chat to set up the controls. The left **Start / ចាប់ផ្តើម** button refreshes the bot’s welcome message and reply keyboard. The **Open App / បើកអេប** reply key opens the Main Mini App. Both controls follow the language selected in the Mini App. Complete a pickup order, then check the bot’s confirmation and send `/orders` to show recent orders. If Telegram confirmation delivery fails, the order stays in the database.
6. Keep the tunnel and local server running while testing. If the tunnel URL changes, update both URL variables, clear configuration, and register the webhook again.

The inline button opens the Telegram Mini App and the server verifies Telegram-signed launch data. The bottom **Shop** tab opens the menu, **Order History** shows the current account’s orders and statuses, and **Profile** shows the verified Telegram name, username, and shop join date. For returning customers, the join date uses their earliest recorded order or offers subscription when available. Orders belong either to a Telegram user or a local test browser session. Keep your bot token, webhook secret, and `.env` private.

### Open directly from a QR code

In **@BotFather**, choose the bot under **My Bots → Bot Settings → Configure Mini App** and enable its **Main Mini App** using the same HTTPS root as `TELEGRAM_MINI_APP_URL`. Share `https://t.me/MorningCafe8Bot?startapp` or the included `morning-cafe-mini-app-qr.png`. Telegram opens the shop from that link without a `/start` message. Telegram may prompt the customer for permission to receive order notifications at checkout.

### Use a private staff group

1. Create a private Telegram group with staff only and add the bot as an administrator. Give the Telegram administrator role to the staff who should accept orders, mark delivery, or queue promotions.
2. Send `/staffid` in the group as yourself. Set `TELEGRAM_ADMIN_CHAT_ID` in the server’s `.env` to the negative ID it returns.
3. Run `php artisan migrate` and `php artisan telegram:webhook` to enable the order buttons. Tap **Accept order** to notify the customer that the order is being prepared. Tap **Ready for pickup** when the order is ready to collect. After handing it to the customer, tap **Delivered** to finish the order. The web dashboard offers the same actions.
4. Send `/promotion Your offer text` or `/broadcast Your offer text` to preview a draft. Tap **Queue promotion** to send it through the existing promotion worker to customers who opted in with `/offers`.

## Open the admin dashboard

Create your admin login in the project terminal. The command asks for a password twice without printing it.

```sh
php artisan shop:admin your-email@example.com
```

Open **http://127.0.0.1:8000/admin** and sign in. On an HTTPS host, use your own domain with `/admin`.

- **Orders** shows pickup time, selected sizes and sweetness, totals, and current status. Click **Accept order**, then **Ready for pickup**. Click **Delivered** after handing it over. Telegram customers receive a message at each step and can check **Order History** or send `/orders` in Telegram.
- **Menu items → Import Excel** accepts the provided workbook for bulk product uploads.
- **Menu items** also lets you add or edit English and Khmer names, price, category, how a drink is served, and an optional JPG, PNG, or WebP poster. On the add or edit form, click **Add** and choose **Category** or **Serving** to create a bilingual option. Uncheck **Visible in the Mini App** to hide an item. Set PHP’s `upload_max_filesize` to at least `4M` and `post_max_size` above `4M` for full-size uploads, then restart the server.
- **Promotions** lets you draft a message, preview it, and queue a broadcast. Customers subscribe by sending `/offers` to your bot and leave with `/stopoffers`. A broadcast goes to the subscribers who were opted in when you queued it and were still subscribed when delivery began.

For local Telegram testing, run this in a second terminal to process queued promotions every minute:

```sh
php artisan schedule:work
```

To process a batch immediately, run `php artisan promotions:deliver`. On a production host, run Laravel’s `php artisan schedule:run` each minute via your scheduler. The promotion detail page shows queued, delivered, failed, and unsubscribed counts. Telegram rate limits pause a batch and leave remaining deliveries queued.

Use `php artisan shop:admin-password your-email@example.com` to reset an admin password. You can also manage orders from the terminal:

```sh
php artisan orders:list
php artisan orders:status ORD-20261206-0001 ready
```

## Customize the shop

- **Menu and pricing:** use **Admin → Menu items** to set separate S, M, and L prices for drinks or a single price for food. Older drinks use their existing price for S and M and the large-size surcharge from `config/shop.php` for L until you save custom prices. Orders retain the prices and product names recorded at checkout.
- **Shop name, branding, and address:** update `APP_NAME` in `.env` and the pickup address in `resources/views/shop.blade.php`. When renaming an existing installation, set `SESSION_COOKIE` to its previous cookie name to preserve browser sessions. Replace the sample address before accepting orders.
- **Images and styling:** upload menu posters from the admin dashboard. The included sample images are in `public/coffee-*.webp`; customer and admin styling use `public/style.css` and `public/admin.css`. Back up SQLite and `storage/app/private/menu-posters` together.
- **Bot replies:** `app/Http/Controllers/TelegramWebhookController.php` and `app/Http/Controllers/OrderController.php`.
- **Khmer font:** the app uses locally installed Krasar when available. To serve it to other devices, add licensed Krasar Regular and Bold webfonts as `public/fonts/Krasar-Regular.woff2` and `public/fonts/Krasar-Bold.woff2` (or use `.woff`).

[Laravel 12 documentation](https://laravel.com/docs/12.x) · [Telegram Mini Apps documentation](https://core.telegram.org/bots/webapps) · [Telegram Bot API](https://core.telegram.org/bots/api#setwebhook)

## Hosted ChatGPT Sites source

The Cloudflare Worker, D1 migrations, storefront assets, and tests are in `sites/morning-build`. This is the source for the [hosted shop](https://morningcofe.digital-lear-3677.chatgpt.site/).

In that folder, copy `.openai/hosting.example.json` to `.openai/hosting.json` and enter your Site project ID. Run `npm ci`, `npm run build`, then `npm test` with Node.js 22 or newer.

Configure `SHOP_URL` and `TELEGRAM_BOT_USERNAME` in the Site environment. Store `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, `TELEGRAM_ADMIN_CHAT_ID`, `ADMIN_EMAIL`, `ADMIN_PASSWORD_HASH`, and `ADMIN_SESSION_KEY` as hosted secrets.

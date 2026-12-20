# Update package: install notes (copy and replace)

Every path is relative to your project root (`booster/`) and mirrors your project exactly.

## 1. Files that REPLACE existing ones
- `admin/dashboard/index.php`
- `admin/deposit/index.php`
- `admin/order/index.php`
- `admin/reach/index.php`
- `admin/support/index.php`
- `admin/user/index.php`
- `auth/index.php`
- `components/admin/_layout_head.php`
- `components/client/_user_layout_head.php`
- `index.php`
- `server/api/deposit.php`
- `server/api/orders.php`
- `server/api/payment_account.php`
- `server/api/user_deposits.php`
- `server/api/users.php`
- `server/auth/admin.php`
- `server/auth/user.php`
- `server/connection.php`
- `user/dashboard/index.php`
- `user/deposit/history/index.php`
- `user/deposit/index.php`
- `user/order/index.php`
- `user/order/my-order/index.php`
- `user/order/order-details/index.php`
- `user/settings/index.php`
- `user/support/index.php`
- `user/support/list/index.php`

## 2. NEW files
- `admin/logs/index.php`
- `assets/js/marketplace.js`
- `assets/js/pager.js`
- `database/003_accounts_and_numbers.sql`
- `database/004_indexes.sql`
- `database/005_switch_numbers_to_smsman.sql`
- `database/006_currency.sql`
- `database/007_profit_tracking.sql`
- `docs/HOW_PROFIT_WORKS.md`
- `server/api/accounts.php`
- `server/api/admin_logs.php`
- `server/api/admin_marketplace.php`
- `server/api/admin_profit.php`
- `server/api/admin_rate.php`
- `server/api/numbers.php`
- `server/cron/expire_numbers.php`
- `server/cron/update_rate.php`
- `server/crypto.php`
- `server/currency.php`
- `server/log_reader.php`
- `server/logger.php`
- `server/marketplace.php`
- `server/numbers_lib.php`
- `server/paginate.php`
- `server/profit.php`
- `server/provider_balances.php`
- `server/smsman.php`
- `server/sujan.php`
- `storage/logs/.gitignore`
- `storage/logs/.htaccess`
- `user/accounts/index.php`
- `user/accounts/orders/index.php`
- `user/numbers/index.php`

Delete these if you installed an earlier package: `server/twilio.php`, `server/api/twilio_sms_webhook.php`, `server/cron/release_expired_numbers.php`.

## 3. Database (run in order; skip any you already ran)
1. `003_accounts_and_numbers.sql` (or `005_switch_numbers_to_smsman.sql` if you ran an older 003)
2. `004_indexes.sql` (ignore "Duplicate key name")
3. **`006_currency.sql`**: adds each customer's display currency and the settings table for the exchange-rate manager.
4. **`007_profit_tracking.sql`**: adds the stored gain columns to boosting, account and number orders, and fills in past orders (dollar gain exact, naira marked `~` as an estimate).

## 3b. Error log (new)
Everything that goes wrong is now written to `storage/logs/app-YYYY-MM-DD.log` (one JSON entry per line) and can be read in **Admin > Error Logs**. Each entry has:
- the time (and timezone), a short **ref** shared by that whole request, the level and the source (`sujan`, `smsman`, `accounts`, `numbers`, `currency`, `boosting`, `database`, `php` ...);
- the message and the **file and line** it came from;
- for supplier calls: the URL called, the **HTTP status, the response time and the raw answer** (for example the supplier's own HTML error page), with the SMS-Man or Sujan error code;
- for exceptions: the class, file, line and a short trace (a database error shows MySQL's exact message);
- the request (URL, who was signed in, IP) and, for errors, what the browser sent.
Passwords, tokens, API keys, `Authorization` headers and account credentials are masked before anything is written.

PHP warnings and notices, uncaught exceptions and fatal errors are captured automatically (the logger loads from `server/connection.php`). When something fails, the customer's message now ends with `(ref xxxxxxxx)`, and searching that ref in the viewer finds the exact entry. **Copy for support** on an entry gives plain text you can paste to me.

`.env` (all optional): `LOG_LEVEL=info` (use `debug` to also record every supplier call; metadata only, never account details), `LOG_KEEP_DAYS=30`, `LOG_DIR=` (see below).
The folder must be writable by the web server. `storage/logs/.htaccess` blocks web access on Apache, but XAMPP sometimes ignores `.htaccess`: **for a live site set `LOG_DIR` to a folder outside the web root** (for example `C:\xampp\booster-logs`).

## 4. `.env`
No new keys this round. Keep the Sujan and SMS-Man keys from before (`SMSMAN_USD_PER_UNIT` is still required before numbers can be sold).

## 5. Cron (optional but recommended)
```
0 3 * * * php /home/USER/boostyard.com/server/cron/update_rate.php      # exchange rate, once a day
* * * * * php /home/USER/boostyard.com/server/cron/expire_numbers.php   # number timeouts and refunds
```
Without the rate cron the rate still refreshes itself on the first page visit after 24 hours (at most one attempt per hour).

## 6. How currency works
- **Money is stored in USD** (wallet, prices, deposits). Customers see Naira or Dollars depending on **Settings > Display currency** (new customers default to Naira). Admin pages stay in USD.
- **One rate everywhere**: the field you already edit on the admin dashboard (`admin.usd_to_naria_rate`). Deposits, prices and displays all read it.
- **Daily auto-update**: fetched from open.er-api.com (backups: two currency-api mirrors), then `fetched + amount added`, rounded up to a multiple. Defaults: add 5, round up to 5, so a fetched 1,345 becomes 1,350. Change both on the admin dashboard under **Exchange rate**.
- **If the fetch fails** the current rate stays and the error is shown in that panel. A fetched rate that differs by more than 30% from the current one is not applied automatically (it is shown for you to check).
- **Manual edit**: type a rate in the pricing form on the admin dashboard and save. That pauses the daily update until you tick "Update the rate automatically" again. "Fetch now" applies a new rate immediately.
- Account and number prices are built in naira and rounded up to a clean amount (for example N9,100), so what customers see is exactly what is charged.
- Boosting pages, the wallet balance, My Orders, accounts and numbers all follow the customer's currency. The deposit form takes the amount in the customer's currency.

**Good to know:** because wallets are stored in dollars, a balance shown in Naira moves a little whenever the rate changes. Customers are told this on the settings page. Exchange APIs return the official bank rate; if you price at the street rate, raise the "add" amount or set the rate by hand.

## 7. Accounts: sold-out and the 502 errors
- Sold-out accounts are no longer listed (checked on the server and in the page), and a purchase is refused if stock ran out meanwhile.
- The 502s came from the supplier's separate `/pricing` call. Prices are now read from the product list you already load, `/pricing` is only a fallback, and the stock preview is optional (if it fails the customer can still buy by quantity).
- Customers now see a plain message instead of a bare 502. Admins also get the supplier's raw answer in the response.
- **To see exactly what Sujan returns for a product**, sign in as admin and open `/server/api/accounts.php?action=debug&product_id=53` (use the product id from the error). If something still fails, send me that output.

## 8. Virtual numbers: services no longer depend on a country
SMS-Man's service list is global, so `/user/numbers/` now shows **every service immediately**. Choosing a country then adds prices and availability: available services move to the top with a "Get number" button, the rest are greyed out as "Not available in this country". The price reader also accepts the other response shapes this kind of API uses, and an empty answer is never cached.

**If a country still shows nothing available**, sign in as admin and open `/server/api/numbers.php?action=debug&country_id=1` (use the country's id from the list). It shows SMS-Man's raw answer and what was read from it. Send me that output and I can match it exactly.

## 8b. SMS-Man audit against the full API docs
Checked each call against the complete docs. Matching: base URL, `token` on every call, `get-balance`, `limits`, `get-number` (request_id/number), `get-sms` (`sms_code`, and `wait_sms` as the waiting state), `set-status` (`close` after a code, `reject` to cancel), `get-prices` (country, then service, then cost/count), `countries`, `applications`. Fixed after the audit:
- **Clock bug (important):** a number's expiry was written with PHP's clock but checked with MySQL's clock. On XAMPP those can be in different timezones, which would make countdowns wrong or expire numbers instantly and refund them. Expiry is now written and checked only with the database clock.
- **Country 0:** the docs say `country_id=0` in `get-number` picks a *random* country, so id 0 is no longer offered (a customer who pays for a specific country must not get a random one).
- **Balance currency:** the docs do not say which currency `get-balance` is in. It is now shown using `SMSMAN_USD_PER_UNIT` (same unit as prices); until that is set it shows the raw figure without a currency symbol.
- **Errors:** the docs only list `wrong_token`, `wrong_status` and `wait_sms`, so provider-side problems (key, balance) are recognised from the message too, and are never shown to customers.
- Prices written with a decimal comma are accepted. If a country comes back empty, **admins now see SMS-Man's raw answer right under the service list** on `/user/numbers/`.

## 8c. Test checklist for the log
1. Open **Admin > Error Logs**. Trigger a failure (for example, open `/user/accounts/` with a wrong `SUJAN_API_KEY`) and confirm the entry appears with the HTTP status and the supplier's raw answer.
2. In the viewer try the level, source and search filters, expand an entry, and press **Copy for support**.
3. Confirm no secret appears in the log (search for part of your API key).

## 8d. Virtual numbers: the real SMS-Man answer (fix)
The admin diagnostic showed what `get-prices?country_id=N` really returns: a map keyed by **service id**, each value a price row (`cost`, `count`, `application_id`, `country_id`, `application` name). The docs show it keyed by country. The old reader first looked for a key equal to the country id, but service ids and country ids overlap (country 5 also has a service 5), so it read one service row as the whole country and found nothing: "0 prices read". The shape is now decided by looking at the data itself.
Also: service names are read from whichever field the `applications` list really uses (`name`, `title`, `application`, `label`), and if that list has no names they are learned from the price rows (which carry them), instead of showing ids such as "1000".
The prices in your screenshot (Telegram 1.50, WeChat 0.45) look like US dollars, so `SMSMAN_USD_PER_UNIT=1` is probably right. Compare one price on sms-man.com to be sure.
Verified end to end (real database, mock SMS-Man returning these shapes): browsing, prices rounded to a clean naira amount, buying, the code arriving, cancelling with a single refund, expiry by the cron with a single refund, and a late code being kept.

## 8e. Gain per order, profit settings and the write-up (new)
- **Gain column** on all three tabs of Admin > Orders: naira on top, dollars below, **saved when the order is placed and never converted again**. Each tab also has a *Total gain (stored)* card, and the dashboard has a *Gain so far* row.
- **Customers never see it.** The customer-facing order API now removes `sub_price` (your provider cost, which it used to expose) and every gain field.
- **Run `007_profit_tracking.sql`** to turn this on. Until then everything keeps working exactly as before (purchases fall back to the old insert, and the admin list shows the old estimate).
- **Units are now spelled out** on the dashboard: *Boosting gain per 1,000 units (US dollars)*, *Accounts markup (%)*, *Numbers markup (%)*, *Numbers minimum price (US dollars)*, each with its naira equivalent shown live. The accounts and numbers markups can now be edited there instead of in `.env` (`.env` stays as the fallback).
- **Read `docs/HOW_PROFIT_WORKS.md`** for the full explanation with worked examples. A shorter version is in the "How is the gain calculated?" panel on the Orders page.
- Tested end to end on a real database (36 checks): back-fill of past orders, all three purchase flows, the gain staying identical after a rate change, settings, customer privacy, and a database without the migration.

## 8f. "Virtual numbers are temporarily unavailable"
Customers see this plain message when SMS-Man refuses a purchase because of **our side**: a wrong key, or **not enough money in our SMS-Man account** (the usual cause). The customer is always refunded in full. To see the real reason:
- **Admin > Error Logs**, search the `ref` shown in the error. The entry has SMS-Man's exact answer, **our SMS-Man balance at that moment**, and the price of that number.
- While you are signed in as admin, the same detail appears right under the message on the page itself (customers never receive it).
- The dashboard's *Virtual numbers balance* box now shows a red "Empty: top up to keep selling" when a provider balance is zero. Top up SMS-Man, then retry.

## 9. Test checklist
1. Run `006_currency.sql`. Admin dashboard: the **Exchange rate** panel shows the rate. Press **Fetch now** and confirm it applies the amount added and rounding.
2. Switch the exchange fetch off (untick auto, save), edit the rate in the pricing form, and confirm it stays after a refresh.
3. Customer: Settings > Display currency. Switch between Naira and Dollar and confirm prices, wallet, accounts, numbers, boosting and My Orders all change together.
4. `/user/accounts/`: no sold-out items. Open a product, buy 1 with a small wallet.
5. Deposit as a Naira customer: type a naira amount, confirm the payment step shows it.

## 10. Still to replace (placeholders)
Landing stats and testimonials, the footer address, Privacy and Terms links, and `auth/terms_conditions.html` (linked from sign-up, missing).

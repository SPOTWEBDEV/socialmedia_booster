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
- `components/client/_user_layout_head.php`
- `index.php`
- `server/api/deposit.php`
- `server/api/orders.php`
- `server/api/payment_account.php`
- `server/api/user_deposits.php`
- `server/api/users.php`
- `server/auth/admin.php`
- `server/auth/user.php`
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
- `assets/js/marketplace.js`
- `assets/js/pager.js`
- `database/003_accounts_and_numbers.sql`
- `database/004_indexes.sql`
- `database/005_switch_numbers_to_smsman.sql`
- `database/006_currency.sql`
- `server/api/accounts.php`
- `server/api/admin_marketplace.php`
- `server/api/admin_rate.php`
- `server/api/numbers.php`
- `server/cron/expire_numbers.php`
- `server/cron/update_rate.php`
- `server/crypto.php`
- `server/currency.php`
- `server/marketplace.php`
- `server/numbers_lib.php`
- `server/paginate.php`
- `server/provider_balances.php`
- `server/smsman.php`
- `server/sujan.php`
- `user/accounts/index.php`
- `user/accounts/orders/index.php`
- `user/numbers/index.php`

Delete these if you installed an earlier package: `server/twilio.php`, `server/api/twilio_sms_webhook.php`, `server/cron/release_expired_numbers.php`.

## 3. Database (run in order; skip any you already ran)
1. `003_accounts_and_numbers.sql` (or `005_switch_numbers_to_smsman.sql` if you ran an older 003)
2. `004_indexes.sql` (ignore "Duplicate key name")
3. **`006_currency.sql`**: adds each customer's display currency and the settings table for the exchange-rate manager.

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

## 8. Test checklist
1. Run `006_currency.sql`. Admin dashboard: the **Exchange rate** panel shows the rate. Press **Fetch now** and confirm it applies the amount added and rounding.
2. Switch the exchange fetch off (untick auto, save), edit the rate in the pricing form, and confirm it stays after a refresh.
3. Customer: Settings > Display currency. Switch between Naira and Dollar and confirm prices, wallet, accounts, numbers, boosting and My Orders all change together.
4. `/user/accounts/`: no sold-out items. Open a product, buy 1 with a small wallet.
5. Deposit as a Naira customer: type a naira amount, confirm the payment step shows it.

## 9. Still to replace (placeholders)
Landing stats and testimonials, the footer address, Privacy and Terms links, and `auth/terms_conditions.html` (linked from sign-up, missing).

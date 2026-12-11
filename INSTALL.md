# Update package: install notes (copy and replace)

Every path is relative to your project root (`booster/`) and mirrors your project exactly.

## 1. Files that REPLACE existing ones
| File | What changed |
|---|---|
| `admin/dashboard/index.php` | Three provider-balance boxes; new Accounts & numbers row |
| `admin/deposit/index.php` | Paged (25) with server-side search/filter and real totals |
| `admin/order/index.php` | Tabs (Boosts / Accounts / Numbers); all three paged on the server |
| `admin/reach/index.php` | Now uses the admin layout (sidebar + top bar); paged (50), selection kept across pages |
| `admin/support/index.php` | Paged (25); search/status/source filters run in SQL |
| `admin/user/index.php` | Paged (25) with server-side search/filter and real totals |
| `auth/index.php` | Login / register redesigned to match the landing page |
| `components/client/_user_layout_head.php` | Sidebar: "New Order" is now "Boosting"; adds Buy Accounts and Virtual Numbers |
| `index.php` | Landing page redesign + new copy |
| `server/api/deposit.php` | SECURITY + paging: admin/user gates, user id from session, paged |
| `server/api/orders.php` | SECURITY + paging: every action needs login, paged, one status call per page |
| `server/api/payment_account.php` | Admin only, capped at 100 rows |
| `server/api/user_deposits.php` | Capped at 50 rows |
| `server/api/users.php` | SECURITY + paging: admin only, no password/otp columns, paged |
| `server/auth/admin.php` | SECURITY: stops the request for signed-out visitors (it used to keep running) |
| `user/dashboard/index.php` | New stat cards + quick actions; counts use COUNT(*); recent orders paged (10) |
| `user/deposit/history/index.php` | Paged (20) with server-side search |
| `user/order/my-order/index.php` | Tabs (Boosts / Accounts / Numbers); paged; sidebar highlight fixed |
| `user/support/index.php` | Tickets paged (15 per page) |
| `user/support/list/index.php` | Query capped at 100 (old page, not linked anywhere) |

## 2. NEW files (nothing to overwrite)
- `assets/js/marketplace.js`
- `assets/js/pager.js`
- `database/003_accounts_and_numbers.sql`
- `database/004_indexes.sql`
- `server/api/accounts.php`
- `server/api/admin_marketplace.php`
- `server/api/numbers.php`
- `server/api/twilio_sms_webhook.php`
- `server/cron/release_expired_numbers.php`
- `server/crypto.php`
- `server/marketplace.php`
- `server/paginate.php`
- `server/provider_balances.php`
- `server/sujan.php`
- `server/twilio.php`
- `user/accounts/index.php`
- `user/accounts/orders/index.php`
- `user/numbers/index.php`

## 3. Database (run once, in order)
1. `database/003_accounts_and_numbers.sql` (accounts + numbers tables)
2. `database/004_indexes.sql` (speeds up the paged lists; "Duplicate key name" errors are safe to ignore)

## 4. `.env` (add; not included because it holds your secrets)
```
SUJAN_API_KEY=rs_your_secret_key_here
SUJAN_BASE_URL=https://api.sujanlogsmarketplace.com/v1
NGN_PER_USD=1600              # fallback only; the rate set in Admin Dashboard is used first
ACCOUNT_MARKUP_PERCENT=30

TWILIO_ACCOUNT_SID=ACxxxxxxxx
TWILIO_AUTH_TOKEN=xxxxxxxx
NUMBER_COUNTRIES=US,CA,GB
NUMBER_PRICE_USD=2.00
NUMBER_RENTAL_HOURS=24
NUMBER_MAX_ACTIVE=5

# php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
DATA_ENC_KEY=
```
APP_URL must be public HTTPS with a trailing slash so Twilio can reach the SMS webhook.

## 5. Cron (every 5 minutes)
```
*/5 * * * * php /home/USER/boostyard.com/server/cron/release_expired_numbers.php
```

## 6. How the limits work now
- Every list is paged on the server: default 20-25 rows, hard maximum 100 per request.
- Search (and the status filter where the database holds the status) runs in SQL, so it covers every page, not just the one on screen.
- Totals on the admin Users / Deposits / Support pages are counted by the database, not by adding up the rows on screen.
- Boost order status comes live from your provider, so on the Orders pages the "Completed" and "Processing" cards and the status filter describe the current page. Total and revenue cover every order.
- Provider balances on the admin dashboard are cached for 60 seconds with short timeouts.

## 7. Security fixes included (please keep them)
Before this update, these were reachable without logging in:
- `server/api/users.php` returned every user row including password hashes and OTPs.
- `server/api/orders.php` let anyone update or delete orders and read any customer's orders.
- `server/api/deposit.php` listed every deposit and any user's deposits.
- `server/auth/admin.php` redirected signed-out visitors but did not stop the script, so admin endpoints such as deposit approval still ran.
All of these now require the right login. If anyone could have reached them, consider rotating user passwords and API keys.

## 8. Test checklist
1. Open `/server/api/users.php` while signed out: expect a 401 JSON message, not user data.
2. Admin: Users, Orders, Deposits, Support, Email Campaign each show a pager and search across pages. Email Campaign now has the sidebar.
3. Admin dashboard shows three provider-balance boxes (a box says "Unavailable" if its API keys are not set).
4. Customer: sidebar says "Boosting"; dashboard shows quick actions; My Orders tabs work; sign-in and sign-up match the landing page.
5. Rent a number and buy an account with a small wallet, as in the earlier notes.

## 9. Placeholders still to replace
Landing stats and testimonials, the footer address, and the Privacy / Terms links. `auth/terms_conditions.html` (linked from sign-up) does not exist in your project, so that link currently 404s.

# Unirw CJ Dropshipping Store — Render + PHP + TiDB Cloud

PHP 8.3 / Apache storefront deployed as a Docker web service on Render. TiDB Cloud Starter is the MySQL-compatible database. Paystack handles customer payments and CJ Dropshipping handles product sourcing and fulfilment.

## Deploy on Render

1. In Render, open the `unirw-dropship-shop` web service and confirm it deploys this repository's `main` branch with **Docker** as the runtime.
2. Keep the service as a **Web Service**. Render supplies the `PORT` environment variable; the Docker command configures Apache to listen on that port (default 10000).
3. Add the environment variables listed below in Render. Do not put secrets in GitHub.
4. Deploy the latest commit. Check Render Events and Logs if the deploy fails.

## TiDB Cloud Starter database

Create a dedicated TiDB database named `cj_dropshipping` in the `cjdropshipping-db` cluster. In TiDB Cloud, choose **Connect** and copy the exact public endpoint host and full username shown for your cluster.

Set these Render environment variables:

| Key | Value |
|---|---|
| `DB_HOST` | TiDB Connect HOST |
| `DB_PORT` | `4000` |
| `DB_NAME` | `cj_dropshipping` |
| `DB_USER` | TiDB Connect USERNAME, including its suffix |
| `DB_PASS` | The password set for this TiDB cluster |
| `DB_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` |

The Docker image installs the operating-system CA certificates. PDO MySQL uses this CA bundle and verifies the TiDB server certificate; TLS verification is not disabled. If you use a different CA file, make it available in the image and set `DB_SSL_CA` to that file's path.

The database username and password are secrets. Never commit them to GitHub or paste them into public issue reports.

## Initialize the database

For this new, empty database, open TiDB Cloud SQL Editor, select `cj_dropshipping`, and execute the complete contents of `schema.sql` once. This creates the users, products, orders and order_items tables.

Do **not** run `migration-paystack-cj.sql` on this fresh database: it is only for an older store database that already has the original `orders` table. Do not run the migration after running the new schema; the new schema already includes the Paystack and CJ columns.

## Render environment variables

Required database variables: `DB_HOST`, `DB_PORT=4000`, `DB_NAME=cj_dropshipping`, `DB_USER`, `DB_PASS`, and `DB_SSL_CA=/etc/ssl/certs/ca-certificates.crt`.

Store settings: `APP_URL` must be the full HTTPS Render URL (no trailing slash), `STORE_NAME`, `STORE_CURRENCY=USD`.

Payments: `PAYSTACK_CURRENCY`, `PAYSTACK_SECRET_KEY`, and `PAYSTACK_WEBHOOK_SECRET`. Start with Paystack test credentials. Confirm that your Paystack account is enabled for the selected currency before accepting live payments.

CJ: `CJ_API_KEY`, optional `CJ_PLATFORM_TOKEN`, `CJ_DEFAULT_FROM_COUNTRY_CODE` (the origin country with available stock for the products), and `DEFAULT_MARKUP_PERCENT`.

Admin setup: `ADMIN_SETUP_KEY` must be a long, random secret. Use it once to create the first admin, then remove `ADMIN_SETUP_KEY` from Render.

## Paystack webhook

Set the Paystack webhook URL to `https://YOUR-RENDER-SERVICE/paystack-webhook.php`. Configure the webhook secret required by the current Paystack dashboard. The callback verifies the transaction with Paystack before marking the order paid; the webhook provides a second server-side notification path.

## CJ product import and fulfilment

1. Create a CJ API key and add it to Render as `CJ_API_KEY`.
2. Sign in as admin and open **Import products from CJ**.
3. Search by CJ PID, product SKU or variant SKU; import the exact variant.
4. Review supplier cost, retail price, product details and stock before publishing.
5. At checkout, the store requests a CJ freight quote for the destination and cart. The selected shipping cost is included in the Paystack amount.
6. After verified payment, an admin can submit the order to CJ. CJ creates the order unpaid (`payType=3`); sign in to CJ to review and pay/confirm it.

## Important operating limits

- Freight quotes, product prices and stock can change between checkout and fulfilment. Recheck the order in CJ before paying.
- CJ order submission does not automatically debit your CJ wallet, synchronize stock, or poll tracking status.
- Supplier prices and freight quotes are treated as USD. Do not change currencies without implementing and testing a reliable exchange-rate conversion process.
- Configure customer support, refunds/returns, tax and duty disclosures, privacy policy, backups and monitoring before live sales.
- Test registration, login, cart, checkout, Paystack callback/webhook and admin fulfilment using test credentials before launch.


## Refer & Earn rewards

The database connection automatically creates the referral tables. Customers can open `referral.php` to generate a unique invitation link. A referred customer must register through that link and complete their first successful Paystack NGN order. The inviter receives ₦1,000 referral credit and the new customer receives ₦500 referral credit. Rewards are recorded once per qualifying order and displayed in each customer's referral dashboard. These credits are tracked in the referral ledger; applying them as checkout discounts is not enabled in this release.

## Customer email verification

New customer registrations are inactive until the email address is verified. Verification links expire after 24 hours; customers can request another link from `resend-verification.php`. Existing accounts are kept verified during the database migration so current customers are not locked out.

Configure authenticated SMTP in Render Environment:

| Variable | Example / purpose |
|---|---|
| `SMTP_HOST` | Your email provider's SMTP server |
| `SMTP_PORT` | `587` for STARTTLS, or `465` for implicit SSL |
| `SMTP_USERNAME` | Full SMTP mailbox/login |
| `SMTP_PASSWORD` | SMTP app password or mailbox password |
| `SMTP_FROM_EMAIL` | Verified sender email address |
| `SMTP_FROM_NAME` | `Unirw Dropship Shop` |
| `SMTP_ENCRYPTION` | `tls` for port 587, or `ssl` for port 465 |

Use the SMTP host, port and app password supplied by your email provider. Do not put SMTP credentials in GitHub. Registration can be completed while mail delivery is unavailable, but the customer cannot sign in until they receive and use a valid verification link.

## Password reset and password visibility

The sign-in page includes a "Forgot password?" link. Customers receive a one-hour password-reset link by the same authenticated SMTP configuration used for email verification. Reset tokens are stored as SHA-256 hashes and are single-use. Registration requires matching password and confirmation fields; registration and sign-in include show-password controls.

No additional Render environment variables are needed beyond the SMTP variables listed above.

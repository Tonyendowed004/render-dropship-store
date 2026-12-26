# Unirw CJ Dropshipping Store — PHP + MySQL

This branch adds a Paystack checkout and CJ Dropshipping API integration to the existing PHP/MySQL storefront. Existing registration, login, cart, order history and admin product management are retained.

## Integration included
- Paystack transaction initialization from the server, unique order references, callback verification and signed webhook verification.
- Payment verification checks successful status, exact amount, reference and currency before marking an order paid.
- CJ API v2 authentication and product detail/variant import by PID, product SKU or variant SKU.
- Imported variants are saved with CJ VID, supplier cost, SKU, image and a configurable suggested retail markup.
- Admin can submit verified paid orders to CJ with the exact logistics service and origin country selected for that destination.
- CJ submission uses payType=3: it creates the CJ order but does not debit CJ balance. Review and pay/confirm the order in your CJ account.

## Required database migration
For an existing database, run this once before deploying:
```sql
ALTER TABLE orders ADD COLUMN payment_reference VARCHAR(100) NULL UNIQUE;
ALTER TABLE orders MODIFY fulfilment_status ENUM('awaiting_payment','needs_logistics','pending','submitted','failed','shipped','delivered','cancelled') NOT NULL DEFAULT 'awaiting_payment';
```
For a new database, run the updated `schema.sql`.

## Render environment variables
Set DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, APP_URL, STORE_NAME, STORE_CURRENCY=USD, PAYSTACK_CURRENCY=USD, PAYSTACK_SECRET_KEY, PAYSTACK_WEBHOOK_SECRET, CJ_API_KEY, DEFAULT_MARKUP_PERCENT and ADMIN_SETUP_KEY. Do not add secrets to GitHub. Set Paystack test keys first; switch to live keys only after successful end-to-end testing. USD payments are listed by Paystack for eligible Nigerian integrations; confirm USD is enabled on your Paystack account.

## Paystack webhook
Configure the HTTPS webhook URL as `https://YOUR-SERVICE/paystack-webhook.php` and enable charge.success. Configure the current webhook signing secret (whsec_) from Paystack. The endpoint also supports the legacy X-Paystack-Signature while migrating.

## CJ setup and fulfilment
1. Create a CJ API key in your CJ account.
2. Add CJ_API_KEY to Render. CJ_PLATFORM_TOKEN is optional unless CJ requires it for your account.
3. Open Admin > Import products from CJ. Search with a CJ PID or product/variant SKU and import the required variant.
4. Confirm product cost, retail price, availability and destination shipping before publishing.
5. After a customer payment is verified, open Admin and select Submit to CJ for that order. Enter the exact logistics name and origin country code available for that destination in your CJ account.
6. The order is created in CJ unpaid (payType=3). Sign in to CJ, review shipping/freight and pay/confirm it from your CJ balance. This is intentional: the store does not assume a shipping method or spend CJ wallet funds without review.

## Important production notes
- Paystack only supports the currencies and account markets enabled for your merchant profile. This build defaults to USD; configure PAYSTACK_CURRENCY and STORE_CURRENCY consistently. Product supplier costs from CJ are USD. Do not use NGN retail prices with USD cost/profit figures without implementing and maintaining a live FX conversion.
- Shipping is destination- and product-dependent. Do not promise a universal delivery price or shipping time. Select a valid CJ logistics service per paid order.
- Product search imports exact variants; inventory should be rechecked in CJ before fulfilment. This starter does not yet run background stock sync or automatic CJ tracking polling.
- Test on Paystack test mode and CJ sandbox where available. Never place a real customer order until payment, shipping, refund, duties/taxes, privacy and returns policies have been checked.

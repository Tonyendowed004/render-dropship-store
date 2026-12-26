# Unirw CJ Dropshipping Store — PHP + MySQL

This branch adds Paystack checkout and CJ Dropshipping API integration to the existing PHP/MySQL storefront. Customer registration, login, cart, order history and admin product management remain.

## Features added
- Secure server-side Paystack transaction initialization, unique references, callback verification and signed webhook validation.
- Exact amount, currency, reference and successful payment verification before marking an order paid.
- CJ API v2 authentication and product detail/variant import by PID, product SKU or variant SKU.
- CJ freight calculation during checkout; the customer chooses an available CJ shipping method and pays the quoted shipping fee with the product total.
- Paid orders are available in Admin for CJ order submission using the exact quoted carrier and shipping origin. Submission uses CJ payType=3 and creates the CJ order unpaid; the merchant reviews and pays/confirm it in CJ.

## Existing database migration
Run `migration-paystack-cj.sql` once on the existing MySQL database before deploying. For a new database, run the updated `schema.sql`.

## Render environment
Set DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, APP_URL (full HTTPS URL), STORE_NAME, STORE_CURRENCY=USD, PAYSTACK_CURRENCY=USD, PAYSTACK_SECRET_KEY, PAYSTACK_WEBHOOK_SECRET, CJ_API_KEY, CJ_DEFAULT_FROM_COUNTRY_CODE (a stock-origin country valid for the CJ products, commonly CN), DEFAULT_MARKUP_PERCENT and ADMIN_SETUP_KEY. Do not commit credentials. Use Paystack test keys until testing is complete. Confirm USD payments are enabled for your Nigerian Paystack account before launch.

## Paystack webhook
Set webhook URL to `https://YOUR-SERVICE/paystack-webhook.php` and enable `charge.success`. Configure the current webhook signing secret (whsec_) from Paystack. The handler also supports legacy X-Paystack-Signature during migration.

## CJ setup and fulfilment
1. Create a CJ API key in your CJ account and add it to Render.
2. Set CJ_DEFAULT_FROM_COUNTRY_CODE to an origin country that has stock for the products you import.
3. Open Admin > Import products from CJ. Search by PID, product SKU or variant SKU, then import the exact variant.
4. Check supplier cost, retail price, inventory and product details before publishing.
5. During checkout, the store requests CJ shipping quotes for the destination and cart. The customer selects a method; its quote is added to Paystack checkout.
6. After payment verification, open Admin and select Submit to CJ. The store submits the order using the selected logistics service. CJ creates it unpaid (payType=3); sign in to CJ to review the order and pay/confirm it from your CJ balance.

## Production limitations / checks
- CJ freight quotes are live estimates. Confirm the selected origin and service remain valid when submitting; stock and shipping availability can change.
- Supplier costs and freight quotes are USD. Keep storefront and Paystack currency set to USD unless you add a maintained FX conversion layer. Paystack lists USD as available for eligible Nigerian accounts; account activation and settlement settings must be confirmed with Paystack.
- The store does not yet automatically pay CJ from your CJ wallet, poll CJ tracking, or sync stock on a schedule. CJ order submission is an admin action after payment.
- Configure refunds, returns, duties/tax disclosures, privacy policy, customer support, monitoring and backups before live sales. Test with Paystack test mode and CJ sandbox where available.

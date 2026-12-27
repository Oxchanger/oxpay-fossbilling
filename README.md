# OxPay Crypto Payment Gateway for FOSSBilling 0.6+

Accept global cryptocurrency payments — **USDT (TRC-20, TON, BEP-20, Polygon, Arbitrum, ERC-20), USDC, TON, SOL, BTC**, and more — natively in **FOSSBilling 0.6+** via **OxPay by OxWallet / OxLabs**.

Formatted to comply with the official **FOSSBilling Extension Directory** specification (`manifest.json` + `Payment_Adapter_OxPay`).

- **Website:** https://oxwallet.app/oxpay
- **Repository:** https://github.com/Oxchanger/oxpay-fossbilling
- **License:** MIT

## Features

- Native `Payment_Adapter_OxPay` implementing `FOSSBilling\InjectionAwareInterface`
- Extension Directory compliant `manifest.json`
- Supports Non-Custodial (Direct to Merchant Wallet) and Custodial (OxPay Merchant Vault) modes
- Strict HMAC-SHA256 webhook verification (`X-OxPay-Timestamp` + `.` + raw body, compared with `hash_equals`)
- Idempotent invoice settlement and duplicate transaction protection
- Handles `webhook.test`, `PAID`, `OVERPAID`, `PARTIALLY_PAID`, `EXPIRED`, and `FAILED` events
- Includes `getInvoice()` helper for `GET /v1/pay/invoices/{invoiceCode}`

## Requirements

- FOSSBilling 0.6.0 or newer
- PHP 8.1+ with `curl` and `json` extensions
- An OxPay merchant account at [oxwallet.app/oxpay](https://oxwallet.app/oxpay)

## Installation

### Manual Installation
1. Copy `OxPay.php` into your FOSSBilling directory:
   ```
   library/Payment/Adapter/OxPay.php
   ```
2. Log into the FOSSBilling Admin Panel and go to **System -> Payment Gateways -> New Payment Gateway**.
3. Install and enable **OxPay**.
4. Configure:
   - **OxPay API Base URL:** `https://oxwallet.app`
   - **OxPay API Key:** Your `oxp_live_...` or `oxp_test_...` API key
   - **Webhook Secret:** Your HMAC-SHA256 webhook secret
   - **Custody Mode:** Store Default, Non-Custodial, or Custodial
5. Copy the FOSSBilling IPN callback URL shown in the gateway settings (typically `https://your-domain.com/ipn.php?gateway_id=<ID>`) and paste it into your OxPay Merchant Dashboard webhook settings.
6. Test the webhook from OxPay to confirm `{"ok": true, "message": "OxPay FOSSBilling webhook verified"}`.

<!-- oxpay-seo-links-v1 -->
## Merchant Resources & Comparisons

- **Simple Flat Pricing (0% Direct Non-Custodial, 0.5% flat Vault):** [OxPay Merchant Hub](https://oxwallet.app/oxpay?utm_source=github&utm_campaign=plugin_fossbilling)
- **Migrating from Custodial Gateways:** [OxPay vs Cryptomus & NOWPayments (No-KYC Comparison)](https://oxwallet.app/cryptomus-alternative?utm_source=github&utm_campaign=plugin_fossbilling)
- **No-Code Invoices & Telegram Billing:** [Hosted Crypto Payment Links (`/paylink`)](https://oxwallet.app/crypto-payment-links?utm_source=github&utm_campaign=plugin_fossbilling)
- **Instant Multi-Chain Swaps (USDT, BTC, XMR, TON, SOL):** [No-KYC Crypto Swap](https://oxwallet.app/no-kyc-crypto-swap?utm_source=github&utm_campaign=plugin_fossbilling)
- **All 25 Official MIT Plugins:** [Oxchanger/oxpay-plugins](https://github.com/Oxchanger/oxpay-plugins)

## License

Released under the [MIT License](LICENSE). Copyright (c) 2026 OxWallet / OxLabs.

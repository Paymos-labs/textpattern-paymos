# pmo_paymos — Paymos Crypto Payments for Textpattern CMS 4.8+

Zero-dependency PHP 8.1+ plugin for **Textpattern CMS 4.8+** that connects your Textpattern site to [Paymos](https://paymos.io), a custodial crypto payment processor with unified double-entry merchant balances per asset.

## Features

- **Zero external dependencies**: Pure PHP 8.1+ standard library (`hash`, `hash_hmac`, `hash_equals`, `zlib`, `curl` with native `stream_context_create` fallback). No Composer install step required on your Textpattern server.
- **Zero namespace pollution**: Every class (`PmoPaymos*`) and function (`pmo_paymos_*`) is scoped strictly under the `pmo` Textpattern plugin prefix.
- **Supported assets & networks**:
  - **4 stablecoins** (`USDT`, `USDC`, `USD1`, `DAI` — 2 invoice decimal places) and **1 gold-backed asset** (`XAUT` — 6 invoice decimal places).
  - **13 mainnet deposit networks** (`TRC20`, `ERC20`, `BEP20`, `POLYGON`, `ARBITRUM`, `OPTIMISM`, `BASE`, `TON`, `AVAX`, `SOL`, `NEAR`, `SUI`, `PLASMA`) and **11 withdrawal networks** (`NEAR` and `SUI` are deposit-only).
  - **45 ISO 4217 fiat pricing currencies** (4 zero-decimal: `JPY`, `KRW`, `VND`, `CLP`; 2 three-decimal: `BHD`, `KWD`; 39 two-decimal).
- **Safe Textpattern checkout tags**:
  - `<txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX" />`
  - `<txp:pmo_paymos_button url="https://checkout.paymos.io/invoice/inv_74BPZFhr9qy9Uz2fbRkdJX" label="Pay 25 USD" class="cta-primary" />`
  - `<txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX">Pay with Crypto</txp:pmo_paymos_button>`
  - `<txp:pmo_paymos_style />`
  - Every URL is strictly verified against `https://checkout.paymos.io/invoice/{id}` and `https://pay.paymos.io/i/{id}` (`^[A-Za-z0-9_-]{1,128}$`) and HTML-escaped before rendering.
- **Canonical Merchant API signing**:
  - Uses the single shared API host `https://api.paymos.io` for both **Sandbox** (`pk_test_*` / `rk_test_*`) and **Production** (`pk_live_*` / `rk_live_*`).
  - Signs requests with `Authorization: HMAC-SHA256 {api_key}:{base64_signature}` and `X-Request-Timestamp: {unix_seconds}` (empty body hashes to `""`).
  - Supports `GET /v1/time`, `POST /v1/invoices`, `GET /v1/invoices`, `GET /v1/invoices/{id}`, `POST /v1/invoices/{id}/cancel` (with required JSON `{"reason": "..."}`), `POST /v1/invoices/{id}/confirm-payment` (with required JSON `{"currency": "...", "network": "..."}`), `POST /v1/refunds`, and `GET /v1/balances` (top-level balance list).
- **Hardened webhook receiver**:
  - Uses plugin load order `4` with two-phase `pretext` handling: at `pre=1`, matched webhook paths set `$GLOBALS['pretext']['feed'] = 'pmo_paymos'` and return without exiting so Textpattern skips `handle_lastmod()` (`Last-Modified`/`ETag`/`304`) while still loading regular `order = 5..9` companion plugins; at `pre=0` (post-plugin-load), `pmo_paymos_webhook_dispatch` verifies the request, invokes `callback_event('pmo_paymos.webhook', ...)`, defensively removes any `Last-Modified`/`ETag` headers, emits the HTTP response, and exits.
  - Validates RFC 9112 framing (`Content-Length` / `Transfer-Encoding`), `Content-Type: application/json`, and 1 MiB body limit before reading `php://input`.
  - Verifies raw UTF-8 request bytes against `X-Webhook-Signature` (`t={unix},v1={64-lower-hex}`) in constant time across primary and optional previous rotation secrets without early exit.
  - Emits RFC 9457 `ProblemDetails` (`application/problem+json; charset=utf-8`, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store`) with zero exception, stack trace, or secret leakage.
- **Hardened Admin Options panel**:
  - Registered under **Admin → Plugins → pmo_paymos → Options** (`plugin_prefs.pmo_paymos`), restricted to Publisher privilege (`1`) with Textpattern CSRF `bouncer()` verification.
  - Stores secrets in `PREF_HIDDEN` preferences and never echoes stored secrets back into HTML inputs.
  - Ships with embedded English (`en`), German (`de`), Spanish (`es`), and Russian (`ru`) Textpack strings.

## Pricing & Onboarding

- **Incoming processing**: 1.0% standard per settled incoming transfer (configurable 0–100% payer pass-through); reduced down to 0.3% on request for high-volume merchants.
- **Withdrawals**: 0% Paymos withdrawal commission (disclosed subsidised network fee only).
- **Onboarding**: Self-serve onboarding with no KYC/KYB gating Sandbox or Production at sign-up.
- See full details on [Paymos Pricing](https://paymos.io/pricing).

## Installation

### Option 1 — Compiled `.txt` Installer (Recommended)

1. Download `dist/pmo_paymos.txt` (or from the GitHub Releases page).
2. In Textpattern Admin, navigate to **Admin → Plugins**.
3. Paste the contents of `pmo_paymos.txt` into **Install plugin** (or upload the file) and click **Upload**.
4. Review the plugin code, confirm installation, and toggle **Active** to **Yes**.
5. Click **Options** next to `pmo_paymos` to configure your API key, API secret, Project ID, and Webhook secret.

### Option 2 — Single PHP Template File or `plugin_cache_dir`

1. Download `dist/pmo_paymos.php` (or `pmo_paymos.php` from the repository root) and upload that single PHP file via **Admin → Plugins**, **or** place `pmo_paymos.php` directly in your Textpattern `plugin_cache_dir`.
2. Activate `pmo_paymos` and open **Options** to configure credentials.
   *(Note: do not upload a raw GitHub repository archive zip into **Admin → Plugins**; use `dist/pmo_paymos.txt` or `dist/pmo_paymos.php` directly. Root `manifest.json` declares `"code": {"file": ["./pmo_paymos.php"]}` and `"help": {"file": ["./README.textile"]}` for Textpattern registry metadata.)*

## Usage

### Template & Article Tags

Place `<txp:pmo_paymos_style />` once in your page `<head>` and embed checkout buttons anywhere in your Textpattern pages, forms, or articles:

```html
<txp:pmo_paymos_style />

<txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX" />
<txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX" label="Pay 25 USD" class="cta-primary" />
<txp:pmo_paymos_button url="https://checkout.paymos.io/invoice/inv_74BPZFhr9qy9Uz2fbRkdJX" />
<txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX">Pay with Crypto</txp:pmo_paymos_button>
```

### Creating Invoices from Companion Plugins or `<txp:php>`

```php
<?php
$invoice = pmo_paymos_create_invoice([
    'amount'            => '47.00',
    'currency'          => 'USD',
    'external_order_id' => 'txp-order-1001',
]);

echo pmo_paymos_button([
    'url'   => $invoice['payment_url'],
    'label' => 'Pay 47 USD',
]);
```

### Handling Verified Webhooks

Register a Textpattern callback for `pmo_paymos.webhook` in a companion plugin:

```php
<?php
register_callback(static function (string $event, string $step, array $payload): void {
    if ($step === 'invoice.paid') {
        $invoiceId = (string) ($payload['data']['invoice_id'] ?? '');
        // Fulfill order idempotently using $payload['event_id'] and $invoiceId
    }
}, 'pmo_paymos.webhook');
```

Point your Paymos webhook endpoint to `https://your-site.example/paymos/webhook`. Every delivery is verified against `X-Webhook-Signature` before JSON decoding or firing callbacks.

## Building & Testing

Build `dist/pmo_paymos.php` and `dist/pmo_paymos.txt` deterministically:

```bash
php scripts/build_dist.php
```

Verify `dist/` matches source and decodes cleanly:

```bash
php scripts/build_dist.php --check
```

Run the standalone zero-dependency test suite (all 20/20 Paymos conformance vectors, security/XSS/SSRF/redaction checks, admin prefs, webhook RFC 9457 handler, and Textpattern `.txt` installer round-trip):

```bash
php tests/run_tests.php
```

## Documentation & Legal

- [Paymos Overview](https://paymos.io/docs/overview)
- [Server SDKs](https://paymos.io/docs/server-sdks)
- [Webhooks Overview](https://paymos.io/docs/webhooks)
- [Webhook Verification](https://paymos.io/docs/webhooks/verify)
- [Supported Currencies & Networks](https://paymos.io/docs/supported-currencies)
- [Sandbox Testing](https://paymos.io/docs/testing)
- [Error Codes](https://paymos.io/docs/errors/codes)
- [Terms of Service](https://paymos.io/terms)
- [Privacy Policy](https://paymos.io/privacy)

## License

MIT License. Copyright (c) 2026 Paymos Labs.

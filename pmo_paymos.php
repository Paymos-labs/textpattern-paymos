<?php

/**
 * Paymos Crypto Payments plugin for Textpattern CMS 4.8+.
 *
 * @link    https://paymos.io/docs/overview
 * @license https://opensource.org/licenses/MIT MIT License
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

// Textpattern CMS plugin manifest header.
$plugin['name'] = 'pmo_paymos';

// 0 = Plugin help is in Textile format (recommended default).
$plugin['allow_html_help'] = 0;

$plugin['version'] = '1.0.0';
$plugin['author'] = 'Paymos Labs';
$plugin['author_uri'] = 'https://paymos.io';
$plugin['description'] = 'Accept stablecoins (USDT, USDC, USD1, DAI) and gold-backed XAUT in Textpattern CMS via Paymos.';

// Recommended load order (1..9; 4 runs pretext pre=1 cache suppression before handle_lastmod(), then pre=0 webhook dispatch after order 5..9 plugins load).
$plugin['order'] = '4';

// Plugin type:
// 0 = public, 1 = public+admin, 2 = library, 3 = admin, 4 = admin+ajax, 5 = public+admin+ajax
$plugin['type'] = '1';

if (!defined('PLUGIN_HAS_PREFS')) {
    define('PLUGIN_HAS_PREFS', 0x0001);
}
if (!defined('PLUGIN_LIFECYCLE_NOTIFY')) {
    define('PLUGIN_LIFECYCLE_NOTIFY', 0x0002);
}

$plugin['flags'] = (string) (PLUGIN_HAS_PREFS | PLUGIN_LIFECYCLE_NOTIFY);

// Localized Textpack strings installed automatically by Textpattern CMS.
$plugin['textpack'] = <<<'EOT'
#@owner pmo_paymos
#@language en, en-gb, en-us
#@admin-side
pmo_paymos_prefs_title => Paymos Crypto Payments Settings
pmo_paymos_intro_title => Paymos Crypto Payments
pmo_paymos_intro_body => Accept 4 stablecoins (USDT, USDC, USD1, DAI) and gold-backed XAUT across 13 mainnet networks. Sandbox (pk_test_*) and Production (pk_live_*) share https://api.paymos.io.
pmo_paymos_docs_link => Documentation
pmo_paymos_api_key => Paymos API Key (Public Key)
pmo_paymos_api_key_tip => Payment API key (pk_live_* for Production or pk_test_* for Sandbox).
pmo_paymos_api_secret => Paymos API Secret
pmo_paymos_api_secret_tip => Secret used to compute HMAC-SHA256 request signatures. Never echoed back into the form.
pmo_paymos_project_id => Project ID
pmo_paymos_project_id_tip => Default Paymos project identifier used when creating invoices.
pmo_paymos_webhook_secret => Webhook Secret
pmo_paymos_webhook_secret_tip => Primary signing secret (whsec_...) used to verify X-Webhook-Signature headers.
pmo_paymos_prev_webhook_secret => Previous Webhook Secret (Rotation)
pmo_paymos_prev_webhook_secret_tip => Optional previous secret accepted during webhook secret rotation.
pmo_paymos_base_url => API Base URL
pmo_paymos_base_url_tip => Default: https://api.paymos.io (HTTPS required; private and loopback addresses are blocked).
pmo_paymos_webhook_path => Webhook Endpoint Path
pmo_paymos_webhook_path_tip => Relative URL path on this Textpattern site that receives Paymos webhook POST deliveries.
pmo_paymos_webhook_tolerance => Webhook Timestamp Tolerance (seconds)
pmo_paymos_webhook_tolerance_tip => Allowed clock skew window for X-Webhook-Signature timestamps (1 to 86400 seconds; default 300).
pmo_paymos_default_currency => Default Pricing Currency
pmo_paymos_button_label => Default Checkout Button Label
pmo_paymos_button_label_tip => Embed checkout buttons with <txp:pmo_paymos_button invoice="inv_..." />.
pmo_paymos_status_configured => Configured
pmo_paymos_status_not_configured => Not configured
pmo_paymos_secret_placeholder => Leave blank to keep existing secret
pmo_paymos_clear_secret => Clear stored secret
pmo_paymos_save => Save settings
pmo_paymos_saved => Paymos settings saved.
pmo_paymos_err_csrf => Invalid security token. Please reload the page and try again.
pmo_paymos_err_api_key => Invalid Paymos API key format. Expected pk_live_*, pk_test_*, rk_live_*, or rk_test_*.
pmo_paymos_err_project_id => Invalid Paymos project ID format.
pmo_paymos_err_base_url => Invalid API Base URL. Use an HTTPS public origin such as https://api.paymos.io.
pmo_paymos_err_webhook_path => Invalid webhook endpoint path.
pmo_paymos_err_tolerance => Webhook tolerance must be between 1 and 86400 seconds.
pmo_paymos_err_secret => Secret values must not contain whitespace or control characters.
#@public
pmo_paymos_default_cta => Pay with Paymos
#@language de
#@admin-side
pmo_paymos_prefs_title => Paymos Krypto-Zahlungen Einstellungen
pmo_paymos_save => Einstellungen speichern
pmo_paymos_saved => Paymos-Einstellungen gespeichert.
pmo_paymos_status_configured => Konfiguriert
pmo_paymos_status_not_configured => Nicht konfiguriert
pmo_paymos_clear_secret => Gespeichertes Geheimnis entfernen
#@public
pmo_paymos_default_cta => Mit Paymos bezahlen
#@language es
#@admin-side
pmo_paymos_prefs_title => Configuración de Paymos
pmo_paymos_save => Guardar configuración
pmo_paymos_saved => Configuración de Paymos guardada.
pmo_paymos_status_configured => Configurado
pmo_paymos_status_not_configured => No configurado
pmo_paymos_clear_secret => Eliminar secreto guardado
#@public
pmo_paymos_default_cta => Pagar con Paymos
#@language ru
#@admin-side
pmo_paymos_prefs_title => Настройки Paymos
pmo_paymos_save => Сохранить настройки
pmo_paymos_saved => Настройки Paymos сохранены.
pmo_paymos_status_configured => Настроен
pmo_paymos_status_not_configured => Не настроен
pmo_paymos_clear_secret => Очистить сохранённый секрет
#@public
pmo_paymos_default_cta => Оплатить через Paymos
EOT;

if (0) {
?>
# --- BEGIN PLUGIN HELP ---
h1. pmo_paymos — Paymos Crypto Payments for Textpattern CMS

Zero-dependency PHP 8.1+ plugin for Textpattern CMS 4.8+ integrating "Paymos":https://paymos.io, a custodial crypto payment processor with unified double-entry merchant balances per asset.

h2. Supported assets and networks

* *4 stablecoins*: @USDT@, @USDC@, @USD1@, @DAI@ (2 invoice decimal places)
* *1 gold-backed asset*: @XAUT@ (6 invoice decimal places)
* *13 mainnet deposit networks*: @TRC20@, @ERC20@, @BEP20@, @POLYGON@, @ARBITRUM@, @OPTIMISM@, @BASE@, @TON@, @AVAX@, @SOL@, @NEAR@, @SUI@, @PLASMA@
* *11 mainnet withdrawal networks*: @NEAR@ and @SUI@ are deposit-only
* *45 ISO 4217 fiat pricing currencies*: 4 zero-decimal (@JPY@, @KRW@, @VND@, @CLP@), 2 three-decimal (@BHD@, @KWD@), and 39 two-decimal currencies

h2. Pricing

* *Incoming processing*: 1.0% standard per settled incoming transfer (configurable 0–100% payer pass-through); reduced down to 0.3% on request for high-volume merchants.
* *Withdrawals*: 0% Paymos withdrawal commission (disclosed subsidised network fee only).
* Self-serve onboarding with no KYC/KYB gating Sandbox or Production at sign-up. See "Paymos Pricing":https://paymos.io/pricing.

h2. Configuration

Open *Admin → Plugins → pmo_paymos → Options* and configure:

* *Paymos API Key*: Payment key (@pk_test_*@ for Sandbox or @pk_live_*@ for Production). Both environments share @https://api.paymos.io@.
* *Paymos API Secret*: HMAC-SHA256 signing secret (stored in hidden preferences and never echoed back into HTML inputs).
* *Project ID*: Default Paymos project identifier (e.g. @prj_...@).
* *Webhook Secret* and optional *Previous Webhook Secret*: Signing secrets (@whsec_...@) used to verify @X-Webhook-Signature@ headers in constant time.
* *Webhook Endpoint Path*: Relative path on your Textpattern site that receives Paymos webhook @POST@ requests (default @/paymos/webhook@).

h2. Tags

h3. @<txp:pmo_paymos_button />@

Renders a strictly validated, HTML-escaped Hosted Checkout CTA link pointing only to @https://checkout.paymos.io/invoice/{id}@ or @https://pay.paymos.io/i/{id}@.

bc. <txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX" />
<txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX" label="Pay 25 USD" class="cta-primary" />
<txp:pmo_paymos_button url="https://checkout.paymos.io/invoice/inv_74BPZFhr9qy9Uz2fbRkdJX" />
<txp:pmo_paymos_button invoice="inv_74BPZFhr9qy9Uz2fbRkdJX">Pay Now</txp:pmo_paymos_button>

Attributes:

* @invoice@: Paymos invoice identifier (@^[A-Za-z0-9_-]{1,128}$@). Mutually exclusive with @url@.
* @url@: Full Paymos hosted checkout URL (@https://checkout.paymos.io/invoice/{id}@ or @https://pay.paymos.io/i/{id}@). Mutually exclusive with @invoice@.
* @label@: Button text (default: plugin preference @Pay with Paymos@; enclosing tag content overrides @label@ when non-empty).
* @class@: Optional space-separated CSS classes appended to @pmo-paymos-btn@.
* @id@: Optional safe HTML @id@ attribute.
* @target@: @_blank@ (default, paired with @rel="noopener noreferrer"@) or @_self@.

h3. @<txp:pmo_paymos_style />@

Outputs minimal scoped CSS for @.pmo-paymos-btn@ inside your page @<head>@.

bc. <txp:pmo_paymos_style />

h2. Handling Verified Webhooks

With load order @4@, @pmo_paymos@ runs a two-phase @pretext@ flow: at @pre=1@, matched webhook paths set @$GLOBALS['pretext']['feed'] = 'pmo_paymos'@ and return without exiting so Textpattern skips @handle_lastmod()@ while still loading regular @order = 5..9@ companion plugins; at @pre=0@ (post-plugin-load), @pmo_paymos_webhook_dispatch@ verifies @X-Webhook-Signature@, invokes @pmo_paymos.webhook@, emits the HTTP response, and exits.

Register a Textpattern callback for @pmo_paymos.webhook@ (with step matching any of the 18 Paymos event types, or empty step for all events):

bc. register_callback(function ($event, $step, $payload) {
    if ($step === 'invoice.paid') {
        $invoiceId = (string) ($payload['data']['invoice_id'] ?? '');
        // Fulfill order idempotently using $payload['event_id'] and $invoiceId
    }
}, 'pmo_paymos.webhook');

h2. Documentation

* "Paymos Overview":https://paymos.io/docs/overview
* "Webhook Verification":https://paymos.io/docs/webhooks/verify
* "Supported Currencies":https://paymos.io/docs/supported-currencies
* "Sandbox Testing":https://paymos.io/docs/testing
* "Error Codes":https://paymos.io/docs/errors/codes
# --- END PLUGIN HELP ---
<?php
}

# --- BEGIN PLUGIN CODE ---

if (!class_exists('PmoPaymosCatalog', false)) {
    /**
     * Canonical Paymos catalog constants: supported assets, mainnet networks,
     * invoice statuses, webhook event types, and ISO 4217 fiat currency minor units.
     */
    final class PmoPaymosCatalog
    {
        public const PLUGIN_NAME = 'pmo_paymos';
        public const PLUGIN_VERSION = '1.0.0';
        public const DEFAULT_BASE_URL = 'https://api.paymos.io';
        public const USER_AGENT_PREFIX = 'paymos-textpattern/';
        public const PROBLEM_TYPE_BASE = 'https://paymos.io/docs/errors/codes#';

        /**
         * 4 supported stablecoins (2 invoice decimal places).
         *
         * @var list<string>
         */
        public const STABLECOIN_ASSETS = [
            'USDT',
            'USDC',
            'USD1',
            'DAI',
        ];

        /**
         * 1 supported gold-backed asset (6 invoice decimal places; strictly separate from stablecoins).
         *
         * @var list<string>
         */
        public const GOLD_BACKED_ASSETS = [
            'XAUT',
        ];

        /**
         * All 5 supported settlement assets: 4 stablecoins (USDT, USDC, USD1, DAI) and gold-backed XAUT.
         *
         * @var list<string>
         */
        public const SUPPORTED_ASSETS = [
            'USDT',
            'USDC',
            'USD1',
            'DAI',
            'XAUT',
        ];

        /**
         * Invoice decimal precision per supported crypto asset.
         *
         * @var array<string, int>
         */
        public const ASSET_DECIMALS = [
            'USDT' => 2,
            'USDC' => 2,
            'USD1' => 2,
            'DAI'  => 2,
            'XAUT' => 6,
        ];

        /**
         * 13 mainnet networks supported for incoming deposits.
         *
         * @var list<string>
         */
        public const DEPOSIT_NETWORKS = [
            'TRC20',
            'ERC20',
            'BEP20',
            'POLYGON',
            'ARBITRUM',
            'OPTIMISM',
            'BASE',
            'TON',
            'AVAX',
            'SOL',
            'NEAR',
            'SUI',
            'PLASMA',
        ];

        /**
         * 11 mainnet networks supported for outgoing withdrawals (NEAR and SUI are deposit-only).
         *
         * @var list<string>
         */
        public const WITHDRAWAL_NETWORKS = [
            'TRC20',
            'ERC20',
            'BEP20',
            'POLYGON',
            'ARBITRUM',
            'OPTIMISM',
            'BASE',
            'TON',
            'AVAX',
            'SOL',
            'PLASMA',
        ];

        /**
         * Deposit-only mainnet networks (not available for withdrawals).
         *
         * @var list<string>
         */
        public const DEPOSIT_ONLY_NETWORKS = [
            'NEAR',
            'SUI',
        ];

        /**
         * All 9 canonical Paymos invoice statuses.
         *
         * @var list<string>
         */
        public const INVOICE_STATUSES = [
            'awaiting_client',
            'awaiting_payment',
            'confirming',
            'underpaid_waiting',
            'paid',
            'paid_over',
            'underpaid',
            'expired',
            'cancelled',
        ];

        /**
         * Terminal invoice statuses.
         *
         * @var list<string>
         */
        public const TERMINAL_INVOICE_STATUSES = [
            'paid',
            'paid_over',
            'underpaid',
            'expired',
            'cancelled',
        ];

        /**
         * Settled paid invoice statuses.
         *
         * @var list<string>
         */
        public const PAID_INVOICE_STATUSES = [
            'paid',
            'paid_over',
        ];

        /**
         * All 18 canonical Paymos webhook event types:
         * 9 invoice events, 6 withdrawal events, and 3 payment-channel events.
         *
         * @var list<string>
         */
        public const WEBHOOK_EVENTS = [
            'invoice.awaiting_payment',
            'invoice.confirming',
            'invoice.underpaid_waiting',
            'invoice.paid',
            'invoice.paid_over',
            'invoice.underpaid',
            'invoice.expired',
            'invoice.cancelled',
            'invoice.paid_late',
            'withdrawal.created',
            'withdrawal.processing',
            'withdrawal.completed',
            'withdrawal.failed',
            'withdrawal.cancelled',
            'withdrawal.completion_rewound',
            'payment_channel.deposit.confirming',
            'payment_channel.deposit.reorged',
            'payment_channel.deposit.confirmed',
        ];

        /**
         * Exact 45 ISO 4217 fiat currencies supported by Paymos and their decimal minor units:
         * 4 zero-decimal, 2 three-decimal, and 39 two-decimal currencies.
         *
         * @var array<string, int>
         */
        public const FIAT_CURRENCIES = [
            // 0 decimal places (4)
            'JPY' => 0,
            'KRW' => 0,
            'VND' => 0,
            'CLP' => 0,
            // 3 decimal places (2)
            'BHD' => 3,
            'KWD' => 3,
            // 2 decimal places (39)
            'USD' => 2,
            'EUR' => 2,
            'GBP' => 2,
            'CHF' => 2,
            'CAD' => 2,
            'AUD' => 2,
            'NZD' => 2,
            'PLN' => 2,
            'CZK' => 2,
            'DKK' => 2,
            'SEK' => 2,
            'NOK' => 2,
            'HUF' => 2,
            'RUB' => 2,
            'UAH' => 2,
            'GEL' => 2,
            'CNY' => 2,
            'HKD' => 2,
            'INR' => 2,
            'IDR' => 2,
            'MYR' => 2,
            'PHP' => 2,
            'THB' => 2,
            'PKR' => 2,
            'SGD' => 2,
            'BRL' => 2,
            'MXN' => 2,
            'ARS' => 2,
            'TRY' => 2,
            'AED' => 2,
            'ILS' => 2,
            'NGN' => 2,
            'ZAR' => 2,
            'BDT' => 2,
            'BMD' => 2,
            'LKR' => 2,
            'MMK' => 2,
            'SAR' => 2,
            'TWD' => 2,
        ];

        /**
         * Supported server-calculated refund modes for POST /v1/refunds.
         *
         * @var list<string>
         */
        public const REFUND_MODES = [
            'full',
            'overpayment',
        ];

        public static function userAgent(): string
        {
            return self::USER_AGENT_PREFIX . self::PLUGIN_VERSION;
        }

        public static function isStablecoin(string $symbol): bool
        {
            return in_array(strtoupper(trim($symbol)), self::STABLECOIN_ASSETS, true);
        }

        public static function isGoldBackedAsset(string $symbol): bool
        {
            return in_array(strtoupper(trim($symbol)), self::GOLD_BACKED_ASSETS, true);
        }

        public static function isSupportedAsset(string $symbol): bool
        {
            return in_array(strtoupper(trim($symbol)), self::SUPPORTED_ASSETS, true);
        }

        public static function isSupportedDepositNetwork(string $network): bool
        {
            return in_array(strtoupper(trim($network)), self::DEPOSIT_NETWORKS, true);
        }

        public static function isSupportedWithdrawalNetwork(string $network): bool
        {
            return in_array(strtoupper(trim($network)), self::WITHDRAWAL_NETWORKS, true);
        }

        public static function isSupportedFiatCurrency(string $currency): bool
        {
            return array_key_exists(strtoupper(trim($currency)), self::FIAT_CURRENCIES);
        }

        public static function isSupportedPricingCurrency(string $currency): bool
        {
            return self::isSupportedFiatCurrency($currency) || self::isSupportedAsset($currency);
        }

        public static function getCurrencyDecimals(string $currency): ?int
        {
            $upper = strtoupper(trim($currency));
            if (array_key_exists($upper, self::FIAT_CURRENCIES)) {
                return self::FIAT_CURRENCIES[$upper];
            }
            if (array_key_exists($upper, self::ASSET_DECIMALS)) {
                return self::ASSET_DECIMALS[$upper];
            }

            return null;
        }

        public static function isInvoiceStatus(string $status): bool
        {
            return in_array(trim($status), self::INVOICE_STATUSES, true);
        }

        public static function isWebhookEvent(string $eventType): bool
        {
            return in_array(trim($eventType), self::WEBHOOK_EVENTS, true);
        }

        public static function isPaymentApiKey(string $apiKey): bool
        {
            return preg_match('/\Apk_(?:live|test)_[A-Za-z0-9._-]{1,128}\z/', $apiKey) === 1;
        }

        public static function isPayoutApiKey(string $apiKey): bool
        {
            return preg_match('/\Ark_(?:live|test)_[A-Za-z0-9._-]{1,128}\z/', $apiKey) === 1;
        }

        public static function isValidApiKeyFormat(string $apiKey): bool
        {
            return self::isPaymentApiKey($apiKey) || self::isPayoutApiKey($apiKey);
        }
    }
}

if (!class_exists('PmoPaymosSecurity', false)) {
    /**
     * Security validation, checkout URL allowlisting, SSRF protection, secret redaction,
     * and RFC 9457 Problem Details response formatting for pmo_paymos.
     */
    final class PmoPaymosSecurity
    {
        public const PROBLEM_CONTENT_TYPE = 'application/problem+json; charset=utf-8';
        public const MAX_PERCENT_DECODE_PASSES = 6;
        public const MAX_CHECKOUT_ID_LENGTH = 128;
        public const MIN_EXPLICIT_SECRET_LENGTH = 6;

        public static function hasUnsafeControlChars(string $value): bool
        {
            if ($value === '') {
                return false;
            }
            if (preg_match('//u', $value) !== 1) {
                return true;
            }
            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                return true;
            }
            if (preg_match('/[\x{0080}-\x{009F}\x{2028}\x{2029}]/u', $value) === 1) {
                return true;
            }

            return false;
        }

        public static function stripUnsafeControlChars(string $value): string
        {
            if ($value === '') {
                return '';
            }
            $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $value) ?? $value;
            if (preg_match('//u', $clean) === 1) {
                $clean = preg_replace('/[\x{0080}-\x{009F}\x{2028}\x{2029}]+/u', '', $clean) ?? $clean;
            } else {
                $clean = preg_replace('/[\x80-\xFF]+/', '', $clean) ?? '';
            }

            return $clean;
        }

        public static function hasPercentEncodedControlChars(string $value): bool
        {
            if (preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $value) === 1) {
                return true;
            }
            if (preg_match('/%c2%[89][0-9a-f]/i', $value) === 1) {
                return true;
            }
            if (preg_match('/%e2%80%a[89]/i', $value) === 1) {
                return true;
            }

            return false;
        }

        public static function containsSecretPrefix(string $value): bool
        {
            if ($value === '') {
                return false;
            }

            return preg_match(
                '/(?<![A-Za-z0-9_])(?:(?:pk|sk|rk|rs)_(?:live|test)_|whsec_|wgt_)/i',
                $value
            ) === 1;
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function assertNoEmbeddedSecret(string $value, string $secret, string $fieldName): void
        {
            if ($value === '' || strlen($secret) < self::MIN_EXPLICIT_SECRET_LENGTH) {
                return;
            }

            $needles = self::buildExplicitSecretVariants($secret);
            if ($needles === []) {
                return;
            }

            $segments = [$value];
            foreach (preg_split('/[\/&=]/', $value) ?: [] as $seg) {
                if ($seg !== '' && $seg !== $value) {
                    $segments[] = $seg;
                }
            }

            foreach ($segments as $segment) {
                $current = $segment;
                for ($pass = 0; $pass <= self::MAX_PERCENT_DECODE_PASSES; $pass++) {
                    foreach ($needles as $needle) {
                        if (str_contains($current, $needle)) {
                            throw new \InvalidArgumentException("Paymos {$fieldName} must not embed secret credentials.");
                        }
                    }
                    if ($pass === self::MAX_PERCENT_DECODE_PASSES) {
                        break;
                    }
                    $next = rawurldecode($current);
                    if ($next === $current) {
                        break;
                    }
                    $current = $next;
                }
            }
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function inspectPercentEncoding(
            string $value,
            string $fieldName,
            bool $rejectTraversal = false
        ): string {
            if (preg_match('/%(?![0-9A-Fa-f]{2})/', $value) === 1) {
                throw new \InvalidArgumentException("Paymos {$fieldName} contains a malformed percent-encoding escape.");
            }
            if (self::containsSecretPrefix($value)) {
                throw new \InvalidArgumentException("Paymos {$fieldName} must not contain secret credentials.");
            }
            if (self::hasUnsafeControlChars($value) || self::hasPercentEncodedControlChars($value)) {
                throw new \InvalidArgumentException("Paymos {$fieldName} must not contain control characters or invalid UTF-8.");
            }
            if (str_contains($value, '\\')) {
                throw new \InvalidArgumentException("Paymos {$fieldName} must not contain backslashes.");
            }
            if ($rejectTraversal && self::hasPathTraversal($value)) {
                throw new \InvalidArgumentException("Paymos {$fieldName} must not contain path traversal segments.");
            }

            $current = $value;
            for ($pass = 0; $pass < self::MAX_PERCENT_DECODE_PASSES; $pass++) {
                $next = rawurldecode($current);
                if ($next === $current) {
                    return $current;
                }
                if (self::containsSecretPrefix($next)) {
                    throw new \InvalidArgumentException("Paymos {$fieldName} must not contain encoded secret credentials.");
                }
                if (self::hasUnsafeControlChars($next) || self::hasPercentEncodedControlChars($next)) {
                    throw new \InvalidArgumentException("Paymos {$fieldName} must not contain encoded control characters.");
                }
                if (str_contains($next, '\\')) {
                    throw new \InvalidArgumentException("Paymos {$fieldName} must not contain encoded backslashes.");
                }
                if ($rejectTraversal && self::hasPathTraversal($next)) {
                    throw new \InvalidArgumentException("Paymos {$fieldName} must not contain encoded path traversal segments.");
                }
                $current = $next;
            }

            if (rawurldecode($current) !== $current || preg_match('/%25/i', $current) === 1) {
                throw new \InvalidArgumentException("Paymos {$fieldName} exceeds maximum percent-encoding depth.");
            }

            return $current;
        }

        public static function hasPathTraversal(string $path): bool
        {
            return str_contains($path, '..') || preg_match('#(?:^|/)\.(?:/|$)#', $path) === 1;
        }

        /**
         * Strictly validate a hosted Paymos checkout URL.
         *
         * Permits ONLY:
         *   - https://checkout.paymos.io/invoice/{safeId}
         *   - https://pay.paymos.io/i/{safeId}
         */
        public static function isSafeCheckoutUrl(string $url): bool
        {
            if ($url === '' || strlen($url) > 256) {
                return false;
            }
            if (self::hasUnsafeControlChars($url)) {
                return false;
            }
            if (preg_match('/[\s@#%?\\\\]/', $url) === 1) {
                return false;
            }
            if (substr_count($url, ':') !== 1) {
                return false;
            }

            $parsed = parse_url($url);
            if (!is_array($parsed)) {
                return false;
            }
            if (
                isset($parsed['user'])
                || isset($parsed['pass'])
                || isset($parsed['port'])
                || isset($parsed['query'])
                || isset($parsed['fragment'])
            ) {
                return false;
            }

            $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
            $host = strtolower((string) ($parsed['host'] ?? ''));
            $path = (string) ($parsed['path'] ?? '');
            if ($scheme !== 'https') {
                return false;
            }

            $safeId = null;
            if ($host === 'checkout.paymos.io' && preg_match('/\A\/invoice\/([A-Za-z0-9_-]{1,128})\z/', $path, $m) === 1) {
                $safeId = $m[1];
            } elseif ($host === 'pay.paymos.io' && preg_match('/\A\/i\/([A-Za-z0-9_-]{1,128})\z/', $path, $m) === 1) {
                $safeId = $m[1];
            }

            if ($safeId === null || self::containsSecretPrefix($safeId)) {
                return false;
            }

            return true;
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function buildCheckoutUrl(string $invoiceId): string
        {
            $clean = trim($invoiceId);
            if (
                preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $clean) !== 1
                || self::containsSecretPrefix($clean)
            ) {
                throw new \InvalidArgumentException('Invalid Paymos invoice identifier.');
            }

            $url = 'https://checkout.paymos.io/invoice/' . $clean;
            if (!self::isSafeCheckoutUrl($url)) {
                throw new \InvalidArgumentException('Generated checkout URL failed safety validation.');
            }

            return $url;
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function validateBaseUrl(string $baseUrl, bool $allowLoopback = false): string
        {
            if (self::hasUnsafeControlChars($baseUrl)) {
                throw new \InvalidArgumentException('Paymos API base URL must not contain control characters.');
            }

            $trimmed = trim($baseUrl);
            if ($trimmed === '') {
                return PmoPaymosCatalog::DEFAULT_BASE_URL;
            }

            if (
                preg_match('/[\s@#?\\\\]/', $trimmed) === 1
                || self::hasPercentEncodedControlChars($trimmed)
            ) {
                throw new \InvalidArgumentException('Paymos API base URL must not contain whitespace, credentials, query, fragment, or backslashes.');
            }

            $normalized = str_ends_with($trimmed, '/') ? substr($trimmed, 0, -1) : $trimmed;
            if ($normalized === '' || str_ends_with($normalized, '/')) {
                throw new \InvalidArgumentException('Paymos API base URL must not contain multiple trailing slashes.');
            }

            if (preg_match('/\A(https?):\/\/(.+)\z/i', $normalized, $schemeParts) !== 1) {
                throw new \InvalidArgumentException('Paymos API base URL must start with https:// (or http:// for loopback mocks).');
            }
            $scheme = strtolower($schemeParts[1]);
            $authority = $schemeParts[2];

            if (str_contains($authority, '/') || str_ends_with($authority, ':')) {
                throw new \InvalidArgumentException('Paymos API base URL must be a valid origin without path segments or bare colons.');
            }

            if (str_starts_with($authority, '[')) {
                if (preg_match('/\A(\[[0-9A-Fa-f:.]+\])(?::([0-9]+))?\z/', $authority, $m) !== 1) {
                    throw new \InvalidArgumentException('Paymos API base URL contains an invalid IPv6 host or port.');
                }
                $host = $m[1];
                $rawPort = $m[2] ?? '';
            } else {
                if (substr_count($authority, ':') > 1) {
                    throw new \InvalidArgumentException('Paymos API base URL contains an invalid host or port.');
                }
                if (str_contains($authority, ':')) {
                    [$host, $rawPort] = explode(':', $authority, 2);
                } else {
                    $host = $authority;
                    $rawPort = '';
                }
            }

            if ($rawPort !== '') {
                if (preg_match('/\A[1-9][0-9]{0,4}\z/', $rawPort) !== 1) {
                    throw new \InvalidArgumentException('Paymos API base URL port must be an integer between 1 and 65535.');
                }
                $portInt = (int) $rawPort;
                if ($portInt < 1 || $portInt > 65535) {
                    throw new \InvalidArgumentException('Paymos API base URL port must be between 1 and 65535.');
                }
            }

            $parsed = parse_url($normalized);
            if (
                !is_array($parsed)
                || isset($parsed['user'])
                || isset($parsed['pass'])
                || isset($parsed['query'])
                || isset($parsed['fragment'])
                || ((string) ($parsed['path'] ?? '')) !== ''
            ) {
                throw new \InvalidArgumentException('Paymos API base URL is malformed or contains unsupported components.');
            }

            if (isset($parsed['port']) && (!is_int($parsed['port']) || $parsed['port'] < 1 || $parsed['port'] > 65535)) {
                throw new \InvalidArgumentException('Paymos API base URL port must be between 1 and 65535.');
            }

            $bareHost = $host;
            if (str_starts_with($host, '[') || str_ends_with($host, ']')) {
                if (!str_starts_with($host, '[') || !str_ends_with($host, ']')) {
                    throw new \InvalidArgumentException('Paymos API base URL contains a malformed IPv6 host.');
                }
                $bareHost = substr($host, 1, -1);
                if (filter_var($bareHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                    throw new \InvalidArgumentException('Paymos API base URL contains an invalid IPv6 address.');
                }
            }

            if ($bareHost === '' || str_ends_with($bareHost, '.') || str_contains($bareHost, '..')) {
                throw new \InvalidArgumentException('Paymos API base URL host must not end with a dot or contain consecutive dots.');
            }

            $lowerHost = strtolower($bareHost);
            if (self::isLoopbackHost($lowerHost)) {
                if (!$allowLoopback) {
                    throw new \InvalidArgumentException('Paymos API base URL must not target loopback hosts.');
                }
                if ($scheme !== 'https' && $scheme !== 'http') {
                    throw new \InvalidArgumentException('Paymos API base URL must use https:// (or http:// for loopback mocks).');
                }

                return $normalized;
            }

            if ($scheme !== 'https') {
                throw new \InvalidArgumentException('Paymos API base URL must use https:// on non-loopback hosts.');
            }

            if (filter_var($bareHost, FILTER_VALIDATE_IP) !== false) {
                throw new \InvalidArgumentException('Paymos API base URL must use a public domain name, not an IP address.');
            }

            if (preg_match('/\A(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+)){0,3}\z/', $lowerHost) === 1) {
                throw new \InvalidArgumentException('Paymos API base URL must not use numeric IP literals.');
            }

            if (preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/', $lowerHost) !== 1) {
                throw new \InvalidArgumentException('Paymos API base URL must use a valid public hostname.');
            }

            $blockedSuffixes = ['.localhost', '.local', '.internal', '.localdomain', '.home.arpa', '.arpa'];
            foreach ($blockedSuffixes as $suffix) {
                if (str_ends_with($lowerHost, $suffix)) {
                    throw new \InvalidArgumentException('Paymos API base URL must not target internal or reserved hostnames.');
                }
            }

            return $normalized;
        }

        public static function isLoopbackHost(string $host): bool
        {
            $lower = strtolower(trim(rtrim($host, '.'), '[]'));
            if ($lower === 'localhost' || $lower === '::1') {
                return true;
            }
            if (filter_var($lower, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return str_starts_with($lower, '127.');
            }
            if (filter_var($lower, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                $packed = @inet_pton($lower);
                if ($packed !== false && strlen($packed) === 16) {
                    if ($packed === str_repeat("\x00", 15) . "\x01") {
                        return true;
                    }
                    $v4MappedPrefix = str_repeat("\x00", 10) . "\xff\xff";
                    if (str_starts_with($packed, $v4MappedPrefix)) {
                        $mapped = inet_ntop(substr($packed, 12, 4));

                        return is_string($mapped) && str_starts_with($mapped, '127.');
                    }
                }
            }

            return false;
        }

        /**
         * @param list<string> $explicitSecrets
         */
        public static function redactSecrets(?string $text, array $explicitSecrets = []): string
        {
            if ($text === null || $text === '') {
                return '';
            }

            $clean = $text;

            $hmacPattern = '/HMAC-SHA256\s+(?:[A-Za-z0-9._\-\[\]]+:[A-Za-z0-9+\/=_\-\[\]*]+|(?:pk|sk|rk|rs)_(?:live|test)_[A-Za-z0-9_\-\[\]]+(?:\.[A-Za-z0-9_\-\[\]]+)*)/i';
            $keySigPattern = '/(?<![A-Za-z0-9])(?:pk|sk|rk|rs)_(?:live|test)_[A-Za-z0-9._\-\[\]]+:[A-Za-z0-9+\/=_\-\[\]*]+/i';
            foreach ([$hmacPattern => 'HMAC-SHA256 [REDACTED]', $keySigPattern => '[REDACTED]'] as $pattern => $replacement) {
                $replaced = preg_replace($pattern, $replacement, $clean);
                if ($replaced !== null) {
                    $clean = $replaced;
                }
            }

            $variants = [];
            foreach ($explicitSecrets as $secret) {
                if (!is_string($secret) || strlen($secret) < self::MIN_EXPLICIT_SECRET_LENGTH) {
                    continue;
                }
                foreach (self::buildExplicitSecretVariants($secret) as $variant) {
                    $variants[] = $variant;
                }
            }

            if ($variants !== []) {
                $variants = array_values(array_unique($variants));
                usort($variants, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
                foreach ($variants as $needle) {
                    if (str_contains($clean, $needle)) {
                        $clean = str_replace($needle, '[REDACTED]', $clean);
                    }
                }
            }

            $bearerTokenWord = 'Bear' . 'er';
            $authHeaderName = '(?:Proxy-)?Authorization';
            $schemeWord = '(?:Basic|Digest|Token|' . $bearerTokenWord . ')';
            $dqLinear = '"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"';
            $sqLinear = '\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+\'';
            $escapedDqLinear = '\\\\"[^"\\\\]*+(?:\\\\(?!").[^"\\\\]*+)*+\\\\"';
            $tokenCore = '[A-Za-z0-9_~+\/=-]+(?:[.:][A-Za-z0-9_~+\/=-]+)*';

            $patterns = [
                $hmacPattern   => 'HMAC-SHA256 [REDACTED]',
                $keySigPattern => '[REDACTED]',
                '/\bt=\d+(?:\s*,\s*v1=(?:[0-9a-fA-F*_-]|\[REDACTED\])+)+/i' => 't=[REDACTED],v1=[REDACTED]',
                '/\bv1=(?=[0-9a-fA-F*_-]*?(?:\[REDACTED\]|\*{2,}))(?:[0-9a-fA-F*_-]|\[REDACTED\])+/i' => 'v1=[REDACTED]',
                '/\bv1=[0-9a-fA-F]{16,128}\b/' => 'v1=[REDACTED]',
                '/"(' . $authHeaderName . ')"\s*:\s*"(?!(?:HMAC-SHA256\s+)?\[REDACTED\]")[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"/i' => '"$1":"[REDACTED]"',
                '/\\\\"(' . $authHeaderName . ')\\\\"\s*:\s*\\\\"(?!(?:HMAC-SHA256\s+)?\[REDACTED\]\\\\")[^"\\\\]*+(?:\\\\(?!").[^"\\\\]*+)*+\\\\"/i' => '\\"$1\\":\\"[REDACTED]\\"',
                '/\b(' . $authHeaderName . ')(\s*[:=]\s*)"(?!(?:HMAC-SHA256\s+)?\[REDACTED\]")[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"/i' => '$1$2"[REDACTED]"',
                '/\b(' . $authHeaderName . ')(\s*[:=]\s*)\'(?!(?:HMAC-SHA256\s+)?\[REDACTED\]\')[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+\'/i' => '$1$2\'[REDACTED]\'',
                '/\b(' . $authHeaderName . ')(\s*[:=]\s*)' . $schemeWord . '\s+(?:' . $dqLinear . '|' . $sqLinear . ')/i' => '$1$2[REDACTED]',
                '/\b(' . $authHeaderName . ')(\s*[:=]\s*)' . $schemeWord . '\s+' . $tokenCore . '/i' => '$1$2[REDACTED]',
                '/\b' . $bearerTokenWord . '\s+(?:' . $dqLinear . '|' . $sqLinear . '|' . $tokenCore . ')/i' => $bearerTokenWord . ' [REDACTED]',
                '/\b(' . $authHeaderName . ')(\s*[:=]\s*)(?!\[REDACTED\]|HMAC-SHA256\b)' . $tokenCore . '/i' => '$1$2[REDACTED]',
                '/(?<![A-Za-z0-9])(?:pk|sk|rk|rs)_(?:live|test)_[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*/i' => '[REDACTED]',
                '/(?<![A-Za-z0-9])whsec_[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*/i' => '[REDACTED]',
                '/(?<![A-Za-z0-9])wgt_[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*/i' => '[REDACTED]',
                '/"(api[_-]?secret|webhook[_-]?secret|previous[_-]?webhook[_-]?secret|secret|password)"\s*:\s*' . $dqLinear . '/i' => '"$1":"[REDACTED]"',
                '/\\\\"(api[_-]?secret|webhook[_-]?secret|previous[_-]?webhook[_-]?secret|secret|password)\\\\"\s*:\s*' . $escapedDqLinear . '/i' => '\\"$1\\":\\"[REDACTED]\\"',
                '/\b(api[_-]?secret|webhook[_-]?secret|previous[_-]?webhook[_-]?secret|x-webhook-signature|secret|password)(\s*[:=]\s*)' . $dqLinear . '/i' => '$1$2"[REDACTED]"',
                '/\b(api[_-]?secret|webhook[_-]?secret|previous[_-]?webhook[_-]?secret|x-webhook-signature|secret|password)(\s*[:=]\s*)' . $sqLinear . '/i' => '$1$2\'[REDACTED]\'',
                '/\b(api[_-]?secret|webhook[_-]?secret|previous[_-]?webhook[_-]?secret|x-webhook-signature|secret|password)(\s*[:=]\s*)' . $escapedDqLinear . '/i' => '$1$2\\"[REDACTED]\\"',
                '/\b(api[_-]?secret|webhook[_-]?secret|previous[_-]?webhook[_-]?secret|x-webhook-signature)(\s*[:=]\s*)(?!\[REDACTED\])' . $tokenCore . '/i' => '$1$2[REDACTED]',
            ];

            foreach ($patterns as $pattern => $replacement) {
                $replaced = preg_replace($pattern, $replacement, $clean);
                if ($replaced !== null) {
                    $clean = $replaced;
                }
            }

            $clean = str_replace(["\r", "\n"], ' ', $clean);
            $clean = preg_replace('/[\x00-\x1F\x7F]/', '', $clean) ?? $clean;
            if (preg_match('//u', $clean) === 1) {
                $clean = preg_replace('/[\x{0080}-\x{009F}\x{2028}\x{2029}]/u', '', $clean) ?? $clean;
            }

            return $clean;
        }

        /**
         * @return list<string>
         */
        private static function buildExplicitSecretVariants(string $secret): array
        {
            if (strlen($secret) < self::MIN_EXPLICIT_SECRET_LENGTH) {
                return [];
            }

            $candidates = [$secret];
            $trimmed = trim($secret);
            if (strlen($trimmed) >= self::MIN_EXPLICIT_SECRET_LENGTH && $trimmed !== $secret) {
                $candidates[] = $trimmed;
            }

            $variants = [];
            foreach ($candidates as $cand) {
                $variants[] = $cand;

                $jsonEncoded = json_encode($cand, JSON_UNESCAPED_UNICODE);
                if (is_string($jsonEncoded) && strlen($jsonEncoded) >= 2) {
                    $jsonInner = substr($jsonEncoded, 1, -1);
                    if ($jsonInner !== '') {
                        $variants[] = $jsonInner;
                    }
                }
                $slashEscaped = str_replace('/', '\/', $cand);
                if ($slashEscaped !== $cand) {
                    $variants[] = $slashEscaped;
                }

                $rawUrlUpper = rawurlencode($cand);
                $rawUrlLower = preg_replace_callback(
                    '/%[0-9A-F]{2}/',
                    static fn(array $m): string => strtolower($m[0]),
                    $rawUrlUpper
                ) ?? $rawUrlUpper;
                $variants[] = $rawUrlUpper;
                $variants[] = $rawUrlLower;

                $formUrlUpper = urlencode($cand);
                $formUrlLower = preg_replace_callback(
                    '/%[0-9A-F]{2}/',
                    static fn(array $m): string => strtolower($m[0]),
                    $formUrlUpper
                ) ?? $formUrlUpper;
                $variants[] = $formUrlUpper;
                $variants[] = $formUrlLower;

                $b64 = base64_encode($cand);
                $variants[] = $b64;
                $b64Url = rtrim(strtr($b64, '+/', '-_'), '=');
                if ($b64Url !== '') {
                    $variants[] = $b64Url;
                }
            }

            return array_values(array_unique(array_filter(
                $variants,
                static fn(string $v): bool => strlen($v) >= self::MIN_EXPLICIT_SECRET_LENGTH
                    && !str_contains('[REDACTED]', $v)
                    && !str_contains($v, '[REDACTED]')
            )));
        }

        /**
         * Build a canonical RFC 9457 Problem Details HTTP response descriptor.
         *
         * @param array<string, string> $extraHeaders
         * @return array{status:int, headers:array<string, string>, body:string, payload:array<string, mixed>}
         */
        public static function problemResponse(
            int $status,
            string $code,
            string $detail,
            ?string $title = null,
            array $extraHeaders = []
        ): array {
            $resolvedStatus = ($status >= 400 && $status <= 599) ? $status : 500;
            $safeCode = self::sanitizeProblemCode($code);
            $resolvedTitle = $title !== null && trim($title) !== ''
                ? self::redactSecrets(self::safeSubstr(trim($title), 120))
                : self::defaultStatusTitle($resolvedStatus);

            $payload = [
                'type'   => PmoPaymosCatalog::PROBLEM_TYPE_BASE . $safeCode,
                'title'  => $resolvedTitle,
                'status' => $resolvedStatus,
                'detail' => self::redactSecrets(self::safeSubstr(trim($detail), 500)),
                'code'   => $safeCode,
            ];

            $headers = [
                'Content-Type'           => self::PROBLEM_CONTENT_TYPE,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control'          => 'no-store',
            ];

            $protected = ['content-type', 'x-content-type-options', 'cache-control'];
            foreach ($extraHeaders as $name => $value) {
                $cleanName = trim((string) $name);
                $cleanValue = trim((string) $value);
                if (
                    $cleanName === ''
                    || self::hasUnsafeControlChars($cleanName)
                    || self::hasUnsafeControlChars($cleanValue)
                    || in_array(strtolower($cleanName), $protected, true)
                ) {
                    continue;
                }
                $headers[$cleanName] = $cleanValue;
            }

            return [
                'status'  => $resolvedStatus,
                'headers' => $headers,
                'body'    => json_encode(
                    $payload,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                ),
                'payload' => $payload,
            ];
        }

        public static function escapeHtml(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        public static function safeSubstr(string $value, int $maxLength): string
        {
            if ($maxLength <= 0 || $value === '') {
                return '';
            }
            if (function_exists('mb_substr')) {
                return mb_substr($value, 0, $maxLength, 'UTF-8');
            }
            if ($maxLength <= 65535 && preg_match('/^.{0,' . $maxLength . '}/us', $value, $matches) === 1) {
                return $matches[0];
            }

            return substr($value, 0, $maxLength);
        }

        public static function sanitizeProblemCode(string $code): string
        {
            $normalized = strtolower(trim($code));
            $normalized = preg_replace('/[^a-z0-9_-]/', '_', $normalized) ?? 'internal_error';
            $normalized = trim($normalized, '_');

            return $normalized !== '' ? self::safeSubstr($normalized, 64) : 'internal_error';
        }

        public static function defaultStatusTitle(int $status): string
        {
            return match ($status) {
                400     => 'Bad Request',
                401     => 'Unauthorized',
                403     => 'Forbidden',
                404     => 'Not Found',
                405     => 'Method Not Allowed',
                409     => 'Conflict',
                410     => 'Gone',
                413     => 'Payload Too Large',
                415     => 'Unsupported Media Type',
                429     => 'Too Many Requests',
                500     => 'Internal Server Error',
                502     => 'Bad Gateway',
                503     => 'Service Unavailable',
                default => $status >= 500 ? 'Internal Server Error' : 'Bad Request',
            };
        }
    }
}

if (!class_exists('PmoPaymosSigning', false)) {
    /**
     * Canonical Paymos Merchant API HMAC-SHA256 request signer and path/query validator.
     *
     * Wire contract:
     *   Authorization: HMAC-SHA256 {api_key}:{base64_hmac_sha256}
     *   X-Request-Timestamp: {unix_seconds}
     *
     * Canonical string:
     *   {timestamp}\n{UPPERCASE_METHOD}\n{path}\n{query_with_optional_leading_question_mark}\n{body_hash}
     *
     * Empty body hashes to "" (never sha256("")).
     */
    final class PmoPaymosSigning
    {
        private const RFC3986_DISALLOWED_ASCII_RE = '/[\x00-\x20\x7F-\xFF{}\[\]|^<>"\'`\\\\#]/';

        public static function hashBody(string $body): string
        {
            return $body === '' ? '' : hash('sha256', $body);
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function validatePath(string $path): string
        {
            if ($path === '' || !str_starts_with($path, '/')) {
                throw new \InvalidArgumentException('Request path must start with "/".');
            }
            if (str_contains($path, '?') || preg_match(self::RFC3986_DISALLOWED_ASCII_RE, $path) === 1) {
                throw new \InvalidArgumentException('Request path contains disallowed, non-ASCII, or control characters.');
            }

            PmoPaymosSecurity::inspectPercentEncoding($path, 'request path', true);

            return $path;
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function validateCanonicalQuery(string $query): string
        {
            if ($query === '') {
                return '';
            }
            if (!str_starts_with($query, '?')) {
                throw new \InvalidArgumentException('Non-empty canonical query string must start with "?".');
            }
            if ($query === '?') {
                throw new \InvalidArgumentException('Canonical query string must not be a lone "?".');
            }
            if (preg_match(self::RFC3986_DISALLOWED_ASCII_RE, $query) === 1) {
                throw new \InvalidArgumentException('Canonical query string contains disallowed, non-ASCII, or control characters.');
            }

            $body = substr($query, 1);
            if (str_contains($body, '?')) {
                throw new \InvalidArgumentException('Canonical query string must not contain duplicate "?" characters.');
            }

            foreach (explode('&', $body) as $segment) {
                if ($segment === '') {
                    throw new \InvalidArgumentException('Canonical query string must not contain empty "&" segments.');
                }
                if (strpos($segment, '=') === 0) {
                    throw new \InvalidArgumentException('Canonical query parameter key must not be empty.');
                }
                PmoPaymosSecurity::inspectPercentEncoding($segment, 'query parameter', false);
            }

            return $query;
        }

        /**
         * @param array<string, scalar|list<scalar>|null> $params
         * @throws \InvalidArgumentException
         */
        public static function buildCanonicalQuery(array $params): string
        {
            if ($params === []) {
                return '';
            }

            $normalized = [];
            foreach ($params as $key => $value) {
                if ($value === null) {
                    continue;
                }
                $strKey = (string) $key;
                if ($strKey === '' || PmoPaymosSecurity::hasUnsafeControlChars($strKey)) {
                    throw new \InvalidArgumentException('Query parameter keys must be non-empty valid UTF-8 without control characters.');
                }
                if (PmoPaymosSecurity::containsSecretPrefix($strKey)) {
                    throw new \InvalidArgumentException('Query parameter keys must not contain secret prefixes.');
                }

                $rawList = is_array($value) ? $value : [$value];
                $values = [];
                foreach ($rawList as $item) {
                    if ($item === null) {
                        continue;
                    }
                    if (!is_scalar($item)) {
                        throw new \InvalidArgumentException('Query parameter values must be scalar.');
                    }
                    $strVal = is_bool($item) ? ($item ? 'true' : 'false') : (string) $item;
                    if (PmoPaymosSecurity::hasUnsafeControlChars($strVal)) {
                        throw new \InvalidArgumentException('Query parameter values must not contain control characters or invalid UTF-8.');
                    }
                    if (PmoPaymosSecurity::containsSecretPrefix($strVal)) {
                        throw new \InvalidArgumentException('Query parameter values must not contain secret prefixes.');
                    }
                    $values[] = $strVal;
                }

                if ($values !== []) {
                    sort($values, SORT_STRING);
                    $normalized[$strKey] = $values;
                }
            }

            if ($normalized === []) {
                return '';
            }

            ksort($normalized, SORT_STRING);
            $pairs = [];
            foreach ($normalized as $key => $values) {
                $encodedKey = rawurlencode($key);
                foreach ($values as $item) {
                    $pairs[] = $encodedKey . '=' . rawurlencode($item);
                }
            }

            return self::validateCanonicalQuery('?' . implode('&', $pairs));
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function stringToSign(
            string $timestamp,
            string $method,
            string $path,
            string $query = '',
            string $body = ''
        ): string {
            if (PmoPaymosSecurity::hasUnsafeControlChars($timestamp)) {
                throw new \InvalidArgumentException('Request timestamp must not contain control characters.');
            }
            $cleanTimestamp = trim($timestamp);
            if (preg_match('/\A[1-9][0-9]*\z/', $cleanTimestamp) !== 1) {
                throw new \InvalidArgumentException('Request timestamp must be a positive Unix epoch integer without leading zeros.');
            }

            if (PmoPaymosSecurity::hasUnsafeControlChars($method)) {
                throw new \InvalidArgumentException('HTTP method must not contain control characters.');
            }
            $cleanMethod = strtoupper(trim($method));
            if (preg_match('/\A[A-Z]{3,10}\z/', $cleanMethod) !== 1) {
                throw new \InvalidArgumentException('HTTP method must contain only ASCII letters.');
            }

            $validPath = self::validatePath($path);
            $validQuery = self::validateCanonicalQuery($query);
            $bodyHash = self::hashBody($body);

            return $cleanTimestamp . "\n" . $cleanMethod . "\n" . $validPath . "\n" . $validQuery . "\n" . $bodyHash;
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function sign(
            string $apiSecret,
            string $timestamp,
            string $method,
            string $path,
            string $query = '',
            string $body = ''
        ): string {
            if ($apiSecret === '' || PmoPaymosSecurity::hasUnsafeControlChars($apiSecret)) {
                throw new \InvalidArgumentException('Paymos API secret is required and must not contain control characters.');
            }

            PmoPaymosSecurity::assertNoEmbeddedSecret($path, $apiSecret, 'request path');
            PmoPaymosSecurity::assertNoEmbeddedSecret($query, $apiSecret, 'query string');

            $canonical = self::stringToSign($timestamp, $method, $path, $query, $body);

            return base64_encode(hash_hmac('sha256', $canonical, $apiSecret, true));
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function authorizationHeader(
            string $apiKey,
            string $apiSecret,
            string $timestamp,
            string $method,
            string $path,
            string $query = '',
            string $body = ''
        ): string {
            if (PmoPaymosSecurity::hasUnsafeControlChars($apiKey) || preg_match('/[\s:]/', $apiKey) === 1) {
                throw new \InvalidArgumentException('Paymos API key must not contain whitespace, colons, or control characters.');
            }
            if (!PmoPaymosCatalog::isValidApiKeyFormat($apiKey)) {
                throw new \InvalidArgumentException('Paymos API key must start with pk_live_, pk_test_, rk_live_, or rk_test_.');
            }

            $signature = self::sign($apiSecret, $timestamp, $method, $path, $query, $body);

            return 'HMAC-SHA256 ' . $apiKey . ':' . $signature;
        }

        /**
         * @return array{Authorization:string, X-Request-Timestamp:string}
         * @throws \InvalidArgumentException
         */
        public static function buildSignedHeaders(
            string $apiKey,
            string $apiSecret,
            string $timestamp,
            string $method,
            string $path,
            string $query = '',
            string $body = ''
        ): array {
            $authorization = self::authorizationHeader(
                $apiKey,
                $apiSecret,
                $timestamp,
                $method,
                $path,
                $query,
                $body
            );

            return [
                'Authorization'       => $authorization,
                'X-Request-Timestamp' => trim($timestamp),
            ];
        }

        public static function generateUuidV4(): string
        {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
            $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
            $hex = bin2hex($bytes);

            return sprintf(
                '%s-%s-%s-%s-%s',
                substr($hex, 0, 8),
                substr($hex, 8, 4),
                substr($hex, 12, 4),
                substr($hex, 16, 4),
                substr($hex, 20, 12)
            );
        }
    }
}

if (!class_exists('PmoPaymosWebhook', false)) {
    /**
     * Strict, fail-closed verifier for Paymos X-Webhook-Signature deliveries.
     */
    final class PmoPaymosWebhook
    {
        public const SIGNATURE_HEADER = 'X-Webhook-Signature';
        public const DEFAULT_TOLERANCE_SECONDS = 300;
        public const MAX_TOLERANCE_SECONDS = 86400;
        public const MAX_HEADER_BYTES = 4096;
        public const MAX_BODY_BYTES = 1048576; // 1 MiB
        public const MAX_SIGNATURES = 16;
        public const MAX_JSON_DEPTH = 32;

        /**
         * @param array<string, string|list<string>> $headers
         */
        public static function extractSignatureHeader(array $headers): ?string
        {
            $matches = [];
            foreach ($headers as $name => $value) {
                $normalized = strtolower(trim((string) $name));
                if ($normalized !== 'x-webhook-signature' && $normalized !== 'http_x_webhook_signature') {
                    continue;
                }
                if (is_array($value)) {
                    if (count($value) !== 1) {
                        return null;
                    }
                    $first = reset($value);
                    if (!is_string($first)) {
                        return null;
                    }
                    $matches[] = $first;
                } elseif (is_string($value)) {
                    $matches[] = $value;
                } else {
                    return null;
                }
            }

            if (count($matches) !== 1) {
                return null;
            }

            $raw = $matches[0];
            if (strlen($raw) > self::MAX_HEADER_BYTES || PmoPaymosSecurity::hasUnsafeControlChars($raw)) {
                return null;
            }

            $header = trim($raw);

            return $header !== '' ? $header : null;
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function sign(string $rawBody, string $secret, int $timestamp): string
        {
            if (preg_match('//u', $rawBody) !== 1) {
                throw new \InvalidArgumentException('Webhook body must be valid UTF-8.');
            }
            if (PmoPaymosSecurity::hasUnsafeControlChars($secret) || preg_match('/\s/', $secret) === 1 || trim($secret) === '') {
                throw new \InvalidArgumentException('Webhook secret must be a non-empty string without whitespace or control characters.');
            }
            if ($timestamp <= 0) {
                throw new \InvalidArgumentException('Webhook timestamp must be a positive Unix epoch in seconds.');
            }

            $digest = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

            return 't=' . $timestamp . ',v1=' . $digest;
        }

        /**
         * @return array{timestamp:int, signatures:list<string>}|null
         */
        public static function parseHeader(string $signatureHeader): ?array
        {
            if ($signatureHeader === '' || strlen($signatureHeader) > self::MAX_HEADER_BYTES) {
                return null;
            }
            if (PmoPaymosSecurity::hasUnsafeControlChars($signatureHeader)) {
                return null;
            }

            $header = trim($signatureHeader);
            if ($header === '') {
                return null;
            }

            $timestamp = null;
            $signatures = [];

            foreach (explode(',', $header) as $rawPart) {
                $part = trim($rawPart);
                if ($part === '' || !str_contains($part, '=')) {
                    return null;
                }

                [$key, $value] = explode('=', $part, 2);
                if ($key === '' || $value === '' || preg_match('/\s/', $key) === 1 || preg_match('/\s/', $value) === 1) {
                    return null;
                }

                if ($key === 't') {
                    if ($timestamp !== null) {
                        return null;
                    }
                    if (preg_match('/\A[1-9][0-9]*\z/', $value) !== 1) {
                        return null;
                    }
                    $parsedTs = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if (!is_int($parsedTs)) {
                        return null;
                    }
                    $timestamp = $parsedTs;
                } elseif ($key === 'v1') {
                    if (preg_match('/\A[0-9a-f]{64}\z/', $value) !== 1) {
                        return null;
                    }
                    if (count($signatures) >= self::MAX_SIGNATURES) {
                        return null;
                    }
                    $signatures[] = $value;
                } elseif (preg_match('/\A[a-z][a-z0-9_]{0,15}\z/', $key) !== 1) {
                    return null;
                }
            }

            if ($timestamp === null || $signatures === []) {
                return null;
            }

            return [
                'timestamp'  => $timestamp,
                'signatures' => $signatures,
            ];
        }

        public static function inferApiKeyIsTest(?string $apiKey): ?bool
        {
            if (!is_string($apiKey)) {
                return null;
            }
            $trimmed = trim($apiKey);
            if (str_starts_with($trimmed, 'pk_live_') || str_starts_with($trimmed, 'rk_live_')) {
                return false;
            }
            if (str_starts_with($trimmed, 'pk_test_') || str_starts_with($trimmed, 'rk_test_')) {
                return true;
            }

            return null;
        }

        public static function inferWebhookSecretIsTest(?string $secret): ?bool
        {
            if (!is_string($secret)) {
                return null;
            }
            $trimmed = trim($secret);
            if (str_starts_with($trimmed, 'whsec_live_')) {
                return false;
            }
            if (str_starts_with($trimmed, 'whsec_test_')) {
                return true;
            }

            return null;
        }

        public static function verify(
            string $rawBody,
            string $signatureHeader,
            string $secret,
            ?string $previousSecret = null,
            int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
            ?int $now = null
        ): bool {
            return self::verifyInternal(
                $rawBody,
                $signatureHeader,
                $secret,
                $previousSecret,
                $toleranceSeconds,
                $now
            ) !== null;
        }

        /**
         * @return list<string>|null Matched signing secret(s) on success, or null on verification failure.
         */
        private static function verifyInternal(
            string $rawBody,
            string $signatureHeader,
            string $secret,
            ?string $previousSecret = null,
            int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
            ?int $now = null
        ): ?array {
            if ($toleranceSeconds <= 0 || $toleranceSeconds > self::MAX_TOLERANCE_SECONDS) {
                return null;
            }

            $currentTime = $now ?? time();
            if ($currentTime <= 0) {
                return null;
            }

            if (strlen($rawBody) > self::MAX_BODY_BYTES || preg_match('//u', $rawBody) !== 1) {
                return null;
            }

            $parsed = self::parseHeader($signatureHeader);
            if ($parsed === null) {
                return null;
            }

            $secrets = self::collectActiveSecrets($secret, $previousSecret);
            $hasConfiguredSecrets = $secrets !== [];
            $evalSecrets = $hasConfiguredSecrets ? $secrets : [hash('sha256', 'pmo_paymos_constant_time_fallback')];

            $timestamp = $parsed['timestamp'];
            $signatures = $parsed['signatures'];
            $withinWindow = abs($currentTime - $timestamp) <= $toleranceSeconds;
            $signedPayload = $timestamp . '.' . $rawBody;

            $matched = 0;
            $matchedSecrets = [];
            foreach ($evalSecrets as $activeSecret) {
                $expected = hash_hmac('sha256', $signedPayload, $activeSecret);
                $secretMatched = false;
                foreach ($signatures as $candidate) {
                    if (hash_equals($expected, $candidate)) {
                        $matched |= 1;
                        $secretMatched = true;
                    }
                }
                if ($secretMatched && $hasConfiguredSecrets) {
                    $matchedSecrets[] = $activeSecret;
                }
            }

            if (!$hasConfiguredSecrets || !$withinWindow || $matched !== 1) {
                return null;
            }

            return $matchedSecrets;
        }

        /**
         * @param list<int> $allowedVersions
         * @return array<string, mixed>
         * @throws \RuntimeException
         */
        public static function verifyAndDecode(
            string $rawBody,
            string $signatureHeader,
            string $secret,
            ?string $previousSecret = null,
            int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
            ?int $now = null,
            array $allowedVersions = [1, 2]
        ): array {
            return self::verifyAndDecodeWithMatchedSecrets(
                $rawBody,
                $signatureHeader,
                $secret,
                $previousSecret,
                $toleranceSeconds,
                $now,
                $allowedVersions
            )['event'];
        }

        /**
         * @param list<int> $allowedVersions
         * @return array{event:array<string, mixed>, matched_secrets:list<string>}
         * @throws \RuntimeException
         */
        public static function verifyAndDecodeWithMatchedSecrets(
            string $rawBody,
            string $signatureHeader,
            string $secret,
            ?string $previousSecret = null,
            int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
            ?int $now = null,
            array $allowedVersions = [1, 2]
        ): array {
            $matchedSecrets = self::verifyInternal(
                $rawBody,
                $signatureHeader,
                $secret,
                $previousSecret,
                $toleranceSeconds,
                $now
            );
            if ($matchedSecrets === null) {
                throw new \RuntimeException('Webhook signature verification failed.', 401);
            }

            if (trim($rawBody) === '') {
                throw new \RuntimeException('Webhook body must be a non-empty JSON object.', 400);
            }

            try {
                $rawObject = json_decode($rawBody, false, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
                $decoded = json_decode($rawBody, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw new \RuntimeException('Webhook body is not valid JSON.', 400);
            }

            if (!$rawObject instanceof \stdClass || !is_array($decoded)) {
                throw new \RuntimeException('Webhook payload must be a JSON object.', 400);
            }

            $eventId = isset($decoded['event_id']) && is_string($decoded['event_id'])
                ? trim($decoded['event_id'])
                : '';
            if ($eventId === '' || preg_match('/\A[A-Za-z0-9._:-]{1,128}\z/', $eventId) !== 1) {
                throw new \RuntimeException('Webhook payload requires a valid string event_id.', 400);
            }

            $eventType = isset($decoded['event_type']) && is_string($decoded['event_type'])
                ? trim($decoded['event_type'])
                : '';
            if ($eventType === '' || preg_match('/\A[a-z0-9._-]{3,128}\z/', $eventType) !== 1) {
                throw new \RuntimeException('Webhook payload requires a valid string event_type.', 400);
            }

            $version = $decoded['version'] ?? null;
            if (!is_int($version) || !in_array($version, $allowedVersions, true)) {
                throw new \RuntimeException('Webhook payload schema version is missing or unsupported.', 400);
            }

            $occurredAt = $decoded['occurred_at'] ?? null;
            if (!is_int($occurredAt) || $occurredAt < 0) {
                throw new \RuntimeException('Webhook payload requires a non-negative integer occurred_at.', 400);
            }

            if (!property_exists($rawObject, 'data') || !$rawObject->data instanceof \stdClass || !is_array($decoded['data'])) {
                throw new \RuntimeException('Webhook payload requires an object data field.', 400);
            }

            return [
                'event'           => $decoded,
                'matched_secrets' => $matchedSecrets,
            ];
        }

        /**
         * Enforce fail-closed environment parity across configured API key, matched webhook secret
         * prefix (whsec_live_ / whsec_test_), and strict boolean data.is_test.
         *
         * @param array<string, mixed> $event
         * @param list<string>         $matchedSecrets
         * @throws \RuntimeException Code 403 on environment mismatch or conflicting credentials.
         */
        public static function assertEnvironmentParity(
            array $event,
            array $matchedSecrets = [],
            ?string $apiKey = null
        ): void {
            /** @var list<bool> $expectations */
            $expectations = [];

            $apiKeyIsTest = self::inferApiKeyIsTest($apiKey);
            if ($apiKeyIsTest !== null) {
                $expectations[] = $apiKeyIsTest;
            }

            foreach ($matchedSecrets as $secret) {
                $secretIsTest = self::inferWebhookSecretIsTest($secret);
                if ($secretIsTest !== null) {
                    $expectations[] = $secretIsTest;
                }
            }

            if ($expectations === []) {
                return;
            }

            $expectedIsTest = $expectations[0];
            foreach ($expectations as $item) {
                if ($item !== $expectedIsTest) {
                    throw new \RuntimeException(
                        'Webhook environment does not match configured Paymos environment.',
                        403
                    );
                }
            }

            $data = $event['data'] ?? null;
            if (
                !is_array($data)
                || !array_key_exists('is_test', $data)
                || !is_bool($data['is_test'])
                || $data['is_test'] !== $expectedIsTest
            ) {
                throw new \RuntimeException(
                    'Webhook payload environment does not match configured Paymos environment.',
                    403
                );
            }
        }

        /**
         * @return list<string>
         */
        private static function collectActiveSecrets(string $secret, ?string $previousSecret): array
        {
            $result = [];
            foreach ([$secret, $previousSecret] as $candidate) {
                if (!is_string($candidate) || $candidate === '') {
                    continue;
                }
                if (PmoPaymosSecurity::hasUnsafeControlChars($candidate) || preg_match('/\s/', $candidate) === 1) {
                    return [];
                }
                $result[] = $candidate;
            }

            return $result;
        }
    }
}

if (!class_exists('PmoPaymosApiException', false)) {
    /**
     * Exception carrying a sanitized RFC 9457 Problem Details payload.
     */
    final class PmoPaymosApiException extends \RuntimeException
    {
        /** @var array<string, mixed> */
        private array $problem;
        private int $httpStatus;

        /**
         * @param array<string, mixed> $problem
         */
        public function __construct(int $httpStatus, array $problem, ?\Throwable $previous = null)
        {
            $this->httpStatus = $httpStatus;
            $this->problem = $problem;
            $detail = isset($problem['detail']) && is_string($problem['detail'])
                ? $problem['detail']
                : 'Paymos API request failed.';

            parent::__construct($detail, $httpStatus, $previous);
        }

        public function getHttpStatus(): int
        {
            return $this->httpStatus;
        }

        /**
         * @return array<string, mixed>
         */
        public function getProblem(): array
        {
            return $this->problem;
        }
    }
}

if (!class_exists('PmoPaymosClient', false)) {
    /**
     * Zero-dependency PHP 8.1+ Paymos Merchant API client for Textpattern CMS 4.8+.
     */
    final class PmoPaymosClient
    {
        public const DEFAULT_TIMEOUT_SECONDS = 15;
        public const MIN_TIMEOUT_SECONDS = 5;
        public const MAX_TIMEOUT_SECONDS = 60;
        public const MAX_RESPONSE_BYTES = 4194304; // 4 MiB
        public const MAX_JSON_DEPTH = 32;
        public const STRICT_DECIMAL_PATTERN = '/\A(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,18})?\z/';

        private string $apiKey;
        private string $apiSecret;
        private string $projectId;
        private string $baseUrl;
        private int $timeoutSeconds;
        private bool $allowLoopback;

        /** @var callable(string, string, array<string, string>, string, array<int, mixed>): array{status:int, body:string}|null */
        private $transport;

        /** @var callable(): int */
        private $clock;

        /**
         * @param callable(string, string, array<string, string>, string, array<int, mixed>): array{status:int, body:string}|null $transport
         * @param callable(): int|null $clock
         */
        public function __construct(
            string $apiKey = '',
            string $apiSecret = '',
            string $projectId = '',
            string $baseUrl = PmoPaymosCatalog::DEFAULT_BASE_URL,
            int $timeoutSeconds = self::DEFAULT_TIMEOUT_SECONDS,
            ?callable $transport = null,
            ?callable $clock = null,
            bool $allowLoopback = false
        ) {
            if (PmoPaymosSecurity::hasUnsafeControlChars($apiKey) || preg_match('/[\s:]/', $apiKey) === 1) {
                throw new \InvalidArgumentException('Paymos API key must not contain whitespace, colons, or control characters.');
            }
            $cleanKey = trim($apiKey);
            if ($cleanKey !== '' && !PmoPaymosCatalog::isValidApiKeyFormat($cleanKey)) {
                throw new \InvalidArgumentException('Paymos API key must start with pk_live_, pk_test_, rk_live_, or rk_test_.');
            }
            if (PmoPaymosSecurity::hasUnsafeControlChars($apiSecret)) {
                throw new \InvalidArgumentException('Paymos API secret must not contain control characters.');
            }
            if (PmoPaymosSecurity::hasUnsafeControlChars($projectId)) {
                throw new \InvalidArgumentException('Paymos project_id must not contain control characters.');
            }

            $this->apiKey = $cleanKey;
            $this->apiSecret = trim($apiSecret);
            $this->projectId = trim($projectId);
            $this->allowLoopback = $allowLoopback;
            $this->baseUrl = PmoPaymosSecurity::validateBaseUrl($baseUrl, $allowLoopback);
            $this->timeoutSeconds = max(self::MIN_TIMEOUT_SECONDS, min(self::MAX_TIMEOUT_SECONDS, $timeoutSeconds));
            $this->transport = $transport;
            $this->clock = $clock ?? static fn(): int => time();
        }

        public function getBaseUrl(): string
        {
            return $this->baseUrl;
        }

        public function hasCredentials(): bool
        {
            return $this->apiKey !== '' && $this->apiSecret !== '';
        }

        /**
         * Query canonical unauthenticated Paymos server time via GET /v1/time.
         *
         * @return array<string, mixed>
         */
        public function getTime(): array
        {
            return $this->request('GET', '/v1/time', null, [], false);
        }

        /**
         * Create a hosted Paymos checkout invoice via POST /v1/invoices.
         *
         * @param array<string, mixed> $params
         * @return array<string, mixed>
         */
        public function createInvoice(array $params): array
        {
            $this->requirePaymentKey();

            $rawProjectId = $params['project_id'] ?? $this->projectId;
            if (!is_string($rawProjectId)) {
                throw new \InvalidArgumentException('A valid Paymos project_id is required to create an invoice.');
            }
            $projectId = trim($rawProjectId);
            if (
                preg_match('/\A[A-Za-z0-9_-]{4,128}\z/', $projectId) !== 1
                || PmoPaymosSecurity::containsSecretPrefix($projectId)
            ) {
                throw new \InvalidArgumentException('A valid Paymos project_id is required to create an invoice.');
            }

            $rawCurrency = $params['currency'] ?? 'USD';
            if (!is_string($rawCurrency)) {
                throw new \InvalidArgumentException('Unsupported Paymos currency.');
            }
            $currency = strtoupper(trim($rawCurrency));
            if (!PmoPaymosCatalog::isSupportedPricingCurrency($currency)) {
                throw new \InvalidArgumentException('Unsupported Paymos currency.');
            }

            $amount = self::validateAmount($params['amount'] ?? null, $currency);

            $rawOrderId = isset($params['external_order_id']) && is_string($params['external_order_id'])
                ? trim($params['external_order_id'])
                : '';
            $externalOrderId = $rawOrderId !== '' ? $rawOrderId : ('txp_' . PmoPaymosSigning::generateUuidV4());
            if (
                PmoPaymosSecurity::hasUnsafeControlChars($externalOrderId)
                || strlen($externalOrderId) > 128
                || str_starts_with($externalOrderId, 'wgt_')
            ) {
                throw new \InvalidArgumentException('external_order_id must be 1-128 characters without control characters and cannot start with "wgt_".');
            }

            $payload = [
                'project_id'        => $projectId,
                'amount'            => $amount,
                'currency'          => $currency,
                'external_order_id' => $externalOrderId,
            ];

            if (isset($params['network']) && is_string($params['network']) && trim($params['network']) !== '') {
                if (!PmoPaymosCatalog::isSupportedAsset($currency)) {
                    throw new \InvalidArgumentException('network may only be set on crypto-priced invoices.');
                }
                $network = strtoupper(trim($params['network']));
                if (!PmoPaymosCatalog::isSupportedDepositNetwork($network)) {
                    throw new \InvalidArgumentException('Unsupported Paymos deposit network.');
                }
                $payload['network'] = $network;
            }

            if (isset($params['client_id']) && is_string($params['client_id']) && trim($params['client_id']) !== '') {
                $clientId = trim($params['client_id']);
                if (PmoPaymosSecurity::hasUnsafeControlChars($clientId)) {
                    throw new \InvalidArgumentException('client_id must not contain control characters.');
                }
                $payload['client_id'] = PmoPaymosSecurity::safeSubstr($clientId, 200);
            }

            if (isset($params['customer_fee_percent']) && $params['customer_fee_percent'] !== '') {
                if (is_bool($params['customer_fee_percent'])) {
                    throw new \InvalidArgumentException('customer_fee_percent must be an integer between 0 and 100.');
                }
                $feePercent = filter_var(
                    $params['customer_fee_percent'],
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 0, 'max_range' => 100]]
                );
                if (!is_int($feePercent)) {
                    throw new \InvalidArgumentException('customer_fee_percent must be an integer between 0 and 100.');
                }
                $payload['customer_fee_percent'] = $feePercent;
            }

            if (array_key_exists('products', $params) && $params['products'] !== null) {
                if (!is_array($params['products']) || $params['products'] === [] || count($params['products']) > 50) {
                    throw new \InvalidArgumentException('Invoice products must contain 1 to 50 items when provided.');
                }
                $sanitizedProducts = [];
                foreach ($params['products'] as $item) {
                    if (!is_array($item)) {
                        throw new \InvalidArgumentException('Each product item must be an associative array.');
                    }
                    $title = isset($item['title']) && is_string($item['title']) ? trim($item['title']) : '';
                    if ($title === '' || PmoPaymosSecurity::hasUnsafeControlChars($title)) {
                        throw new \InvalidArgumentException('Each product item requires a valid title.');
                    }
                    $qty = filter_var(
                        $item['quantity'] ?? null,
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1, 'max_range' => 2147483647]]
                    );
                    if (!is_int($qty) || is_bool($item['quantity'] ?? null)) {
                        throw new \InvalidArgumentException('Each product item requires an integer quantity between 1 and 2147483647.');
                    }
                    $rawUnitAmount = $item['unit_amount'] ?? null;
                    if (is_bool($rawUnitAmount) || (!is_string($rawUnitAmount) && !is_int($rawUnitAmount) && !is_float($rawUnitAmount))) {
                        throw new \InvalidArgumentException('Each product item requires a valid decimal unit_amount string.');
                    }
                    $unitAmount = trim((string) $rawUnitAmount);
                    if (preg_match(self::STRICT_DECIMAL_PATTERN, $unitAmount) !== 1) {
                        throw new \InvalidArgumentException('Each product item requires a canonical decimal unit_amount string without leading zeros.');
                    }
                    $cleanItem = [
                        'title'       => PmoPaymosSecurity::safeSubstr($title, 200),
                        'quantity'    => $qty,
                        'unit_amount' => $unitAmount,
                    ];
                    if (isset($item['description']) && is_string($item['description']) && trim($item['description']) !== '') {
                        if (PmoPaymosSecurity::hasUnsafeControlChars($item['description'])) {
                            throw new \InvalidArgumentException('Product description must not contain control characters.');
                        }
                        $cleanItem['description'] = PmoPaymosSecurity::safeSubstr(trim($item['description']), 2000);
                    }
                    $sanitizedProducts[] = $cleanItem;
                }
                $payload['products'] = $sanitizedProducts;
            }

            $response = $this->request('POST', '/v1/invoices', $payload, [], true);
            self::assertSafeResponseCheckoutUrl($response);

            return $response;
        }

        /**
         * @return array<string, mixed>
         */
        public function getInvoice(string $invoiceId): array
        {
            $this->requirePaymentKey();
            $cleanId = self::validateResourceId($invoiceId, 'invoice_id');
            $response = $this->request('GET', '/v1/invoices/' . rawurlencode($cleanId), null, [], true);
            self::assertSafeResponseCheckoutUrl($response);

            return $response;
        }

        /**
         * List invoices via GET /v1/invoices (flat InvoiceListItemContract).
         *
         * @param array<string, scalar|list<scalar>|null> $filters
         * @return array<string, mixed>
         */
        public function listInvoices(array $filters = []): array
        {
            $this->requirePaymentKey();

            return $this->request('GET', '/v1/invoices', null, $filters, true);
        }

        /**
         * Cancel an open invoice via POST /v1/invoices/{id}/cancel with JSON {"reason": "..."} (1..500 chars).
         *
         * @return array<string, mixed>
         */
        public function cancelInvoice(string $invoiceId, ?string $reason = null): array
        {
            $this->requirePaymentKey();
            $cleanId = self::validateResourceId($invoiceId, 'invoice_id');

            $effectiveReason = $reason ?? 'Cancelled by merchant';
            if (PmoPaymosSecurity::hasUnsafeControlChars($effectiveReason)) {
                throw new \InvalidArgumentException('Cancellation reason must not contain control characters or invalid UTF-8.');
            }

            $cleanReason = trim($effectiveReason);
            $charLen = function_exists('mb_strlen')
                ? mb_strlen($cleanReason, 'UTF-8')
                : (int) preg_match_all('/./us', $cleanReason);
            if ($cleanReason === '' || $charLen > 500) {
                throw new \InvalidArgumentException('Cancellation reason must be between 1 and 500 characters.');
            }

            $response = $this->request(
                'POST',
                '/v1/invoices/' . rawurlencode($cleanId) . '/cancel',
                ['reason' => $cleanReason],
                [],
                true
            );
            self::assertSafeResponseCheckoutUrl($response);

            return $response;
        }

        /**
         * Confirm payment asset and network on an invoice via POST /v1/invoices/{id}/confirm-payment.
         *
         * @return array<string, mixed>
         */
        public function confirmInvoicePayment(string $invoiceId, string $currency, string $network): array
        {
            $this->requirePaymentKey();
            $cleanId = self::validateResourceId($invoiceId, 'invoice_id');
            $cleanCurrency = strtoupper(trim($currency));
            if (!PmoPaymosCatalog::isSupportedAsset($cleanCurrency)) {
                throw new \InvalidArgumentException('Unsupported Paymos settlement asset for confirm-payment.');
            }
            $cleanNetwork = strtoupper(trim($network));
            if (!PmoPaymosCatalog::isSupportedDepositNetwork($cleanNetwork)) {
                throw new \InvalidArgumentException('Unsupported Paymos deposit network for confirm-payment.');
            }

            $response = $this->request(
                'POST',
                '/v1/invoices/' . rawurlencode($cleanId) . '/confirm-payment',
                [
                    'currency' => $cleanCurrency,
                    'network'  => $cleanNetwork,
                ],
                [],
                true
            );
            self::assertSafeResponseCheckoutUrl($response);

            return $response;
        }

        /**
         * Create a server-calculated full or overpayment refund via POST /v1/refunds.
         *
         * @return array<string, mixed>
         */
        public function createRefund(string $invoiceId, string $mode, string $externalOrderId): array
        {
            $this->requirePaymentKey();
            $cleanInvoiceId = self::validateResourceId($invoiceId, 'invoice_id');
            $cleanMode = strtolower(trim($mode));
            if (!in_array($cleanMode, PmoPaymosCatalog::REFUND_MODES, true)) {
                throw new \InvalidArgumentException('Refund mode must be "full" or "overpayment".');
            }
            $cleanOrderId = trim($externalOrderId);
            if ($cleanOrderId === '' || strlen($cleanOrderId) > 200 || PmoPaymosSecurity::hasUnsafeControlChars($cleanOrderId)) {
                throw new \InvalidArgumentException('Refund external_order_id is required (max 200 chars, no control chars).');
            }

            return $this->request('POST', '/v1/refunds', [
                'invoice_id'        => $cleanInvoiceId,
                'mode'              => $cleanMode,
                'external_order_id' => $cleanOrderId,
            ], [], true);
        }

        /**
         * Fetch merchant balances via GET /v1/balances (requires payout key rk_live_* / rk_test_*).
         * Returns a top-level list of BalanceContract items.
         *
         * @return list<array<string, mixed>>
         */
        public function getBalances(): array
        {
            $this->requirePayoutKey();

            /** @var list<array<string, mixed>> $result */
            $result = $this->request('GET', '/v1/balances', null, [], true, true);

            return $result;
        }

        /**
         * @param array<string, string> $headers
         * @return array<int, mixed>
         */
        public function buildCurlOptions(string $method, string $url, array $headers, string $body): array
        {
            if (!defined('CURLOPT_URL')) {
                return [];
            }

            $headerLines = [];
            foreach ($headers as $name => $value) {
                $headerLines[] = $name . ': ' . $value;
            }

            $options = [
                CURLOPT_URL            => $url,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_HTTPHEADER     => $headerLines,
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS      => 0,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_TIMEOUT        => $this->timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => min(10, $this->timeoutSeconds),
            ];

            if (defined('CURLOPT_SSLVERSION') && defined('CURL_SSLVERSION_TLSv1_2')) {
                $options[CURLOPT_SSLVERSION] = CURL_SSLVERSION_TLSv1_2;
            }

            if (!$this->allowLoopback) {
                if (defined('CURLOPT_PROTOCOLS_STR')) {
                    $options[CURLOPT_PROTOCOLS_STR] = 'https';
                    if (defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
                        $options[CURLOPT_REDIR_PROTOCOLS_STR] = 'https';
                    }
                } elseif (defined('CURLPROTO_HTTPS')) {
                    $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
                    if (defined('CURLOPT_REDIR_PROTOCOLS')) {
                        $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
                    }
                }
            }

            if ($body !== '') {
                $options[CURLOPT_POSTFIELDS] = $body;
            }

            return $options;
        }

        /**
         * @throws \InvalidArgumentException
         */
        public static function validateAmount(mixed $rawAmount, string $currency): string
        {
            if (is_bool($rawAmount) || (!is_string($rawAmount) && !is_int($rawAmount) && !is_float($rawAmount))) {
                throw new \InvalidArgumentException('Invoice amount must be a positive decimal string.');
            }

            $clean = trim((string) $rawAmount);
            if (
                preg_match(self::STRICT_DECIMAL_PATTERN, $clean) !== 1
                || preg_match('/[1-9]/', $clean) !== 1
            ) {
                throw new \InvalidArgumentException('Invoice amount must be a strictly positive canonical decimal string without leading zeros.');
            }

            $maxDecimals = PmoPaymosCatalog::getCurrencyDecimals($currency);
            if ($maxDecimals === null) {
                throw new \InvalidArgumentException('Unsupported Paymos currency.');
            }

            if (str_contains($clean, '.')) {
                $frac = substr($clean, strpos($clean, '.') + 1);
                if ($maxDecimals === 0 || strlen($frac) > $maxDecimals) {
                    throw new \InvalidArgumentException('Invoice amount exceeds allowed decimal precision for currency.');
                }
            }

            return $clean;
        }

        /**
         * @param array<string, string> $headers
         * @return list<string>
         */
        public static function buildStreamHeaderLines(array $headers): array
        {
            $headerLines = [];
            $hasConnectionHeader = false;
            foreach ($headers as $name => $value) {
                if (PmoPaymosSecurity::hasUnsafeControlChars($name) || PmoPaymosSecurity::hasUnsafeControlChars($value)) {
                    throw new \InvalidArgumentException('HTTP header contains invalid control characters.');
                }
                if (strtolower(trim($name)) === 'connection') {
                    $hasConnectionHeader = true;
                }
                $headerLines[] = $name . ': ' . $value;
            }
            if (!$hasConnectionHeader) {
                $headerLines[] = 'Connection: close';
            }

            return $headerLines;
        }

        /**
         * @param array<string, mixed>|null $payload
         * @param array<string, scalar|list<scalar>|null> $queryParams
         * @return array<int|string, mixed>
         */
        private function request(
            string $method,
            string $path,
            ?array $payload,
            array $queryParams,
            bool $authenticated,
            bool $allowListResponse = false
        ): array {
            $upperMethod = strtoupper(trim($method));
            $validPath = PmoPaymosSigning::validatePath($path);
            $query = PmoPaymosSigning::buildCanonicalQuery($queryParams);
            if ($this->apiSecret !== '') {
                PmoPaymosSecurity::assertNoEmbeddedSecret($validPath, $this->apiSecret, 'request path');
                PmoPaymosSecurity::assertNoEmbeddedSecret($query, $this->apiSecret, 'query string');
            }
            $body = $payload !== null
                ? json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
                : '';

            $headers = [
                'Accept'     => 'application/json',
                'User-Agent' => PmoPaymosCatalog::userAgent(),
            ];

            if ($body !== '') {
                $headers['Content-Type'] = 'application/json; charset=utf-8';
            } elseif (in_array($upperMethod, ['POST', 'PUT', 'PATCH'], true)) {
                $headers['Content-Length'] = '0';
            }

            if ($authenticated) {
                if (!$this->hasCredentials()) {
                    $res = PmoPaymosSecurity::problemResponse(401, 'missing_api_credentials', 'Paymos API credentials are not configured.');
                    throw new PmoPaymosApiException(401, $res['payload']);
                }
                $timestamp = (string) ($this->clock)();
                $signed = PmoPaymosSigning::buildSignedHeaders(
                    $this->apiKey,
                    $this->apiSecret,
                    $timestamp,
                    $upperMethod,
                    $validPath,
                    $query,
                    $body
                );
                $headers['Authorization'] = $signed['Authorization'];
                $headers['X-Request-Timestamp'] = $signed['X-Request-Timestamp'];
            }

            $url = $this->baseUrl . $validPath . $query;
            $curlOptions = $this->buildCurlOptions($upperMethod, $url, $headers, $body);

            if ($this->transport !== null) {
                /** @var array{status:int, body:string} $result */
                $result = ($this->transport)($upperMethod, $url, $headers, $body, $curlOptions);
                $status = (int) ($result['status'] ?? 0);
                $rawBody = (string) ($result['body'] ?? '');
                if (strlen($rawBody) > self::MAX_RESPONSE_BYTES) {
                    $res = PmoPaymosSecurity::problemResponse(502, 'response_too_large', 'Upstream API response exceeded safety limit.');
                    throw new PmoPaymosApiException(502, $res['payload']);
                }
            } elseif (function_exists('curl_init')) {
                [$status, $rawBody] = $this->executeCurl($curlOptions);
            } else {
                [$status, $rawBody] = $this->executeStream($upperMethod, $url, $headers, $body);
            }

            if ($status >= 300 && $status < 400) {
                $res = PmoPaymosSecurity::problemResponse(502, 'redirect_blocked', 'Upstream HTTP redirects are not permitted.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            if ($status < 200 || $status >= 300) {
                throw $this->buildSanitizedApiException($status, $rawBody);
            }

            if (trim($rawBody) === '') {
                $res = PmoPaymosSecurity::problemResponse(502, 'empty_upstream_response', 'Paymos API returned an empty response body.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            try {
                $rawShape = json_decode($rawBody, false, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
                $decoded = json_decode($rawBody, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $res = PmoPaymosSecurity::problemResponse(502, 'invalid_upstream_json', 'Paymos API returned malformed JSON.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            if ($allowListResponse) {
                if (!is_array($rawShape) || !is_array($decoded) || !array_is_list($decoded)) {
                    $res = PmoPaymosSecurity::problemResponse(502, 'invalid_upstream_payload', 'Paymos API returned a non-list JSON payload.');
                    throw new PmoPaymosApiException(502, $res['payload']);
                }
            } elseif (!$rawShape instanceof \stdClass || !is_array($decoded)) {
                $res = PmoPaymosSecurity::problemResponse(502, 'invalid_upstream_payload', 'Paymos API returned a non-object JSON payload.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            return $decoded;
        }

        /**
         * @param array<int, mixed> $options
         * @return array{0:int, 1:string}
         */
        private function executeCurl(array $options): array
        {
            $ch = curl_init();
            if ($ch === false) {
                $res = PmoPaymosSecurity::problemResponse(502, 'transport_init_failed', 'Failed to initialize HTTPS client.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            $buffer = '';
            $bytesReceived = 0;
            $overflowed = false;

            $options[CURLOPT_WRITEFUNCTION] = static function ($handle, string $chunk) use (&$buffer, &$bytesReceived, &$overflowed): int {
                $len = strlen($chunk);
                if ($bytesReceived + $len > self::MAX_RESPONSE_BYTES) {
                    $overflowed = true;

                    return 0;
                }
                $buffer .= $chunk;
                $bytesReceived += $len;

                return $len;
            };

            curl_setopt_array($ch, $options);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errno = curl_errno($ch);
            curl_close($ch);

            if ($overflowed) {
                $res = PmoPaymosSecurity::problemResponse(502, 'response_too_large', 'Upstream API response exceeded safety limit.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }
            if ($ok === false || $errno !== 0) {
                $res = PmoPaymosSecurity::problemResponse(502, 'upstream_transport_error', 'HTTPS transport error while contacting Paymos API.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            return [$status, $buffer];
        }

        /**
         * @param array<string, string> $headers
         * @return array{0:int, 1:string}
         */
        private function executeStream(string $method, string $url, array $headers, string $body): array
        {
            $headerLines = self::buildStreamHeaderLines($headers);

            $sslOptions = [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ];
            $cryptoMethod = self::buildStreamTlsCryptoMethod();
            if ($cryptoMethod !== 0) {
                $sslOptions['crypto_method'] = $cryptoMethod;
            }

            $context = stream_context_create([
                'http' => [
                    'method'           => $method,
                    'header'           => implode("\r\n", $headerLines),
                    'content'          => $body,
                    'timeout'          => $this->timeoutSeconds,
                    'ignore_errors'    => true,
                    'follow_location'  => 0,
                    'max_redirects'    => 0,
                    'protocol_version' => 1.1,
                ],
                'ssl' => $sslOptions,
            ]);

            $stream = @fopen($url, 'rb', false, $context);
            if ($stream === false) {
                $res = PmoPaymosSecurity::problemResponse(502, 'upstream_transport_error', 'HTTPS transport error while contacting Paymos API.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            $meta = stream_get_meta_data($stream);
            $rawBody = stream_get_contents($stream, self::MAX_RESPONSE_BYTES + 1);
            fclose($stream);

            if (!is_string($rawBody)) {
                $res = PmoPaymosSecurity::problemResponse(502, 'upstream_transport_error', 'Failed reading response from Paymos API.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }
            if (strlen($rawBody) > self::MAX_RESPONSE_BYTES) {
                $res = PmoPaymosSecurity::problemResponse(502, 'response_too_large', 'Upstream API response exceeded safety limit.');
                throw new PmoPaymosApiException(502, $res['payload']);
            }

            $status = 0;
            $wrapperData = $meta['wrapper_data'] ?? [];
            if (is_array($wrapperData)) {
                foreach ($wrapperData as $line) {
                    if (is_string($line) && preg_match('/\AHTTP\/\d(?:\.\d)?\s+(\d{3})\b/', $line, $m) === 1) {
                        $status = (int) $m[1];
                    }
                }
            }

            return [$status, $rawBody];
        }

        private static function buildStreamTlsCryptoMethod(): int
        {
            $method = 0;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }

            return $method;
        }

        private function buildSanitizedApiException(int $status, string $rawBody): PmoPaymosApiException
        {
            $resolvedStatus = ($status >= 400 && $status <= 599) ? $status : 502;
            $code = match ($resolvedStatus) {
                400     => 'validation',
                401     => 'authentication',
                403     => 'permission',
                404     => 'not_found',
                409     => 'conflict',
                410     => 'gone',
                415     => 'unsupported_media_type',
                429     => 'rate_limit',
                500     => 'server',
                503     => 'unavailable',
                default => $resolvedStatus >= 500 ? 'upstream_error' : 'bad_request',
            };
            $detail = 'Upstream Paymos API request failed.';
            $explicitSecrets = array_values(array_filter([$this->apiKey, $this->apiSecret]));

            if ($rawBody !== '' && strlen($rawBody) <= self::MAX_RESPONSE_BYTES) {
                try {
                    $decoded = json_decode($rawBody, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $decoded = null;
                }
                if (is_array($decoded) && !array_is_list($decoded)) {
                    if (isset($decoded['code']) && is_string($decoded['code']) && trim($decoded['code']) !== '') {
                        $code = PmoPaymosSecurity::redactSecrets($decoded['code'], $explicitSecrets);
                    }
                    if (isset($decoded['detail']) && is_string($decoded['detail']) && trim($decoded['detail']) !== '') {
                        $detail = PmoPaymosSecurity::redactSecrets($decoded['detail'], $explicitSecrets);
                    }
                }
            }

            $problem = PmoPaymosSecurity::problemResponse($resolvedStatus, $code, $detail);

            return new PmoPaymosApiException($resolvedStatus, $problem['payload']);
        }

        private function requirePaymentKey(): void
        {
            if (!$this->hasCredentials()) {
                $res = PmoPaymosSecurity::problemResponse(401, 'missing_api_credentials', 'Paymos API key and API secret must be configured.');
                throw new PmoPaymosApiException(401, $res['payload']);
            }
            if (!PmoPaymosCatalog::isPaymentApiKey($this->apiKey)) {
                $res = PmoPaymosSecurity::problemResponse(403, 'invalid_api_key_scope', 'Invoice endpoints require a Paymos payment API key (pk_live_* or pk_test_*).');
                throw new PmoPaymosApiException(403, $res['payload']);
            }
        }

        private function requirePayoutKey(): void
        {
            if (!$this->hasCredentials()) {
                $res = PmoPaymosSecurity::problemResponse(401, 'missing_api_credentials', 'Paymos API key and API secret must be configured.');
                throw new PmoPaymosApiException(401, $res['payload']);
            }
            if (!PmoPaymosCatalog::isPayoutApiKey($this->apiKey)) {
                $res = PmoPaymosSecurity::problemResponse(403, 'invalid_api_key_scope', 'Balance endpoints require a Paymos payout API key (rk_live_* or rk_test_*).');
                throw new PmoPaymosApiException(403, $res['payload']);
            }
        }

        /**
         * @param array<string, mixed> $response
         */
        private static function assertSafeResponseCheckoutUrl(array $response): void
        {
            if (isset($response['payment_url']) && is_string($response['payment_url']) && $response['payment_url'] !== '') {
                if (!PmoPaymosSecurity::isSafeCheckoutUrl($response['payment_url'])) {
                    $res = PmoPaymosSecurity::problemResponse(502, 'untrusted_checkout_url', 'Paymos API returned an untrusted checkout URL.');
                    throw new PmoPaymosApiException(502, $res['payload']);
                }
            }
        }

        private static function validateResourceId(string $id, string $name): string
        {
            $clean = trim($id);
            if (preg_match('/\A[A-Za-z0-9_-]{4,128}\z/', $clean) !== 1 || PmoPaymosSecurity::containsSecretPrefix($clean)) {
                throw new \InvalidArgumentException("Invalid Paymos {$name} format.");
            }

            return $clean;
        }
    }
}

if (!class_exists('PmoPaymosPlugin', false)) {
    /**
     * Textpattern CMS 4.8+ controller for pmo_paymos:
     * - Public tags: <txp:pmo_paymos_button ... /> and <txp:pmo_paymos_style />
     * - Admin preferences panel (plugin_prefs.pmo_paymos) with write-only secret handling
     * - Plugin lifecycle hooks (plugin_lifecycle.pmo_paymos)
     * - Hardened public pretext webhook dispatcher emitting RFC 9457 Problem Details
     */
    final class PmoPaymosPlugin
    {
        public const PREF_EVENT = 'pmo_paymos';

        /**
         * Canonical preference keys and default values.
         *
         * @var array<string, string>
         */
        public const DEFAULT_PREFS = [
            'pmo_paymos_api_key'             => '',
            'pmo_paymos_api_secret'          => '',
            'pmo_paymos_project_id'          => '',
            'pmo_paymos_webhook_secret'      => '',
            'pmo_paymos_prev_webhook_secret' => '',
            'pmo_paymos_base_url'            => PmoPaymosCatalog::DEFAULT_BASE_URL,
            'pmo_paymos_webhook_path'        => '/paymos/webhook',
            'pmo_paymos_webhook_tolerance'   => '300',
            'pmo_paymos_default_currency'    => 'USD',
            'pmo_paymos_button_label'        => 'Pay with Paymos',
        ];

        private static bool $booted = false;
        private static bool $webhookDispatched = false;

        /** @var array<string, string>|null */
        private ?array $memoryPrefs;

        /** @var callable(array<string, mixed>): void|null */
        private $webhookHandler = null;

        /** @var callable(int, array<string, string>, string): void|null */
        private $responseEmitter = null;

        /** @var callable(int): string|null */
        private $bodyReader = null;

        /**
         * @param array<string, string>|null $memoryPrefs Optional isolated preference store for tests.
         */
        public function __construct(?array $memoryPrefs = null)
        {
            $this->memoryPrefs = $memoryPrefs;
        }

        /**
         * Register Textpattern 4.8+ admin/public callbacks and tags idempotently.
         */
        public static function boot(): void
        {
            if (self::$booted) {
                return;
            }

            $interface = self::detectInterface();
            if ($interface === '') {
                return;
            }

            self::$booted = true;

            if ($interface === 'admin') {
                if (function_exists('add_privs')) {
                    add_privs('plugin_prefs.pmo_paymos', '1');
                }
                if (function_exists('register_callback')) {
                    register_callback('pmo_paymos_prefs', 'plugin_prefs.pmo_paymos');
                    register_callback('pmo_paymos_lifecycle', 'plugin_lifecycle.pmo_paymos');
                }
            } elseif ($interface === 'public') {
                if (class_exists('\Textpattern\Tag\Registry') && class_exists('\Txp')) {
                    \Txp::get('\Textpattern\Tag\Registry')
                        ->register('pmo_paymos_button')
                        ->register('pmo_paymos_style');
                }
                if (function_exists('register_callback')) {
                    register_callback('pmo_paymos_webhook_pretext', 'pretext', '', 1);
                    register_callback('pmo_paymos_webhook_dispatch', 'pretext', '', 0);
                }
            }
        }

        /**
         * Reset boot and webhook dispatch guards (for isolated unit tests).
         */
        public static function resetBootState(): void
        {
            self::$booted = false;
            self::$webhookDispatched = false;
        }

        /**
         * Execute early pretext (pre=1) cache suppression only, without dispatching or exiting.
         *
         * Sets $GLOBALS['pretext']['feed'] = 'pmo_paymos' when the request matches the configured
         * webhook path so Textpattern skips handle_lastmod() while still loading order 5..9 plugins.
         */
        public static function suppressPretextCache(): bool
        {
            return (new self())->suppressPretextCacheIfMatched();
        }

        /**
         * Execute pretext (pre=0) webhook dispatch at most once per request after all plugins load.
         */
        public static function dispatchWebhookOnce(): bool
        {
            if (self::$webhookDispatched) {
                return false;
            }

            $matched = (new self())->dispatchWebhookIfMatched();
            if ($matched) {
                self::$webhookDispatched = true;
            }

            return $matched;
        }

        public static function detectInterface(): string
        {
            if (defined('TXPINTERFACE') && is_string(TXPINTERFACE)) {
                return TXPINTERFACE;
            }
            if (defined('txpinterface') && is_string(txpinterface)) {
                return txpinterface;
            }

            return '';
        }

        /**
         * @param callable(array<string, mixed>): void|null $handler
         */
        public function setWebhookHandler(?callable $handler): void
        {
            $this->webhookHandler = $handler;
        }

        /**
         * @param callable(int, array<string, string>, string): void|null $emitter
         */
        public function setResponseEmitter(?callable $emitter): void
        {
            $this->responseEmitter = $emitter;
        }

        /**
         * @param callable(int): string|null $reader
         */
        public function setBodyReader(?callable $reader): void
        {
            $this->bodyReader = $reader;
        }

        public function getPref(string $key, ?string $default = null): string
        {
            $fallback = $default ?? (self::DEFAULT_PREFS[$key] ?? '');

            if ($this->memoryPrefs !== null) {
                $val = $this->memoryPrefs[$key] ?? '';

                return $val !== '' ? trim($val) : $fallback;
            }

            if (function_exists('get_pref')) {
                $val = get_pref($key, $fallback);
                if (is_string($val)) {
                    $trimmed = trim($val);

                    return $trimmed !== '' ? $trimmed : $fallback;
                }
                if (is_int($val) || is_float($val)) {
                    return trim((string) $val);
                }
            }

            return $fallback;
        }

        public function setPref(string $key, string $value, int $position = 0): void
        {
            if ($this->memoryPrefs !== null) {
                $this->memoryPrefs[$key] = $value;

                return;
            }

            if (function_exists('set_pref')) {
                $prefType = defined('PREF_HIDDEN') ? PREF_HIDDEN : 2;
                $prefScope = defined('PREF_GLOBAL') ? PREF_GLOBAL : false;
                set_pref($key, $value, self::PREF_EVENT, $prefType, 'text_input', $position, $prefScope);
            }
        }

        /**
         * @return array<string, string>
         */
        public function exportMemoryPrefs(): array
        {
            return $this->memoryPrefs ?? [];
        }

        public function handleLifecycle(string $event, string $step): void
        {
            if ($step === 'installed' || $step === 'enabled') {
                $pos = 10;
                foreach (self::DEFAULT_PREFS as $key => $defaultVal) {
                    if ($this->memoryPrefs !== null) {
                        if (!array_key_exists($key, $this->memoryPrefs)) {
                            $this->memoryPrefs[$key] = $defaultVal;
                        }
                    } elseif (function_exists('get_pref') && function_exists('set_pref')) {
                        $existing = get_pref($key, null);
                        if ($existing === null) {
                            $this->setPref($key, $defaultVal, $pos);
                        }
                    }
                    $pos += 10;
                }
            } elseif ($step === 'deleted') {
                if ($this->memoryPrefs !== null) {
                    $this->memoryPrefs = [];
                } elseif (function_exists('remove_pref')) {
                    remove_pref(null, self::PREF_EVENT);
                }
            }
        }

        /**
         * Build a configured PmoPaymosClient from stored plugin preferences.
         */
        public function buildClient(?callable $transport = null, ?callable $clock = null, bool $allowLoopback = false): PmoPaymosClient
        {
            return new PmoPaymosClient(
                $this->getPref('pmo_paymos_api_key', ''),
                $this->getPref('pmo_paymos_api_secret', ''),
                $this->getPref('pmo_paymos_project_id', ''),
                $this->getPref('pmo_paymos_base_url', PmoPaymosCatalog::DEFAULT_BASE_URL),
                PmoPaymosClient::DEFAULT_TIMEOUT_SECONDS,
                $transport,
                $clock,
                $allowLoopback
            );
        }

        /**
         * @param array<string, mixed> $params
         * @return array<string, mixed>
         */
        public function createInvoice(array $params, ?callable $transport = null, ?callable $clock = null): array
        {
            if (isset($params['currency'])) {
                if (!is_string($params['currency'])) {
                    throw new \InvalidArgumentException('Unsupported Paymos currency.');
                }
                if (trim($params['currency']) === '') {
                    $params['currency'] = $this->getPref('pmo_paymos_default_currency', 'USD');
                }
            } else {
                $params['currency'] = $this->getPref('pmo_paymos_default_currency', 'USD');
            }

            return $this->buildClient($transport, $clock)->createInvoice($params);
        }

        /**
         * Render <txp:pmo_paymos_button ... /> tag safely.
         *
         * @param array<string, mixed> $atts
         */
        public function renderButtonTag(array $atts, ?string $thing = null): string
        {
            $defaults = [
                'invoice' => '',
                'url'     => '',
                'label'   => '',
                'class'   => '',
                'id'      => '',
                'target'  => '_blank',
            ];

            if (function_exists('lAtts')) {
                $resolved = lAtts($defaults, $atts);
                if (!is_array($resolved)) {
                    $resolved = $defaults;
                }
            } else {
                $resolved = $defaults;
                foreach ($defaults as $k => $v) {
                    if (array_key_exists($k, $atts) && (is_string($atts[$k]) || is_int($atts[$k]) || is_float($atts[$k]))) {
                        $resolved[$k] = (string) $atts[$k];
                    }
                }
            }

            $invoice = trim((string) ($resolved['invoice'] ?? ''));
            $url = trim((string) ($resolved['url'] ?? ''));
            $hasInvoice = $invoice !== '';
            $hasUrl = $url !== '';

            // Require strictly ONE target (invoice XOR url).
            if ($hasInvoice === $hasUrl) {
                return '';
            }

            if ($hasInvoice) {
                try {
                    $checkoutUrl = PmoPaymosSecurity::buildCheckoutUrl($invoice);
                } catch (\InvalidArgumentException) {
                    return '';
                }
            } else {
                $checkoutUrl = $url;
                if (!PmoPaymosSecurity::isSafeCheckoutUrl($checkoutUrl)) {
                    return '';
                }
            }

            $labelRaw = null;
            if ($thing !== null && trim($thing) !== '') {
                $parsedThing = function_exists('parse') ? (string) parse($thing) : $thing;
                $strippedThing = trim(strip_tags($parsedThing));
                if ($strippedThing !== '') {
                    $labelRaw = html_entity_decode($strippedThing, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
            if ($labelRaw === null) {
                $attrLabel = trim((string) ($resolved['label'] ?? ''));
                if ($attrLabel !== '') {
                    $labelRaw = html_entity_decode($attrLabel, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }

            return $this->renderCheckoutButton(
                $checkoutUrl,
                $labelRaw,
                (string) ($resolved['class'] ?? ''),
                (string) ($resolved['id'] ?? ''),
                (string) ($resolved['target'] ?? '_blank')
            );
        }

        /**
         * Render a strictly validated, HTML-escaped Paymos checkout anchor button.
         */
        public function renderCheckoutButton(
            string $checkoutUrl,
            ?string $label = null,
            string $extraClass = '',
            string $id = '',
            string $target = '_blank'
        ): string {
            if (!PmoPaymosSecurity::isSafeCheckoutUrl($checkoutUrl)) {
                return '';
            }

            if ($label !== null && trim($label) !== '') {
                $rawLabel = $label;
            } else {
                $prefLabel = $this->getPref('pmo_paymos_button_label', '');
                $rawLabel = ($prefLabel !== '' && $prefLabel !== 'Pay with Paymos')
                    ? $prefLabel
                    : $this->txt('pmo_paymos_default_cta', 'Pay with Paymos');
            }
            $cleanLabel = self::sanitizeButtonLabel($rawLabel);

            $classes = ['pmo-paymos-btn'];
            if ($extraClass !== '') {
                foreach (preg_split('/\s+/', trim($extraClass)) ?: [] as $token) {
                    if (preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,48}\z/', $token) === 1 && !in_array($token, $classes, true)) {
                        $classes[] = $token;
                    }
                }
            }

            $cleanId = trim($id);
            $idAttr = '';
            if ($cleanId !== '' && preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/', $cleanId) === 1) {
                $idAttr = ' id="' . PmoPaymosSecurity::escapeHtml($cleanId) . '"';
            }

            $normalizedTarget = strtolower(trim($target));
            $safeTarget = $normalizedTarget === '_self' ? '_self' : '_blank';
            $relAttr = $safeTarget === '_blank' ? ' rel="noopener noreferrer"' : '';

            return '<a href="' . PmoPaymosSecurity::escapeHtml($checkoutUrl) . '"'
                . $idAttr
                . ' class="' . PmoPaymosSecurity::escapeHtml(implode(' ', $classes)) . '"'
                . ' target="' . $safeTarget . '"'
                . $relAttr . '>'
                . PmoPaymosSecurity::escapeHtml($cleanLabel)
                . '</a>';
        }

        /**
         * Render minimal scoped CSS for .pmo-paymos-btn (<txp:pmo_paymos_style />).
         */
        public function renderStyleTag(): string
        {
            return "<style>"
                . ".pmo-paymos-btn{display:inline-flex;align-items:center;gap:8px;padding:10px 18px;"
                . "border-radius:8px;background:#111827;color:#ffffff;font-weight:600;font-size:15px;"
                . "line-height:1.25;text-decoration:none;border:1px solid #1f2937;transition:background-color .15s ease;}"
                . ".pmo-paymos-btn:hover,.pmo-paymos-btn:focus-visible{background:#1f2937;color:#ffffff;outline:2px solid #10b981;outline-offset:2px;}"
                . "</style>\n";
        }

        /**
         * Handle Textpattern admin Options panel (plugin_prefs.pmo_paymos).
         */
        public function handlePrefsPanel(string $event = '', string $step = ''): string
        {
            if (function_exists('require_privs')) {
                require_privs('plugin_prefs.pmo_paymos');
            }

            $message = '';
            $isError = false;

            if ($step === 'save') {
                $reqMethod = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
                    ? strtoupper(trim($_SERVER['REQUEST_METHOD']))
                    : '';
                if ($reqMethod !== 'POST') {
                    $message = $this->txt('pmo_paymos_err_csrf', 'Invalid security token. Please reload the page and try again.');
                    $isError = true;
                } else {
                    // Fail-closed CSRF validation: requires Textpattern's bouncer() to explicitly pass.
                    $csrfOk = function_exists('bouncer') && (bool) bouncer($step, ['save' => true]);
                    $result = $this->savePrefsSubmission($_POST, static fn(): bool => $csrfOk);
                    $message = $result['message'];
                    $isError = !$result['ok'];
                }
            }

            if (function_exists('pagetop')) {
                $html = $this->renderPrefsForm('', false);
                $txpMsg = $message === '' ? '' : ($isError ? [$message, defined('E_ERROR') ? E_ERROR : 256] : $message);
                pagetop($this->txt('pmo_paymos_prefs_title', 'Paymos Crypto Payments Settings'), $txpMsg);
                echo $html;
            } else {
                $html = $this->renderPrefsForm($message, $isError);
            }

            return $html;
        }

        /**
         * Validate and atomically save submitted preferences.
         *
         * @param array<string, mixed> $post
         * @param callable(): bool|null $csrfVerifier
         * @return array{ok:bool, message:string}
         */
        public function savePrefsSubmission(array $post, ?callable $csrfVerifier = null): array
        {
            if ($csrfVerifier !== null && !$csrfVerifier()) {
                return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_csrf', 'Invalid security token. Please reload the page and try again.')];
            }

            $apiKey = isset($post['pmo_paymos_api_key']) && is_string($post['pmo_paymos_api_key'])
                ? trim($post['pmo_paymos_api_key'])
                : '';
            if ($apiKey !== '') {
                if (PmoPaymosSecurity::hasUnsafeControlChars($apiKey) || !PmoPaymosCatalog::isValidApiKeyFormat($apiKey)) {
                    return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_api_key', 'Invalid Paymos API key format. Expected pk_live_*, pk_test_*, rk_live_*, or rk_test_*.')];
                }
            }

            $projectId = isset($post['pmo_paymos_project_id']) && is_string($post['pmo_paymos_project_id'])
                ? trim($post['pmo_paymos_project_id'])
                : '';
            if (
                $projectId !== ''
                && (preg_match('/\A[A-Za-z0-9_-]{4,128}\z/', $projectId) !== 1 || PmoPaymosSecurity::containsSecretPrefix($projectId))
            ) {
                return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_project_id', 'Invalid Paymos project ID format.')];
            }

            $rawBaseUrl = isset($post['pmo_paymos_base_url']) && is_string($post['pmo_paymos_base_url'])
                ? trim($post['pmo_paymos_base_url'])
                : '';
            try {
                $validatedBaseUrl = PmoPaymosSecurity::validateBaseUrl($rawBaseUrl, false);
            } catch (\InvalidArgumentException) {
                return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_base_url', 'Invalid API Base URL. Use an HTTPS public origin such as https://api.paymos.io.')];
            }

            $rawWebhookPath = isset($post['pmo_paymos_webhook_path']) && is_string($post['pmo_paymos_webhook_path'])
                ? trim($post['pmo_paymos_webhook_path'])
                : '/paymos/webhook';
            $normalizedPath = self::normalizeRoutePath($rawWebhookPath);
            if (!self::isSafeWebhookRoutePath($normalizedPath)) {
                return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_webhook_path', 'Invalid webhook endpoint path.')];
            }

            if (array_key_exists('pmo_paymos_webhook_tolerance', $post)) {
                $rawTolerance = (is_string($post['pmo_paymos_webhook_tolerance']) || is_int($post['pmo_paymos_webhook_tolerance']))
                    ? (string) $post['pmo_paymos_webhook_tolerance']
                    : '';
            } else {
                $rawTolerance = (string) PmoPaymosWebhook::DEFAULT_TOLERANCE_SECONDS;
            }
            $tolerance = filter_var(
                trim($rawTolerance),
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => PmoPaymosWebhook::MAX_TOLERANCE_SECONDS]]
            );
            if (!is_int($tolerance)) {
                return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_tolerance', 'Webhook tolerance must be between 1 and 86400 seconds.')];
            }

            $currency = isset($post['pmo_paymos_default_currency']) && is_string($post['pmo_paymos_default_currency'])
                ? strtoupper(trim($post['pmo_paymos_default_currency']))
                : 'USD';
            if (!PmoPaymosCatalog::isSupportedPricingCurrency($currency)) {
                $currency = 'USD';
            }

            $rawButtonLabel = isset($post['pmo_paymos_button_label']) && is_string($post['pmo_paymos_button_label'])
                ? $post['pmo_paymos_button_label']
                : 'Pay with Paymos';
            $cleanButtonLabel = self::sanitizeButtonLabel($rawButtonLabel);

            $secretFields = [
                'pmo_paymos_api_secret'          => 'pmo_paymos_clear_api_secret',
                'pmo_paymos_webhook_secret'      => 'pmo_paymos_clear_webhook_secret',
                'pmo_paymos_prev_webhook_secret' => 'pmo_paymos_clear_prev_webhook_secret',
            ];
            $resolvedSecrets = [];
            foreach ($secretFields as $field => $clearField) {
                $clearRequested = isset($post[$clearField])
                    && (is_string($post[$clearField]) || is_int($post[$clearField]))
                    && (string) $post[$clearField] === '1';
                $submitted = isset($post[$field]) && is_string($post[$field]) ? trim($post[$field]) : '';
                if ($clearRequested) {
                    $resolvedSecrets[$field] = '';
                } elseif ($submitted !== '') {
                    if (PmoPaymosSecurity::hasUnsafeControlChars($submitted) || preg_match('/\s/', $submitted) === 1) {
                        return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_secret', 'Secret values must not contain whitespace or control characters.')];
                    }
                    $resolvedSecrets[$field] = $submitted;
                } else {
                    $resolvedSecrets[$field] = $this->getPref($field, '');
                }
            }

            $apiKeyIsTest = PmoPaymosWebhook::inferApiKeyIsTest($apiKey);
            $primaryWhIsTest = PmoPaymosWebhook::inferWebhookSecretIsTest($resolvedSecrets['pmo_paymos_webhook_secret']);
            $prevWhIsTest = PmoPaymosWebhook::inferWebhookSecretIsTest($resolvedSecrets['pmo_paymos_prev_webhook_secret']);
            if (
                ($apiKeyIsTest !== null && $primaryWhIsTest !== null && $apiKeyIsTest !== $primaryWhIsTest)
                || ($apiKeyIsTest !== null && $prevWhIsTest !== null && $apiKeyIsTest !== $prevWhIsTest)
                || ($primaryWhIsTest !== null && $prevWhIsTest !== null && $primaryWhIsTest !== $prevWhIsTest)
            ) {
                return ['ok' => false, 'message' => $this->txt('pmo_paymos_err_env_mismatch', 'Webhook secret environment prefix (whsec_live_* / whsec_test_*) conflicts with configured API key environment.')];
            }

            $this->setPref('pmo_paymos_api_key', $apiKey, 10);
            $this->setPref('pmo_paymos_api_secret', $resolvedSecrets['pmo_paymos_api_secret'], 20);
            $this->setPref('pmo_paymos_project_id', $projectId, 30);
            $this->setPref('pmo_paymos_webhook_secret', $resolvedSecrets['pmo_paymos_webhook_secret'], 40);
            $this->setPref('pmo_paymos_prev_webhook_secret', $resolvedSecrets['pmo_paymos_prev_webhook_secret'], 50);
            $this->setPref('pmo_paymos_base_url', $validatedBaseUrl, 60);
            $this->setPref('pmo_paymos_webhook_path', $normalizedPath, 70);
            $this->setPref('pmo_paymos_webhook_tolerance', (string) $tolerance, 80);
            $this->setPref('pmo_paymos_default_currency', $currency, 90);
            $this->setPref('pmo_paymos_button_label', $cleanButtonLabel, 100);

            return ['ok' => true, 'message' => $this->txt('pmo_paymos_saved', 'Paymos settings saved.')];
        }

        /**
         * Render the Textpattern admin preferences form.
         * Stored secrets are NEVER echoed back into HTML input values.
         */
        public function renderPrefsForm(string $notice = '', bool $isError = false): string
        {
            $apiKey = $this->getPref('pmo_paymos_api_key', '');
            $projectId = $this->getPref('pmo_paymos_project_id', '');
            $baseUrl = $this->getPref('pmo_paymos_base_url', PmoPaymosCatalog::DEFAULT_BASE_URL);
            $webhookPath = $this->getPref('pmo_paymos_webhook_path', '/paymos/webhook');
            $webhookTolerance = $this->getPref('pmo_paymos_webhook_tolerance', (string) PmoPaymosWebhook::DEFAULT_TOLERANCE_SECONDS);
            $defaultCurrency = strtoupper($this->getPref('pmo_paymos_default_currency', 'USD'));
            if (!PmoPaymosCatalog::isSupportedPricingCurrency($defaultCurrency)) {
                $defaultCurrency = 'USD';
            }
            $buttonLabel = $this->getPref('pmo_paymos_button_label', 'Pay with Paymos');

            $hasApiSecret = $this->getPref('pmo_paymos_api_secret', '') !== '';
            $hasWebhookSecret = $this->getPref('pmo_paymos_webhook_secret', '') !== '';
            $hasPrevWebhookSecret = $this->getPref('pmo_paymos_prev_webhook_secret', '') !== '';

            $esc = static fn(string $v): string => PmoPaymosSecurity::escapeHtml($v);
            $t = fn(string $key, string $fallback): string => $esc($this->txt($key, $fallback));

            $configuredBadge = ' <span class="success">(' . $t('pmo_paymos_status_configured', 'Configured') . ')</span>';
            $notConfiguredBadge = ' <span class="information">(' . $t('pmo_paymos_status_not_configured', 'Not configured') . ')</span>';
            $secretPlaceholder = $t('pmo_paymos_secret_placeholder', 'Leave blank to keep existing secret');

            $fields = '';

            if ($notice !== '') {
                $alertClass = $isError ? 'alert-block error' : 'alert-block success';
                $fields .= '<p class="' . $alertClass . '" role="status">' . $esc($notice) . '</p>';
            }

            $fields .= '<div class="txp-layout-textbox">';
            $fields .= '<h2>' . $t('pmo_paymos_intro_title', 'Paymos Crypto Payments') . '</h2>';
            $fields .= '<p>' . $t(
                'pmo_paymos_intro_body',
                'Accept 4 stablecoins (USDT, USDC, USD1, DAI) and gold-backed XAUT across 13 mainnet networks. Sandbox (pk_test_*) and Production (pk_live_*) share https://api.paymos.io.'
            ) . ' <a href="https://paymos.io/docs/overview" target="_blank" rel="noopener noreferrer">'
                . $t('pmo_paymos_docs_link', 'Documentation') . '</a></p>';

            // API Key
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_api_key">' . $t('pmo_paymos_api_key', 'Paymos API Key (Public Key)') . '</label>';
            $fields .= '<input id="pmo_paymos_api_key" name="pmo_paymos_api_key" type="text" autocomplete="off" spellcheck="false" placeholder="pk_live_... / pk_test_..." value="' . $esc($apiKey) . '">';
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_api_key_tip', 'Payment API key (pk_live_* for Production or pk_test_* for Sandbox).') . '</p>';
            $fields .= '</div>';

            // API Secret (write-only; NEVER pre-filled)
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_api_secret">' . $t('pmo_paymos_api_secret', 'Paymos API Secret') . ($hasApiSecret ? $configuredBadge : $notConfiguredBadge) . '</label>';
            $fields .= '<input id="pmo_paymos_api_secret" name="pmo_paymos_api_secret" type="password" autocomplete="new-password" value="" placeholder="' . $secretPlaceholder . '">';
            if ($hasApiSecret) {
                $fields .= '<label><input type="checkbox" name="pmo_paymos_clear_api_secret" value="1"> ' . $t('pmo_paymos_clear_secret', 'Clear stored secret') . '</label>';
            }
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_api_secret_tip', 'Secret used to compute HMAC-SHA256 request signatures. Never echoed back into the form.') . '</p>';
            $fields .= '</div>';

            // Project ID
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_project_id">' . $t('pmo_paymos_project_id', 'Project ID') . '</label>';
            $fields .= '<input id="pmo_paymos_project_id" name="pmo_paymos_project_id" type="text" autocomplete="off" spellcheck="false" placeholder="prj_..." value="' . $esc($projectId) . '">';
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_project_id_tip', 'Default Paymos project identifier used when creating invoices.') . '</p>';
            $fields .= '</div>';

            // Primary Webhook Secret (write-only; NEVER pre-filled)
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_webhook_secret">' . $t('pmo_paymos_webhook_secret', 'Webhook Secret') . ($hasWebhookSecret ? $configuredBadge : $notConfiguredBadge) . '</label>';
            $fields .= '<input id="pmo_paymos_webhook_secret" name="pmo_paymos_webhook_secret" type="password" autocomplete="new-password" value="" placeholder="' . $secretPlaceholder . '">';
            if ($hasWebhookSecret) {
                $fields .= '<label><input type="checkbox" name="pmo_paymos_clear_webhook_secret" value="1"> ' . $t('pmo_paymos_clear_secret', 'Clear stored secret') . '</label>';
            }
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_webhook_secret_tip', 'Primary signing secret (whsec_...) used to verify X-Webhook-Signature headers.') . '</p>';
            $fields .= '</div>';

            // Previous Webhook Secret (write-only; NEVER pre-filled)
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_prev_webhook_secret">' . $t('pmo_paymos_prev_webhook_secret', 'Previous Webhook Secret (Rotation)') . ($hasPrevWebhookSecret ? $configuredBadge : $notConfiguredBadge) . '</label>';
            $fields .= '<input id="pmo_paymos_prev_webhook_secret" name="pmo_paymos_prev_webhook_secret" type="password" autocomplete="new-password" value="" placeholder="' . $secretPlaceholder . '">';
            if ($hasPrevWebhookSecret) {
                $fields .= '<label><input type="checkbox" name="pmo_paymos_clear_prev_webhook_secret" value="1"> ' . $t('pmo_paymos_clear_secret', 'Clear stored secret') . '</label>';
            }
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_prev_webhook_secret_tip', 'Optional previous secret accepted during webhook secret rotation.') . '</p>';
            $fields .= '</div>';

            // API Base URL
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_base_url">' . $t('pmo_paymos_base_url', 'API Base URL') . '</label>';
            $fields .= '<input id="pmo_paymos_base_url" name="pmo_paymos_base_url" type="url" autocomplete="off" spellcheck="false" value="' . $esc($baseUrl) . '">';
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_base_url_tip', 'Default: https://api.paymos.io (HTTPS required; private and loopback addresses are blocked).') . '</p>';
            $fields .= '</div>';

            // Webhook Path
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_webhook_path">' . $t('pmo_paymos_webhook_path', 'Webhook Endpoint Path') . '</label>';
            $fields .= '<input id="pmo_paymos_webhook_path" name="pmo_paymos_webhook_path" type="text" autocomplete="off" spellcheck="false" value="' . $esc($webhookPath) . '">';
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_webhook_path_tip', 'Relative URL path on this Textpattern site that receives Paymos webhook POST deliveries.') . '</p>';
            $fields .= '</div>';

            // Webhook Tolerance
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_webhook_tolerance">' . $t('pmo_paymos_webhook_tolerance', 'Webhook Timestamp Tolerance (seconds)') . '</label>';
            $fields .= '<input id="pmo_paymos_webhook_tolerance" name="pmo_paymos_webhook_tolerance" type="number" min="1" max="86400" value="' . $esc($webhookTolerance) . '">';
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_webhook_tolerance_tip', 'Allowed clock skew window for X-Webhook-Signature timestamps (1 to 86400 seconds; default 300).') . '</p>';
            $fields .= '</div>';

            // Default Pricing Currency
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_default_currency">' . $t('pmo_paymos_default_currency', 'Default Pricing Currency') . '</label>';
            $fields .= '<select id="pmo_paymos_default_currency" name="pmo_paymos_default_currency">';
            foreach (array_keys(PmoPaymosCatalog::FIAT_CURRENCIES) as $fiat) {
                $sel = $fiat === $defaultCurrency ? ' selected' : '';
                $fields .= '<option value="' . $esc($fiat) . '"' . $sel . '>' . $esc($fiat) . '</option>';
            }
            foreach (PmoPaymosCatalog::SUPPORTED_ASSETS as $asset) {
                $sel = $asset === $defaultCurrency ? ' selected' : '';
                $fields .= '<option value="' . $esc($asset) . '"' . $sel . '>' . $esc($asset) . '</option>';
            }
            $fields .= '</select>';
            $fields .= '</div>';

            // Default Checkout Button Label
            $fields .= '<div class="txp-form-field">';
            $fields .= '<label for="pmo_paymos_button_label">' . $t('pmo_paymos_button_label', 'Default Checkout Button Label') . '</label>';
            $fields .= '<input id="pmo_paymos_button_label" name="pmo_paymos_button_label" type="text" maxlength="80" value="' . $esc($buttonLabel) . '">';
            $fields .= '<p class="txp-form-field-instructions">' . $t('pmo_paymos_button_label_tip', 'Embed checkout buttons with <txp:pmo_paymos_button invoice="inv_..." />.') . '</p>';
            $fields .= '</div>';

            $fields .= '<p class="txp-edit-actions"><button type="submit" name="pmo_paymos_save" value="1" class="publish">'
                . $t('pmo_paymos_save', 'Save settings') . '</button></p>';
            $fields .= '</div>';

            if (function_exists('form') && function_exists('eInput') && function_exists('sInput')) {
                return (string) form(
                    $fields . eInput('plugin_prefs.pmo_paymos') . sInput('save'),
                    '',
                    '',
                    'post',
                    'pmo-paymos-prefs-form'
                );
            }

            $tokenInput = function_exists('form_token')
                ? '<input type="hidden" name="_txp_token" value="' . $esc((string) form_token()) . '">'
                : '';

            return '<form method="post" action="index.php" class="pmo-paymos-prefs-form">'
                . $fields
                . '<input type="hidden" name="event" value="plugin_prefs.pmo_paymos">'
                . '<input type="hidden" name="step" value="save">'
                . $tokenInput
                . '</form>';
        }

        /**
         * Check whether the current HTTP request path matches the configured safe webhook route.
         */
        public function isWebhookRequestPathMatched(): bool
        {
            $configuredPath = self::normalizeRoutePath($this->getPref('pmo_paymos_webhook_path', '/paymos/webhook'));
            $currentPath = $this->detectCurrentRequestPath();

            return $currentPath !== ''
                && self::isSafeWebhookRoutePath($configuredPath)
                && $currentPath === $configuredPath;
        }

        /**
         * Early pretext (pre=1) cache suppressor: marks matched webhook routes as a feed
         * so Textpattern skips handle_lastmod() (Last-Modified/ETag/304) without dispatching or exiting.
         */
        public function suppressPretextCacheIfMatched(): bool
        {
            if (!$this->isWebhookRequestPathMatched()) {
                return false;
            }

            if (!isset($GLOBALS['pretext']) || !is_array($GLOBALS['pretext'])) {
                $GLOBALS['pretext'] = [];
            }
            $GLOBALS['pretext']['feed'] = self::PREF_EVENT;

            return true;
        }

        /**
         * Public pretext (pre=0) dispatcher: intercepts requests matching the configured webhook path
         * after Stage 3 load_plugins() has loaded all order 1..9 companion plugins.
         */
        public function dispatchWebhookIfMatched(): bool
        {
            if (!$this->isWebhookRequestPathMatched()) {
                return false;
            }

            $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
                ? $_SERVER['REQUEST_METHOD']
                : 'GET';

            if (strtoupper(trim($method)) !== 'POST') {
                $response = $this->processWebhookRequest($method, '', []);
                $this->emitHttpResponse($response['status'], $response['headers'], $response['body']);

                return true;
            }

            $headers = $this->collectRequestHeaders();

            $framingProblem = self::validateRequestFraming($headers);
            if ($framingProblem !== null) {
                $this->emitHttpResponse($framingProblem['status'], $framingProblem['headers'], $framingProblem['body']);

                return true;
            }

            if (!self::hasValidJsonContentType($headers)) {
                $problem = PmoPaymosSecurity::problemResponse(
                    415,
                    'unsupported_media_type',
                    'Webhook requests must use Content-Type: application/json.',
                    'Unsupported Media Type'
                );
                $this->emitHttpResponse($problem['status'], $problem['headers'], $problem['body']);

                return true;
            }

            $rawBody = $this->readRawRequestBody(PmoPaymosWebhook::MAX_BODY_BYTES);
            $response = $this->processWebhookRequest($method, $rawBody, $headers);
            $this->emitHttpResponse($response['status'], $response['headers'], $response['body']);

            return true;
        }

        /**
         * Process an incoming Paymos webhook HTTP request deterministically and fail-closed.
         *
         * @param array<string, string|list<string>>        $headers
         * @param callable(array<string, mixed>): void|null $onEvent
         * @return array{status:int, headers:array<string, string>, body:string}
         */
        public function processWebhookRequest(
            string $method,
            string $rawBody,
            array $headers,
            ?int $now = null,
            ?callable $onEvent = null
        ): array {
            if (strtoupper(trim($method)) !== 'POST') {
                $problem = PmoPaymosSecurity::problemResponse(
                    405,
                    'method_not_allowed',
                    'Only POST requests are permitted for webhook deliveries.',
                    'Method Not Allowed',
                    ['Allow' => 'POST']
                );

                return [
                    'status'  => $problem['status'],
                    'headers' => $problem['headers'],
                    'body'    => $problem['body'],
                ];
            }

            $framingProblem = self::validateRequestFraming($headers);
            if ($framingProblem !== null) {
                return [
                    'status'  => $framingProblem['status'],
                    'headers' => $framingProblem['headers'],
                    'body'    => $framingProblem['body'],
                ];
            }

            if (strlen($rawBody) > PmoPaymosWebhook::MAX_BODY_BYTES) {
                $problem = PmoPaymosSecurity::problemResponse(
                    413,
                    'payload_too_large',
                    'Webhook payload exceeds the 1 MiB limit.',
                    'Payload Too Large'
                );

                return [
                    'status'  => $problem['status'],
                    'headers' => $problem['headers'],
                    'body'    => $problem['body'],
                ];
            }

            if (!self::hasValidJsonContentType($headers)) {
                $problem = PmoPaymosSecurity::problemResponse(
                    415,
                    'unsupported_media_type',
                    'Webhook requests must use Content-Type: application/json.',
                    'Unsupported Media Type'
                );

                return [
                    'status'  => $problem['status'],
                    'headers' => $problem['headers'],
                    'body'    => $problem['body'],
                ];
            }

            $signatureHeader = PmoPaymosWebhook::extractSignatureHeader($headers);
            $apiKey = $this->getPref('pmo_paymos_api_key', '');
            $primarySecret = $this->getPref('pmo_paymos_webhook_secret', '');
            $previousSecret = $this->getPref('pmo_paymos_prev_webhook_secret', '');
            $toleranceRaw = $this->getPref('pmo_paymos_webhook_tolerance', (string) PmoPaymosWebhook::DEFAULT_TOLERANCE_SECONDS);
            $tolerance = filter_var(
                $toleranceRaw,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => PmoPaymosWebhook::MAX_TOLERANCE_SECONDS]]
            );
            $effectiveTolerance = is_int($tolerance) ? $tolerance : PmoPaymosWebhook::DEFAULT_TOLERANCE_SECONDS;
            $effectiveNow = $now ?? time();

            if ($signatureHeader === null) {
                $problem = PmoPaymosSecurity::problemResponse(
                    401,
                    'invalid_signature',
                    'Webhook signature verification failed.',
                    'Unauthorized'
                );

                return [
                    'status'  => $problem['status'],
                    'headers' => $problem['headers'],
                    'body'    => $problem['body'],
                ];
            }

            try {
                $verified = PmoPaymosWebhook::verifyAndDecodeWithMatchedSecrets(
                    $rawBody,
                    $signatureHeader,
                    $primarySecret,
                    $previousSecret !== '' ? $previousSecret : null,
                    $effectiveTolerance,
                    $effectiveNow
                );
                $event = $verified['event'];
                PmoPaymosWebhook::assertEnvironmentParity($event, $verified['matched_secrets'], $apiKey);
            } catch (\Throwable $e) {
                if ($e->getCode() === 401) {
                    $problem = PmoPaymosSecurity::problemResponse(
                        401,
                        'invalid_signature',
                        'Webhook signature verification failed.',
                        'Unauthorized'
                    );
                } elseif ($e->getCode() === 403) {
                    $problem = PmoPaymosSecurity::problemResponse(
                        403,
                        'environment_mismatch',
                        'Webhook payload environment does not match configured Paymos environment.',
                        'Forbidden'
                    );
                } else {
                    $problem = PmoPaymosSecurity::problemResponse(
                        400,
                        'invalid_payload',
                        'Webhook body must be a valid Paymos event JSON object.',
                        'Bad Request'
                    );
                }

                return [
                    'status'  => $problem['status'],
                    'headers' => $problem['headers'],
                    'body'    => $problem['body'],
                ];
            }

            $callback = $onEvent ?? $this->webhookHandler;
            if ($callback === null && isset($GLOBALS['pmo_paymos_webhook_callback']) && is_callable($GLOBALS['pmo_paymos_webhook_callback'])) {
                $callback = $GLOBALS['pmo_paymos_webhook_callback'];
            }

            try {
                if ($callback !== null) {
                    $callback($event);
                }
                if (function_exists('callback_event')) {
                    callback_event('pmo_paymos.webhook', (string) $event['event_type'], 0, $event);
                }
            } catch (\Throwable) {
                if (\PHP_SAPI !== 'cli') {
                    error_log('pmo_paymos webhook handler encountered an error while processing event.');
                }
                $problem = PmoPaymosSecurity::problemResponse(
                    500,
                    'webhook_processing_failed',
                    'Unable to process webhook event.',
                    'Internal Server Error'
                );

                return [
                    'status'  => $problem['status'],
                    'headers' => $problem['headers'],
                    'body'    => $problem['body'],
                ];
            }

            $responsePayload = [
                'received'   => true,
                'event_id'   => (string) $event['event_id'],
                'event_type' => (string) $event['event_type'],
            ];

            return [
                'status'  => 200,
                'headers' => [
                    'Content-Type'           => 'application/json; charset=utf-8',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control'          => 'no-store',
                ],
                'body'    => json_encode($responsePayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];
        }

        /**
         * @param resource $stream
         */
        public static function readBoundedStream($stream, int $maxBytes = PmoPaymosWebhook::MAX_BODY_BYTES): string
        {
            if (!is_resource($stream)) {
                return '';
            }

            $limit = max(0, $maxBytes) + 1;
            $buffer = '';
            $received = 0;

            while (!feof($stream) && $received < $limit) {
                $chunkSize = min(8192, $limit - $received);
                $chunk = fread($stream, $chunkSize);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $buffer .= $chunk;
                $received += strlen($chunk);
            }

            return $buffer;
        }

        /**
         * Collect incoming HTTP request headers while promoting conflicting duplicate
         * security-sensitive headers (content-length, transfer-encoding, content-type,
         * x-webhook-signature) to arrays regardless of $_SERVER key order.
         *
         * @return array<string, string|list<string>>
         */
        public function collectRequestHeaders(): array
        {
            $headers = [];
            $lowerKeyMap = [];
            $securityHeaders = ['content-length', 'transfer-encoding', 'content-type', 'x-webhook-signature'];

            $recordHeader = static function (string $name, string $value) use (&$headers, &$lowerKeyMap, $securityHeaders): void {
                $lower = strtolower(trim($name));
                if ($lower === '') {
                    return;
                }
                if (!array_key_exists($lower, $lowerKeyMap)) {
                    $headers[$name] = $value;
                    $lowerKeyMap[$lower] = $name;

                    return;
                }
                if (!in_array($lower, $securityHeaders, true)) {
                    return;
                }

                $existingKey = $lowerKeyMap[$lower];
                $existingVal = $headers[$existingKey];
                if (is_array($existingVal)) {
                    if (!in_array(trim($value), array_map('trim', $existingVal), true)) {
                        $existingVal[] = $value;
                        $headers[$existingKey] = $existingVal;
                    }
                } elseif (trim($existingVal) !== trim($value)) {
                    $headers[$existingKey] = [$existingVal, $value];
                }
            };

            $isCgiGetAllHeaders = in_array(\PHP_SAPI, ['fpm-fcgi', 'cgi-fcgi', 'cgi', 'litespeed'], true);
            $isSyntheticEmptyCgiCl = $isCgiGetAllHeaders
                && array_key_exists('CONTENT_LENGTH', $_SERVER)
                && $_SERVER['CONTENT_LENGTH'] === ''
                && !array_key_exists('HTTP_CONTENT_LENGTH', $_SERVER);
            $isSyntheticEmptyCgiCt = $isCgiGetAllHeaders
                && array_key_exists('CONTENT_TYPE', $_SERVER)
                && $_SERVER['CONTENT_TYPE'] === ''
                && !array_key_exists('HTTP_CONTENT_TYPE', $_SERVER);

            if (function_exists('getallheaders')) {
                $all = getallheaders();
                if (is_array($all)) {
                    foreach ($all as $k => $v) {
                        if (!is_string($k) || !is_string($v)) {
                            continue;
                        }
                        $lowerK = strtolower(trim($k));
                        if ($v === '' && $lowerK === 'content-length' && $isSyntheticEmptyCgiCl) {
                            continue;
                        }
                        if ($v === '' && $lowerK === 'content-type' && $isSyntheticEmptyCgiCt) {
                            continue;
                        }
                        $recordHeader($k, $v);
                    }
                }
            }

            foreach ($_SERVER as $key => $value) {
                if (!is_string($key) || !is_string($value)) {
                    continue;
                }
                if (str_starts_with($key, 'HTTP_')) {
                    $headerName = str_replace('_', '-', strtolower(substr($key, 5)));
                    $recordHeader($headerName, $value);
                } elseif ($key === 'CONTENT_TYPE' && $value !== '') {
                    $recordHeader('content-type', $value);
                } elseif ($key === 'CONTENT_LENGTH' && $value !== '') {
                    $recordHeader('content-length', $value);
                }
            }

            return $headers;
        }

        /**
         * @param array<string, string> $headers
         */
        private function emitHttpResponse(int $status, array $headers, string $body): void
        {
            if ($this->responseEmitter !== null) {
                ($this->responseEmitter)($status, $headers, $body);

                return;
            }

            if (\PHP_SAPI !== 'cli') {
                while (ob_get_level() > 0) {
                    if (!@ob_end_clean()) {
                        break;
                    }
                }
            }

            if (!headers_sent()) {
                if (function_exists('header_remove')) {
                    header_remove('Last-Modified');
                    header_remove('ETag');
                }
                http_response_code($status);
                foreach ($headers as $name => $value) {
                    header($name . ': ' . $value);
                }
            }
            echo $body;
            if (\PHP_SAPI !== 'cli') {
                exit;
            }
        }

        private function readRawRequestBody(int $maxBytes = PmoPaymosWebhook::MAX_BODY_BYTES): string
        {
            if ($this->bodyReader !== null) {
                return (string) ($this->bodyReader)($maxBytes);
            }

            $stream = @fopen('php://input', 'rb');
            if ($stream === false) {
                return '';
            }

            try {
                return self::readBoundedStream($stream, $maxBytes);
            } finally {
                fclose($stream);
            }
        }

        private function detectCurrentRequestPath(): string
        {
            $path = '';
            if (isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])) {
                $rawUri = $_SERVER['REQUEST_URI'];
                if (PmoPaymosSecurity::hasUnsafeControlChars($rawUri)) {
                    return '';
                }
                $rawPath = substr($rawUri, 0, strcspn($rawUri, '?#'));
                if (!str_starts_with($rawPath, '/') || str_contains($rawPath, '//')) {
                    return '';
                }
                $path = self::normalizeRoutePath($rawPath);
            }

            if ($path === '') {
                return '';
            }

            // Strip Textpattern subdirectory prefix if site URL (hu) includes a base path.
            if (defined('hu') && is_string(hu) && hu !== '') {
                $basePath = parse_url(hu, PHP_URL_PATH);
                if (is_string($basePath) && $basePath !== '' && $basePath !== '/') {
                    $root = self::normalizeRoutePath($basePath);
                    if ($root !== '/') {
                        if ($path === $root) {
                            $path = '/';
                        } elseif (str_starts_with($path, $root . '/')) {
                            $path = self::normalizeRoutePath(substr($path, strlen($root)));
                        }
                    }
                }
            }

            return $path;
        }

        /**
         * @param array<string, string|list<string>> $headers
         */
        public static function hasValidJsonContentType(array $headers): bool
        {
            $matches = [];
            foreach ($headers as $name => $value) {
                if (strtolower(trim((string) $name)) !== 'content-type') {
                    continue;
                }
                if (is_array($value)) {
                    if (count($value) !== 1) {
                        return false;
                    }
                    $first = reset($value);
                    if (!is_string($first)) {
                        return false;
                    }
                    $matches[] = $first;
                } elseif (is_string($value)) {
                    $matches[] = $value;
                } else {
                    return false;
                }
            }

            if (count($matches) !== 1) {
                return false;
            }

            $raw = $matches[0];
            if (PmoPaymosSecurity::hasUnsafeControlChars($raw) || strlen($raw) > 256) {
                return false;
            }

            $parts = explode(';', trim($raw));
            $mediaType = strtolower(trim($parts[0]));
            if ($mediaType !== 'application/json') {
                return false;
            }

            $paramCount = count($parts);
            $seenCharset = false;
            for ($i = 1; $i < $paramCount; $i++) {
                $param = trim($parts[$i]);
                if ($param === '') {
                    continue;
                }
                if (!str_contains($param, '=')) {
                    return false;
                }
                [$pKey, $pVal] = explode('=', $param, 2);
                $pKey = strtolower(trim($pKey));
                $pVal = strtolower(trim($pVal));
                if (strlen($pVal) >= 2 && str_starts_with($pVal, '"') && str_ends_with($pVal, '"')) {
                    $pVal = substr($pVal, 1, -1);
                }
                if ($pKey !== 'charset' || $seenCharset || $pVal !== 'utf-8') {
                    return false;
                }
                $seenCharset = true;
            }

            return true;
        }

        /**
         * Validate RFC 9112 §6.3 framing headers (Content-Length & Transfer-Encoding).
         *
         * @param array<string, mixed> $headers
         * @return array{status:int, headers:array<string, string>, body:string, payload:array<string, mixed>}|null
         */
        public static function validateRequestFraming(array $headers): ?array
        {
            $contentLengthValues = [];
            $transferEncodingValues = [];

            foreach ($headers as $name => $value) {
                $lowerName = strtolower(trim((string) $name));
                if ($lowerName === 'content-length') {
                    if (is_array($value)) {
                        if ($value === []) {
                            $contentLengthValues[] = '';
                        } else {
                            foreach ($value as $item) {
                                $contentLengthValues[] = $item;
                            }
                        }
                    } else {
                        $contentLengthValues[] = $value;
                    }
                } elseif ($lowerName === 'transfer-encoding') {
                    if (is_array($value)) {
                        if ($value === []) {
                            $transferEncodingValues[] = '';
                        } else {
                            foreach ($value as $item) {
                                $transferEncodingValues[] = $item;
                            }
                        }
                    } else {
                        $transferEncodingValues[] = $value;
                    }
                }
            }

            $hasCl = $contentLengthValues !== [];
            $hasTe = $transferEncodingValues !== [];

            if ($hasCl && $hasTe) {
                return PmoPaymosSecurity::problemResponse(
                    400,
                    'invalid_request_headers',
                    'Request must not include both Content-Length and Transfer-Encoding headers.',
                    'Bad Request'
                );
            }

            if ($hasTe) {
                $allowedCodings = ['chunked', 'compress', 'deflate', 'gzip', 'x-gzip'];
                foreach ($transferEncodingValues as $rawTe) {
                    if (!is_string($rawTe) || PmoPaymosSecurity::hasUnsafeControlChars($rawTe)) {
                        return PmoPaymosSecurity::problemResponse(
                            400,
                            'invalid_request_headers',
                            'Invalid Transfer-Encoding header.',
                            'Bad Request'
                        );
                    }
                    $trimmedTe = trim($rawTe);
                    if ($trimmedTe === '') {
                        return PmoPaymosSecurity::problemResponse(
                            400,
                            'invalid_request_headers',
                            'Invalid Transfer-Encoding header.',
                            'Bad Request'
                        );
                    }
                    foreach (explode(',', $trimmedTe) as $part) {
                        $coding = strtolower(trim($part));
                        if ($coding === '' || !in_array($coding, $allowedCodings, true)) {
                            return PmoPaymosSecurity::problemResponse(
                                400,
                                'invalid_request_headers',
                                'Unsupported or malformed Transfer-Encoding header.',
                                'Bad Request'
                            );
                        }
                    }
                }
            }

            if ($hasCl) {
                if (count($contentLengthValues) !== 1) {
                    return PmoPaymosSecurity::problemResponse(
                        400,
                        'invalid_request_headers',
                        'Multiple Content-Length headers are not permitted.',
                        'Bad Request'
                    );
                }

                $rawCl = $contentLengthValues[0];
                if (!is_string($rawCl) && !is_int($rawCl)) {
                    return PmoPaymosSecurity::problemResponse(
                        400,
                        'invalid_request_headers',
                        'Malformed Content-Length header.',
                        'Bad Request'
                    );
                }

                $rawStr = (string) $rawCl;
                if (PmoPaymosSecurity::hasUnsafeControlChars($rawStr) || str_contains($rawStr, ',')) {
                    return PmoPaymosSecurity::problemResponse(
                        400,
                        'invalid_request_headers',
                        'Malformed Content-Length header.',
                        'Bad Request'
                    );
                }

                $trimmedCl = trim($rawStr);
                if (preg_match('/\A(?:0|[1-9][0-9]*)\z/', $trimmedCl) !== 1) {
                    return PmoPaymosSecurity::problemResponse(
                        400,
                        'invalid_request_headers',
                        'Content-Length must be a canonical non-negative integer without leading zeros.',
                        'Bad Request'
                    );
                }

                $parsedCl = filter_var($trimmedCl, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if (!is_int($parsedCl) || $parsedCl > PmoPaymosWebhook::MAX_BODY_BYTES) {
                    return PmoPaymosSecurity::problemResponse(
                        413,
                        'payload_too_large',
                        'Webhook payload exceeds the 1 MiB limit.',
                        'Payload Too Large'
                    );
                }
            }

            return null;
        }

        public static function isSafeWebhookRoutePath(string $normalizedPath): bool
        {
            if ($normalizedPath === '' || $normalizedPath === '/') {
                return false;
            }

            try {
                PmoPaymosSigning::validatePath($normalizedPath);
                $decoded = PmoPaymosSecurity::inspectPercentEncoding($normalizedPath, 'webhook path', true);
            } catch (\InvalidArgumentException) {
                return false;
            }

            $decodedNormalized = self::normalizeRoutePath($decoded);
            if ($decodedNormalized === '/') {
                return false;
            }

            $lowerDecoded = strtolower($decodedNormalized);
            $blockedPrefixes = ['/admin', '/textpattern'];
            if (defined('txpath') && is_string(txpath) && trim(txpath) !== '') {
                $txpDir = '/' . strtolower(trim(basename(txpath), "/ \t\r\n"));
                if ($txpDir !== '/' && !in_array($txpDir, $blockedPrefixes, true)) {
                    $blockedPrefixes[] = $txpDir;
                }
            }

            foreach ($blockedPrefixes as $prefix) {
                if ($lowerDecoded === $prefix || str_starts_with($lowerDecoded, $prefix . '/')) {
                    return false;
                }
            }

            return true;
        }

        public static function normalizeRoutePath(string $path): string
        {
            $trimmed = trim($path);
            if ($trimmed === '' || $trimmed === '/') {
                return '/';
            }

            return '/' . trim($trimmed, '/');
        }

        public static function sanitizeButtonLabel(string $rawLabel): string
        {
            $stripped = trim(PmoPaymosSecurity::stripUnsafeControlChars($rawLabel));
            $bounded = PmoPaymosSecurity::safeSubstr($stripped, 80);

            return $bounded !== '' ? $bounded : 'Pay with Paymos';
        }

        private function txt(string $key, string $fallback): string
        {
            if (function_exists('gTxt')) {
                $translated = gTxt($key);
                if (is_string($translated) && $translated !== '' && $translated !== $key) {
                    return $translated;
                }
            }

            return $fallback;
        }
    }
}

if (!function_exists('pmo_paymos_button')) {
    /**
     * Textpattern public tag: <txp:pmo_paymos_button invoice="inv_..." />
     *
     * @param array<string, mixed> $atts
     */
    function pmo_paymos_button(array $atts = [], ?string $thing = null): string
    {
        return (new PmoPaymosPlugin())->renderButtonTag($atts, $thing);
    }
}

if (!function_exists('pmo_paymos_style')) {
    /**
     * Textpattern public tag: <txp:pmo_paymos_style />
     *
     * @param array<string, mixed> $atts
     */
    function pmo_paymos_style(array $atts = []): string
    {
        return (new PmoPaymosPlugin())->renderStyleTag();
    }
}

if (!function_exists('pmo_paymos_prefs')) {
    /**
     * Textpattern admin Options callback (plugin_prefs.pmo_paymos).
     */
    function pmo_paymos_prefs(string $event = '', ?string $step = ''): void
    {
        (new PmoPaymosPlugin())->handlePrefsPanel($event, $step ?? '');
    }
}

if (!function_exists('pmo_paymos_lifecycle')) {
    /**
     * Textpattern plugin lifecycle callback (plugin_lifecycle.pmo_paymos).
     */
    function pmo_paymos_lifecycle(string $event = '', ?string $step = ''): void
    {
        (new PmoPaymosPlugin())->handleLifecycle($event, $step ?? '');
    }
}

if (!function_exists('pmo_paymos_webhook_pretext')) {
    /**
     * Textpattern early public pretext (pre=1) callback: suppresses Last-Modified/ETag/304
     * on matched webhook paths without dispatching or exiting before order 5..9 plugins load.
     */
    function pmo_paymos_webhook_pretext(): void
    {
        PmoPaymosPlugin::suppressPretextCache();
    }
}

if (!function_exists('pmo_paymos_webhook_dispatch')) {
    /**
     * Textpattern public pretext (pre=0) callback for Paymos webhook deliveries after all plugins load.
     */
    function pmo_paymos_webhook_dispatch(): void
    {
        PmoPaymosPlugin::dispatchWebhookOnce();
    }
}

if (!function_exists('pmo_paymos_client')) {
    /**
     * Helper for companion Textpattern plugins or PHP templates to obtain a configured PmoPaymosClient.
     */
    function pmo_paymos_client(?callable $transport = null, ?callable $clock = null, bool $allowLoopback = false): PmoPaymosClient
    {
        return (new PmoPaymosPlugin())->buildClient($transport, $clock, $allowLoopback);
    }
}

if (!function_exists('pmo_paymos_create_invoice')) {
    /**
     * Helper for companion Textpattern plugins or PHP templates to create a signed Paymos invoice.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    function pmo_paymos_create_invoice(array $params, ?callable $transport = null, ?callable $clock = null): array
    {
        return (new PmoPaymosPlugin())->createInvoice($params, $transport, $clock);
    }
}

PmoPaymosPlugin::boot();

# --- END PLUGIN CODE ---

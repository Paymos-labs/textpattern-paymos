<?php

/**
 * Standalone zero-dependency PHP 8.1+ test suite for the Paymos Textpattern CMS 4.8+ plugin (pmo_paymos).
 *
 * Covers:
 * - Zero class-name and function-name pollution outside the PmoPaymos* / pmo_paymos_* prefix
 * - All 20/20 canonical conformance vectors from tests/fixtures/contract.json (with tampered-body rejection)
 * - Paymos catalog invariants (4 stablecoins + XAUT, 13/11 networks, 9 statuses, 18 events, 45 fiats)
 * - Signing, RFC 3986 canonical query, path/query validation, and active-secret leak prevention
 * - Constant-time X-Webhook-Signature verification, rotation, framing, and RFC 9457 ProblemDetails
 * - Checkout URL allowlist, base URL / SSRF validation, and null-safe secret redaction
 * - Textpattern <txp:pmo_paymos_button /> & <txp:pmo_paymos_style /> tags, XSS hardening, admin prefs, & lifecycle
 * - Live Textpattern .txt installer build + decode round-trip (base64 + gzinflate/gzdecode + unserialize + MD5 + isolated load)
 *
 * Run with: php tests/run_tests.php
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Capture declared classes & user functions BEFORE requiring pmo_paymos.php to verify zero pollution.
$__classesBefore = get_declared_classes();
$__functionsBefore = get_defined_functions()['user'];

require_once __DIR__ . '/../pmo_paymos.php';

$__newClasses = array_values(array_diff(get_declared_classes(), $__classesBefore));
$__newFunctions = array_values(array_diff(get_defined_functions()['user'], $__functionsBefore));

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Assertion failed: ' . $message);
    }
}

function assertFalse(bool $condition, string $message): void
{
    if ($condition) {
        throw new RuntimeException('Assertion failed (expected false): ' . $message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            'Assertion failed: ' . $message
            . ' | expected=' . var_export($expected, true)
            . ' actual=' . var_export($actual, true)
        );
    }
}

function assertThrows(string $exceptionClass, callable $fn, string $message): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return $e;
        }
        throw new RuntimeException(
            "Assertion failed ({$message}): expected {$exceptionClass}, got " . $e::class . ': ' . $e->getMessage()
        );
    }
    throw new RuntimeException("Assertion failed ({$message}): expected {$exceptionClass} to be thrown.");
}

function runTest(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}: {$e->getMessage()}\n");
    }
}

/**
 * @param array<string, mixed> $root
 * @param list<string>         $path
 */
function digPath(array $root, array $path): mixed
{
    $cur = $root;
    foreach ($path as $segment) {
        assertTrue(is_array($cur) && array_key_exists($segment, $cur), 'Missing expected JSON path segment: ' . $segment);
        $cur = $cur[$segment];
    }

    return $cur;
}

/**
 * @return array{0:int, 1:string}
 */
function runPhpSubprocess(string $code): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open([PHP_BINARY], $descriptors, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('Failed to spawn PHP subprocess.');
    }
    fwrite($pipes[0], "<?php\n" . $code);
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    return [$exitCode, trim($stdout . ($stderr !== '' ? "\n" . $stderr : ''))];
}

$contractPath = __DIR__ . '/fixtures/contract.json';
$contractJson = file_get_contents($contractPath);
assertTrue(is_string($contractJson) && $contractJson !== '', 'tests/fixtures/contract.json must exist');
/** @var array<string, mixed> $contract */
$contract = json_decode($contractJson, true, 64, JSON_THROW_ON_ERROR);

// =========================================================================
// 0. PREFIX NAMESPACE ISOLATION
// =========================================================================

runTest('namespace: zero class or function pollution outside PmoPaymos* / pmo_paymos_*', static function () use ($__newClasses, $__newFunctions): void {
    assertTrue(count($__newClasses) >= 7, 'expected plugin classes to be declared');
    foreach ($__newClasses as $cls) {
        assertTrue(str_starts_with($cls, 'PmoPaymos'), "unexpected global class declared: {$cls}");
    }
    assertTrue(count($__newFunctions) >= 7, 'expected plugin functions to be defined');
    foreach ($__newFunctions as $fn) {
        assertTrue(str_starts_with($fn, 'pmo_paymos_'), "unexpected global function defined: {$fn}");
    }
});

// =========================================================================
// 1. ALL 20/20 CONFORMANCE VECTORS FROM contract.json
// =========================================================================

runTest('conformance: 1/20 post_signing vector', static function () use ($contract): void {
    $v = $contract['vectors']['post_signing'];
    assertSame($v['body_sha256'], PmoPaymosSigning::hashBody($v['body']), 'post_signing body_sha256');
    assertSame(
        $v['signature'],
        PmoPaymosSigning::sign($v['api_secret'], $v['timestamp'], $v['method'], $v['path'], $v['query'], $v['body']),
        'post_signing signature'
    );
    assertSame(
        $v['authorization'],
        PmoPaymosSigning::authorizationHeader($v['api_key'], $v['api_secret'], $v['timestamp'], $v['method'], $v['path'], $v['query'], $v['body']),
        'post_signing authorization header'
    );
    $headers = PmoPaymosSigning::buildSignedHeaders($v['api_key'], $v['api_secret'], $v['timestamp'], $v['method'], $v['path'], $v['query'], $v['body']);
    assertSame($v['authorization'], $headers['Authorization'], 'Authorization header');
    assertSame($v['timestamp'], $headers['X-Request-Timestamp'], 'X-Request-Timestamp header');
});

runTest('conformance: 2/20 post_empty_body_signing vector (body_hash === "" never sha256(""))', static function () use ($contract): void {
    $v = $contract['vectors']['post_empty_body_signing'];
    assertSame('', $v['body_sha256'], 'fixture expects empty body_sha256');
    assertSame('', PmoPaymosSigning::hashBody(''), 'empty body hashes to ""');
    assertTrue(PmoPaymosSigning::hashBody('') !== hash('sha256', ''), 'must never equal sha256("")');
    assertSame(
        $v['signature'],
        PmoPaymosSigning::sign($v['api_secret'], $v['timestamp'], $v['method'], $v['path'], $v['query'], $v['body']),
        'post_empty_body_signing signature'
    );
    assertSame(
        $v['authorization'],
        PmoPaymosSigning::authorizationHeader($v['api_key'], $v['api_secret'], $v['timestamp'], $v['method'], $v['path'], $v['query'], $v['body']),
        'post_empty_body_signing authorization header'
    );
});

runTest('conformance: 3/20 get_query_signing vector (RFC 3986 sorted keys & repeated values)', static function () use ($contract): void {
    $v = $contract['vectors']['get_query_signing'];
    $builtQuery = PmoPaymosSigning::buildCanonicalQuery([
        'status'     => ['paid_over', 'paid'],
        'project_id' => 'prj/a',
        'limit'      => 50,
        'ignored'    => null,
    ]);
    assertSame($v['query'], $builtQuery, 'canonical query matches fixture');
    assertSame(
        $v['signature'],
        PmoPaymosSigning::sign($v['api_secret'], $v['timestamp'], $v['method'], $v['path'], $builtQuery, $v['body']),
        'get_query_signing signature'
    );
});

runTest('conformance: 4/20 webhook multi-v1 vector + tampered-body rejection', static function () use ($contract): void {
    $v = $contract['vectors']['webhook'];
    assertTrue(
        PmoPaymosWebhook::verify($v['raw_body'], $v['header'], $v['secret'], null, (int) $v['tolerance_seconds'], (int) $v['now']),
        'canonical multi-v1 webhook verifies'
    );
    $decoded = PmoPaymosWebhook::verifyAndDecode(
        $v['raw_body'],
        $v['header'],
        $v['secret'],
        null,
        (int) $v['tolerance_seconds'],
        (int) $v['now']
    );
    assertSame('evt_123', $decoded['event_id'], 'decoded event_id');
    assertSame('invoice.paid', $decoded['event_type'], 'decoded event_type');
    assertSame('inv_123', $decoded['data']['invoice_id'], 'decoded data.invoice_id');

    $tampered = str_replace('inv_123', 'inv_999', $v['raw_body']);
    assertFalse(
        PmoPaymosWebhook::verify($tampered, $v['header'], $v['secret'], null, (int) $v['tolerance_seconds'], (int) $v['now']),
        'tampered webhook body rejected'
    );
});

runTest('conformance: 5-20/20 all 16 ton_webhooks vectors + tampered-body rejection', static function () use ($contract): void {
    $ton = $contract['vectors']['ton_webhooks'];
    $secret = (string) $ton['secret'];
    $now = (int) $ton['now'];
    $vectors = $ton['vectors'];
    assertSame(16, count($vectors), 'contract.json must contain all 16 ton_webhooks vectors');

    foreach ($vectors as $idx => $vec) {
        $name = (string) $vec['name'];
        $rawBody = (string) $vec['raw_body'];
        $header = (string) $vec['header'];

        assertTrue(
            PmoPaymosWebhook::verify($rawBody, $header, $secret, null, 300, $now),
            "TON vector #{$idx} ({$name}) must verify"
        );
        $decoded = PmoPaymosWebhook::verifyAndDecode($rawBody, $header, $secret, null, 300, $now, [1, 2]);
        assertSame($vec['event_id'], $decoded['event_id'], "TON vector ({$name}) event_id");
        assertSame($vec['event_type'], $decoded['event_type'], "TON vector ({$name}) event_type");
        assertSame($vec['version'], $decoded['version'], "TON vector ({$name}) version");

        foreach ($vec['expect'] as $check) {
            $actual = digPath($decoded['data'], $check['path']);
            assertSame($check['value'], $actual, "TON vector ({$name}) expect path " . implode('.', $check['path']));
        }

        $tampered = str_replace('10.50', '10.51', $rawBody);
        assertTrue($tampered !== $rawBody, "TON vector ({$name}) tamper changed body");
        assertFalse(
            PmoPaymosWebhook::verify($tampered, $header, $secret, null, 300, $now),
            "TON vector ({$name}) tampered body must fail verification"
        );
    }
});

// =========================================================================
// 2. CANONICAL PAYMOS CATALOG INVARIANTS
// =========================================================================

runTest('catalog: exact assets, networks, statuses, webhook events, and 45 ISO 4217 fiats', static function (): void {
    assertSame('https://api.paymos.io', PmoPaymosCatalog::DEFAULT_BASE_URL, 'single shared API host');
    assertSame(['USDT', 'USDC', 'USD1', 'DAI'], PmoPaymosCatalog::STABLECOIN_ASSETS, '4 stablecoins');
    assertSame(['XAUT'], PmoPaymosCatalog::GOLD_BACKED_ASSETS, 'XAUT gold-backed kept separate');
    assertSame(5, count(PmoPaymosCatalog::SUPPORTED_ASSETS), '5 total settlement assets');
    assertFalse(PmoPaymosCatalog::isStablecoin('XAUT'), 'XAUT must never be classified as stablecoin');
    assertTrue(PmoPaymosCatalog::isGoldBackedAsset('XAUT'), 'XAUT is gold-backed');
    assertSame(2, PmoPaymosCatalog::getCurrencyDecimals('USDT'), 'USDT 2dp');
    assertSame(6, PmoPaymosCatalog::getCurrencyDecimals('XAUT'), 'XAUT 6dp');

    assertSame(13, count(PmoPaymosCatalog::DEPOSIT_NETWORKS), '13 deposit networks');
    assertSame(11, count(PmoPaymosCatalog::WITHDRAWAL_NETWORKS), '11 withdrawal networks');
    assertSame(['NEAR', 'SUI'], PmoPaymosCatalog::DEPOSIT_ONLY_NETWORKS, 'NEAR and SUI deposit-only');
    assertTrue(PmoPaymosCatalog::isSupportedDepositNetwork('NEAR'), 'NEAR deposit supported');
    assertFalse(PmoPaymosCatalog::isSupportedWithdrawalNetwork('NEAR'), 'NEAR withdrawal unsupported');
    assertTrue(PmoPaymosCatalog::isSupportedDepositNetwork('SUI'), 'SUI deposit supported');
    assertFalse(PmoPaymosCatalog::isSupportedWithdrawalNetwork('SUI'), 'SUI withdrawal unsupported');

    assertSame(9, count(PmoPaymosCatalog::INVOICE_STATUSES), '9 canonical InvoiceStatus values');
    assertSame(18, count(PmoPaymosCatalog::WEBHOOK_EVENTS), '18 canonical webhook events');
    assertSame(45, count(PmoPaymosCatalog::FIAT_CURRENCIES), '45 ISO 4217 fiat currencies');

    foreach (['JPY', 'KRW', 'VND', 'CLP'] as $zeroDp) {
        assertSame(0, PmoPaymosCatalog::getCurrencyDecimals($zeroDp), "{$zeroDp} must have 0dp");
    }
    foreach (['BHD', 'KWD'] as $threeDp) {
        assertSame(3, PmoPaymosCatalog::getCurrencyDecimals($threeDp), "{$threeDp} must have 3dp");
    }
    $twoDpCount = count(array_filter(PmoPaymosCatalog::FIAT_CURRENCIES, static fn(int $d): bool => $d === 2));
    assertSame(39, $twoDpCount, '39 two-decimal fiat currencies');

    assertTrue(PmoPaymosCatalog::isPaymentApiKey('pk_live_sample_1'), 'pk_live accepted');
    assertTrue(PmoPaymosCatalog::isPaymentApiKey('pk_test_sample_1'), 'pk_test accepted');
    assertTrue(PmoPaymosCatalog::isPayoutApiKey('rk_live_sample_1'), 'rk_live accepted');
    assertTrue(PmoPaymosCatalog::isPayoutApiKey('rk_test_sample_1'), 'rk_test accepted');
    assertFalse(PmoPaymosCatalog::isValidApiKeyFormat('invalid_prefix_1'), 'invalid prefix rejected');
});

// =========================================================================
// 3. SIGNING, URL/SSRF VALIDATION, AND SECRET REDACTION
// =========================================================================

runTest('signing: path/query hardening and active secret embedding rejection', static function (): void {
    assertSame('/v1/invoices', PmoPaymosSigning::validatePath('/v1/invoices'), 'valid path');
    assertSame('/v1/orders_test_1', PmoPaymosSigning::validatePath('/v1/orders_test_1'), 'benign orders_test_ allowed');
    assertSame('/v1/Park_test_1', PmoPaymosSigning::validatePath('/v1/Park_test_1'), 'benign Park_test_ allowed');
    assertSame('/v1/order-pk_001', PmoPaymosSigning::validatePath('/v1/order-pk_001'), 'benign order-pk_001 allowed');
    assertSame('?cursor=cursor_sk_42', PmoPaymosSigning::validateCanonicalQuery('?cursor=cursor_sk_42'), 'benign pagination cursor_sk_42 allowed');
    assertFalse(PmoPaymosSecurity::containsSecretPrefix('order-pk_001'), 'order-pk_001 not flagged as secret');
    assertFalse(PmoPaymosSecurity::containsSecretPrefix('cursor_sk_42'), 'cursor_sk_42 not flagged as secret');
    assertTrue(PmoPaymosSecurity::containsSecretPrefix('pk_live_1'), 'pk_live_ flagged');
    assertTrue(PmoPaymosSecurity::containsSecretPrefix('sk_test_1'), 'sk_test_ flagged');
    assertTrue(PmoPaymosSecurity::containsSecretPrefix('whsec_1'), 'whsec_ flagged');
    assertTrue(PmoPaymosSecurity::containsSecretPrefix('wgt_1'), 'wgt_ flagged');

    foreach (['', 'v1/invoices', '/v1/../secret', '/v1/%2e%2e/x', '/v1/a\\b', '/v1/a%00b', '/v1/a?b=1', '/v1/sk_test_abc'] as $badPath) {
        assertThrows(InvalidArgumentException::class, static fn() => PmoPaymosSigning::validatePath($badPath), "bad path: {$badPath}");
    }

    foreach (['?', 'limit=10', '?a=1&&b=2', '?=val', '?a=1?b=2', '?k=whsec_abc', '?k=a%0ab'] as $badQuery) {
        assertThrows(InvalidArgumentException::class, static fn() => PmoPaymosSigning::validateCanonicalQuery($badQuery), "bad query: {$badQuery}");
    }

    $secret = 'custom_secret_val_99';
    assertThrows(
        InvalidArgumentException::class,
        static fn() => PmoPaymosSigning::sign($secret, '1700000000', 'GET', '/v1/' . rawurlencode($secret)),
        'percent-encoded active secret in path rejected'
    );
    assertThrows(
        InvalidArgumentException::class,
        static fn() => PmoPaymosSigning::sign($secret, '1700000000', 'GET', '/v1/invoices', '?note=' . rawurlencode(rawurlencode($secret))),
        'double-encoded active secret in query rejected'
    );
});

runTest('security: checkout URL allowlist, base URL SSRF protection, and secret redaction', static function (): void {
    assertTrue(PmoPaymosSecurity::isSafeCheckoutUrl('https://checkout.paymos.io/invoice/inv_74BPZFhr9qy9Uz2fbRkdJX'), 'checkout.paymos.io valid');
    assertTrue(PmoPaymosSecurity::isSafeCheckoutUrl('https://pay.paymos.io/i/inv_74BPZFhr9qy9Uz2fbRkdJX'), 'pay.paymos.io valid');

    foreach ([
        'http://checkout.paymos.io/invoice/inv_1',
        'https://checkout.paymos.io:443/invoice/inv_1',
        'https://checkout.paymos.io/invoice/inv_1?x=1',
        'https://checkout.paymos.io/invoice/inv_1#frag',
        'https://checkout.paymos.io/invoice/inv_1/extra',
        'https://' . 'paymos.io/pay/inv_1',
        'https://evil.example/invoice/inv_1',
        'javascript:alert(1)',
        'https://user@checkout.paymos.io/invoice/inv_1',
        'https://checkout.paymos.io/invoice/sk_test_leak',
    ] as $unsafeUrl) {
        assertFalse(PmoPaymosSecurity::isSafeCheckoutUrl($unsafeUrl), "unsafe checkout URL must fail: {$unsafeUrl}");
    }

    assertSame('https://api.paymos.io', PmoPaymosSecurity::validateBaseUrl(''), 'empty defaults to api.paymos.io');
    assertSame('https://api.paymos.io', PmoPaymosSecurity::validateBaseUrl('https://api.paymos.io/'), 'single trailing slash stripped');
    assertSame('http://127.0.0.1:8080', PmoPaymosSecurity::validateBaseUrl('http://127.0.0.1:8080', true), 'loopback allowed when opted in');

    foreach ([
        'http://api.paymos.io',
        'https://127.0.0.1',
        'https://[::1]',
        'https://169.254.169.254',
        'https://2130706433',
        'https://0x7f000001',
        'https://metadata.internal',
        'https://api.paymos.io//',
        'https://api.paymos.io/v1',
        'https://api.paymos.io:',
        'https://api.paymos.io:0',
        'https://api.paymos.io:65536',
        'https://user:pass@api.paymos.io',
    ] as $badBase) {
        assertThrows(InvalidArgumentException::class, static fn() => PmoPaymosSecurity::validateBaseUrl($badBase, false), "bad base URL: {$badBase}");
    }

    assertSame('', PmoPaymosSecurity::redactSecrets(null), 'null-safe redaction');
    $explicit = 'sec_val_987654';
    $redacted = PmoPaymosSecurity::redactSecrets(
        'Authorization: HMAC-SHA256 pk_test_key:AS+pbf8GlSGee9Oh5XhpasBpXB488AGEoqjDMx+dwak= '
        . 't=1700000000,v1=8f62822925c2d12af1b822edcc1e9392ce064c20d003cbbc11f131485348005b '
        . 'whsec_test_123 raw=' . $explicit . ' b64=' . base64_encode($explicit) . ' orders_test_42',
        [$explicit]
    );
    assertFalse(str_contains($redacted, 'AS+pbf8GlSG'), 'HMAC signature redacted');
    assertFalse(str_contains($redacted, '8f62822925c2'), 'webhook digest redacted');
    assertFalse(str_contains($redacted, 'whsec_test_123'), 'whsec redacted');
    assertFalse(str_contains($redacted, $explicit), 'explicit raw secret redacted');
    assertFalse(str_contains($redacted, base64_encode($explicit)), 'explicit b64 secret redacted');
    assertTrue(str_contains($redacted, 'orders_test_42'), 'benign identifier preserved');

    // Large JSON value (>12 KB) must redact cleanly without PCRE2 stack failure.
    $largeJson = '{"secret":"' . str_repeat('a', 12000) . '","ok":true}';
    $redactedLarge = PmoPaymosSecurity::redactSecrets($largeJson);
    assertSame('{"secret":"[REDACTED]","ok":true}', $redactedLarge, 'large JSON secret redacted safely');
});

// =========================================================================
// 4. WEBHOOK VERIFIER HARDENING
// =========================================================================

runTest('webhook: canonical header enforcement, rotation, replay window, and invalid payload rejection', static function (): void {
    $body = '{"event_id":"evt_rot_1","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_1"}}';
    $primary = 'whsec_primary_secret';
    $previous = 'whsec_previous_secret';
    $sigPrev = PmoPaymosWebhook::sign($body, $previous, 1700000000);

    // Canonical header accepted; non-canonical alias headers rejected.
    assertSame($sigPrev, PmoPaymosWebhook::extractSignatureHeader(['X-Webhook-Signature' => $sigPrev]), 'canonical header extracted');
    assertSame($sigPrev, PmoPaymosWebhook::extractSignatureHeader(['HTTP_X_WEBHOOK_SIGNATURE' => $sigPrev]), 'CGI header extracted');
    $wrongHeader = 'X-' . 'Paymos-Signature';
    assertSame(null, PmoPaymosWebhook::extractSignatureHeader([$wrongHeader => $sigPrev]), 'non-canonical alias rejected');
    assertSame(null, PmoPaymosWebhook::extractSignatureHeader(['X-Webhook-Signature' => [$sigPrev, $sigPrev]]), 'duplicate header rejected');
    assertSame(null, PmoPaymosWebhook::extractSignatureHeader(['X-Webhook-Signature' => $sigPrev . "\r\n"]), 'CRLF header rejected');

    // Rotation works with previous secret; fails without it.
    assertTrue(PmoPaymosWebhook::verify($body, $sigPrev, $primary, $previous, 300, 1700000100), 'previous secret rotation accepted');
    assertFalse(PmoPaymosWebhook::verify($body, $sigPrev, $primary, null, 300, 1700000100), 'previous secret fails when not configured');

    // Replay window, leading zero t=, uppercase hex, invalid UTF-8, >16 v1 rejected.
    assertFalse(PmoPaymosWebhook::verify($body, $sigPrev, $primary, $previous, 300, 1700000301), 'expired timestamp rejected');
    assertFalse(PmoPaymosWebhook::verify($body, 't=01700000000,' . substr($sigPrev, 13), $primary, $previous, 300, 1700000000), 'leading zero timestamp rejected');
    assertFalse(PmoPaymosWebhook::verify($body, strtoupper($sigPrev), $primary, $previous, 300, 1700000000), 'uppercase hex rejected');
    assertFalse(PmoPaymosWebhook::verify("\xC3\x28", PmoPaymosWebhook::sign('{}', $primary, 1700000000), $primary, null, 300, 1700000000), 'invalid UTF-8 body rejected');

    // JSON array data rejected while empty JSON object {} accepted.
    $badDataBody = '{"event_id":"evt_arr","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":[]}';
    $sigBadData = PmoPaymosWebhook::sign($badDataBody, $primary, 1700000000);
    assertThrows(RuntimeException::class, static fn() => PmoPaymosWebhook::verifyAndDecode($badDataBody, $sigBadData, $primary, null, 300, 1700000000), 'array data rejected');

    $emptyObjBody = '{"event_id":"evt_empty","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{}}';
    $sigEmptyObj = PmoPaymosWebhook::sign($emptyObjBody, $primary, 1700000000);
    $decoded = PmoPaymosWebhook::verifyAndDecode($emptyObjBody, $sigEmptyObj, $primary, null, 300, 1700000000);
    assertSame([], $decoded['data'], 'empty JSON object data accepted');
});

// =========================================================================
// 5. PAYMOS MERCHANT API CLIENT WIRE CONTRACTS
// =========================================================================

runTest('client: invoices, cancel reason JSON, confirm-payment JSON, flat list, refunds, balances list, problem_details, and error sanitization', static function () use ($contract): void {
    $captured = [];
    $balancesPayload = '[{"currency":"USDT","available":"125.50"}]';
    $transport = static function (string $method, string $url, array $headers, string $body, array $curlOpts) use (&$captured, &$balancesPayload): array {
        $captured[] = compact('method', 'url', 'headers', 'body', 'curlOpts');
        if (str_ends_with($url, '/v1/time')) {
            return ['status' => 200, 'body' => '{"server_time":1700000000}'];
        }
        if ($method === 'POST' && str_ends_with($url, '/v1/invoices')) {
            return ['status' => 201, 'body' => json_encode([
                'invoice_id'  => 'inv_txp_1',
                'project_id'  => 'prj_1',
                'status'      => 'awaiting_client',
                'payment_url' => 'https://checkout.paymos.io/invoice/inv_txp_1',
            ], JSON_THROW_ON_ERROR)];
        }
        if ($method === 'POST' && str_ends_with($url, '/cancel')) {
            return ['status' => 200, 'body' => '{"invoice_id":"inv_txp_1","status":"cancelled","payment_url":"https://checkout.paymos.io/invoice/inv_txp_1"}'];
        }
        if ($method === 'POST' && str_ends_with($url, '/confirm-payment')) {
            return ['status' => 200, 'body' => '{"invoice_id":"inv_txp_1","status":"awaiting_payment","payment_url":"https://checkout.paymos.io/invoice/inv_txp_1"}'];
        }
        if ($method === 'GET' && str_contains($url, '/v1/invoices?')) {
            return ['status' => 200, 'body' => '{"items":[{"invoice_id":"inv_txp_1","status":"paid","amount":"47.00","currency":"USD"}],"next_cursor":null}'];
        }
        if ($method === 'POST' && str_ends_with($url, '/v1/refunds')) {
            return ['status' => 201, 'body' => '{"withdrawal_id":"wdr_1","invoice_id":"inv_txp_1","mode":"full","status":"created"}'];
        }
        if ($method === 'GET' && str_ends_with($url, '/v1/balances')) {
            return ['status' => 200, 'body' => $balancesPayload];
        }

        return ['status' => 404, 'body' => '{"code":"not_found","detail":"Resource not found."}'];
    };

    $client = new PmoPaymosClient(
        'pk_test_key',
        'sk_test_secret',
        'prj_1',
        'https://api.paymos.io',
        15,
        $transport,
        static fn(): int => 1700000000
    );

    // 1. GET /v1/time (unauthenticated, live contract returns {"server_time": ...})
    $time = $client->getTime();
    assertSame(1700000000, $time['server_time'], 'GET /v1/time returns server_time');
    assertFalse(isset($captured[0]['headers']['Authorization']), 'GET /v1/time is unauthenticated');
    if (defined('CURLOPT_URL')) {
        assertSame(false, $captured[0]['curlOpts'][CURLOPT_FOLLOWLOCATION], 'redirects disabled');
        assertSame(true, $captured[0]['curlOpts'][CURLOPT_SSL_VERIFYPEER], 'TLS peer verification enabled');
        assertSame(2, $captured[0]['curlOpts'][CURLOPT_SSL_VERIFYHOST], 'TLS host verification enabled');
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            assertSame('https', $captured[0]['curlOpts'][CURLOPT_PROTOCOLS_STR], 'HTTPS protocol restriction via CURLOPT_PROTOCOLS_STR');
            assertFalse(array_key_exists(CURLOPT_PROTOCOLS, $captured[0]['curlOpts']), 'deprecated CURLOPT_PROTOCOLS omitted when CURLOPT_PROTOCOLS_STR exists');
        }
    } else {
        assertSame([], $captured[0]['curlOpts'], 'curl options degrade cleanly when ext-curl is absent');
    }

    // 2. POST /v1/invoices with products, secret-prefix project_id guard, & quantity upper bound
    $inv = $client->createInvoice([
        'amount'            => '47.00',
        'currency'          => 'USD',
        'external_order_id' => 'txp-order-1',
        'products'          => [
            ['title' => 'Membership', 'quantity' => 1, 'unit_amount' => '47.00'],
        ],
    ]);
    assertSame('inv_txp_1', $inv['invoice_id'], 'invoice created');
    assertSame('1700000000', $captured[1]['headers']['X-Request-Timestamp'], 'timestamp header attached');
    assertTrue(str_starts_with($captured[1]['headers']['Authorization'], 'HMAC-SHA256 pk_test_key:'), 'HMAC auth header');

    assertThrows(
        InvalidArgumentException::class,
        static fn() => $client->createInvoice(['project_id' => 'sk_test_leak', 'amount' => '10.00', 'currency' => 'USD']),
        'secret-prefixed project_id rejected'
    );
    assertThrows(
        InvalidArgumentException::class,
        static fn() => $client->createInvoice([
            'amount'   => '10.00',
            'currency' => 'USD',
            'products' => [['title' => 'Huge', 'quantity' => 2147483648, 'unit_amount' => '1.00']],
        ]),
        'product quantity > INT32_MAX rejected'
    );

    // Decimal precision checks (JPY 0dp, KWD 3dp, XAUT 6dp)
    assertSame('1000', PmoPaymosClient::validateAmount('1000', 'JPY'), 'JPY 0dp accepted');
    assertThrows(InvalidArgumentException::class, static fn() => PmoPaymosClient::validateAmount('10.5', 'JPY'), 'JPY decimal rejected');
    assertSame('1.234', PmoPaymosClient::validateAmount('1.234', 'KWD'), 'KWD 3dp accepted');
    assertSame('0.123456', PmoPaymosClient::validateAmount('0.123456', 'XAUT'), 'XAUT 6dp accepted');
    assertThrows(InvalidArgumentException::class, static fn() => PmoPaymosClient::validateAmount('0.1234567', 'XAUT'), 'XAUT 7dp rejected');

    // 3. POST /v1/invoices/{id}/cancel requires JSON {"reason": "..."} (1..500 chars)
    $cancelled = $client->cancelInvoice('inv_txp_1');
    assertSame('cancelled', $cancelled['status'], 'cancel succeeded');
    assertSame('{"reason":"Cancelled by merchant"}', $captured[2]['body'], 'default cancel JSON body');
    assertThrows(InvalidArgumentException::class, static fn() => $client->cancelInvoice('inv_txp_1', '   '), 'blank reason rejected');
    assertThrows(InvalidArgumentException::class, static fn() => $client->cancelInvoice('inv_txp_1', str_repeat('x', 501)), '>500-char reason rejected');

    // 4. POST /v1/invoices/{id}/confirm-payment sends JSON {"currency":"...","network":"..."}
    $confirmed = $client->confirmInvoicePayment('inv_txp_1', 'usdt', 'trc20');
    assertSame('awaiting_payment', $confirmed['status'], 'confirm-payment returns awaiting_payment');
    assertSame('{"currency":"USDT","network":"TRC20"}', $captured[3]['body'], 'confirm-payment sends canonical currency+network JSON');
    assertThrows(InvalidArgumentException::class, static fn() => $client->confirmInvoicePayment('inv_txp_1', 'USD', 'TRC20'), 'fiat asset rejected on confirm-payment');
    assertThrows(InvalidArgumentException::class, static fn() => $client->confirmInvoicePayment('inv_txp_1', 'USDT', 'INVALID_NET'), 'invalid network rejected on confirm-payment');

    // 5. GET /v1/invoices canonical query matches contract.json vector 3
    $list = $client->listInvoices(['status' => ['paid_over', 'paid'], 'project_id' => 'prj/a', 'limit' => 50]);
    assertSame('inv_txp_1', $list['items'][0]['invoice_id'], 'flat InvoiceListItemContract returned');
    assertSame(
        'HMAC-SHA256 pk_test_key:' . $contract['vectors']['get_query_signing']['signature'],
        $captured[4]['headers']['Authorization'],
        'listInvoices Authorization matches conformance vector'
    );

    // 6. POST /v1/refunds
    $refund = $client->createRefund('inv_txp_1', 'full', 'refund-order-1');
    assertSame('wdr_1', $refund['withdrawal_id'], 'refund created');

    // 7. GET /v1/balances requires payout key (rk_*) and returns top-level JSON array
    assertThrows(PmoPaymosApiException::class, static fn() => $client->getBalances(), 'payment key rejected for /v1/balances');
    $payoutClient = new PmoPaymosClient('rk_test_key', 'rs_test_secret', '', 'https://api.paymos.io', 15, $transport, static fn(): int => 1700000000);
    $balances = $payoutClient->getBalances();
    assertSame('USDT', $balances[0]['currency'], 'top-level balance list item currency');
    assertSame('125.50', $balances[0]['available'], 'top-level balance list item available');

    // Empty top-level list [] accepted cleanly on GET /v1/balances
    $balancesPayload = '[]';
    assertSame([], $payoutClient->getBalances(), 'empty top-level balance array [] accepted');

    // Non-list JSON object rejected on GET /v1/balances with 502
    $balancesPayload = '{"balances":[]}';
    $nonListErr = assertThrows(PmoPaymosApiException::class, static fn() => $payoutClient->getBalances(), 'object payload rejected for /v1/balances');
    assertSame(502, $nonListErr->getHttpStatus(), 'non-list balance payload yields 502');

    // 8. problem_details.flat & problem_details.multi fixtures from contract.json
    $flatProblem = $contract['vectors']['problem_details']['flat'];
    $multiProblem = $contract['vectors']['problem_details']['multi'];
    $problemClient = new PmoPaymosClient(
        'pk_test_key',
        'sk_test_secret',
        'prj_1',
        'https://api.paymos.io',
        15,
        static fn(string $m, string $u): array => str_ends_with($u, '/v1/invoices/inv_flat')
            ? ['status' => (int) $flatProblem['status'], 'body' => json_encode($flatProblem, JSON_THROW_ON_ERROR)]
            : ['status' => (int) $multiProblem['status'], 'body' => json_encode($multiProblem, JSON_THROW_ON_ERROR)],
        static fn(): int => 1700000000
    );
    $flatEx = assertThrows(PmoPaymosApiException::class, static fn() => $problemClient->getInvoice('inv_flat'), 'flat problem_details parsed');
    assertSame(409, $flatEx->getHttpStatus(), 'flat problem status 409');
    assertSame('conflict', $flatEx->getProblem()['code'], 'flat problem code');
    assertSame('Conflict.', $flatEx->getProblem()['detail'], 'flat problem detail');

    $multiEx = assertThrows(PmoPaymosApiException::class, static fn() => $problemClient->getInvoice('inv_multi'), 'multi problem_details parsed');
    assertSame(400, $multiEx->getHttpStatus(), 'multi problem status 400');
    assertSame('validation_failed', $multiEx->getProblem()['code'], 'multi problem code');
    assertSame('Validation failed.', $multiEx->getProblem()['detail'], 'multi problem detail');

    // 9. Untrusted payment_url rejected with 502 on createInvoice, cancelInvoice, & confirmInvoicePayment + upstream secret leakage redacted
    $evilClient = new PmoPaymosClient(
        'pk_test_key',
        'sk_test_secret_leak_check',
        'prj_1',
        'https://api.paymos.io',
        15,
        static function (string $m, string $u): array {
            if (str_ends_with($u, '/v1/invoices') || str_ends_with($u, '/cancel') || str_ends_with($u, '/confirm-payment')) {
                return ['status' => 200, 'body' => '{"invoice_id":"inv_1","payment_url":"https://evil.example/invoice/inv_1"}'];
            }

            return ['status' => 401, 'body' => '{"code":"auth_err","detail":"Rejected sk_test_secret_leak_check"}'];
        },
        static fn(): int => 1700000000
    );
    $evilErr = assertThrows(
        PmoPaymosApiException::class,
        static fn() => $evilClient->createInvoice(['amount' => '10.00', 'currency' => 'USD']),
        'untrusted checkout URL blocked on createInvoice'
    );
    assertSame(502, $evilErr->getHttpStatus(), 'untrusted checkout URL yields 502');
    assertSame(
        502,
        assertThrows(PmoPaymosApiException::class, static fn() => $evilClient->cancelInvoice('inv_1234'), 'untrusted checkout URL blocked on cancelInvoice')->getHttpStatus(),
        'cancelInvoice untrusted URL yields 502'
    );
    assertSame(
        502,
        assertThrows(PmoPaymosApiException::class, static fn() => $evilClient->confirmInvoicePayment('inv_1234', 'USDT', 'TRC20'), 'untrusted checkout URL blocked on confirmInvoicePayment')->getHttpStatus(),
        'confirmInvoicePayment untrusted URL yields 502'
    );

    $leakErr = assertThrows(
        PmoPaymosApiException::class,
        static fn() => $evilClient->getInvoice('inv_1234'),
        '401 upstream error throws sanitized exception'
    );
    assertFalse(str_contains($leakErr->getProblem()['detail'], 'sk_test_secret_leak_check'), 'secret redacted from upstream error');

    // Stream headers always add Connection: close
    $streamHeaders = PmoPaymosClient::buildStreamHeaderLines(['Accept' => 'application/json']);
    assertTrue(in_array('Connection: close', $streamHeaders, true), 'stream transport adds Connection: close');
});

// =========================================================================
// 6. TEXTPATTERN TAGS (<txp:pmo_paymos_button /> & <txp:pmo_paymos_style />)
// =========================================================================

runTest('tags: <txp:pmo_paymos_button /> allowlist, XSS escaping, enclosing label, & style tag', static function (): void {
    $plugin = new PmoPaymosPlugin([
        'pmo_paymos_button_label' => 'Pay with Paymos',
    ]);

    $btn = $plugin->renderButtonTag(['invoice' => 'inv_74BPZFhr9qy9Uz2fbRkdJX']);
    assertSame(
        '<a href="https://checkout.paymos.io/invoice/inv_74BPZFhr9qy9Uz2fbRkdJX" class="pmo-paymos-btn" target="_blank" rel="noopener noreferrer">Pay with Paymos</a>',
        $btn,
        'self-closing invoice tag renders cleanly'
    );

    $payUrlBtn = $plugin->renderButtonTag([
        'url'    => 'https://pay.paymos.io/i/inv_abc123',
        'label'  => 'Pay "25" <USD>',
        'class'  => 'cta-primary " onclick="alert(1) valid_2',
        'id'     => 'pay-btn-1',
        'target' => '_self',
    ]);
    assertSame(
        '<a href="https://pay.paymos.io/i/inv_abc123" id="pay-btn-1" class="pmo-paymos-btn cta-primary valid_2" target="_self">Pay &quot;25&quot; &lt;USD&gt;</a>',
        $payUrlBtn,
        'label HTML-escaped and malicious class tokens stripped'
    );

    // Enclosing content overrides label and strips raw HTML tags.
    $enclosed = $plugin->renderButtonTag(
        ['invoice' => 'inv_encl_1', 'label' => 'Ignored'],
        '<b>Pay &amp; Go</b><script>alert(1)</script>'
    );
    assertTrue(str_contains($enclosed, '>Pay &amp; Goalert(1)</a>'), 'enclosing tag escapes and strips tags safely');
    assertFalse(str_contains($enclosed, '<script>'), 'no raw script tag emitted');

    // Fail-closed cases: both targets, neither, invalid host, javascript:, http:, secret prefix, bad id
    assertSame('', $plugin->renderButtonTag([]), 'missing target returns empty');
    assertSame('', $plugin->renderButtonTag(['invoice' => 'inv_1', 'url' => 'https://checkout.paymos.io/invoice/inv_1']), 'both invoice & url returns empty');
    assertSame('', $plugin->renderButtonTag(['url' => 'javascript:alert(1)']), 'javascript URL blocked');
    assertSame('', $plugin->renderButtonTag(['url' => 'http://checkout.paymos.io/invoice/inv_1']), 'http URL blocked');
    assertSame('', $plugin->renderButtonTag(['url' => 'https://evil.example/invoice/inv_1']), 'evil host blocked');
    assertSame('', $plugin->renderButtonTag(['url' => 'https://' . 'paymos.io/pay/inv_1']), 'non-checkout paymos.io path blocked');
    assertSame('', $plugin->renderButtonTag(['invoice' => '../etc/passwd']), 'traversal invoice blocked');
    assertSame('', $plugin->renderButtonTag(['invoice' => 'sk_test_leak']), 'secret-prefixed invoice blocked');

    // Bad id attribute ignored while valid checkout link still renders
    $badIdBtn = $plugin->renderButtonTag(['invoice' => 'inv_ok_1', 'id' => '"><img src=x>']);
    assertFalse(str_contains($badIdBtn, 'id='), 'malicious id dropped');

    $style = pmo_paymos_style();
    assertTrue(str_contains($style, '.pmo-paymos-btn{'), 'style tag outputs scoped CSS');
});

// =========================================================================
// 7. ADMIN PREFERENCES PANEL & LIFECYCLE
// =========================================================================

runTest('admin: lifecycle defaults/cleanup, CSRF enforcement, secret isolation, and atomic validation', static function (): void {
    $plugin = new PmoPaymosPlugin([]);
    $plugin->handleLifecycle('plugin_lifecycle.pmo_paymos', 'installed');
    assertSame('https://api.paymos.io', $plugin->getPref('pmo_paymos_base_url'), 'installed seeds default base_url');
    assertSame('/paymos/webhook', $plugin->getPref('pmo_paymos_webhook_path'), 'installed seeds default webhook_path');

    // CSRF rejection fails closed without mutating prefs
    $csrfFail = $plugin->savePrefsSubmission(['pmo_paymos_api_key' => 'pk_test_ok'], static fn(): bool => false);
    assertFalse($csrfFail['ok'], 'CSRF failure rejected');
    assertSame('', $plugin->getPref('pmo_paymos_api_key'), 'prefs untouched after CSRF failure');

    // Valid save stores secrets; renderPrefsForm NEVER echoes any stored secret
    $saved = $plugin->savePrefsSubmission([
        'pmo_paymos_api_key'             => 'pk_test_valid_1',
        'pmo_paymos_api_secret'          => 'secret_api_value_alpha',
        'pmo_paymos_project_id'          => 'prj_txp_1',
        'pmo_paymos_webhook_secret'      => 'whsec_primary_alpha',
        'pmo_paymos_prev_webhook_secret' => 'whsec_prev_beta',
        'pmo_paymos_base_url'            => 'https://api.paymos.io',
        'pmo_paymos_webhook_path'        => '/hooks/paymos',
        'pmo_paymos_webhook_tolerance'   => '300',
        'pmo_paymos_default_currency'    => 'EUR',
        'pmo_paymos_button_label'        => 'Pay with Crypto',
    ], static fn(): bool => true);
    assertTrue($saved['ok'], 'valid prefs saved');

    $html = $plugin->renderPrefsForm();
    assertFalse(str_contains($html, 'secret_api_value_alpha'), 'API secret never echoed in HTML');
    assertFalse(str_contains($html, 'whsec_primary_alpha'), 'webhook secret never echoed in HTML');
    assertFalse(str_contains($html, 'whsec_prev_beta'), 'previous webhook secret never echoed in HTML');
    assertTrue(str_contains($html, 'pk_test_valid_1'), 'public API key rendered');
    assertTrue(str_contains($html, '(Configured)'), 'configured badge shown');
    assertTrue(str_contains($html, 'pmo_paymos_clear_api_secret'), 'clear secret checkbox rendered');

    // Blank secret preserves stored value; clear checkbox wipes it
    $preserve = $plugin->savePrefsSubmission([
        'pmo_paymos_api_key'                 => 'pk_test_valid_1',
        'pmo_paymos_api_secret'              => '',
        'pmo_paymos_project_id'              => 'prj_txp_1',
        'pmo_paymos_webhook_secret'          => '',
        'pmo_paymos_prev_webhook_secret'     => '',
        'pmo_paymos_clear_prev_webhook_secret' => '1',
        'pmo_paymos_base_url'                => 'https://api.paymos.io',
        'pmo_paymos_webhook_path'            => '/hooks/paymos',
        'pmo_paymos_webhook_tolerance'       => '300',
        'pmo_paymos_default_currency'        => 'EUR',
        'pmo_paymos_button_label'            => 'Pay with Crypto',
    ], static fn(): bool => true);
    assertTrue($preserve['ok'], 'preserve/clear save succeeded');
    assertSame('secret_api_value_alpha', $plugin->getPref('pmo_paymos_api_secret'), 'blank input preserved API secret');
    assertSame('', $plugin->getPref('pmo_paymos_prev_webhook_secret'), 'clear checkbox cleared previous secret');

    // Reject unsafe webhook paths (/textpattern, /admin, /, traversal) & invalid base URL
    foreach (['/', '/textpattern', '/textpattern/index.php', '/admin', '/admin/login', '/paymos/../admin'] as $badPath) {
        $res = $plugin->savePrefsSubmission(['pmo_paymos_webhook_path' => $badPath], static fn(): bool => true);
        assertFalse($res['ok'], "unsafe webhook path rejected: {$badPath}");
    }
    $badUrlRes = $plugin->savePrefsSubmission(['pmo_paymos_base_url' => 'http://127.0.0.1'], static fn(): bool => true);
    assertFalse($badUrlRes['ok'], 'loopback HTTP base URL rejected in admin prefs');
    assertSame('https://api.paymos.io', $plugin->getPref('pmo_paymos_base_url'), 'atomic save kept prior valid base_url');

    // handlePrefsPanel() rejects non-POST save AND fails closed when bouncer() is absent
    $origServerPrefs = $_SERVER;
    $origPostPrefs = $_POST;
    $_POST = ['pmo_paymos_api_key' => 'pk_test_csrf_bypass'];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $getPanelHtml = $plugin->handlePrefsPanel('plugin_prefs.pmo_paymos', 'save');
    assertTrue(str_contains($getPanelHtml, 'alert-block error'), 'GET save returns CSRF/method error');
    assertSame('pk_test_valid_1', $plugin->getPref('pmo_paymos_api_key'), 'GET save never mutates prefs');

    $_SERVER['REQUEST_METHOD'] = 'POST';
    $postNoBouncerHtml = $plugin->handlePrefsPanel('plugin_prefs.pmo_paymos', 'save');
    assertTrue(str_contains($postNoBouncerHtml, 'alert-block error'), 'POST save without bouncer fails closed');
    assertSame('pk_test_valid_1', $plugin->getPref('pmo_paymos_api_key'), 'POST save without bouncer never mutates prefs');
    $_SERVER = $origServerPrefs;
    $_POST = $origPostPrefs;

    // Lifecycle delete cleans all prefs
    $plugin->handleLifecycle('plugin_lifecycle.pmo_paymos', 'deleted');
    assertSame([], $plugin->exportMemoryPrefs(), 'deleted lifecycle removes all prefs');
});

// =========================================================================
// 8. WEBHOOK HTTP HANDLER & RFC 9457 PROBLEM DETAILS
// =========================================================================

runTest('http webhook: framing, content-type, zero-oracle 401, RFC 9457, bounded stream, & dispatch', static function (): void {
    $secret = 'whsec_http_test_secret';
    $plugin = new PmoPaymosPlugin([
        'pmo_paymos_webhook_secret'    => $secret,
        'pmo_paymos_webhook_path'      => '/paymos/webhook',
        'pmo_paymos_webhook_tolerance' => '300',
    ]);

    // 405 Method Not Allowed
    $r405 = $plugin->processWebhookRequest('GET', '', []);
    assertSame(405, $r405['status'], 'GET returns 405');
    assertSame('POST', $r405['headers']['Allow'], '405 includes Allow: POST');
    assertSame('application/problem+json; charset=utf-8', $r405['headers']['Content-Type'], 'RFC 9457 content type');
    assertSame('nosniff', $r405['headers']['X-Content-Type-Options'], 'nosniff header');
    assertSame('no-store', $r405['headers']['Cache-Control'], 'no-store header');

    // RFC 9112 framing conflicts & oversized Content-Length
    $rConflict = $plugin->processWebhookRequest('POST', '{}', ['Content-Length' => '2', 'Transfer-Encoding' => 'chunked', 'Content-Type' => 'application/json']);
    assertSame(400, $rConflict['status'], 'CL + TE conflict returns 400');

    $rTooBig = $plugin->processWebhookRequest('POST', '{}', ['Content-Length' => '2097152', 'Content-Type' => 'application/json']);
    assertSame(413, $rTooBig['status'], '>1 MiB Content-Length returns 413');

    // 415 Unsupported Media Type
    $r415 = $plugin->processWebhookRequest('POST', '{}', ['Content-Type' => 'text/plain']);
    assertSame(415, $r415['status'], 'text/plain returns 415');

    // Zero-oracle 401: missing sig, bad sig, and unconfigured secret produce IDENTICAL responses
    $body = '{"event_id":"evt_http_1","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_1"}}';
    $validSig = PmoPaymosWebhook::sign($body, $secret, 1700000000);
    $rNoSig = $plugin->processWebhookRequest('POST', $body, ['Content-Type' => 'application/json'], 1700000000);
    $rBadSig = $plugin->processWebhookRequest('POST', $body, ['Content-Type' => 'application/json', 'X-Webhook-Signature' => 't=1700000000,v1=' . str_repeat('a', 64)], 1700000000);
    $unconfiguredPlugin = new PmoPaymosPlugin(['pmo_paymos_webhook_secret' => '']);
    $rUnconf = $unconfiguredPlugin->processWebhookRequest('POST', $body, ['Content-Type' => 'application/json', 'X-Webhook-Signature' => $validSig], 1700000000);
    assertSame(401, $rNoSig['status'], 'missing signature returns 401');
    assertSame($rNoSig['body'], $rBadSig['body'], 'missing sig and bad sig return identical 401 body');
    assertSame($rNoSig['body'], $rUnconf['body'], 'unconfigured secret returns identical 401 body (zero oracle)');

    // Valid signature + valid JSON invokes callback and returns 200
    $received = null;
    $r200 = $plugin->processWebhookRequest(
        'POST',
        $body,
        ['Content-Type' => 'application/json; charset=utf-8', 'X-Webhook-Signature' => $validSig],
        1700000000,
        static function (array $ev) use (&$received): void {
            $received = $ev;
        }
    );
    assertSame(200, $r200['status'], 'valid webhook returns 200');
    assertSame('evt_http_1', $received['event_id'] ?? null, 'callback received verified event');

    // Throwing callback returns sanitized 500 RFC 9457 with ZERO exception leak
    $r500 = $plugin->processWebhookRequest(
        'POST',
        $body,
        ['Content-Type' => 'application/json', 'X-Webhook-Signature' => $validSig],
        1700000000,
        static function (): void {
            throw new RuntimeException('INTERNAL_DB_PASSWORD_DO_NOT_LEAK');
        }
    );
    assertSame(500, $r500['status'], 'handler failure returns 500');
    assertFalse(str_contains($r500['body'], 'INTERNAL_DB_PASSWORD_DO_NOT_LEAK'), 'zero exception text leaked');
    $p500 = json_decode($r500['body'], true, 16, JSON_THROW_ON_ERROR);
    assertSame('https://paymos.io/docs/errors/codes#webhook_processing_failed', $p500['type'], 'RFC 9457 type URI');

    // Bounded stream reader caps at maxBytes + 1
    $stream = fopen('php://memory', 'r+b');
    assertTrue(is_resource($stream), 'memory stream opened');
    fwrite($stream, str_repeat('X', 500));
    rewind($stream);
    $read = PmoPaymosPlugin::readBoundedStream($stream, 100);
    fclose($stream);
    assertSame(101, strlen($read), 'bounded stream capped at maxBytes + 1');

    // dispatchWebhookIfMatched() pre-checks framing before reading body
    $readCalls = 0;
    $emitted = null;
    $plugin->setBodyReader(static function () use (&$readCalls): string {
        $readCalls++;

        return '';
    });
    $plugin->setResponseEmitter(static function (int $status, array $headers, string $respBody) use (&$emitted): void {
        $emitted = compact('status', 'headers', 'respBody');
    });

    $origServer = $_SERVER;
    $_SERVER['REQUEST_URI'] = '/paymos/webhook?foo=1#bar';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $matched = $plugin->dispatchWebhookIfMatched();
    assertTrue($matched, 'matched webhook route with query/fragment stripped');
    assertSame(0, $readCalls, 'non-POST never touches php://input');
    assertSame(405, $emitted['status'] ?? null, 'emitted 405');

    // Protocol-relative and relative REQUEST_URI must NOT match webhook path
    foreach (['//evil.example/paymos/webhook', 'paymos/webhook', '/paymos//webhook'] as $badUri) {
        $_SERVER['REQUEST_URI'] = $badUri;
        assertFalse($plugin->dispatchWebhookIfMatched(), "malformed REQUEST_URI rejected: {$badUri}");
    }

    // collectRequestHeaders() promotes conflicting security headers regardless of $_SERVER key order
    $_SERVER = ['CONTENT_LENGTH' => '10', 'HTTP_CONTENT_LENGTH' => '20', 'CONTENT_TYPE' => 'application/json', 'HTTP_CONTENT_TYPE' => 'text/plain'];
    $hdrsOrderA = $plugin->collectRequestHeaders();
    assertTrue(is_array($hdrsOrderA['content-length'] ?? null), 'CL conflict promoted (CONTENT_LENGTH first)');
    assertTrue(is_array($hdrsOrderA['content-type'] ?? null), 'CT conflict promoted (CONTENT_TYPE first)');

    $_SERVER = ['HTTP_CONTENT_LENGTH' => '20', 'CONTENT_LENGTH' => '10', 'HTTP_CONTENT_TYPE' => 'text/plain', 'CONTENT_TYPE' => 'application/json'];
    $hdrsOrderB = $plugin->collectRequestHeaders();
    assertTrue(is_array($hdrsOrderB['content-length'] ?? null), 'CL conflict promoted (HTTP_CONTENT_LENGTH first)');
    assertTrue(is_array($hdrsOrderB['content-type'] ?? null), 'CT conflict promoted (HTTP_CONTENT_TYPE first)');

    $_SERVER = $origServer;
});

runTest('http webhook: environment parity (api_key vs whsec_live_/whsec_test_ + strict boolean data.is_test)', static function (): void {
    $now = 1700000000;
    $plugin = new PmoPaymosPlugin([
        'pmo_paymos_api_key'             => 'pk_live_txp_prod',
        'pmo_paymos_webhook_secret'      => 'whsec_live_txp_primary',
        'pmo_paymos_prev_webhook_secret' => 'whsec_test_txp_conflict',
        'pmo_paymos_webhook_path'        => '/paymos/webhook',
        'pmo_paymos_webhook_tolerance'   => '300',
    ]);

    $callbacks = [];
    $badBodies = [
        'sandbox_bool' => '{"event_id":"evt_txpenv_1","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_1","is_test":true}}',
        'missing_flag' => '{"event_id":"evt_txpenv_2","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_2"}}',
        'null_flag'    => '{"event_id":"evt_txpenv_3","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_3","is_test":null}}',
        'string_flag'  => '{"event_id":"evt_txpenv_4","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_4","is_test":"false"}}',
        'int_flag'     => '{"event_id":"evt_txpenv_5","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_5","is_test":0}}',
    ];

    foreach ($badBodies as $case => $body) {
        $resp = $plugin->processWebhookRequest(
            'POST',
            $body,
            [
                'Content-Type'        => 'application/json',
                'X-Webhook-Signature' => PmoPaymosWebhook::sign($body, 'whsec_live_txp_primary', $now),
            ],
            $now,
            static function (array $ev) use (&$callbacks): void {
                $callbacks[] = $ev['event_id'];
            }
        );
        assertSame(403, $resp['status'], "Textpattern {$case} rejected with 403");
        assertSame('application/problem+json; charset=utf-8', $resp['headers']['Content-Type'], "Textpattern {$case} problem+json");
        assertSame('nosniff', $resp['headers']['X-Content-Type-Options'], "Textpattern {$case} nosniff");
        assertSame('no-store', $resp['headers']['Cache-Control'], "Textpattern {$case} no-store");
        $problem = json_decode($resp['body'], true, 16, JSON_THROW_ON_ERROR);
        assertSame('environment_mismatch', $problem['code'] ?? null, "Textpattern {$case} code=environment_mismatch");
    }

    // Conflicting matched whsec_test_* secret against pk_live_* -> 403 even with is_test=false
    $liveBody = '{"event_id":"evt_txpenv_6","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_6","is_test":false}}';
    $conflictResp = $plugin->processWebhookRequest(
        'POST',
        $liveBody,
        [
            'Content-Type'        => 'application/json',
            'X-Webhook-Signature' => PmoPaymosWebhook::sign($liveBody, 'whsec_test_txp_conflict', $now),
        ],
        $now,
        static function (array $ev) use (&$callbacks): void {
            $callbacks[] = $ev['event_id'];
        }
    );
    assertSame(403, $conflictResp['status'], 'conflicting whsec_test_* returns 403');
    assertSame(0, count($callbacks), 'no callback invoked on environment_mismatch');

    // Valid live delivery (pk_live_* + whsec_live_* + is_test=false) -> 200 and callback invoked
    $okResp = $plugin->processWebhookRequest(
        'POST',
        $liveBody,
        [
            'Content-Type'        => 'application/json',
            'X-Webhook-Signature' => PmoPaymosWebhook::sign($liveBody, 'whsec_live_txp_primary', $now),
        ],
        $now,
        static function (array $ev) use (&$callbacks): void {
            $callbacks[] = $ev['event_id'];
        }
    );
    assertSame(200, $okResp['status'], 'matching live webhook returns 200');
    assertSame(['evt_txpenv_6'], $callbacks, 'callback received verified live event');

    // Standalone whsec_test_* without api_key rejects is_test=false and accepts is_test=true
    $sandboxPlugin = new PmoPaymosPlugin([
        'pmo_paymos_webhook_secret'    => 'whsec_test_txp_only',
        'pmo_paymos_webhook_path'      => '/paymos/webhook',
        'pmo_paymos_webhook_tolerance' => '300',
    ]);
    $wrongSbxResp = $sandboxPlugin->processWebhookRequest(
        'POST',
        $liveBody,
        [
            'Content-Type'        => 'application/json',
            'X-Webhook-Signature' => PmoPaymosWebhook::sign($liveBody, 'whsec_test_txp_only', $now),
        ],
        $now
    );
    assertSame(403, $wrongSbxResp['status'], 'whsec_test_* standalone rejects is_test=false with 403');

    $sandboxBody = '{"event_id":"evt_txpenv_7","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_7","is_test":true}}';
    $okSbxResp = $sandboxPlugin->processWebhookRequest(
        'POST',
        $sandboxBody,
        [
            'Content-Type'        => 'application/json',
            'X-Webhook-Signature' => PmoPaymosWebhook::sign($sandboxBody, 'whsec_test_txp_only', $now),
        ],
        $now
    );
    assertSame(200, $okSbxResp['status'], 'whsec_test_* standalone accepts is_test=true with 200');

    // savePrefsSubmission atomically rejects conflicting pk_live_* + whsec_test_*
    $prefsPlugin = new PmoPaymosPlugin([
        'pmo_paymos_api_key'        => 'pk_test_keep',
        'pmo_paymos_webhook_secret' => 'whsec_test_keep',
    ]);
    $conflictSave = $prefsPlugin->savePrefsSubmission([
        'pmo_paymos_api_key'        => 'pk_live_conflict',
        'pmo_paymos_webhook_secret' => '',
    ], static fn(): bool => true);
    assertFalse($conflictSave['ok'], 'savePrefsSubmission rejects pk_live_* against stored whsec_test_*');
    assertSame('pk_test_keep', $prefsPlugin->getPref('pmo_paymos_api_key'), 'stored api_key untouched on env conflict');
});

runTest('publish.php lifecycle: pre=1 suppresses handle_lastmod without exiting; order=5 companion receives pmo_paymos.webhook at pre=0', static function (): void {
    $pluginPath = var_export(__DIR__ . '/../pmo_paymos.php', true);

    [$exit, $out] = runPhpSubprocess(<<<PHP
define('TXPINTERFACE', 'public');
\$GLOBALS['txp_callbacks'] = [];
\$GLOBALS['txp_prefs'] = [
    'pmo_paymos_webhook_secret'    => 'whsec_publish_order_secret',
    'pmo_paymos_webhook_path'      => '/paymos/webhook',
    'pmo_paymos_webhook_tolerance' => '300',
];
function get_pref(string \$k, \$default = '') {
    return array_key_exists(\$k, \$GLOBALS['txp_prefs']) ? \$GLOBALS['txp_prefs'][\$k] : \$default;
}
function register_callback(\$fn, string \$ev, string \$step = '', int \$pre = 0): void {
    \$GLOBALS['txp_callbacks'][] = ['fn' => \$fn, 'event' => \$ev, 'step' => \$step, 'pre' => \$pre];
}
function callback_event(string \$ev, string \$step = '', int \$pre = 0, ...\$args): void {
    foreach (\$GLOBALS['txp_callbacks'] as \$cb) {
        if (\$cb['event'] !== \$ev || \$cb['pre'] !== \$pre) {
            continue;
        }
        if (\$cb['step'] !== '' && \$cb['step'] !== \$step) {
            continue;
        }
        (\$cb['fn'])(\$ev, \$step, ...\$args);
    }
}

// Stage 1: load_plugins(0) loads early order=4 pmo_paymos plugin.
require {$pluginPath};

// --- Case A: Normal public page (/articles/hello) ---
unset(\$GLOBALS['pretext']);
\$_SERVER['REQUEST_URI'] = '/articles/hello';
\$_SERVER['REQUEST_METHOD'] = 'GET';
callback_event('pretext', '', 1);
\$normalPretextAfterPre1 = \$GLOBALS['pretext'] ?? null;
\$store = is_array(\$normalPretextAfterPre1) ? \$normalPretextAfterPre1 : [];
\$outNormal = \$store + ['id' => '', 's' => 'articles', 'feed' => ''];
\$normalHandleLastmodRan = empty(\$outNormal['feed']);
\$normalDispatchedAtPre0 = PmoPaymosPlugin::dispatchWebhookOnce();

// --- Case B: Webhook route (/paymos/webhook) ---
unset(\$GLOBALS['pretext']);
PmoPaymosPlugin::resetBootState();
\$_SERVER['REQUEST_URI'] = '/paymos/webhook';
\$_SERVER['REQUEST_METHOD'] = 'POST';
\$rawBody = '{"event_id":"evt_pub_order_1","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_pub_1"}}';
\$sig = PmoPaymosWebhook::sign(\$rawBody, 'whsec_publish_order_secret', time());
\$_SERVER['CONTENT_TYPE'] = 'application/json';
\$_SERVER['CONTENT_LENGTH'] = (string) strlen(\$rawBody);
\$_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] = \$sig;

// Stage 2: preText() runs pretext pre=1 BEFORE handle_lastmod() and BEFORE order=5 plugins load.
ob_start();
callback_event('pretext', '', 1);
\$pre1Output = (string) ob_get_clean();
\$webhookPretextAfterPre1 = \$GLOBALS['pretext'] ?? null;
// Mirror Textpattern 4.8.8/4.9.0 preText(): \$out = \$store + \$out; if (empty(\$pretext['feed'])) { handle_lastmod(); }
\$storeWebhook = is_array(\$webhookPretextAfterPre1) ? \$webhookPretextAfterPre1 : [];
\$outWebhook = \$storeWebhook + ['id' => '', 's' => 'default', 'feed' => ''];
\$webhookHandleLastmodRan = empty(\$outWebhook['feed']);

// Stage 3: load_plugins() loads regular order=5 companion plugin AFTER pre=1!
\$companionEvents = [];
register_callback(static function (string \$ev, string \$step, array \$payload) use (&\$companionEvents): void {
    \$companionEvents[] = ['event' => \$ev, 'step' => \$step, 'event_id' => \$payload['event_id'] ?? null, 'invoice_id' => \$payload['data']['invoice_id'] ?? null];
}, 'pmo_paymos.webhook');

// Stage 4: pretext pre=0 dispatches webhook and notifies order=5 companion plugin.
\$emittedPre0 = null;
\$pluginAtPre0 = new PmoPaymosPlugin();
\$pluginAtPre0->setBodyReader(static fn(): string => \$rawBody);
\$pluginAtPre0->setResponseEmitter(static function (int \$status, array \$headers, string \$body) use (&\$emittedPre0): void {
    \$emittedPre0 = ['status' => \$status, 'body' => \$body];
});
\$dispatchedPre0 = \$pluginAtPre0->dispatchWebhookIfMatched();

// Verify registered global pre=0 callback pmo_paymos_webhook_dispatch() dispatches once and guards repeats (GET -> 405).
\$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
callback_event('pretext', '', 0);
\$firstDirectPre0Out = (string) ob_get_clean();
ob_start();
callback_event('pretext', '', 0);
\$secondDirectPre0Out = (string) ob_get_clean();

echo json_encode([
    'normalPretextAfterPre1'  => \$normalPretextAfterPre1,
    'normalHandleLastmodRan'  => \$normalHandleLastmodRan,
    'normalDispatchedAtPre0'  => \$normalDispatchedAtPre0,
    'pre1Output'              => \$pre1Output,
    'webhookFeed'             => \$webhookPretextAfterPre1['feed'] ?? null,
    'webhookHandleLastmodRan' => \$webhookHandleLastmodRan,
    'dispatchedPre0'          => \$dispatchedPre0,
    'emittedPre0'             => \$emittedPre0,
    'companionEvents'         => \$companionEvents,
    'firstDirectPre0Out'      => \$firstDirectPre0Out,
    'secondDirectPre0Out'     => \$secondDirectPre0Out,
], JSON_THROW_ON_ERROR);
PHP
    );

    assertSame(0, $exit, "publish.php lifecycle subprocess failed: {$out}");
    $data = json_decode($out, true, 16, JSON_THROW_ON_ERROR);

    // Normal page assertions: pre=1 leaves $GLOBALS['pretext'] untouched; handle_lastmod() runs.
    assertSame(null, $data['normalPretextAfterPre1'], 'normal page pretext untouched by pre=1');
    assertSame(true, $data['normalHandleLastmodRan'], 'normal page runs handle_lastmod()');
    assertSame(false, $data['normalDispatchedAtPre0'], 'normal page does not dispatch webhook at pre=0');

    // Webhook page assertions: pre=1 sets feed='pmo_paymos', emits nothing, skips handle_lastmod(), does not exit.
    assertSame('', $data['pre1Output'], 'pre=1 emits zero output');
    assertSame('pmo_paymos', $data['webhookFeed'], 'pre=1 sets $GLOBALS["pretext"]["feed"] = "pmo_paymos"');
    assertSame(false, $data['webhookHandleLastmodRan'], 'webhook path skips handle_lastmod()');

    // Order=5 companion plugin registered after pre=1 receives pmo_paymos.webhook at pre=0.
    assertSame(true, $data['dispatchedPre0'], 'pre=0 dispatches matched webhook');
    assertSame(200, $data['emittedPre0']['status'] ?? null, 'pre=0 emits HTTP 200');
    assertSame(1, count($data['companionEvents']), 'order=5 companion plugin received 1 event');
    assertSame('pmo_paymos.webhook', $data['companionEvents'][0]['event'] ?? null, 'companion event name');
    assertSame('invoice.paid', $data['companionEvents'][0]['step'] ?? null, 'companion event step');
    assertSame('evt_pub_order_1', $data['companionEvents'][0]['event_id'] ?? null, 'companion payload event_id');
    assertSame('inv_pub_1', $data['companionEvents'][0]['invoice_id'] ?? null, 'companion payload invoice_id');

    // Direct registered pre=0 callback dispatches once and guards duplicate calls.
    $direct405 = json_decode((string) $data['firstDirectPre0Out'], true, 16, JSON_THROW_ON_ERROR);
    assertSame(405, $direct405['status'] ?? null, 'registered pre=0 callback dispatches GET -> 405');
    assertSame('', $data['secondDirectPre0Out'], 'duplicate pre=0 call guarded by $webhookDispatched');
});

runTest('http webhook: Nginx+PHP-FPM empty CGI CONTENT_LENGTH/CONTENT_TYPE fallbacks vs transmitted empty headers', static function (): void {
    $secret = 'whsec_nginx_fpm_secret';
    $plugin = new PmoPaymosPlugin([
        'pmo_paymos_webhook_secret'    => $secret,
        'pmo_paymos_webhook_path'      => '/paymos/webhook',
        'pmo_paymos_webhook_tolerance' => '300',
    ]);
    $body = '{"event_id":"evt_fpm_1","event_type":"invoice.paid","version":1,"occurred_at":1700000000,"data":{"invoice_id":"inv_fpm_1"}}';
    $sig = PmoPaymosWebhook::sign($body, $secret, 1700000000);
    $origServer = $_SERVER;

    try {
        // 1. Nginx + PHP-FPM chunked HTTP/1.1: fastcgi_params sends CONTENT_LENGTH="" alongside HTTP_TRANSFER_ENCODING="chunked"
        $_SERVER = [
            'REQUEST_METHOD'           => 'POST',
            'REQUEST_URI'              => '/paymos/webhook',
            'CONTENT_TYPE'             => 'application/json',
            'CONTENT_LENGTH'           => '',
            'HTTP_TRANSFER_ENCODING'   => 'chunked',
            'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
        ];
        $chunkedHeaders = $plugin->collectRequestHeaders();
        assertFalse(array_key_exists('content-length', $chunkedHeaders), 'empty CGI CONTENT_LENGTH omitted on chunked HTTP/1.1');
        assertSame(null, PmoPaymosPlugin::validateRequestFraming($chunkedHeaders), 'chunked HTTP/1.1 passes framing check');
        $rChunked = $plugin->processWebhookRequest('POST', $body, $chunkedHeaders, 1700000000);
        assertSame(200, $rChunked['status'], 'Nginx+FPM chunked HTTP/1.1 webhook returns 200');

        // 2. Nginx + PHP-FPM HTTP/2 (no Content-Length header sent; fastcgi_params sets CONTENT_LENGTH="")
        $_SERVER = [
            'REQUEST_METHOD'           => 'POST',
            'REQUEST_URI'              => '/paymos/webhook',
            'CONTENT_TYPE'             => 'application/json',
            'CONTENT_LENGTH'           => '',
            'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
        ];
        $h2Headers = $plugin->collectRequestHeaders();
        assertFalse(array_key_exists('content-length', $h2Headers), 'empty CGI CONTENT_LENGTH omitted on HTTP/2');
        assertSame(null, PmoPaymosPlugin::validateRequestFraming($h2Headers), 'HTTP/2 without Content-Length passes framing check');
        $rH2 = $plugin->processWebhookRequest('POST', $body, $h2Headers, 1700000000);
        assertSame(200, $rH2['status'], 'Nginx+FPM HTTP/2 webhook returns 200');

        // 3. HTTP_CONTENT_LENGTH="123" alongside empty CGI CONTENT_LENGTH="" (both key orders) must NOT conflict
        $_SERVER = [
            'CONTENT_LENGTH'      => '',
            'HTTP_CONTENT_LENGTH' => '123',
            'CONTENT_TYPE'        => '',
            'HTTP_CONTENT_TYPE'   => 'application/json',
        ];
        $hdrsA = $plugin->collectRequestHeaders();
        assertSame('123', $hdrsA['content-length'] ?? null, 'HTTP_CONTENT_LENGTH=123 preserved when CGI CONTENT_LENGTH="" (CGI first)');
        assertSame('application/json', $hdrsA['content-type'] ?? null, 'HTTP_CONTENT_TYPE preserved when CGI CONTENT_TYPE="" (CGI first)');
        assertSame(null, PmoPaymosPlugin::validateRequestFraming($hdrsA), 'framing valid with HTTP_CONTENT_LENGTH=123 + CGI ""');

        $_SERVER = [
            'HTTP_CONTENT_LENGTH' => '123',
            'CONTENT_LENGTH'      => '',
            'HTTP_CONTENT_TYPE'   => 'application/json',
            'CONTENT_TYPE'        => '',
        ];
        $hdrsB = $plugin->collectRequestHeaders();
        assertSame('123', $hdrsB['content-length'] ?? null, 'HTTP_CONTENT_LENGTH=123 preserved when CGI CONTENT_LENGTH="" (HTTP first)');
        assertSame('application/json', $hdrsB['content-type'] ?? null, 'HTTP_CONTENT_TYPE preserved when CGI CONTENT_TYPE="" (HTTP first)');
        assertSame(null, PmoPaymosPlugin::validateRequestFraming($hdrsB), 'framing valid with HTTP_CONTENT_LENGTH=123 + CGI "" (HTTP first)');

        // 4. Empty CGI CONTENT_TYPE="" with no HTTP_CONTENT_TYPE fails cleanly with 415 (not empty string clash)
        $_SERVER = [
            'CONTENT_TYPE'   => '',
            'CONTENT_LENGTH' => '',
        ];
        $emptyCtHeaders = $plugin->collectRequestHeaders();
        assertFalse(array_key_exists('content-type', $emptyCtHeaders), 'empty CGI CONTENT_TYPE omitted');
        assertFalse(PmoPaymosPlugin::hasValidJsonContentType($emptyCtHeaders), 'missing content-type fails JSON CT check');

        // 5. Actually transmitted empty HTTP_CONTENT_LENGTH="" MUST STILL be recorded and rejected with 400!
        $_SERVER = [
            'HTTP_CONTENT_LENGTH' => '',
            'CONTENT_TYPE'        => 'application/json',
        ];
        $txEmptyClHeaders = $plugin->collectRequestHeaders();
        assertSame('', $txEmptyClHeaders['content-length'] ?? null, 'transmitted HTTP_CONTENT_LENGTH="" recorded verbatim');
        $txEmptyClErr = PmoPaymosPlugin::validateRequestFraming($txEmptyClHeaders);
        assertSame(400, $txEmptyClErr['status'] ?? null, 'transmitted empty HTTP_CONTENT_LENGTH rejected with 400');
    } finally {
        $_SERVER = $origServer;
    }

    // 6. getallheaders() returning Content-Length: 123 alongside CGI CONTENT_LENGTH="" (plus transmitted empty via getallheaders)
    $pluginPath = var_export(__DIR__ . '/../pmo_paymos.php', true);
    [$gExit, $gOut] = runPhpSubprocess(<<<PHP
\$GLOBALS['mock_all_headers'] = ['Content-Length' => '123', 'Content-Type' => 'application/json'];
if (!function_exists('getallheaders')) {
    function getallheaders(): array {
        return \$GLOBALS['mock_all_headers'];
    }
}
require {$pluginPath};
\$p = new PmoPaymosPlugin([]);
\$_SERVER = ['CONTENT_LENGTH' => '', 'CONTENT_TYPE' => ''];
\$hValid = \$p->collectRequestHeaders();
\$framingValid = PmoPaymosPlugin::validateRequestFraming(\$hValid);
\$ctValid = PmoPaymosPlugin::hasValidJsonContentType(\$hValid);

\$GLOBALS['mock_all_headers'] = ['Content-Length' => '', 'Content-Type' => 'application/json'];
\$_SERVER = ['CONTENT_LENGTH' => '', 'CONTENT_TYPE' => ''];
\$hEmptyTx = \$p->collectRequestHeaders();
\$framingEmptyTx = PmoPaymosPlugin::validateRequestFraming(\$hEmptyTx);

echo json_encode([
    'validCl'        => \$hValid['Content-Length'] ?? null,
    'validCt'        => \$hValid['Content-Type'] ?? null,
    'framingValid'   => \$framingValid,
    'ctValid'        => \$ctValid,
    'emptyTxStatus'  => \$framingEmptyTx['status'] ?? null,
], JSON_THROW_ON_ERROR);
PHP
    );
    assertSame(0, $gExit, "getallheaders() CGI fallback subprocess failed: {$gOut}");
    $gData = json_decode($gOut, true, 16, JSON_THROW_ON_ERROR);
    assertSame('123', $gData['validCl'], 'getallheaders() Content-Length=123 preserved alongside CGI CONTENT_LENGTH=""');
    assertSame('application/json', $gData['validCt'], 'getallheaders() Content-Type preserved alongside CGI CONTENT_TYPE=""');
    assertSame(null, $gData['framingValid'], 'getallheaders() Content-Length=123 + CGI "" passes framing');
    assertSame(true, $gData['ctValid'], 'getallheaders() Content-Type + CGI "" passes CT check');
    assertSame(400, $gData['emptyTxStatus'], 'getallheaders() transmitted empty Content-Length="" still rejected with 400');
});

runTest('totality: problemResponse() substitutes invalid UTF-8 and createInvoice() rejects non-string currency/project_id cleanly', static function (): void {
    // 1. problemResponse() must never throw JsonException on invalid UTF-8 bytes in detail or title
    $problem = PmoPaymosSecurity::problemResponse(
        400,
        'malformed_input',
        "Invalid bytes \xC3\x28 and \xFF here",
        "Bad \x80 Title"
    );
    assertSame(400, $problem['status'], 'invalid UTF-8 problem status 400');
    assertSame('application/problem+json; charset=utf-8', $problem['headers']['Content-Type'], 'problem Content-Type preserved');
    assertSame(1, preg_match('//u', $problem['body']), 'problem JSON body is valid UTF-8');
    $decoded = json_decode($problem['body'], true, 16, JSON_THROW_ON_ERROR);
    assertSame('malformed_input', $decoded['code'] ?? null, 'decoded problem code');
    $decodedDetail = (string) ($decoded['detail'] ?? '');
    $decodedTitle = (string) ($decoded['title'] ?? '');
    assertSame(1, preg_match('//u', $decodedDetail), 'decoded detail is valid UTF-8');
    assertSame(1, preg_match('//u', $decodedTitle), 'decoded title is valid UTF-8');
    assertTrue(
        str_contains($decodedDetail, "\u{FFFD}") || str_contains($decodedDetail, '?'),
        'invalid UTF-8 bytes in detail substituted safely'
    );
    assertTrue(
        str_contains($decodedTitle, "\u{FFFD}") || str_contains($decodedTitle, '?'),
        'invalid UTF-8 bytes in title substituted safely'
    );
    assertFalse(str_contains($decodedDetail, "\xFF") || str_contains($decodedTitle, "\x80"), 'no raw invalid UTF-8 bytes remain');

    // 2. PmoPaymosPlugin::createInvoice() rejects array/int/bool/object currency with clean InvalidArgumentException (no Array to string conversion warning)
    $capturedBodies = [];
    $transport = static function (string $method, string $url, array $headers, string $body) use (&$capturedBodies): array {
        $capturedBodies[] = json_decode($body, true, 16, JSON_THROW_ON_ERROR);

        return [
            'status' => 201,
            'body'   => '{"invoice_id":"inv_tot_1","project_id":"prj_tot_1","status":"awaiting_client","payment_url":"https://checkout.paymos.io/invoice/inv_tot_1"}',
        ];
    };
    $plugin = new PmoPaymosPlugin([
        'pmo_paymos_api_key'          => 'pk_test_totality_1',
        'pmo_paymos_api_secret'       => 'sk_test_totality_secret',
        'pmo_paymos_project_id'       => 'prj_tot_1',
        'pmo_paymos_default_currency' => 'EUR',
    ]);

    foreach ([['USD'], [], 123, false, new stdClass()] as $badCurrency) {
        assertThrows(
            InvalidArgumentException::class,
            static fn() => $plugin->createInvoice(['amount' => '10.00', 'currency' => $badCurrency], $transport, static fn(): int => 1700000000),
            'plugin createInvoice rejects non-string currency (' . get_debug_type($badCurrency) . ') without warning'
        );
    }

    // Omitted or blank string currency still defaults cleanly to pmo_paymos_default_currency
    $invOmitted = $plugin->createInvoice(['amount' => '10.00'], $transport, static fn(): int => 1700000000);
    assertSame('inv_tot_1', $invOmitted['invoice_id'], 'omitted currency succeeds');
    assertSame('EUR', $capturedBodies[0]['currency'] ?? null, 'omitted currency uses default EUR');

    $invBlank = $plugin->createInvoice(['amount' => '10.00', 'currency' => '   '], $transport, static fn(): int => 1700000000);
    assertSame('inv_tot_1', $invBlank['invoice_id'], 'blank currency succeeds');
    assertSame('EUR', $capturedBodies[1]['currency'] ?? null, 'blank currency uses default EUR');

    // Direct PmoPaymosClient::createInvoice() also rejects non-string currency and non-string project_id cleanly
    $client = $plugin->buildClient($transport, static fn(): int => 1700000000);
    assertThrows(
        InvalidArgumentException::class,
        static fn() => $client->createInvoice(['amount' => '10.00', 'currency' => ['USD']]),
        'client createInvoice rejects array currency without warning'
    );
    assertThrows(
        InvalidArgumentException::class,
        static fn() => $client->createInvoice(['amount' => '10.00', 'currency' => 'USD', 'project_id' => ['prj_tot_1']]),
        'client createInvoice rejects array project_id without warning'
    );
});

// =========================================================================
// 9. REAL TEXTPATTERN .TXT INSTALLER DECODE ROUND-TRIP & SUBPROCESS LOAD
// =========================================================================

runTest('packaging: dist/pmo_paymos.txt decodes cleanly via Textpattern Plugin::extract() & loads in public/admin modes', static function (): void {
    $distTxtPath = __DIR__ . '/../dist/pmo_paymos.txt';
    assertTrue(is_file($distTxtPath), 'dist/pmo_paymos.txt must exist (run php scripts/build_dist.php)');
    $rawTxt = file_get_contents($distTxtPath);
    assertTrue(is_string($rawTxt) && $rawTxt !== '', 'dist/pmo_paymos.txt readable');

    // Exact Textpattern\Plugin\Plugin::extract() decode pipeline:
    $stripped = preg_replace('/^#.*$/m', '', $rawTxt);
    assertTrue(is_string($stripped), 'comments stripped');
    $bin = base64_decode(trim($stripped), true);
    assertTrue(is_string($bin) && $bin !== '', 'strict base64_decode succeeded');
    assertSame("\x1F\x8B", substr($bin, 0, 2), 'gzip magic header present');

    $txpInflated = gzinflate(substr($bin, 10));
    $rfcDecoded = gzdecode($bin);
    assertTrue(is_string($txpInflated) && $txpInflated === $rfcDecoded, 'gzinflate(substr($bin, 10)) matches gzdecode($bin)');

    $pluginArr = unserialize($txpInflated, ['allowed_classes' => false]);
    assertTrue(is_array($pluginArr), 'unserialize yielded plugin array');
    assertSame('pmo_paymos', $pluginArr['name'] ?? null, 'plugin name');
    assertSame('1.0.0', $pluginArr['version'] ?? null, 'plugin version');
    assertSame('Paymos Labs', $pluginArr['author'] ?? null, 'plugin author');
    assertSame('https://paymos.io', $pluginArr['author_uri'] ?? null, 'plugin author_uri');
    assertSame('1', (string) ($pluginArr['type'] ?? ''), 'plugin type=1 (public+admin)');
    assertSame('4', (string) ($pluginArr['order'] ?? ''), 'plugin order=4 (before handle_lastmod)');
    assertSame('3', (string) ($pluginArr['flags'] ?? ''), 'plugin flags=3 (PREFS|LIFECYCLE)');
    assertSame(0, (int) ($pluginArr['allow_html_help'] ?? -1), 'allow_html_help=0');
    assertSame('', (string) ($pluginArr['help'] ?? 'NONEMPTY'), 'compiled help is empty when allow_html_help=0 so Textile is not written to help.html');
    assertSame(md5((string) $pluginArr['code']), $pluginArr['md5'] ?? null, 'plugin code MD5 matches');
    assertTrue(str_contains((string) ($pluginArr['textpack'] ?? ''), '#@admin-side'), 'admin-side textpack embedded');
    assertTrue(str_contains((string) ($pluginArr['textpack'] ?? ''), 'pmo_paymos_prefs_title'), 'textpack keys embedded');

    $readmeTextile = trim(str_replace(["\r\n", "\r"], "\n", (string) file_get_contents(__DIR__ . '/../README.textile')));
    assertSame($readmeTextile, $pluginArr['help_raw'] ?? null, 'help_raw matches README.textile');

    // Verify extracted code executes cleanly inside isolated Textpattern public & admin stubs
    // across BOTH uppercase TXPINTERFACE + include AND lowercase txpinterface + eval()!
    $tmpCodeFile = sys_get_temp_dir() . '/pmo_paymos_txp_extract_' . getmypid() . '.php';
    file_put_contents($tmpCodeFile, "<?php\n" . $pluginArr['code'] . "\n");
    $exportedDistTxt = var_export($distTxtPath, true);
    try {
        $exportedPath = var_export($tmpCodeFile, true);
        [$pubExit, $pubOut] = runPhpSubprocess(<<<PHP
namespace Textpattern\Tag {
    class Registry {
        public array \$tags = [];
        public function register(\$cb, \$tag = null) { \$this->tags[] = \$tag ?? \$cb; return \$this; }
    }
}
namespace {
    define('TXPINTERFACE', 'public');
    class Txp {
        public static ?\Textpattern\Tag\Registry \$reg = null;
        public static function get(string \$cls) {
            if (!self::\$reg) { self::\$reg = new \Textpattern\Tag\Registry(); }
            return self::\$reg;
        }
    }
    \$GLOBALS['callbacks'] = [];
    function register_callback(\$fn, \$ev, \$step = '', \$pre = 0) { \$GLOBALS['callbacks'][] = [\$fn, \$ev, \$step, \$pre]; }
    function gTxt(\$k) { return \$k === 'pmo_paymos_default_cta' ? 'Mit Paymos bezahlen' : \$k; }
    require {$exportedPath};
    \$tags = Txp::get('\Textpattern\Tag\Registry')->tags;
    \$html = pmo_paymos_button(['invoice' => 'inv_txp_roundtrip']);
    echo json_encode(['tags' => \$tags, 'callbacks' => \$GLOBALS['callbacks'], 'html' => \$html]);
}
PHP
        );
        assertSame(0, $pubExit, "extracted code public load failed: {$pubOut}");
        $pubData = json_decode($pubOut, true, 16, JSON_THROW_ON_ERROR);
        assertSame(['pmo_paymos_button', 'pmo_paymos_style'], $pubData['tags'], 'public tags registered from extracted .txt');
        assertSame([
            ['pmo_paymos_webhook_pretext', 'pretext', '', 1],
            ['pmo_paymos_webhook_dispatch', 'pretext', '', 0],
        ], $pubData['callbacks'], 'early pre=1 cache suppressor and pre=0 webhook dispatcher registered');
        assertTrue(str_contains((string) $pubData['html'], 'https://checkout.paymos.io/invoice/inv_txp_roundtrip'), 'button rendered from extracted .txt');
        assertTrue(str_contains((string) $pubData['html'], '>Mit Paymos bezahlen</a>'), 'localized default CTA resolved via gTxt()');

        [$admExit, $admOut] = runPhpSubprocess(<<<PHP
define('TXPINTERFACE', 'admin');
\$GLOBALS['privs'] = [];
\$GLOBALS['callbacks'] = [];
\$GLOBALS['pagetopCalls'] = [];
function add_privs(\$ev, \$lvl) { \$GLOBALS['privs'][] = [\$ev, \$lvl]; }
function register_callback(\$fn, \$ev, \$step = '', \$pre = 0) { \$GLOBALS['callbacks'][] = [\$fn, \$ev]; }
function pagetop(\$title, \$msg = '') { \$GLOBALS['pagetopCalls'][] = [\$title, \$msg]; }
function bouncer(\$step, \$steps) { return true; }
require {$exportedPath};
\$_SERVER['REQUEST_METHOD'] = 'POST';
\$_POST = ['pmo_paymos_api_key' => 'pk_test_pagetop_1'];
ob_start();
\$p = new PmoPaymosPlugin([]);
\$p->handlePrefsPanel('plugin_prefs.pmo_paymos', 'save');
\$formOut = ob_get_clean();
echo json_encode([
    'privs' => \$GLOBALS['privs'],
    'callbacks' => \$GLOBALS['callbacks'],
    'pagetopCalls' => \$GLOBALS['pagetopCalls'],
    'doubleAlertInForm' => str_contains(\$formOut, 'alert-block'),
    'savedKey' => \$p->getPref('pmo_paymos_api_key'),
]);
PHP
        );
        assertSame(0, $admExit, "extracted code admin load failed: {$admOut}");
        $admData = json_decode($admOut, true, 16, JSON_THROW_ON_ERROR);
        assertSame([['plugin_prefs.pmo_paymos', '1']], $admData['privs'], 'admin privs registered');
        assertSame([
            ['pmo_paymos_prefs', 'plugin_prefs.pmo_paymos'],
            ['pmo_paymos_lifecycle', 'plugin_lifecycle.pmo_paymos'],
        ], $admData['callbacks'], 'admin callbacks registered');
        assertSame('pk_test_pagetop_1', $admData['savedKey'], 'POST + bouncer=true saved pref');
        assertSame(false, $admData['doubleAlertInForm'], 'pagetop notice is not duplicated inside form');
        assertSame(1, count($admData['pagetopCalls']), 'pagetop called once');

        // Subprocess eval() of extracted .txt code with legacy lowercase txpinterface='public' and 'admin'
        [$evalPubExit, $evalPubOut] = runPhpSubprocess(<<<PHP
define('txpinterface', 'public');
\$GLOBALS['callbacks'] = [];
function register_callback(\$fn, \$ev, \$step = '', \$pre = 0) { \$GLOBALS['callbacks'][] = [\$fn, \$ev, \$pre]; }
\$raw = (string) file_get_contents({$exportedDistTxt});
\$bin = base64_decode(trim((string) preg_replace('/^#.*\$/m', '', \$raw)), true);
\$arr = unserialize((string) gzinflate(substr((string) \$bin, 10)), ['allowed_classes' => false]);
eval((string) \$arr['code']);
echo json_encode(['callbacks' => \$GLOBALS['callbacks'], 'btn' => pmo_paymos_button(['invoice' => 'inv_eval_1'])]);
PHP
        );
        assertSame(0, $evalPubExit, "eval() lowercase txpinterface=public failed: {$evalPubOut}");
        $evalPubData = json_decode($evalPubOut, true, 16, JSON_THROW_ON_ERROR);
        assertSame([
            ['pmo_paymos_webhook_pretext', 'pretext', 1],
            ['pmo_paymos_webhook_dispatch', 'pretext', 0],
        ], $evalPubData['callbacks'], 'eval() public lowercase txpinterface registered both pretext hooks');
        assertTrue(str_contains((string) $evalPubData['btn'], 'https://checkout.paymos.io/invoice/inv_eval_1'), 'eval() button rendered');

        [$evalAdmExit, $evalAdmOut] = runPhpSubprocess(<<<PHP
define('txpinterface', 'admin');
\$GLOBALS['callbacks'] = [];
function add_privs(\$ev, \$lvl) {}
function register_callback(\$fn, \$ev, \$step = '', \$pre = 0) { \$GLOBALS['callbacks'][] = [\$fn, \$ev]; }
\$raw = (string) file_get_contents({$exportedDistTxt});
\$bin = base64_decode(trim((string) preg_replace('/^#.*\$/m', '', \$raw)), true);
\$arr = unserialize((string) gzinflate(substr((string) \$bin, 10)), ['allowed_classes' => false]);
eval((string) \$arr['code']);
echo json_encode(['callbacks' => \$GLOBALS['callbacks']]);
PHP
        );
        assertSame(0, $evalAdmExit, "eval() lowercase txpinterface=admin failed: {$evalAdmOut}");
        $evalAdmData = json_decode($evalAdmOut, true, 16, JSON_THROW_ON_ERROR);
        assertSame([
            ['pmo_paymos_prefs', 'plugin_prefs.pmo_paymos'],
            ['pmo_paymos_lifecycle', 'plugin_lifecycle.pmo_paymos'],
        ], $evalAdmData['callbacks'], 'eval() admin lowercase txpinterface registered admin callbacks');
    } finally {
        if (is_file($tmpCodeFile)) {
            unlink($tmpCodeFile);
        }
    }
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);

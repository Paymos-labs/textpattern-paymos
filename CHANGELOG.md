# Changelog

All notable changes to `pmo_paymos` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.1] - 2026-12-30

- fix(plugins,sdks): harden webhook env parity, retry storms, SSRF, redirects & release scripts (Waves 3-10)

## [1.0.0] - 2026-12-19

### Added
- Initial release of `pmo_paymos` for Textpattern CMS 4.8+ (PHP 8.1–8.4, zero external dependencies).
- Public tags `<txp:pmo_paymos_button />` and `<txp:pmo_paymos_style />` with strict `checkout.paymos.io` / `pay.paymos.io` HTTPS allowlisting and HTML escaping.
- Admin preferences panel (`plugin_prefs.pmo_paymos`) with hidden preference storage, CSRF validation, and write-only secret fields (stored secrets are never echoed into HTML).
- Zero-dependency Paymos Merchant API client (`PmoPaymosClient`) using canonical `Authorization: HMAC-SHA256` and `X-Request-Timestamp` signing on `https://api.paymos.io` for both Sandbox (`pk_test_*`) and Production (`pk_live_*`).
- Hardened webhook dispatcher (`pretext` hook + `PmoPaymosWebhook`) verifying `X-Webhook-Signature` in constant time across primary and previous rotation secrets and emitting RFC 9457 `ProblemDetails` on error.
- Deterministic build script (`scripts/build_dist.php`) generating Textpattern-native `dist/pmo_paymos.txt` and `dist/pmo_paymos.php`.
- Standalone PHP 8.1–8.4 test suite pinning all 20/20 Paymos SDK conformance vectors, security/XSS/SSRF/redaction invariants, and Textpattern `.txt` installer round-trip verification.

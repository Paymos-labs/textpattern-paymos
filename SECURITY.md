# Security Policy

## Supported Versions

| Version | Supported |
| ------- | --------- |
| 1.0.x   | Yes       |

## Security Design Highlights

- **Constant-time webhook verification**: `X-Webhook-Signature` is verified against exact raw UTF-8 request bytes before JSON decoding, evaluating every `(secret, v1)` pair across primary and optional previous rotation secrets with `hash_equals()` and no early exit.
- **Strict checkout URL allowlist**: `<txp:pmo_paymos_button />` and API responses permit only `https://checkout.paymos.io/invoice/{id}` and `https://pay.paymos.io/i/{id}` (`^[A-Za-z0-9_-]{1,128}$`) with HTML-escaped attributes and label text.
- **SSRF & redirect protection**: Non-loopback API requests enforce HTTPS with TLS peer/host verification and disable redirects (`CURLOPT_FOLLOWLOCATION => false`, `CURLOPT_MAXREDIRS => 0`).
- **Secret isolation**: Stored API and webhook secrets are stored in hidden Textpattern plugin preferences (`PREF_HIDDEN`), are never rendered back into admin HTML form inputs, and are scrubbed from all upstream error responses before emitting RFC 9457 Problem Details without raw exception messages or stack traces.

## Reporting a Vulnerability

Please report security vulnerabilities privately to **security@paymos.io** rather than opening a public GitHub issue.

Include:
- Affected plugin version, Textpattern CMS version, and PHP version
- Minimal reproduction steps or proof of concept
- Sanitized logs only (never include live `pk_live_*`, `sk_live_*`, `rk_live_*`, or `whsec_*` credentials)

We will acknowledge receipt and coordinate remediation promptly.

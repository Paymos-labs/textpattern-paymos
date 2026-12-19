<?php

/**
 * Deterministic Textpattern CMS distribution builder for pmo_paymos.
 *
 * Produces:
 *   - dist/pmo_paymos.php (LF-normalized plugin template copy)
 *   - dist/pmo_paymos.txt (Textpattern-native compiled base64+gzip serialized installer)
 *
 * Usage:
 *   php scripts/build_dist.php          Build dist/pmo_paymos.php and dist/pmo_paymos.txt
 *   php scripts/build_dist.php --check  Verify dist/ files match source and decode cleanly
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

$rootDir = dirname(__DIR__);
$sourcePhp = $rootDir . '/pmo_paymos.php';
$manifestPath = $rootDir . '/manifest.json';
$helpTextilePath = $rootDir . '/README.textile';
$distDir = $rootDir . '/dist';
$distPhp = $distDir . '/pmo_paymos.php';
$distTxt = $distDir . '/pmo_paymos.txt';

$checkOnly = in_array('--check', $argv, true);

/**
 * Extract a section using Textpattern's exact Plugin::extractSection() pattern.
 */
function pmo_build_extract_section(string $pack, string $section): string
{
    $pattern = '/^\#\s*\-{3,}\s*BEGIN PLUGIN ' . preg_quote($section, '/') . '\s*\-{3,}\s*$(.*)^\#\s*\-{3,}\s*END PLUGIN ' . preg_quote($section, '/') . '\s*\-{3,}\s*$/Ums';
    $parts = preg_split($pattern, $pack, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) {
        throw new RuntimeException("Failed splitting plugin section {$section}.");
    }

    $extracted = '';
    foreach ($parts as $idx => $chunk) {
        if ($idx % 2 === 1) {
            $extracted .= $chunk;
        }
    }

    return $extracted;
}

/**
 * Decode a compiled Textpattern .txt installer using Textpattern\Plugin\Plugin::extract() logic,
 * plus full RFC 1952 gzdecode() CRC32/ISIZE validation.
 *
 * @return array<string, mixed>
 */
function pmo_build_extract_txt(string $rawTxt): array
{
    $stripped = preg_replace('/^#.*$/m', '', $rawTxt);
    if (!is_string($stripped)) {
        throw new RuntimeException('Failed stripping header comments from compiled .txt.');
    }

    $decodedBin = base64_decode(trim($stripped), true);
    if (!is_string($decodedBin) || $decodedBin === '') {
        throw new RuntimeException('Compiled .txt failed strict base64_decode().');
    }

    if (strncmp($decodedBin, "\x1F\x8B", 2) === 0) {
        // Exact Textpattern Plugin::extract() decompression path:
        $txpInflated = gzinflate(substr($decodedBin, 10));
        // Full RFC 1952 header + CRC32 + ISIZE validation:
        $rfcDecoded = gzdecode($decodedBin);
        if (!is_string($txpInflated) || !is_string($rfcDecoded) || $txpInflated !== $rfcDecoded) {
            throw new RuntimeException('Compiled .txt gzip stream failed Textpattern gzinflate/gzdecode parity check.');
        }
        $serialized = $txpInflated;
    } else {
        $serialized = $decodedBin;
    }

    $data = unserialize($serialized, ['allowed_classes' => false]);
    if (!is_array($data) || empty($data['name'])) {
        throw new RuntimeException('Compiled .txt unserialize() did not yield a valid Textpattern plugin array.');
    }

    return $data;
}

/**
 * Deterministic RFC 1952 gzip encoder (mtime=0, OS=0x03 Unix) compatible with both
 * Textpattern's gzinflate(substr($bin, 10)) and PHP's gzdecode().
 */
function pmo_build_deterministic_gzip(string $payload): string
{
    $deflated = gzdeflate($payload, 9);
    if (!is_string($deflated)) {
        throw new RuntimeException('gzdeflate() failed while compiling Textpattern .txt installer.');
    }

    $crc = crc32($payload);
    $len = strlen($payload) & 0xFFFFFFFF;

    return "\x1F\x8B\x08\x00\x00\x00\x00\x00\x00\x03" . $deflated . pack('VV', $crc, $len);
}

$rawSource = file_get_contents($sourcePhp);
if (!is_string($rawSource) || $rawSource === '') {
    fwrite(STDERR, "Missing or unreadable pmo_paymos.php\n");
    exit(1);
}
$normalizedSource = str_replace(["\r\n", "\r"], "\n", $rawSource);

$manifestRaw = file_get_contents($manifestPath);
if (!is_string($manifestRaw) || $manifestRaw === '') {
    fwrite(STDERR, "Missing or unreadable manifest.json\n");
    exit(1);
}
/** @var array<string, mixed> $manifest */
$manifest = json_decode($manifestRaw, true, 16, JSON_THROW_ON_ERROR);

$readmeTextileRaw = file_get_contents($helpTextilePath);
if (!is_string($readmeTextileRaw) || $readmeTextileRaw === '') {
    fwrite(STDERR, "Missing or unreadable README.textile\n");
    exit(1);
}
$normalizedHelpFile = trim(str_replace(["\r\n", "\r"], "\n", $readmeTextileRaw));

// Load $plugin metadata directly from pmo_paymos.php in isolated scope.
$plugin = [];
(static function (string $path) use (&$plugin): void {
    include $path;
})($sourcePhp);

$code = trim(pmo_build_extract_section($normalizedSource, 'CODE'));
$code = (string) preg_replace('/^\s*<\?(?:php)?\s*|\s*\?>\s*$/i', '', $code);
$helpRaw = trim(pmo_build_extract_section($normalizedSource, 'HELP'));

if ($code === '') {
    fwrite(STDERR, "Failed to extract # --- BEGIN PLUGIN CODE --- section from pmo_paymos.php\n");
    exit(1);
}
if ($helpRaw === '') {
    fwrite(STDERR, "Failed to extract # --- BEGIN PLUGIN HELP --- section from pmo_paymos.php\n");
    exit(1);
}
if ($helpRaw !== $normalizedHelpFile) {
    fwrite(STDERR, "PLUGIN HELP section in pmo_paymos.php does not match README.textile.\n");
    exit(1);
}

// Verify manifest.json is 100% in sync with pmo_paymos.php $plugin header.
foreach (['name', 'version', 'author', 'author_uri', 'description', 'order', 'type', 'flags'] as $field) {
    $phpVal = (string) ($plugin[$field] ?? '');
    $jsonVal = (string) ($manifest[$field] ?? '');
    if ($phpVal === '' || $phpVal !== $jsonVal) {
        fwrite(STDERR, "Manifest mismatch on field '{$field}': php='{$phpVal}' manifest.json='{$jsonVal}'\n");
        exit(1);
    }
}

$typeLabels = [
    '0' => 'Public',
    '1' => 'Public + Admin',
    '2' => 'Library',
    '3' => 'Admin',
    '4' => 'Admin + AJAX',
    '5' => 'Public + Admin + AJAX',
];
$typeStr = (string) $plugin['type'];
$typeLabel = $typeLabels[$typeStr] ?? 'Public + Admin';

$allowHtmlHelp = (int) ($plugin['allow_html_help'] ?? 0);

$compiledPayload = [
    'name'            => (string) $plugin['name'],
    'version'         => (string) $plugin['version'],
    'author'          => (string) $plugin['author'],
    'author_uri'      => (string) $plugin['author_uri'],
    'description'     => (string) $plugin['description'],
    'order'           => (string) $plugin['order'],
    'type'            => $typeStr,
    'flags'           => (string) $plugin['flags'],
    'allow_html_help' => $allowHtmlHelp,
    'textpack'        => str_replace(["\r\n", "\r"], "\n", (string) ($plugin['textpack'] ?? '')),
    'help_raw'        => $helpRaw,
    'help'            => $allowHtmlHelp === 1 ? $helpRaw : '',
    'code'            => $code,
    'md5'             => md5($code),
];

$serialized = serialize($compiledPayload);
$gzipped = pmo_build_deterministic_gzip($serialized);
$encodedBody = trim(chunk_split(base64_encode($gzipped), 72, "\n"));

$compiledTxt = "# Name: {$compiledPayload['name']} v{$compiledPayload['version']}\n"
    . "# Type: {$typeLabel} plugin\n"
    . "# {$compiledPayload['description']}\n"
    . "# Author: {$compiledPayload['author']}\n"
    . "# URL: {$compiledPayload['author_uri']}\n"
    . "# Recommended load order: {$compiledPayload['order']}\n"
    . "\n"
    . "# .....................................................................\n"
    . "# This is a plugin for Textpattern CMS - https://textpattern.com/\n"
    . "# To install: textpattern > admin > plugins\n"
    . "# Paste the following text into the 'Install plugin' box:\n"
    . "# .....................................................................\n"
    . "\n"
    . $encodedBody . "\n";

// Self-verify round-trip extraction immediately.
$verified = pmo_build_extract_txt($compiledTxt);
if (($verified['md5'] ?? '') !== md5((string) ($verified['code'] ?? ''))) {
    fwrite(STDERR, "Self-check failed: decoded MD5 mismatch.\n");
    exit(1);
}
if (($verified['code'] ?? '') !== $code || ($verified['help_raw'] ?? '') !== $helpRaw) {
    fwrite(STDERR, "Self-check failed: decoded code/help mismatch.\n");
    exit(1);
}

if ($checkOnly) {
    if (!is_file($distPhp) || !is_file($distTxt)) {
        fwrite(STDERR, "Missing dist/pmo_paymos.php or dist/pmo_paymos.txt. Run: php scripts/build_dist.php\n");
        exit(1);
    }

    $existingPhp = file_get_contents($distPhp);
    if ($existingPhp !== $normalizedSource) {
        fwrite(STDERR, "Drift detected in dist/pmo_paymos.php. Re-run: php scripts/build_dist.php\n");
        exit(1);
    }

    $existingTxt = file_get_contents($distTxt);
    if (!is_string($existingTxt) || $existingTxt === '') {
        fwrite(STDERR, "Unreadable dist/pmo_paymos.txt\n");
        exit(1);
    }
    if ($existingTxt !== $compiledTxt) {
        fwrite(STDERR, "Byte-for-byte drift detected in dist/pmo_paymos.txt. Re-run: php scripts/build_dist.php\n");
        exit(1);
    }
    $existingDecoded = pmo_build_extract_txt($existingTxt);
    foreach (['name', 'version', 'author', 'author_uri', 'description', 'order', 'type', 'flags', 'allow_html_help', 'textpack', 'help_raw', 'help', 'code', 'md5'] as $k) {
        if (($existingDecoded[$k] ?? null) !== $compiledPayload[$k]) {
            fwrite(STDERR, "Drift detected in dist/pmo_paymos.txt field '{$k}'. Re-run: php scripts/build_dist.php\n");
            exit(1);
        }
    }
    if ($existingDecoded['md5'] !== md5((string) $existingDecoded['code'])) {
        fwrite(STDERR, "MD5 verification failed for dist/pmo_paymos.txt\n");
        exit(1);
    }

    echo "Verified dist/pmo_paymos.php and dist/pmo_paymos.txt cleanly (md5={$compiledPayload['md5']}).\n";
    exit(0);
}

if (!is_dir($distDir) && !mkdir($distDir, 0755, true) && !is_dir($distDir)) {
    fwrite(STDERR, "Failed to create dist/ directory.\n");
    exit(1);
}

file_put_contents($distPhp, $normalizedSource);
file_put_contents($distTxt, $compiledTxt);

echo "Built dist/pmo_paymos.php (" . strlen($normalizedSource) . " bytes)\n";
echo "Built dist/pmo_paymos.txt (" . strlen($compiledTxt) . " bytes, code md5={$compiledPayload['md5']})\n";

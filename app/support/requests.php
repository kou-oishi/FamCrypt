<?php
// request_utils.php — JSON I/O and share (de)serialisation helpers

require_once dirname(__DIR__) . '/bootstrap.php';

function request_dir(): string {
    return request_storage_dir();
}

function request_file_path(string $target): string {
    return request_dir() . $target . '.json';
}

function delete_request_file(string $target): bool {
    $path = request_file_path($target);
    return !file_exists($path) || @unlink($path);
}

/** Encode a raw share (as produced by Shamir::split) to URL-safe Base64 for JSON. */
function pack_request_share(string $rawShare): string {
    return rtrim(strtr(base64_encode($rawShare), '+/', '-_'), '=');
}

/**
 * Decode a stored share string back to the original raw share:
 *  - Try URL-safe Base64
 *  - Else try hex (legacy)
 *  - Else fall back to the original string (legacy plain)
 */
function unpack_request_share(string $stored): ?string {
    $s = trim($stored);

    // Try URL-safe Base64
    $b64 = strtr($s, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad) $b64 .= str_repeat('=', 4 - $pad);
    $dec = base64_decode($b64, true);
    if ($dec !== false) return $dec;

    // Try hex (legacy files that stored bin2hex)
    if ($s !== '' && (strlen($s) % 2) === 0 && ctype_xdigit($s)) {
        $bin = @hex2bin($s);
        if ($bin !== false) return $bin;
    }

    // Fallback: assume legacy plain string
    return $s;
}

/** Load request JSON safely. */
function load_request_json(string $path): ?array {
    if (!file_exists($path)) return null;
    $txt = file_get_contents($path);
    if ($txt === false || $txt === '') return null;
    $data = json_decode($txt, true);
    return is_array($data) ? $data : null;
}

/** Save request JSON atomically. */
function save_request_json_atomic(string $path, array $data): bool {
    $tmp  = $path . '.tmp';
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) return false;
    if (file_put_contents($tmp, $json) === false) return false;
    return rename($tmp, $path);
}

function request_share_count(array $request): int {
    $shares = $request['shares'] ?? null;
    return is_array($shares) ? count($shares) : 0;
}

function request_is_triggered(array $request, int $threshold): bool {
    return !empty($request['triggered']) || request_share_count($request) >= $threshold;
}

function request_age_seconds(array $request): int {
    $createdAt = (int)($request['created_at'] ?? 0);
    return $createdAt > 0 ? time() - $createdAt : PHP_INT_MAX;
}

function request_is_active(array $request, int $ttlSeconds, int $threshold): bool {
    return !request_is_triggered($request, $threshold) && request_age_seconds($request) <= $ttlSeconds;
}

function unpack_request_share_values(array $request): array {
    $rawShares = [];
    $storedMap = is_array($request['shares'] ?? null) ? $request['shares'] : [];
    foreach ($storedMap as $value) {
        if (!is_string($value)) {
            continue;
        }

        $raw = unpack_request_share($value);
        if (is_string($raw) && $raw !== '') {
            $rawShares[] = $raw;
        }
    }

    return $rawShares;
}

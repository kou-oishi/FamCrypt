<?php
// request_utils.php — JSON I/O and share (de)serialisation helpers

function request_dir(): string {
    return __DIR__ . '/tmps/request/';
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

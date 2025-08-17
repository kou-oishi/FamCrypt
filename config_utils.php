<?php
// config_utils.php — Tiny helpers to read/write config.php for share parameters.
// - Keep config.php as define-only (no logic).
// - Other scripts should include this file to read SHARE_N / SHARE_T.
// - reset_shamir.php will call update_config_defines() to persist n/t.

declare(strict_types=1);

function config_path(): string {
    return __DIR__ . '/config.php';
}

/**
 * Update or insert define('NAME', VALUE); lines in config.php.
 * - Preserves other content and formatting as much as possible.
 * - VALUE is written as integer if numeric, otherwise as a single-quoted string with escaped quotes.
 */
function update_config_defines(array $kv): bool {
    $path = config_path();
    if (!file_exists($path)) {
        // Fail loudly to avoid silently creating an unexpected config.
        error_log("config_util: config.php not found at {$path}");
        return false;
    }
    $src = file_get_contents($path);
    if ($src === false) return false;

    foreach ($kv as $name => $value) {
        $isInt = is_int($value) || (is_string($value) && ctype_digit($value));
        $valCode = $isInt ? (string)intval($value)
                          : ("'".str_replace("'", "\\'", (string)$value)."'");

        // Regex that matches: define('NAME', <anything>);
        $pattern = '/(^|\R)\s*define\s*\(\s*[\'"]'.preg_quote($name,'/').'[\'"]\s*,\s*.+?\);\s*/';
        if (preg_match($pattern, $src)) {
            // Replace existing line
            $replacement = "define('{$name}', {$valCode});";
            $src = preg_replace($pattern, "$1{$replacement}\n", $src, 1);
        } else {
            // Append neatly at the end with a leading newline
            $append = "define('{$name}', {$valCode});\n";
            $src .= $append;
        }
    }

    return file_put_contents($path, $src) !== false;
}

/** Read helpers (other scripts should use these to avoid touching config.php directly). */
function get_share_n(): ?int {
    require_once config_path();
    return defined('SHARE_N') ? (int)constant('SHARE_N') : null;
}
function get_share_t(): ?int {
    require_once config_path();
    return defined('SHARE_T') ? (int)constant('SHARE_T') : null;
}

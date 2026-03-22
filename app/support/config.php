<?php
// config_utils.php — Tiny helpers to read/write config.php for share parameters.
// - Always require config.php at load time (define-only; no logic inside).
// - Other scripts just include this file to access SHARE_N / SHARE_T.
// - reset_shamir.php calls update_config_defines() to persist n/t.

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

// Load define-only config (fatal if missing, by design)
require_once APP_ROOT . '/config.php';

/** Absolute path to config.php (used by updater) */
function config_path(): string {
    return APP_ROOT . '/config.php';
}

/**
 * Update or insert define('NAME', VALUE); lines in config.php.
 * - Preserves other content/formatting as much as possible.
 * - Numeric values are written as integers; others as single-quoted strings.
 */
function update_config_defines(array $kv): bool {
    $path = config_path();
    if (!file_exists($path)) {
        error_log("config_utils: config.php not found at {$path}");
        return false;
    }
    $src = file_get_contents($path);
    if ($src === false) return false;

    foreach ($kv as $name => $value) {
        $isInt   = is_int($value) || (is_string($value) && ctype_digit($value));
        $valCode = $isInt ? (string)intval($value)
                          : ("'".str_replace("'", "\\'", (string)$value)."'");

        // Match: define('NAME', <anything>);
        $pattern = '/(^|\R)\s*define\s*\(\s*[\'"]'.preg_quote($name,'/').'[\'"]\s*,\s*.+?\);\s*/';
        if (preg_match($pattern, $src)) {
            $replacement = "define('{$name}', {$valCode});";
            $src = preg_replace($pattern, "$1{$replacement}\n", $src, 1);
        } else {
            $src .= "define('{$name}', {$valCode});\n";
        }
    }

    return file_put_contents($path, $src) !== false;
}

/** Read helpers (assume config.php is already loaded above) */
function get_share_n(): ?int {
    return defined('SHARE_N') ? (int)constant('SHARE_N') : null;
}
function get_share_t(): ?int {
    return defined('SHARE_T') ? (int)constant('SHARE_T') : null;
}

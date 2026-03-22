#!/usr/bin/env php
<?php
// reset_shamir.php — Regenerate per-user K_data, redistribute shares, and reset disclosure state.

require_once __DIR__ . '/../app/support/shamir_admin.php';

function print_usage(): void {
    $script = basename(__FILE__);
    echo <<<TXT
Usage:
  php scripts/{$script} [--threshold=<n>]
  php scripts/{$script} --help

Description:
  Regenerate per-user K_data, redistribute Shamir shares, reset encrypted data files,
  and purge pending disclosure requests.

Options:
  --threshold=<n>  Override the reconstruction threshold. Defaults to 1 for a single user,
                   otherwise max(2, user_count - 1).
  -h, --help       Show this help message.

TXT;
}

$args = $argv;
array_shift($args);

foreach ($args as $arg) {
    if ($arg === '-h' || $arg === '--help') {
        print_usage();
        exit(0);
    }
    if (!preg_match('/^--threshold=(\d+)$/', $arg)) {
        fwrite(STDERR, "Unknown argument: {$arg}\n\n");
        print_usage();
        exit(1);
    }
}

$requestedThreshold = null;
foreach ($argv as $arg) {
    if (preg_match('/^--threshold=(\d+)$/', $arg, $m)) {
        $requestedThreshold = intval($m[1]);
    }
}
try {
    $effectiveThreshold = run_shamir_reset($requestedThreshold);
    $userCount = count(glob(user_storage_dir() . '*.json') ?: []);
    echo "Reset complete. SHARE_N={$userCount}, SHARE_T={$effectiveThreshold}\n";
    echo "Pending disclosure requests were purged.\n";
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

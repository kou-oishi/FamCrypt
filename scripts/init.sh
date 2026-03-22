#!/bin/bash

set -euo pipefail

print_usage() {
  cat <<'EOF'
Usage:
  ./scripts/init.sh
  ./scripts/init.sh --help

Description:
  Create config.php from the built-in template and install Composer dependencies.
EOF
}

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
  print_usage
  exit 0
fi

if [[ $# -gt 0 ]]; then
  echo "Unknown argument: $1" >&2
  echo >&2
  print_usage >&2
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
cfgfile="$ROOT_DIR/config.php"
echo "Generating the configuration file at $cfgfile"
cat > $cfgfile <<"EOF"
<?php
// config.php

# The system name
define('SYSTEM_NAME', 'FamCrypt');

# Use authentification with a hashed URL sent to email address
define('USE_URL_AUTH', false);

# Default UI / email language: 'ja' or 'en'
define('DEFAULT_LANG', 'ja');

# The expiry lifetime of requesting user's encrypted data in hours
define('REQUEST_TTL', 24);

# SMPT information of the mail server
define('MAILSENDER_ADDR', 'xyz@xxxxxxxxxxx.jp');
define('MAILSENDER_HOST', 'xxxxxxxxxxx.jp');
define('MAILSENDER_USER', 'xyz');
define('MAILSENDER_PASS', 'passwd');
define('MAILSENDER_PORT',  587);

# The variables below are added and used by the system. Do not change.
EOF


echo "Installing the necessary libraries with composer."
cd "$ROOT_DIR"
composer update
composer init --no-interaction \
  --name=kou/shamir-secure-store \
  --require=unitpay/shamir:^1.0 \
  --require=phpmailer/phpmailer:^6.0
composer install

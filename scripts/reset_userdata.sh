#!/bin/bash

set -euo pipefail

print_usage() {
  cat <<'EOF'
Usage:
  ./scripts/reset_userdata.sh --yes
  ./scripts/reset_userdata.sh --help

Description:
  Reset application userdata and temporary state while preserving code, vendor/,
  and config.php (including mail/server settings).

What gets cleared:
  - userdata/users/*.json
  - userdata/data/*.dat
  - tmps/request/*
  - tmps/email/*

What is preserved:
  - config.php
  - vendor/
  - source code
  - userdata/.htaccess
EOF
}

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
  print_usage
  exit 0
fi

if [[ "${1:-}" != "--yes" || $# -ne 1 ]]; then
  echo "Missing required confirmation flag: --yes" >&2
  echo >&2
  print_usage >&2
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

USERDATA_DIR="$ROOT_DIR/userdata"
USER_JSON_DIR="$USERDATA_DIR/users"
USER_DATA_DIR="$USERDATA_DIR/data"
TMP_REQUEST_DIR="$ROOT_DIR/tmps/request"
TMP_EMAIL_DIR="$ROOT_DIR/tmps/email"

mkdir -p "$USER_JSON_DIR" "$USER_DATA_DIR" "$TMP_REQUEST_DIR" "$TMP_EMAIL_DIR"

find "$USER_JSON_DIR" -maxdepth 1 -type f -name '*.json' -delete
find "$USER_DATA_DIR" -maxdepth 1 -type f -name '*.dat' -delete
find "$TMP_REQUEST_DIR" -mindepth 1 -maxdepth 1 -type f -delete
find "$TMP_EMAIL_DIR" -mindepth 1 -maxdepth 1 -type f -delete

echo "Reset complete."
echo "Preserved: config.php, vendor/, source code, userdata/.htaccess"
echo "Cleared: userdata/users/*.json, userdata/data/*.dat, tmps/request/*, tmps/email/*"

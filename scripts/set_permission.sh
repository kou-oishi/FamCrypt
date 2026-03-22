#!/bin/bash

set -euo pipefail

print_usage() {
  cat <<'EOF'
Usage:
  ./scripts/set_permission.sh
  ./scripts/set_permission.sh --help

Description:
  Apply default file and directory permissions for the app, assets, users, and vendor files.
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

echo "Setting the permission under $ROOT_DIR"

cd "$ROOT_DIR"

chmod 644 *.php
chmod 644 app/bootstrap.php app/support/*.php
chmod 755 scripts/*.php
chmod 755 scripts/*.sh

find vendor -type d -exec chmod 755 {} \;
find vendor -type f -exec chmod 644 {} \;

# userdata
mkdir -p userdata/users userdata/data
chmod 750 userdata userdata/users userdata/data
find userdata/users -maxdepth 1 -type f -name '*.json' -exec chmod 640 {} \;
find userdata/data -maxdepth 1 -type f -name '*.dat' -exec chmod 640 {} \;

# assets
mkdir -p assets/js assets/css
chmod 644 assets/js/*.js assets/css/*.css

echo "Permission setup completed."

#!/bin/bash

echo "Setting the permission at $(pwd)"

chmod 644 *.php

find vendor -type d -exec chmod 755 {} \;
find vendor -type f -exec chmod 644 {} \;

# users
mkdir -p users
chmod 750 users
chmod 640 users/*.json

# assets
mkdir -p assets/js assets/css
chmod 644 assets/js/*.js assets/css/*.css

echo "Permission setup completed."

#!/bin/bash

cfgfile=config.php
echo "Generating the configuration file at $cfgfile"
cat > $cfgfile <<"EOF"
<?php
// config.php

# The system name
define('SYSTEM_NAME', 'FamCrypt');

# Use authentification with a hashed URL sent to email address
define('USE_URL_AUTH', false);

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
composer update
composer init --no-interaction \
  --name=kou/shamir-secure-store \
  --require=unitpay/shamir:^1.0 \
  --require=phpmailer/phpmailer:^6.0
composer install

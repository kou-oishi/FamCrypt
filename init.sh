#!/bin/bash

composer update

composer init --no-interaction \
  --name=kou/shamir-secure-store \
  --require=unitpay/shamir:^1.0 \
  --require=phpmailer/phpmailer:^6.0

composer install

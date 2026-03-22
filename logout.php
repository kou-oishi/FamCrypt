<?php
require_once __DIR__ . '/app/support/session.php';
logout();
header('Location: index.php');
exit();

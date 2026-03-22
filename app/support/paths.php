<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    require_once dirname(__DIR__) . '/bootstrap.php';
}

function app_root_path(string $path = ''): string {
    if ($path === '') {
        return APP_ROOT;
    }

    return APP_ROOT . '/' . ltrim($path, '/');
}

function storage_root_path(string $path = ''): string {
    $base = app_root_path('userdata');
    if ($path === '') {
        return $base;
    }

    return $base . '/' . ltrim($path, '/');
}

function user_storage_dir(): string {
    return storage_root_path('users/');
}

function data_storage_dir(): string {
    return storage_root_path('data/');
}

function user_file_path(string $username): string {
    return user_storage_dir() . $username . '.json';
}

function data_file_path(string $username): string {
    return data_storage_dir() . $username . '.dat';
}

function request_storage_dir(): string {
    return app_root_path('tmps/request/');
}

function mail_auth_tmp_dir(): string {
    return app_root_path('tmps/email');
}

<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

function load_user(string $username): array|false {
    $file = user_file_path($username);
    if (!file_exists($file)) {
        return false;
    }

    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : false;
}

function save_user(string $username, array $data): bool {
    $file = user_file_path($username);
    return file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
}

function require_user(string $username): array {
    $user = load_user($username);
    if ($user === false) {
        throw new RuntimeException("User '{$username}' not found.");
    }

    return $user;
}

function user_email(array $userData, string $fallback = '不明'): string {
    $email = $userData['email'] ?? '';
    return is_string($email) && $email !== '' ? $email : $fallback;
}

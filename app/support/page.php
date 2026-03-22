<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';
require_once __DIR__ . '/i18n.php';

function h(?string $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function json_string_for_script(string $value): string {
    return (string)json_encode(
        $value,
        JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
    );
}

function render_status_page(
    string $title,
    string $message,
    bool $isError = false,
    string $backHref = 'dashboard.php',
    string $backLabel = 'ダッシュボードへ戻る'
): void {
    $class = $isError ? 'error' : 'message';
    ?>
<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h($title) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>
<?php render_language_switcher(); ?>
<div class="container">
    <h2><?= h($title) ?></h2>
    <div class="<?= h($class) ?>"><?= h($message) ?></div>
    <ul class="menu">
        <li><a href="<?= h($backHref) ?>" class="menu-link"><?= h($backLabel) ?></a></li>
    </ul>
</div>
</body>
</html>
<?php
}

function language_switch_url(string $lang): string {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $parts = parse_url($uri);
    $path = $parts['path'] ?? '';
    $query = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    $query['lang'] = $lang;
    return $path . '?' . http_build_query($query);
}

function render_language_switcher(): void {
    ?>
<div class="utility-bar">
    <a class="lang-chip<?= current_lang() === 'ja' ? ' is-active' : '' ?>" href="<?= h(language_switch_url('ja')) ?>"><?= h(tr('lang.ja')) ?></a>
    <a class="lang-chip<?= current_lang() === 'en' ? ' is-active' : '' ?>" href="<?= h(language_switch_url('en')) ?>"><?= h(tr('lang.en')) ?></a>
</div>
<?php
}

function abort_with_status_page(
    int $statusCode,
    string $title,
    string $message,
    string $backHref = 'dashboard.php',
    string $backLabel = 'ダッシュボードへ戻る'
): never {
    http_response_code($statusCode);
    render_status_page($title, $message, true, $backHref, $backLabel);
    exit();
}

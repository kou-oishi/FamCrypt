<?php
// request_view.php — Read-only viewer for a target's decrypted HTML
// - Comments are English only
// - Uses the same Quill CDN + JSON handoff pattern as edit.php
// - Accepts legacy share encodings (URL-safe base64 / hex / plain) via unpack_request_share()

require_once __DIR__ . '/session.php';
require_login();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/config_util.php';
require_once __DIR__ . '/request_utils.php';
require_once __DIR__ . '/crypto_utils.php';

// Release the session lock early to avoid blocking other requests
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$REQUEST_TTL = 86400;
$t_required  = get_share_t() ?? 2;

// Validate target
$target = $_GET['target'] ?? '';
if (!preg_match('/^[A-Za-z0-9_\-]+$/', $target)) {
    http_response_code(400);
    die("<h1 style='color:red;'>Invalid target.</h1>");
}

// Load request JSON
$requestPath = request_dir() . "{$target}.json";
$req = load_request_json($requestPath);
if (!$req) {
    http_response_code(404);
    die("<h1 style='color:red;'>リクエストが見つかりません。</h1>");
}


// Threshold check
$storedMap = is_array($req['shares'] ?? null) ? $req['shares'] : [];
if (count($storedMap) < $t_required && empty($req['triggered'])) {
    http_response_code(403);
    die("<h1 style='color:red;'>まだ閲覧可能な状態ではありません。</h1>");
}

// Decode shares back to the original share strings for Shamir::reconstruct()
$rawShares = [];
foreach ($storedMap as $who => $val) {
    if (!is_string($val)) continue;
    $raw = unpack_request_share($val); // URL-safe b64 -> raw, or hex -> raw, or plain
    if (is_string($raw) && $raw !== '') $rawShares[] = $raw;
}

// Ensure we still have >= t shares after decoding
if (count($rawShares) < $t_required) {
    http_response_code(500);
    die("<h1 style='color:red;'>鍵の再構成に必要なshare数が不足しています。</h1>");
}

// Reconstruct hex key and convert to 32-byte binary
try {
    $hexK = \Unitpay\Shamir\Shamir::reconstruct($rawShares);
} catch (Throwable $e) {
    error_log("request_view reconstruct error: " . $e->getMessage());
    http_response_code(500);
    die("<h1 style='color:red;'>鍵の再構成に失敗しました。</h1>");
}
$k_data = @hex2bin($hexK);
if ($k_data === false || strlen($k_data) !== 32) {
    error_log("request_view: reconstructed secret is not 32 bytes");
    http_response_code(500);
    die("<h1 style='color:red;'>鍵の再構成に失敗しました。</h1>");
}

// Decrypt user's HTML (may be empty string if never saved)
$plaintext = decrypt_user_data($target, $k_data);
if ($plaintext === null) {
    // Keep consistent with edit.php: null means failure, empty string is allowed
    http_response_code(500);
    die("<h1 style='color:red;'>データの復号に失敗しました。</h1>");
}

// Prepare safe JSON handoff for the client script (same pattern as edit.php)
$initialJson = json_encode(
    (string)$plaintext,
    JSON_UNESCAPED_UNICODE
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8" />
<title><?= htmlspecialchars($target) ?> の開示データ</title>

<!-- Use the same Quill CDN as edit.php to avoid missing local assets -->
<link href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css" rel="stylesheet">
<link href="assets/css/basic-style.css" rel="stylesheet">

<!-- Safe initial data handoff to JS (identical technique to edit.php) -->
<script id="initial-html" type="application/json"><?= $initialJson ?></script>

<style>
/* Comments in English only */
.viewer-container { background:#fff; padding:1.5rem; border-radius:8px; box-shadow:0 4px 12px rgba(0,0,0,.08); }
#viewer { min-height: 400px; }
.ql-toolbar { display:none !important; } /* enforce read-only toolbar hidden */
.muted { opacity:.8; font-size:12px; margin-top:8px; }
</style>
</head>
<body>

<div class="container viewer-container">
    <h2><?= htmlspecialchars($target) ?> の開示データ（読み取り専用）</h2>

    <!-- Quill root; we use read-only mode below -->
    <div id="viewer"></div>
    <div id="view-status" class="muted"></div>

    <ul class="menu" style="margin-top:1rem;">
        <li><a href="dashboard.php" class="menu-link">ダッシュボードへ戻る</a></li>
    </ul>
</div>

<!-- Load Quill from CDN (same version as edit.php) -->
<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
<script>
// Comments in English only
(function () {
  try {
    // Init read-only Quill (theme 'snow' to match CSS)
    var quill = new Quill('#viewer', { theme: 'snow', readOnly: true });

    // Retrieve initial HTML from the JSON script tag
    var node = document.getElementById('initial-html');
    var html = node ? JSON.parse(node.textContent || '""') : "";

    // If empty, we still render an empty document and show a subtle hint
    if (typeof html !== 'string') html = '';
    quill.clipboard.dangerouslyPasteHTML(html);

    var status = document.getElementById('view-status');
    if (status) {
      status.textContent = (html && html.trim().length > 0)
        ? '読み取り専用で表示しています。'
        : '表示できる内容はありません（空の文書）。';
    }
  } catch (e) {
    console.error(e);
    var status = document.getElementById('view-status');
    if (status) status.textContent = '表示中にエラーが発生しました。';
  }
})();
</script>
</body>
</html>

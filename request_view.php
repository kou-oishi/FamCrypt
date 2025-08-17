<?php
// request_view.php — Read-only viewer for a target's decrypted HTML
// - Comments are English only
// - CSS/markup aligned to basic-style.css
// - Logic (reconstruct/decrypt) is unchanged from the working version.

require_once __DIR__ . '/session.php';
require_login();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/config_utils.php';
require_once __DIR__ . '/request_utils.php';
require_once __DIR__ . '/crypto_utils.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$t_required  = get_share_t() ?? 2;

// Validate target
$target = $_GET['target'] ?? '';
if (!preg_match('/^[A-Za-z0-9_\-]+$/', $target)) {
    http_response_code(400);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><link href='assets/css/basic-style.css' rel='stylesheet'></head><body><div class='container'><div class='error'>Invalid target.</div><ul class='menu'><li><a class='menu-link' href='dashboard.php'>ダッシュボードへ戻る</a></li></ul></div></body></html>");
}

// Load request JSON
$requestPath = request_dir() . "{$target}.json";
$req = load_request_json($requestPath);
if (!$req) {
    http_response_code(404);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><link href='assets/css/basic-style.css' rel='stylesheet'></head><body><div class='container'><div class='error'>リクエストが見つかりません。</div><ul class='menu'><li><a class='menu-link' href='dashboard.php'>ダッシュボードへ戻る</a></li></ul></div></body></html>");
}

// Threshold check (ignore TTL if met)
$storedMap = is_array($req['shares'] ?? null) ? $req['shares'] : [];
if (count($storedMap) < $t_required && empty($req['triggered'])) {
    http_response_code(403);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><link href='assets/css/basic-style.css' rel='stylesheet'></head><body><div class='container'><div class='error'>まだ閲覧可能な状態ではありません。</div><ul class='menu'><li><a class='menu-link' href='dashboard.php'>ダッシュボードへ戻る</a></li></ul></div></body></html>");
}

// Decode shares back to the original share strings for Shamir::reconstruct()
$rawShares = [];
foreach ($storedMap as $who => $val) {
    if (!is_string($val)) continue;
    $raw = unpack_request_share($val); // keep utils behavior as-is
    if (is_string($raw) && $raw !== '') $rawShares[] = $raw;
}

// Ensure we still have >= t shares after decoding
if (count($rawShares) < $t_required) {
    http_response_code(500);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><link href='assets/css/basic-style.css' rel='stylesheet'></head><body><div class='container'><div class='error'>鍵の再構成に必要なshare数が不足しています。</div><ul class='menu'><li><a class='menu-link' href='dashboard.php'>ダッシュボードへ戻る</a></li></ul></div></body></html>");
}

// Reconstruct hex key and convert to 32-byte binary
try {
    $hexK = \Unitpay\Shamir\Shamir::reconstruct($rawShares);
} catch (Throwable $e) {
    error_log("request_view reconstruct error: " . $e->getMessage());
    http_response_code(500);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><link href='assets/css/basic-style.css' rel='stylesheet'></head><body><div class='container'><div class='error'>鍵の再構成に失敗しました。</div><ul class='menu'><li><a class='menu-link' href='dashboard.php'>ダッシュボードへ戻る</a></li></ul></div></body></html>");
}
$k_data = @hex2bin($hexK);
if ($k_data === false || strlen($k_data) !== 32) {
    error_log("request_view: reconstructed secret is not 32 bytes");
    http_response_code(500);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><link href='assets/css/basic-style.css' rel='stylesheet'></head><body><div class='container'><div class='error'>鍵の再構成に失敗しました。</div><ul class='menu'><li><a class='menu-link' href='dashboard.php'>ダッシュボードへ戻る</a></li></ul></div></body></html>");
}

// Decrypt user's HTML (may be empty string if never saved)
$plaintext = decrypt_user_data($target, $k_data);
if ($plaintext === null) {
    http_response_code(500);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><link href='assets/css/basic-style.css' rel='stylesheet'></head><body><div class='container'><div class='error'>データの復号に失敗しました。</div><ul class='menu'><li><a class='menu-link' href='dashboard.php'>ダッシュボードへ戻る</a></li></ul></div></body></html>");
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

<link href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css" rel="stylesheet">
<link href="assets/css/basic-style.css" rel="stylesheet">

<script id="initial-html" type="application/json"><?= $initialJson ?></script>

<style>
/* English comments only */
.viewer-card {
  background:#fff; padding:1.5rem; border-radius:8px;
  box-shadow:0 4px 12px rgba(0,0,0,.08);
}
#viewer { min-height: 420px; }
.ql-toolbar { display:none !important; } /* read-only toolbar hidden */
.muted { opacity:.85; font-size:12px; margin-top:8px; }
.badge-ok {
  display:inline-block; background:#e8f7ee; color:#146c2e;
  font-size:12px; padding:.2rem .5rem; border-radius:4px; margin-left:.5rem;
}
</style>
</head>
<body>

<div class="container viewer-card">
  <h2><?= htmlspecialchars($target) ?> の開示データ（読み取り専用） <span class="badge-ok">閲覧可能</span></h2>

  <div id="viewer"></div>
  <div id="view-status" class="muted"></div>

  <ul class="menu" style="margin-top:1rem;">
    <li><a href="dashboard.php" class="menu-link">ダッシュボードへ戻る</a></li>
  </ul>
</div>

<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
<script>
// English comments only
(function () {
  try {
    var quill = new Quill('#viewer', { theme: 'snow', readOnly: true });
    var node = document.getElementById('initial-html');
    var html = node ? JSON.parse(node.textContent || '""') : "";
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

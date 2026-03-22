<?php
// request_view.php — Read-only viewer for a target's decrypted HTML
// - Comments are English only
// - CSS/markup aligned to basic-style.css
// - Logic (reconstruct/decrypt) is unchanged from the working version.

require_once __DIR__ . '/app/support/session.php';
require_login();

require_once __DIR__ . '/app/support/config.php';
require_once __DIR__ . '/app/support/requests.php';
require_once __DIR__ . '/app/support/crypto.php';
require_once __DIR__ . '/app/support/page.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$t_required  = get_share_t() ?? 2;

// Validate target
$target = $_GET['target'] ?? '';
if (!preg_match('/^[A-Za-z0-9_\-]+$/', $target)) {
    abort_with_status_page(400, tr('view.error_title'), tr('view.invalid_target'));
}

// Load request JSON
$requestPath = request_file_path($target);
$req = load_request_json($requestPath);
if (!$req) {
    abort_with_status_page(404, tr('view.error_title'), tr('view.not_found'));
}

// Threshold check (ignore TTL if met)
if (!request_is_triggered($req, $t_required)) {
    abort_with_status_page(403, tr('view.error_title'), tr('view.not_ready'));
}

// Decode shares back to the original share strings for Shamir::reconstruct()
$rawShares = unpack_request_share_values($req);

// Ensure we still have >= t shares after decoding
if (count($rawShares) < $t_required) {
    abort_with_status_page(500, tr('view.error_title'), tr('view.not_enough_shares'));
}

// Reconstruct K_data
$k_data = reconstruct_kdata_from_shares($rawShares);
if ($k_data === null) {
    abort_with_status_page(500, tr('view.error_title'), tr('view.reconstruct_failed'));
}

// Decrypt user's HTML (may be empty string if never saved)
$plaintext = decrypt_user_data($target, $k_data);
if ($plaintext === null) {
    abort_with_status_page(500, tr('view.error_title'), tr('view.decrypt_failed'));
}

// Prepare safe JSON handoff for the client script (same pattern as edit.php)
$initialJson = json_string_for_script((string)$plaintext);
?>
<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h(tr('view.page_title', ['target' => $target])) ?></title>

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
<?php render_language_switcher(); ?>

<div class="container viewer-card">
  <h2><?= h(tr('view.heading', ['target' => $target])) ?> <span class="badge-ok"><?= h(tr('view.badge')) ?></span></h2>

  <div id="viewer"></div>
  <div id="view-status" class="muted"></div>

  <ul class="menu" style="margin-top:1rem;">
    <li><a href="dashboard.php" class="menu-link"><?= h(tr('nav.back_dashboard')) ?></a></li>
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
        ? <?= json_encode(tr('view.readonly')) ?>
        : <?= json_encode(tr('view.empty')) ?>;
    }
  } catch (e) {
    console.error(e);
    var status = document.getElementById('view-status');
    if (status) status.textContent = <?= json_encode(tr('view.display_error')) ?>;
  }
})();
</script>
</body>
</html>

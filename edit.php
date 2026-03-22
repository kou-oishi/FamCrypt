<?php
// edit.php — Edit own secure data with K_data + Encrypted backup export/import + Autosave + Image attach
// UI strings: Japanese; Comments: English only

require_once __DIR__ . '/app/support/session.php';
require_once __DIR__ . '/app/support/crypto.php';
require_once __DIR__ . '/app/support/page.php';
require_login();

// Read session values early
$username = $_SESSION['username'] ?? null;
$kdata    = $_SESSION['k_data']   ?? null;

if (!$username || !$kdata) {
    header('Location: index.php');
    exit();
}

// Release PHP session lock to allow concurrent requests (e.g., autosave vs backup/restore)
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// ---------- Action endpoints (backup/restore/autosave) ----------
if (isset($_GET['action']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    if ($_GET['action'] === 'backup') {
        // Expect JSON: { password: "...", html: "..." }
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $password = $data['password'] ?? '';
        $html     = $data['html'] ?? '';

        if ($password === '' || !is_string($html)) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => '無効な入力です。']);
            exit;
        }

        $blob = secure_backup_create($html, $password);
        if ($blob === null) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'バックアップの作成に失敗しました。']);
            exit;
        }

        $fname = sprintf('backup-%s-%s.sseb', $username, date('Ymd-His'));
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . rawurlencode($fname) . '"');
        echo $blob;
        exit;
    }

    if ($_GET['action'] === 'restore') {
        // Expect multipart/form-data: 'password', file 'backup_file', optional 'current_html'
        if (empty($_POST['password']) || empty($_FILES['backup_file']['tmp_name'])) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'パスワードまたはファイルが不正です。']);
            exit;
        }
        $password = (string)$_POST['password'];

        $blob = file_get_contents($_FILES['backup_file']['tmp_name']);
        if ($blob === false) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'ファイル読込に失敗しました。']);
            exit;
        }

        // 1) Verify password & HMAC first
        $res = secure_backup_decrypt($blob, $password);
        if (!is_array($res) || ($res['ok'] ?? false) !== true) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            $msg = $res['error'] ?? 'Unknown';
            echo json_encode(['ok' => false, 'error' => '復元に失敗しました。原因: ' . $msg]);
            exit;
        }
        $restoredHtml = (string)$res['html'];

        // 2) After verification, persist current HTML if provided
        $savedBefore = false;
        if (isset($_POST['current_html']) && is_string($_POST['current_html'])) {
            $currentHtmlFromClient = $_POST['current_html'];
            if (!encrypt_user_data($username, $kdata, $currentHtmlFromClient)) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => '現在の内容の保存に失敗しました。']);
                exit;
            }
            $savedBefore = true;
            $current = $currentHtmlFromClient;
        } else {
            $current = decrypt_user_data($username, $kdata) ?? '';
        }

        // 3) Append restored HTML and save again
        $merged = $current . $restoredHtml;
        if (!encrypt_user_data($username, $kdata, $merged)) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => '復元データの保存に失敗しました。']);
            exit;
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => true,
            'merged' => $merged,
            'saved_before_restore' => $savedBefore
        ]);
        exit;
    }

    if ($_GET['action'] === 'autosave') {
        // Expect JSON: { html: "..." }
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $html = $data['html'] ?? null;
        header('Content-Type: application/json; charset=utf-8');

        if (!is_string($html)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => '無効な入力です。']);
            exit;
        }
        $ok = encrypt_user_data($username, $kdata, $html);
        if ($ok) {
            echo json_encode(['ok' => true, 'saved_at' => date('Y-m-d H:i:s')]);
        } else {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => '自動保存に失敗しました。']);
        }
        exit;
    }

    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    exit;
}

// ---------- Normal page rendering ----------
$dataDir  = rtrim(data_storage_dir(), '/');
$saveMessage = '';
$plaintext   = '';

if (!is_dir($dataDir)) {
    if (!mkdir($dataDir, 0750, true)) {
        abort_with_status_page(500, '編集エラー', 'ファイル保存用の領域が作成できません。管理者にご連絡ください。');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Save new text encrypted with K_data
    $newText = $_POST['new_text'] ?? '';
    if (!encrypt_user_data($username, $kdata, $newText)) {
        abort_with_status_page(500, '編集エラー', 'ファイルに書き込みできません。管理者にご連絡ください。');
    }
    $plaintext   = $newText;
    $saveMessage = "保存しました。";
} else {
    // Load and decrypt existing data
    $decrypted = decrypt_user_data($username, $kdata);
    $plaintext = $decrypted ?? '';
}
?>
<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h(tr('edit.title', ['username' => $username])) ?></title>
<link href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css" rel="stylesheet">
<link href="assets/css/basic-style.css" rel="stylesheet">
<link href="assets/css/edit-style.css" rel="stylesheet">

<!-- Safe initial data handoff to JS -->
<script id="initial-html" type="application/json">
<?php
echo json_string_for_script($plaintext);
?>
</script>
<script>
window.EDIT_I18N = <?= json_encode([
    'initial_parse_error' => tr('edit.initial_parse_error'),
    'editor_load_error' => tr('edit.editor_load_error'),
    'autosave_saved' => tr('edit.autosave_saved'),
    'autosave_failed' => tr('edit.autosave_failed'),
    'autosave_error' => tr('edit.autosave_error'),
    'image_only' => tr('edit.image_only'),
    'image_too_large' => tr('edit.image_too_large'),
    'image_insert_error' => tr('edit.image_insert_error'),
    'backup_password_prompt' => tr('edit.backup_password_prompt'),
    'backup_create_failed' => tr('edit.backup_create_failed'),
    'backup_error' => tr('edit.backup_error'),
    'restore_password_prompt' => tr('edit.restore_password_prompt'),
    'restore_failed' => tr('edit.restore_failed'),
    'restore_saved' => tr('edit.restore_saved'),
    'restore_done' => tr('edit.restore_done'),
    'restore_error' => tr('edit.restore_error'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<style>
/* Comments in English only */
#image-hint { font-size:12px; opacity:.8; margin-top:6px; }
</style>
</head>
<body>
<?php render_language_switcher(); ?>

<div class="container">
  <h2><?= h(tr('edit.title', ['username' => $username])) ?></h2>

  <?php if ($saveMessage): ?>
    <div class="message"><?= h($saveMessage) ?></div>
  <?php endif; ?>

  <form method="POST" id="editForm">
    <input type="hidden" name="new_text" id="hiddenInput">
    <div id="editor-container"></div>
    <div id="save-status" class="muted" style="margin-top:8px;font-size:12px;opacity:.8;">
      <?= h(tr('edit.autosave_idle')) ?>
    </div>

    <br>
    <ul class="menu">
      <li><button type="submit" class="menu-link"><?= h(tr('edit.save')) ?></button></li>
      <li><button type="button" id="btn-backup" class="menu-link"><?= h(tr('edit.backup_download')) ?></button></li>
      <li><button type="button" id="btn-restore" class="menu-link"><?= h(tr('edit.backup_restore')) ?></button></li>
      <li><a href="dashboard.php" class="menu-link"><?= h(tr('nav.back_dashboard')) ?></a></li>
    </ul>

    <!-- hidden inputs -->
    <input type="file" id="backup-file" accept=".sseb,application/octet-stream" style="display:none;" />
    <input type="file" id="image-file" accept="image/*" multiple style="display:none;" />
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
<script src="assets/js/edit.js?v=1"></script>
</body>
</html>

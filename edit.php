<?php
// edit.php — Edit own secure data with K_data (Shamir-based) + Encrypted backup export/import + Autosave
// UI strings: Japanese; Comments: English only

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/crypto_utils.php';
require_login();

$username = $_SESSION['username'] ?? null;
$kdata    = $_SESSION['k_data']   ?? null;

if (!$username || !$kdata) {
    header('Location: index.php');
    exit();
}

// ---------- Backup/Restore/Autosave endpoints (use secure_backup_* from utils) ----------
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
        // Expect multipart/form-data with fields: 'password', file 'backup_file', optional 'current_html'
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

        // 1) Verify backup password & HMAC first
        $res = secure_backup_decrypt($blob, $password);
        if (!is_array($res) || ($res['ok'] ?? false) !== true) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            $msg = $res['error'] ?? 'Unknown';
            echo json_encode(['ok' => false, 'error' => '復元に失敗しました。原因: ' . $msg]);
            exit;
        }
        $restoredHtml = (string)$res['html'];

        // 2) After password verification, persist the current editor content if provided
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
            // Fallback: read current from storage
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
        if (!is_string($html)) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => '無効な入力です。']);
            exit;
        }
        $ok = encrypt_user_data($username, $kdata, $html);
        header('Content-Type: application/json; charset=utf-8');
        if ($ok) {
            echo json_encode(['ok' => true, 'saved_at' => date('Y-m-d H:i:s')]);
        } else {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => '自動保存に失敗しました。']);
        }
        exit;
    }

    // Unknown action
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    exit;
}

// ---------- Normal page rendering ----------

$dataDir  = __DIR__ . '/data';
$saveMessage = '';
$plaintext   = '';

// Ensure data directory exists
if (!is_dir($dataDir)) {
    if (!mkdir($dataDir, 0750, true)) {
        die("<h1 style='color:red;'>エラー: ファイル保存用の領域が作成できません。管理者にご連絡ください。</h1>");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Save new text encrypted with K_data
    $newText = $_POST['new_text'] ?? '';
    if (!encrypt_user_data($username, $kdata, $newText)) {
        die("<h1 style='color:red;'>エラー: ファイルに書き込みできません。管理者にご連絡ください。</h1>");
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
<html lang="ja">
<head>
<meta charset="UTF-8" />
<title><?=htmlspecialchars($username)?> の秘密データを編集</title>
<link href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css" rel="stylesheet">
<link href="assets/css/basic-style.css" rel="stylesheet">
<link href="assets/css/edit-style.css" rel="stylesheet">
</head>
<body>

<div class="container">
  <h2><?=htmlspecialchars($username)?> の秘密データを編集</h2>

  <?php if ($saveMessage): ?>
    <div class="message"><?= htmlspecialchars($saveMessage) ?></div>
  <?php endif; ?>

  <form method="POST" id="editForm">
    <input type="hidden" name="new_text" id="hiddenInput">
    <div id="editor-container"></div>

    <div id="save-status" class="muted" style="margin-top:8px;font-size:12px;opacity:.8;">
      自動保存は未実行です
    </div>

    <br>
    <ul class="menu">
      <li><button type="submit" class="menu-link">保存する</button></li>
      <li><button type="button" id="btn-backup" class="menu-link">バックアップをダウンロード</button></li>
      <li><button type="button" id="btn-restore" class="menu-link">バックアップから復元</button></li>
      <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
    </ul>
    <input type="file" id="backup-file" accept=".sseb,application/octet-stream" style="display:none;" />
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
<script>
// Initialize editor with decrypted HTML
var initialHTML = <?php echo json_encode($plaintext, JSON_UNESCAPED_UNICODE); ?>;
var quill = new Quill('#editor-container', {
  modules: {
    toolbar: [
      [{ header: [1, 2, 3, false] }],
      ['bold', 'italic', 'underline'],
      [{ list: 'ordered' }, { list: 'bullet' }],
      ['link']
    ]
  },
  theme: 'snow'
});
if (initialHTML && typeof initialHTML === 'string') {
  quill.clipboard.dangerouslyPasteHTML(initialHTML);
}

// Manual save handler: copy HTML to hidden field
document.getElementById('editForm').onsubmit = function () {
  document.getElementById('hiddenInput').value = quill.root.innerHTML;
};

// ---------- Autosave (interval + change detection) ----------
const statusEl = document.getElementById('save-status');
let lastSentHTML = quill.root.innerHTML;
let saving = false;

function setStatus(msg) {
  statusEl.textContent = msg;
}

async function autosave(force=false) {
  try {
    const html = quill.root.innerHTML;
    if (!force && html === lastSentHTML) {
      return; // nothing changed
    }
    if (saving) return;
    saving = true;

    const res = await fetch('edit.php?action=autosave', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ html })
    });
    const jt = await res.json().catch(()=>null);
    if (res.ok && jt && jt.ok) {
      lastSentHTML = html;
      setStatus('自動保存: ' + (jt.saved_at || new Date().toLocaleString()));
    } else {
      setStatus('自動保存に失敗しました');
    }
  } catch (e) {
    console.error(e);
    setStatus('自動保存エラー');
  } finally {
    saving = false;
  }
}

// Save when content changes but debounce by interval
let dirty = false;
quill.on('text-change', function () {
  dirty = true;
});

// Interval autosave (every 60s)
setInterval(() => {
  if (dirty) {
    dirty = false;
    autosave(); // only if changed since last send
  }
}, 60000);

// Initial autosave once after load, to normalize storage
setTimeout(() => autosave(true), 3000);

// Also attempt save when tab/window about to close (best-effort)
window.addEventListener('beforeunload', function (e) {
  if (quill.root.innerHTML !== lastSentHTML) {
    navigator.sendBeacon('edit.php?action=autosave', new Blob([JSON.stringify({html: quill.root.innerHTML})], {type: 'application/json'}));
  }
});

// ---------- Backup download ----------
document.getElementById('btn-backup').addEventListener('click', async function () {
  try {
    var pw = window.prompt('バックアップ用のパスワードを入力してください');
    if (pw === null || pw === '') return;

    var html = quill.root.innerHTML;

    const res = await fetch('edit.php?action=backup', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({ password: pw, html: html })
    });

    if (!res.ok) {
      const jt = await res.json().catch(()=>({error:'バックアップの作成に失敗しました。'}));
      alert(jt.error || 'バックアップの作成に失敗しました。');
      return;
    }

    const blob = await res.blob();
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    const ts   = new Date().toISOString().replace(/[:.]/g,'').slice(0,15);
    a.href = url;
    a.download = 'backup-<?=htmlspecialchars($username, ENT_QUOTES)?>-' + ts + '.sseb';
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  } catch (e) {
    console.error(e);
    alert('バックアップ処理でエラーが発生しました。');
  }
});

// ---------- Restore UX ----------
document.getElementById('btn-restore').addEventListener('click', function () {
  var inp = document.getElementById('backup-file');
  if (inp) inp.click();
});

// Restore: choose file → prompt password → POST multipart → server verifies → server saves current_html → merge → save
document.getElementById('backup-file').addEventListener('change', async function (ev) {
  const file = ev.target.files[0];
  if (!file) return;

  try {
    var pw = window.prompt('バックアップファイルのパスワードを入力してください');
    if (pw === null || pw === '') { ev.target.value = ''; return; }

    const fd = new FormData();
    fd.append('password', pw);
    fd.append('backup_file', file);
    // Send current editor HTML, but server will persist it ONLY AFTER password verification
    fd.append('current_html', quill.root.innerHTML);

    const res = await fetch('edit.php?action=restore', {
      method: 'POST',
      body: fd
    });

    const jt = await res.json().catch(()=>null);
    if (!res.ok || !jt || jt.ok !== true) {
      alert((jt && jt.error) ? jt.error : '復元に失敗しました。');
      ev.target.value = '';
      return;
    }

    // Server returns merged plaintext; refresh editor with it
    if (typeof jt.merged === 'string') {
      quill.setContents([]); // clear
      quill.clipboard.dangerouslyPasteHTML(jt.merged);
      // Force-update autosave baseline since the server already saved merged data
      lastSentHTML = jt.merged;
      setStatus('復元完了後に保存しました');
    } else {
      quill.clipboard.dangerouslyPasteHTML('<hr>' + (jt.merged || ''));
    }

    alert('バックアップから復元しました。内容は末尾に追加され、保存されました。');
  } catch (e) {
    console.error(e);
    alert('復元処理でエラーが発生しました。');
  } finally {
    ev.target.value = '';
  }
});
</script>
</body>
</html>

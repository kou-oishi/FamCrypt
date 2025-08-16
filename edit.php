<?php
// edit.php — Edit own secure data with K_data (Shamir-based)
// Requirements:
// - session.php: sets $_SESSION['username'] and $_SESSION['k_data'] after login()
// - crypto_utils.php: encrypt_user_data() / decrypt_user_data()

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/crypto_utils.php';
require_login();

$username = $_SESSION['username'] ?? null;
$kdata    = $_SESSION['k_data']   ?? null;

if (!$username || !$kdata) {
    // Redirect to login if K_data is not available
    header('Location: index.php');
    exit();
}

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
    <br>
    <ul class="menu">
      <li><button type="submit" class="menu-link">保存する</button></li>
      <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
    </ul>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
<script>
// Pass decrypted HTML from PHP into JS safely
var initialHTML = <?php echo json_encode($plaintext, JSON_UNESCAPED_UNICODE); ?>;

// Initialize Quill editor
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

// Load decrypted HTML into the editor as rich text
if (initialHTML && typeof initialHTML === 'string') {
  quill.clipboard.dangerouslyPasteHTML(initialHTML);
}

// On form submit, store HTML back into hidden input
document.getElementById('editForm').onsubmit = function () {
  document.getElementById('hiddenInput').value = quill.root.innerHTML;
};
</script>
</body>
</html>

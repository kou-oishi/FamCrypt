<?php
// edit.php
require_once 'session.php';
require_login();

$username = $_SESSION['username'];
$dataDir = __DIR__ . '/data';
$dataFile = $dataDir . "/{$username}.dat";

$aesKey = get_aes_key();
if ($aesKey === null) {
    header('Location: index.php');
    exit();
}

$cipher = 'AES-256-CBC';
$saveMessage = '';
$passwordError = '';
$plaintext = '';

if (!is_dir($dataDir)) {
    if (!mkdir($dataDir, 0750, true)) {
        die("<h1 style='color:red;'>Error: Cannot create data directory. Please contact administrator.</h1>");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newText = $_POST['new_text'] ?? '';

    // Encrypt and save
    $newIv = random_bytes(openssl_cipher_iv_length($cipher));
    $encryptedText = openssl_encrypt($newText, $cipher, $aesKey, OPENSSL_RAW_DATA, $newIv);

    $saveResult = file_put_contents($dataFile, base64_encode($newIv . $encryptedText));
    if ($saveResult === false) {
        die("<h1 style='color:red;'>Error: Cannot write data file. Please contact administrator.</h1>");
    }

    $plaintext = $newText;
    $saveMessage = "Data saved successfully.";
} else {
    // Load and decrypt existing data
    if (file_exists($dataFile)) {
        $encData = base64_decode(file_get_contents($dataFile));
        $iv2 = substr($encData, 0, openssl_cipher_iv_length($cipher));
        $encText = substr($encData, openssl_cipher_iv_length($cipher));
        $decryptedText = openssl_decrypt($encText, $cipher, $aesKey, OPENSSL_RAW_DATA, $iv2);
        $plaintext = $decryptedText !== false ? $decryptedText : '';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>Edit Secure Data for <?=htmlspecialchars($username)?></title>

<!-- Quill CSS -->
<link href="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css" rel="stylesheet">
<link href="assets/css/basic-style.css" rel="stylesheet">
<link href="assets/css/edit-style.css" rel="stylesheet">
</head>
<body>

<div class="container">

    <h2>Edit Secure Data for <?=htmlspecialchars($username)?></h2>

    <?php if (!empty($saveMessage)): ?>
        <div class="message"><?=htmlspecialchars($saveMessage)?></div>
    <?php endif; ?>

    <?php if (!empty($passwordError)): ?>
        <div class="error"><?=htmlspecialchars($passwordError)?></div>
    <?php endif; ?>

    <form method="POST" id="editForm">
        <!-- Hidden input for editor HTML -->
        <input type="hidden" name="new_text" id="hiddenInput">

        <!-- Quill editor container -->
        <div id="editor-container"><?= $plaintext ?></div>

        <br>
        <button type="submit" class="menu-link">Save</button>
    </form>

    <p><a href="dashboard.php" class="back-link">Back to Dashboard</a></p>

</div>

<!-- Quill JS -->
<script src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>

<script>
// Initialize Quill editor
var quill = new Quill('#editor-container', {
    modules: {
        toolbar: [
            [{ header: [1, 2, 3, false] }],
            ['bold', 'italic', 'underline'],
            [{ list: 'ordered' }, { list: 'bullet' }],
            ['link'],
            // no image button to prevent image insertion
        ]
    },
    theme: 'snow'
});

// On form submit, copy editor HTML to hidden input
document.getElementById('editForm').onsubmit = function() {
    var html = quill.root.innerHTML;
    document.getElementById('hiddenInput').value = html;
};
</script>

</body>
</html>

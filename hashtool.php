<?php
// 安全提醒：建議在產生完密碼後刪除此檔案，避免被他人利用
$password_to_hash = "";
$hashed_password = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && !empty($_POST['password'])) {
    $password_to_hash = $_POST['password'];
    // 使用 PHP 官方推薦的 PASSWORD_DEFAULT (目前預設為 Bcrypt)
    $hashed_password = password_hash($password_to_hash, PASSWORD_DEFAULT);
}
?>

<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <title>Bcrypt 密碼雜湊產生器</title>
    <style>
        body { font-family: sans-serif; padding: 50px; line-height: 1.6; }
        .container { max-width: 600px; margin: auto; border: 1px solid #ccc; padding: 20px; border-radius: 8px; }
        input[type="text"] { width: 80%; padding: 10px; margin-bottom: 10px; }
        button { padding: 10px 20px; cursor: pointer; background: #28a745; color: white; border: none; }
        .result { background: #f4f4f4; padding: 15px; border-left: 5px solid #28a745; word-break: break-all; margin-top: 20px; }
        code { font-weight: bold; color: #d63384; }
    </style>
</head>
<body>

<div class="container">
    <h2>OWASP 安全密碼雜湊產生器</h2>
    <p>輸入你想設定的密碼（例如 <code>admin</code>），系統將產生符合安全規範的雜湊值：</p>
    
    <form method="post">
        <input type="text" name="password" placeholder="輸入密碼" required autofocus>
        <button type="submit">產生雜湊</button>
    </form>

    <?php if ($hashed_password): ?>
        <div class="result">
            <strong>原始密碼：</strong> <?php echo htmlspecialchars($password_to_hash); ?><br>
            <strong>產生的雜湊值 (Hash)：</strong><br>
            <code><?php echo $hashed_password; ?></code>
            <p><small>請複製上方以 <code>$2y$</code> 開頭的字串，並貼入 SQL 檔案中。</small></p>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
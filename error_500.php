<?php
http_response_code(500);
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="utf-8">
    <title>系統錯誤 - <?php echo htmlspecialchars(defined('SITE_NAME') ? SITE_NAME : '系統'); ?></title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <style>body{font-family:Segoe UI,Arial,Helvetica,sans-serif;background:#f7f7f7;color:#333;padding:40px} .card{max-width:700px;margin:0 auto;padding:24px;background:#fff;border-radius:6px;box-shadow:0 2px 8px rgba(0,0,0,.06)}</style>
</head>
<body>
    <div class="card">
        <h1>系統錯誤</h1>
        <p>抱歉，系統發生錯誤。我們的團隊已收到錯誤報告並正在處理。</p>
        <?php if (!empty($ref)): ?>
            <p>參考編號：<?php echo htmlspecialchars($ref, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <p>請稍後再試或聯絡系統管理員。</p>
    </div>
</body>
</html>

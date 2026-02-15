<?php
/**
 * Backup of config.php created on 2026-02-15
 * This file is a snapshot of the original `config.php` before automated security changes.
 * Keep this file safe for rollback. Do NOT include/require it in runtime.
 */

/* ORIGINAL CONFIG.PHP START
<?php
/**
 * ISO14001 環境管理系統 - 核心設定檔
 * 檔案名稱: config.php
 * 版本: 1.0.1
 * 更新日期: 2026-01-03
 * 修正: 函數名稱衝突問題
 */

// ==========================================
// 資料庫連線設定
// ==========================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'iso14001_system');

// ==========================================
// 系統設定
// ==========================================
define('SITE_NAME', 'ISO14001 環境管理系統');
define('SITE_URL', 'http://localhost/iso14001_OWASP/');

// ==========================================
// Session 安全設定
// ==========================================
// 基本 cookie/session 安全設定（部分值會依是否為 HTTPS 動態調整）
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);

// 偵測是否為 HTTPS（支援反向代理的 X-Forwarded-Proto）
$isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

// 強制在生產環境啟用 Secure cookie（若環境為 localhost 可透過環境變數覆寫）
$envAllowInsecure = getenv('ALLOW_INSECURE_SESSION') ?: '';
// 提前判斷是否為 localhost
$host = $_SERVER['HTTP_HOST'] ?? '';
$isLocalHost = in_array($host, ['localhost', '127.0.0.1']);

if ($isHttps || !$isLocalHost || $envAllowInsecure === '0') {
    ini_set('session.cookie_secure', 1);
} else {
    // local 開發允許使用 non-secure cookie，但可透過環境變數強制覆寫
    ini_set('session.cookie_secure', 0);
}

// 建議同時設定 SameSite 屬性（需 PHP 7.3+）
if (PHP_VERSION_ID >= 70300) {
    ini_set('session.cookie_samesite', 'Strict');
}

// Session timeout (秒)，預設 30 分鐘
if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', 1800);
}

// 登入保護參數
if (!defined('LOGIN_MAX_ATTEMPTS')) define('LOGIN_MAX_ATTEMPTS', 5);
if (!defined('LOGIN_ATTEMPT_WINDOW')) define('LOGIN_ATTEMPT_WINDOW', 900); // 15 minutes
if (!defined('LOCKOUT_DURATION')) define('LOCKOUT_DURATION', 900); // 15 minutes

// 安全性 HTTP 標頭（只要不是 CLI，就嘗試送出標頭）
if (php_sapi_name() !== 'cli') {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer-when-downgrade');
    // 產生 CSP nonce 並將其用在 inline script/style
    if (!isset($_SESSION)) session_start();
    if (empty($_SESSION['csp_nonce'])) {
        $_SESSION['csp_nonce'] = bin2hex(random_bytes(16));
    }
    $CSP_NONCE = $_SESSION['csp_nonce'];

    // 更嚴格的 CSP：允許同源與使用 nonce 的 inline scripts/styles；保留 data: 用於圖片等
    $csp = "default-src 'self' data:; ";
    $csp .= "script-src 'self' 'nonce-" . $CSP_NONCE . "'; ";
    $csp .= "style-src 'self' 'nonce-" . $CSP_NONCE . "'; ";
    $csp .= "img-src 'self' data:; object-src 'none'; base-uri 'self';";
    header('Content-Security-Policy: ' . $csp);

    // 在 HTTPS 環境下加上 HSTS（僅在非 localhost 的生產環境啟用）
    if ($isHttps && !$isLocalHost) {
        header('Strict-Transport-Security: max-age=63072000; includeSubDomains; preload');
    }

    // 若為公開站台且非 localhost，且非透過 HTTPS 存取，則導向 HTTPS
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $isLocalHost = in_array($host, ['localhost', '127.0.0.1']);
    if (!$isHttps && !$isLocalHost) {
        $httpsUrl = 'https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: ' . $httpsUrl, true, 301);
        exit();
    }
}

// 啟動 Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// 建立資料庫連線（注意：錯誤不會直接回傳給使用者，僅記錄到伺服器日誌）
// ==========================================
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    error_log('Database connection error: ' . $conn->connect_error);
    // 不顯示內部細節給使用者
    if (php_sapi_name() !== 'cli') {
        http_response_code(500);
        echo '系統錯誤，請稍後再試';
    }
    exit();
}

// 設定字元編碼為 UTF-8
$conn->set_charset('utf8mb4');

// 初始化必要的安全性資料表（如失敗登入紀錄）
function init_security_tables() {
    global $conn;
    $sql = "CREATE TABLE IF NOT EXISTS failed_logins (
        id INT PRIMARY KEY AUTO_INCREMENT,
        username VARCHAR(100),
        ip VARCHAR(45),
        attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    try {
        $conn->query($sql);
    } catch (Exception $e) {
        // 不中斷流程
        error_log('Failed to init security tables: ' . $e->getMessage());
    }
}

// init security_alerts and rate_limits if missing
function init_additional_security_tables() {
    global $conn;
    try {
        $sql_alerts = "CREATE TABLE IF NOT EXISTS security_alerts (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NULL,
            username VARCHAR(100) NULL,
            ip VARCHAR(45) NULL,
            type VARCHAR(50),
            message TEXT,
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        $conn->query($sql_alerts);

        $sql_rate = "CREATE TABLE IF NOT EXISTS rate_limits (
            key_name VARCHAR(255) NOT NULL,
            window_start DATETIME NOT NULL,
            count INT NOT NULL DEFAULT 0,
            PRIMARY KEY (key_name, window_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        $conn->query($sql_rate);
    } catch (Exception $e) {
        error_log('Failed to init additional security tables: ' . $e->getMessage());
    }
}

// ...(rest of original file omitted in backup for brevity)...

ORIGINAL CONFIG.PHP END */

?>

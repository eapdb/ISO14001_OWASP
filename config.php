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

// 內部錯誤記錄與去敏感化輔助函數
function generate_internal_ref() {
    try {
        return bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        return str_replace('.', '', uniqid('r', true));
    }
}

function internal_log_error($context, $message) {
    $id = generate_internal_ref();
    // 詳細錯誤僅寫入伺服器日誌以利調查（不可直接顯示給使用者）
    error_log(sprintf('[INTERNAL_ERR:%s][%s] %s', $id, $context, $message));
    return $id;
}

/**
 * 建立去敏感化的 security alert：
 *  - 將原始訊息寫入內部日誌並回傳 reference id
 *  - 在 security_alerts 表中僅儲存帶有 reference id 的簡短訊息
 */
function report_and_create_security_alert($user_id, $username, $ip, $type, $raw_message) {
    $ref = internal_log_error($type, $raw_message);
    $sanitized = sprintf('%s (ref:%s)', $type, $ref);
    create_security_alert($user_id, $username, $ip, $type, $sanitized);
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
        try {
            $_SESSION['csp_nonce'] = bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            // 若系統 random 不可用，記錄內部參考 id 並 fallback
            $ref = internal_log_error('csp_nonce_generation', $e->getMessage());
            $_SESSION['csp_nonce'] = substr(hash('sha256', $ref . uniqid('', true)), 0, 32);
        }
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

// 全域錯誤/例外處理器：將 PHP 錯誤轉為例外，並在未捕捉時記錄內部參考 id 並顯示通用錯誤頁
set_error_handler(function($severity, $message, $file, $line) {
    // 將錯誤轉為 ErrorException，統一由 exception handler 處理
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function($e) {
    $ref = internal_log_error('uncaught_exception', $e->getMessage() . " in " . $e->getFile() . ':' . $e->getLine());
    if (php_sapi_name() !== 'cli') {
        http_response_code(500);
        // 簡潔錯誤頁（勿透漏內部錯誤細節）
        if (file_exists(__DIR__ . '/error_500.php')) {
            include __DIR__ . '/error_500.php';
        } else {
            echo '系統錯誤，請聯絡管理員（參考編號: ' . htmlspecialchars($ref, ENT_QUOTES, 'UTF-8') . '）';
        }
    } else {
        error_log('Uncaught exception ['.$ref.'] '.$e->getMessage());
    }
    exit();
});

register_shutdown_function(function() {
    $err = error_get_last();
    if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        $ref = internal_log_error('shutdown_fatal', json_encode($err));
        if (php_sapi_name() !== 'cli') {
            http_response_code(500);
            if (file_exists(__DIR__ . '/error_500.php')) {
                include __DIR__ . '/error_500.php';
            } else {
                echo '系統錯誤，請聯絡管理員（參考編號: ' . htmlspecialchars($ref, ENT_QUOTES, 'UTF-8') . '）';
            }
        } else {
            error_log('Fatal shutdown ['.$ref.'] '.print_r($err, true));
        }
    }
});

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

// 記錄失敗登入
function record_failed_login($username) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $conn->prepare("INSERT INTO failed_logins (username, ip) VALUES (?, ?)");
    if ($stmt) {
        $stmt->bind_param('ss', $username, $ip);
        $stmt->execute();
        $stmt->close();
    }
}

// 清除使用者的失敗登入紀錄（成功登入時呼叫）
function clear_failed_logins($username) {
    global $conn;
    $stmt = $conn->prepare("DELETE FROM failed_logins WHERE username = ?");
    if ($stmt) {
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->close();
    }
}

// 檢查帳號是否被暫時鎖定（根據最近失敗次數）
function is_login_blocked($username) {
    global $conn;
    $window = LOGIN_ATTEMPT_WINDOW; // seconds
    $max = LOGIN_MAX_ATTEMPTS;
    $since = date('Y-m-d H:i:s', time() - $window);
    $stmt = $conn->prepare("SELECT COUNT(*) as cnt, MAX(attempt_time) as last_time FROM failed_logins WHERE username = ? AND attempt_time >= ?");
    if (!$stmt) return false;
    $stmt->bind_param('ss', $username, $since);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $count = (int)($res['cnt'] ?? 0);
    if ($count < $max) return false;
    // 若達到上限，檢查最後一次失敗是否在鎖定期限內
    $last = strtotime($res['last_time']);
    if ($last === false) return false;
    if (time() - $last <= LOCKOUT_DURATION) return true;
    return false;
}

// 在載入後立即確保安全資料表存在
init_security_tables();
// Ensure other security tables exist
init_additional_security_tables();

// 初始化新安全性資料表（audit_log, rate_limits, roles/permissions）若尚未建立請執行 migrations SQL

/**
 * 審計日誌記錄
 */
function log_audit($action, $resource_type = null, $resource_id = null, $details = null, $user_id = null) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $user_id = $user_id ?? ($_SESSION['user_id'] ?? null);
    $username = $_SESSION['username'] ?? null;
    try {
        // If audit_log table doesn't exist (e.g., migrations not run), create a security alert
        $res = $conn->query("SHOW TABLES LIKE 'audit_log'");
        if (!$res || $res->num_rows === 0) {
            // create an alert so admins can see logging is not active
            try {
                report_and_create_security_alert($user_id ?? 0, $username ?? 'unknown', $ip, 'logging_failure', 'audit_log table missing; audit not recorded');
            } catch (Exception $e) {
                error_log('Failed to create security alert for missing audit_log: ' . $e->getMessage());
            }
            error_log('log_audit skipped: audit_log table missing');
            return;
        }

        $stmt = $conn->prepare("INSERT INTO audit_log (user_id, username, action, resource_type, resource_id, ip, details) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $rid = $resource_id !== null ? $resource_id : null;
            $stmt->bind_param('isssiss', $user_id, $username, $action, $resource_type, $rid, $ip, $details);
            if (!$stmt->execute()) {
                $err = $stmt->error;
                try {
                    report_and_create_security_alert($user_id ?? 0, $username ?? 'unknown', $ip, 'logging_failure', 'Audit write failed: ' . $err);
                } catch (Exception $e) {
                    error_log('Failed to create security alert after audit write failure: ' . $e->getMessage());
                }
                error_log('log_audit failed to execute: ' . $err);
            }
            $stmt->close();
        } else {
            $err = $conn->error;
            try {
                report_and_create_security_alert($user_id ?? 0, $username ?? 'unknown', $ip, 'logging_failure', 'Audit prepare failed: ' . $err);
            } catch (Exception $e) {
                error_log('Failed to create security alert after prepare failure: ' . $e->getMessage());
            }
            error_log('log_audit prepare failed: ' . $err);
        }
    } catch (mysqli_sql_exception $e) {
        // Create an alert to notify admins of DB errors affecting audit
        try {
            report_and_create_security_alert($user_id ?? 0, $username ?? 'unknown', $ip, 'logging_failure', 'Audit DB exception: ' . $e->getMessage());
        } catch (Exception $ex) {
            error_log('Failed to create security alert for DB exception: ' . $ex->getMessage());
        }
        error_log('log_audit skipped due to DB error: ' . $e->getMessage());
        return;
    } catch (Exception $e) {
        try {
            report_and_create_security_alert($user_id ?? 0, $username ?? 'unknown', $ip, 'logging_failure', 'Audit unexpected error: ' . $e->getMessage());
        } catch (Exception $ex) {
            error_log('Failed to create security alert for unexpected error: ' . $ex->getMessage());
        }
        error_log('log_audit unexpected error: ' . $e->getMessage());
        return;
    }
}

/**
 * Create a security alert (used for suspicious login activity)
 */
function create_security_alert($user_id, $username, $ip, $type, $message) {
    global $conn;
    try {
        $stmt = $conn->prepare("INSERT INTO security_alerts (user_id, username, ip, type, message) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('issss', $user_id, $username, $ip, $type, $message);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Exception $e) {
        error_log('create_security_alert failed: ' . $e->getMessage());
    }
}

/**
 * Get unread security alerts for a user (and mark them read)
 */
function get_and_mark_security_alerts_for_user($user_id) {
    global $conn;
    $alerts = [];
    try {
        $stmt = $conn->prepare("SELECT id, user_id, username, ip, type, message, created_at FROM security_alerts WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC");
        if ($stmt) {
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $alerts[] = $row;
            }
            $stmt->close();
        }

        // mark as read (safe: ids are ints from DB)
        if (!empty($alerts)) {
            $ids = array_column($alerts, 'id');
            $ids = array_map('intval', $ids);
            $id_list = implode(',', $ids);
            if ($id_list !== '') {
                $conn->query("UPDATE security_alerts SET is_read = 1 WHERE id IN ($id_list)");
            }
        }
    } catch (Exception $e) {
        error_log('get_and_mark_security_alerts_for_user error: ' . $e->getMessage());
    }
    return $alerts;
}

/**
 * Detect suspicious failed login activity for a given username or IP.
 * Returns associative array with counts and whether suspicious.
 */
function detect_suspicious_failed_logins($username, $ip, $threshold = 5, $window = 900) {
    global $conn;
    $since = date('Y-m-d H:i:s', time() - $window);
    $result = ['username_count' => 0, 'ip_count' => 0, 'suspicious' => false];
    try {
        $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM failed_logins WHERE username = ? AND attempt_time >= ?");
        if ($stmt) {
            $stmt->bind_param('ss', $username, $since);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $result['username_count'] = (int)($res['cnt'] ?? 0);
        }

        $stmt2 = $conn->prepare("SELECT COUNT(*) as cnt FROM failed_logins WHERE ip = ? AND attempt_time >= ?");
        if ($stmt2) {
            $stmt2->bind_param('ss', $ip, $since);
            $stmt2->execute();
            $res2 = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
            $result['ip_count'] = (int)($res2['cnt'] ?? 0);
        }

        if ($result['username_count'] >= $threshold || $result['ip_count'] >= $threshold) {
            $result['suspicious'] = true;
        }
    } catch (Exception $e) {
        error_log('detect_suspicious_failed_logins error: ' . $e->getMessage());
    }
    return $result;
}

/**
 * 簡易授權檢查（中央化）
 * action: 權限名，如 'update_assessment'
 * resourceOwnerId: 若為 owner-based 檢查，傳入資源擁有者 id
 */
function authorize($action, $resourceOwnerId = null) {
    // admin 通用通過
    if (is_admin()) return true;
    $userId = get_user_id();
    if (!$userId) return false;

    // owner-based check for assessments
    if (in_array($action, ['update_assessment','delete_assessment']) && $resourceOwnerId !== null) {
        return ((int)$resourceOwnerId === (int)$userId);
    }

    // 可擴充：查詢 role_permissions 表以檢查更細粒度權限
    return false;
}

/**
 * DB-backed 簡單速率限制（非 Redis）：key_name 為帳號或 ip+path
 * limit: 最大次數, window: 秒
 * 回傳 true 若允許，false 若超限
 */
function rate_limit_check($key_name, $limit = 60, $window = 60) {
    global $conn;
    $window_start = date('Y-m-d H:i:s', floor(time() / $window) * $window);
    // 嘗試插入，若已存在則更新 count
    $stmt = $conn->prepare("INSERT INTO rate_limits (key_name, window_start, count) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE count = count + 1");
    if ($stmt) {
        $stmt->bind_param('ss', $key_name, $window_start);
        $stmt->execute();
        $stmt->close();
    }
    // 讀取 count
    $stmt2 = $conn->prepare("SELECT count FROM rate_limits WHERE key_name = ? AND window_start = ?");
    if ($stmt2) {
        $stmt2->bind_param('ss', $key_name, $window_start);
        $stmt2->execute();
        $res = $stmt2->get_result();
        $row = $res->fetch_assoc();
        $stmt2->close();
        $count = (int)($row['count'] ?? 0);
        return $count <= $limit;
    }
    return true;
}

// ==========================================
// 安全性函數
// ==========================================

/**
 * 檢查使用者是否已登入
 */
function check_login() {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        header('Location: login.php');
        exit();
    }

    // 登入逾時檢查（閒置超過 SESSION_TIMEOUT 則登出）
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
        // 清除 session 並導回登入頁
        session_unset();
        session_destroy();
        header('Location: login.php');
        exit();
    }

    // 更新最後活動時間
    $_SESSION['last_activity'] = time();
}

/**
 * 產生 CSRF Token
 */
function generate_csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        try {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            $ref = internal_log_error('csrf_token_generation', $e->getMessage());
            $_SESSION['csrf_token'] = hash('sha256', $ref . uniqid('', true));
        }
    }
    return $_SESSION['csrf_token'];
}

/**
 * 驗證 CSRF Token
 */
function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * 清理輸入資料（防止 XSS）
 */
function clean_input($data) {
    // 保留原始資料，僅做基本清理。不要在儲存階段做 HTML 編碼。
    $data = is_string($data) ? trim($data) : $data;
    return $data;
}

/**
 * Escape output for HTML context
 */
function escape_output($data) {
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

/**
 * Basic server-side validators
 */
function is_valid_date($date) {
    if (empty($date)) return false;
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function validate_max_length($value, $max) {
    if (!is_string($value)) return false;
    return mb_strlen($value, 'UTF-8') <= $max;
}

function validate_enum($value, array $allowed) {
    return in_array($value, $allowed, true);
}

// ==========================================
// 日期時間函數
// ==========================================

/**
 * 格式化日期
 */
function format_date($date) {
    if (empty($date)) return '-';
    return date('Y-m-d', strtotime($date));
}

/**
 * 格式化日期時間
 */
function format_datetime($datetime) {
    if (empty($datetime)) return '-';
    return date('Y-m-d H:i:s', strtotime($datetime));
}

// ==========================================
// 翻譯函數
// ==========================================

/**
 * 狀態翻譯
 */
function translate_status($status) {
    $statuses = [
        'draft' => '草稿',
        'in_review' => '審核中',
        'completed' => '已完成'
    ];
    return $statuses[$status] ?? $status;
}

/**
 * 影響程度翻譯
 */
function translate_impact_level($level) {
    $levels = [
        'high' => '高',
        'medium' => '中',
        'low' => '低'
    ];
    return $levels[$level] ?? $level;
}

/**
 * 嚴重程度翻譯
 */
function translate_severity($severity) {
    $severities = [
        'positive_high' => '正面影響-高',
        'positive_medium' => '正面影響-中',
        'positive_low' => '正面影響-低',
        'neutral' => '中性',
        'negative_low' => '負面影響-低',
        'negative_medium' => '負面影響-中',
        'negative_high' => '負面影響-高'
    ];
    return $severities[$severity] ?? $severity;
}

/**
 * 影響類型翻譯
 */
function translate_impact_type($type) {
    $types = [
        'economic' => '經濟',
        'social' => '社會',
        'environmental' => '環境'
    ];
    return $types[$type] ?? $type;
}

// ==========================================
// 訊息處理函數
// ==========================================

/**
 * 設定成功訊息
 */
function set_success_message($message) {
    $_SESSION['success_message'] = $message;
}

/**
 * 設定錯誤訊息
 */
function set_error_message($message) {
    $_SESSION['error_message'] = $message;
}

/**
 * 顯示所有訊息
 */
function display_messages() {
    $output = '';
    
    if (isset($_SESSION['success_message'])) {
        $output .= '<div class="alert alert-success">' . 
                   escape_output($_SESSION['success_message']) . 
                   '</div>';
        unset($_SESSION['success_message']);
    }
    
    if (isset($_SESSION['error_message'])) {
        $output .= '<div class="alert alert-error">' . 
                   escape_output($_SESSION['error_message']) . 
                   '</div>';
        unset($_SESSION['error_message']);
    }
    
    return $output;
}

// ==========================================
// 使用者資訊函數
// ==========================================

/**
 * 取得目前登入的使用者資訊
 * 注意: 函數名稱改為 get_logged_in_user 避免與 PHP 內建函數衝突
 */
function get_logged_in_user() {
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'username' => $_SESSION['username'] ?? null
    ];
}

/**
 * 取得使用者 ID
 */
function get_user_id() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * 取得使用者名稱
 */
function get_username() {
    return $_SESSION['username'] ?? null;
}

/**
 * 檢查是否為管理員
 */
function is_admin() {
    // 檢查使用者角色是否為 admin
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

/**
 * 檢查使用者是否擁有特定角色
 */
function has_role($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

// ==========================================
// 結束
// ==========================================
?>

<?php
/**
 * Backup of the original log_audit() implementation.
 * Keep this file as a restore point. To restore the original
 * `log_audit()` into `config.php`, run `php restore_log_audit.php`.
 */
function log_audit_backup_original($action, $resource_type = null, $resource_id = null, $details = null, $user_id = null) {
    global $conn;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $user_id = $user_id ?? ($_SESSION['user_id'] ?? null);
    $username = $_SESSION['username'] ?? null;
    try {
        // If audit_log table doesn't exist (e.g., migrations not run), skip auditing instead of throwing.
        $res = $conn->query("SHOW TABLES LIKE 'audit_log'");
        if (!$res || $res->num_rows === 0) {
            return;
        }

        $stmt = $conn->prepare("INSERT INTO audit_log (user_id, username, action, resource_type, resource_id, ip, details) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $rid = $resource_id !== null ? $resource_id : null;
            $stmt->bind_param('isssiss', $user_id, $username, $action, $resource_type, $rid, $ip, $details);
            $stmt->execute();
            $stmt->close();
        }
    } catch (mysqli_sql_exception $e) {
        // Log and continue; do not break application flow when audit table is missing or other DB errors occur.
        error_log('log_audit skipped due to DB error: ' . $e->getMessage());
        return;
    } catch (Exception $e) {
        error_log('log_audit unexpected error: ' . $e->getMessage());
        return;
    }
}

?>

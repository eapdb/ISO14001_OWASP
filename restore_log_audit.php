<?php
/**
 * restore_log_audit.php
 * Restores the original `log_audit()` function in `config.php` from
 * `log_audit_backup.php`. Use when testing fails and you need to undo
 * the changes.
 */
$configPath = __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
$backupPath = __DIR__ . DIRECTORY_SEPARATOR . 'log_audit_backup.php';

if (!file_exists($configPath)) {
    echo "config.php not found\n";
    exit(1);
}
if (!file_exists($backupPath)) {
    echo "log_audit_backup.php not found\n";
    exit(1);
}

$config = file_get_contents($configPath);
$backup = file_get_contents($backupPath);

// Extract the function body from the backup file (function name may be different there)
if (!preg_match('/function\s+log_audit\w*\s*\([^)]*\)\s*\{(.*)\n\}/s', $backup, $m)) {
    // fallback: try to extract the whole backup file content as replacement
    $replacement = $backup;
} else {
    $funcBody = $m[0];
    $replacement = $funcBody;
}

// Replace the existing log_audit function in config.php
$pattern = '/function\s+log_audit\s*\([^)]*\)\s*\{.*?\n\}/s';
if (preg_match($pattern, $config)) {
    $newConfig = preg_replace($pattern, $replacement, $config, 1);
    if ($newConfig === null) {
        echo "Failed to perform replacement.\n";
        exit(1);
    }
    file_put_contents($configPath, $newConfig);
    echo "Restored log_audit() from log_audit_backup.php into config.php\n";
    exit(0);
} else {
    echo "Could not find existing log_audit() in config.php to replace.\n";
    exit(1);
}

?>

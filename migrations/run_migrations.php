<?php
require_once __DIR__ . '/../config.php';
$file = __DIR__ . '/20260208_add_audit_and_rate_limit.sql';
if (!file_exists($file)) {
    echo "Migration file not found: $file\n";
    exit(1);
}
$sql = file_get_contents($file);
if ($sql === false) {
    echo "Failed to read migration file\n";
    exit(1);
}

// Execute multiple statements
if ($conn->multi_query($sql)) {
    $errors = [];
    do {
        if ($result = $conn->store_result()) {
            $result->free();
        }
        if ($conn->errno) {
            $errors[] = "Error ({$conn->errno}): {$conn->error}";
        }
    } while ($conn->more_results() && $conn->next_result());

    if (count($errors) === 0) {
        echo "Migrations applied successfully.\n";
        exit(0);
    } else {
        echo "Migrations applied with errors:\n";
        foreach ($errors as $e) echo $e . "\n";
        exit(2);
    }
} else {
    echo "Failed to execute migrations: ({$conn->errno}) {$conn->error}\n";
    exit(3);
}

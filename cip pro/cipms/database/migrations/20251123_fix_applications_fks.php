<?php
// Fix broken foreign keys on applications table
// Run this script from the project root: php database/migrations/20251123_fix_applications_fks.php
require_once __DIR__ . '/../../includes/config.php';

echo "Starting applications FK fix...\n";

// Helper to run and report
function run($conn, $sql, $label = null) {
    if ($label) echo "$label... ";
    if ($conn->query($sql) === TRUE) {
        echo "OK\n";
    } else {
        echo "FAILED: " . $conn->error . "\n";
    }
}

// 1) Drop any foreign keys that reference the wrong tables (students) or have the old names
// Find any constraint that references the students table
$sqlFind = "SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND REFERENCED_TABLE_NAME = 'students'";
$res = $conn->query($sqlFind);
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $cname = $row['CONSTRAINT_NAME'];
        echo "Dropping FK referencing students: $cname... ";
        $dropSql = "ALTER TABLE `applications` DROP FOREIGN KEY `$cname`";
        if ($conn->query($dropSql) === TRUE) echo "OK\n"; else echo "FAILED: " . $conn->error . "\n";
    }
} else {
    echo "No foreign keys referencing 'students' found.\n";
}

// Also drop known old constraint names if they exist
$known = ['applications_ibfk_1','applications_ibfk_2','applications_fk_student','applications_fk_opportunity'];
foreach ($known as $c) {
    $check = "SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'applications' AND CONSTRAINT_NAME = '$c'";
    $cres = $conn->query($check);
    if ($cres && $cres->num_rows > 0) {
        echo "Dropping known FK $c... ";
        $dropSql = "ALTER TABLE `applications` DROP FOREIGN KEY `$c`";
        if ($conn->query($dropSql) === TRUE) echo "OK\n"; else echo "FAILED: " . $conn->error . "\n";
    }
}

// 2) Ensure columns exist and are correct type
run($conn, "ALTER TABLE `applications` MODIFY `student_id` INT(11) NOT NULL", "Ensure student_id column type");
run($conn, "ALTER TABLE `applications` MODIFY `opportunity_id` INT(11) NOT NULL", "Ensure opportunity_id column type");

// 3) Add correct foreign keys
run($conn, "ALTER TABLE `applications` ADD CONSTRAINT `applications_fk_student` FOREIGN KEY (`student_id`) REFERENCES `users`(`id`) ON DELETE CASCADE", "Add FK applications_fk_student -> users(id)");
run($conn, "ALTER TABLE `applications` ADD CONSTRAINT `applications_fk_opportunity` FOREIGN KEY (`opportunity_id`) REFERENCES `opportunities`(`id`) ON DELETE CASCADE", "Add FK applications_fk_opportunity -> opportunities(id)");

// 4) Report final structure
echo "\nFinal applications table description:\n";
$res = $conn->query("DESCRIBE applications");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        echo $row['Field'] . "\t" . $row['Type'] . "\t" . $row['Null'] . "\t" . $row['Key'] . "\t" . $row['Default'] . "\n";
    }
} else {
    echo "Failed to DESCRIBE applications: " . $conn->error . "\n";
}

echo "Done.\n";
?>
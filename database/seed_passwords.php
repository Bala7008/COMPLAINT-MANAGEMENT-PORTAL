<?php
/**
 * CLI-Only Demo Password Seeder
 *
 * Uses PHP's native password_hash() (bcrypt / PASSWORD_DEFAULT) so every demo
 * account has a genuine salted hash verified by password_verify().
 *
 * Usage (Windows PowerShell / Command Prompt):
 *   C:\xampp\php\php.exe d:\PROJECTS\complaint_portal\database\seed_passwords.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: This script can only be executed from the command line.');
}

require_once dirname(__DIR__) . '/config/database.php';

$pdo = get_db();

$passwordsByRole = [
    'admin'   => 'Admin@123',
    'staff'   => 'Staff@123',
    'student' => 'Student@123',
];

$updated = 0;
$stmt = $pdo->prepare(
    'UPDATE users u
     INNER JOIN roles r ON r.id = u.role_id
     SET u.password_hash = :hash
     WHERE r.name = :role'
);

foreach ($passwordsByRole as $role => $plainPassword) {
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    $stmt->execute([
        ':hash' => $hash,
        ':role' => $role,
    ]);
    $count = $stmt->rowCount();
    $updated += $count;
    echo sprintf("Updated %d %s account(s) with bcrypt password hash.\n", $count, $role);
}

echo "\nTotal demo accounts updated: {$updated}\n";
echo "Demo credentials:\n";
echo "  Admin   : admin@college.edu / Admin@123\n";
echo "  Staff   : ramesh.kumar@college.edu / Staff@123\n";
echo "  Student : aarav.sharma@college.edu / Student@123\n";

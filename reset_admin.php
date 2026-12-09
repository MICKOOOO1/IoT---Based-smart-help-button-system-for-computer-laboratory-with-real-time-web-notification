<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This CLI tool can only be run from the command line.\n");
}

require_once __DIR__ . '/db.php';

$username = $argv[1] ?? '';
$password = $argv[2] ?? '';

if ($username === '' || $password === '') {
    echo "========================================================\n";
    echo " ClickAssist - Administrator Password Reset Tool (CLI) \n";
    echo "========================================================\n";
    echo "Usage: & 'C:\\xampp\\php\\php.exe' reset_admin.php <username> <password>\n";
    echo "Example: & 'C:\\xampp\\php\\php.exe' reset_admin.php admin AdminPassword123\n\n";
    
    // Display existing admins
    try {
        $pdo = database();
        $admins = $pdo->query('SELECT id, username, created_at FROM admins')->fetchAll();
        echo "Current Administrator Accounts:\n";
        foreach ($admins as $a) {
            echo " - ID {$a['id']}: {$a['username']} (Created: {$a['created_at']})\n";
        }
    } catch (Throwable $e) {
        echo "Database error: " . $e->getMessage() . "\n";
    }
    exit(1);
}

if (strlen($password) < 8) {
    echo "Error: Password must be at least 8 characters.\n";
    exit(1);
}

try {
    $pdo = database();
    $hash = password_hash($password, PASSWORD_DEFAULT);
    
    $stmt = $pdo->prepare('SELECT id FROM admins WHERE username = :username LIMIT 1');
    $stmt->execute([':username' => $username]);
    $admin = $stmt->fetch();
    
    if ($admin) {
        $update = $pdo->prepare('UPDATE admins SET password_hash = :hash WHERE id = :id');
        $update->execute([':hash' => $hash, ':id' => $admin['id']]);
        echo "Success: Password for administrator '{$username}' has been updated.\n";
    } else {
        $insert = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (:username, :hash)');
        $insert->execute([':username' => $username, ':hash' => $hash]);
        echo "Success: Administrator account '{$username}' has been created.\n";
    }
} catch (Throwable $e) {
    echo "Database error: " . $e->getMessage() . "\n";
    exit(1);
}

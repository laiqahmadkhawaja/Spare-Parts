<?php
// Database Configuration & Auto-Installer for Demo Readiness
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'spareparts_db');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Ensure database exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `" . DB_NAME . "`");

    // Check if core tables exist; if not, run database.sql and seed demo data
    $check = $pdo->query("SHOW TABLES LIKE 'settings'")->fetch();
    if (!$check) {
        $sqlFile = __DIR__ . '/../database.sql';
        if (file_exists($sqlFile)) {
            $sql = file_get_contents($sqlFile);
            $pdo->exec($sql);
        }
        require_once __DIR__ . '/seed_demo.php';
    }
    require_once __DIR__ . '/migrate.php';
} catch (PDOException $e) {
    die("<div style='font-family:sans-serif;padding:20px;background:#fee;color:#900;border:1px solid #c00;margin:20px;border-radius:8px;'>
        <h3>Database Connection Error</h3>
        <p>" . htmlspecialchars($e->getMessage()) . "</p>
        <p>Make sure WAMP MySQL is running on port 3306 with user <code>root</code>.</p>
    </div>");
}

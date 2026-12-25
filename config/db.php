<?php
// Database Configuration, Auto-Installer & Auto-Migration Runner
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Optional server-specific config (create config/config.local.php on live server)
$localConfigFile = __DIR__ . '/config.local.php';
if (file_exists($localConfigFile)) {
    require_once $localConfigFile;
}

if (!defined('DB_HOST')) define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
if (!defined('DB_PORT')) define('DB_PORT', getenv('DB_PORT') ?: '3306');
if (!defined('DB_NAME')) define('DB_NAME', getenv('DB_NAME') ?: 'spareparts_db');
if (!defined('DB_USER')) define('DB_USER', getenv('DB_USER') ?: 'root');
if (!defined('DB_PASS')) define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

$pdoOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    try {
        // Connect directly to target DB (works on shared hosting where CREATE DATABASE is restricted)
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            $pdoOptions
        );
    } catch (PDOException $e) {
        // If database does not exist (1049), create it automatically
        if (strpos($e->getMessage(), '1049') !== false || stripos($e->getMessage(), 'Unknown database') !== false) {
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                $pdoOptions
            );
            $safeDbName = str_replace('`', '``', DB_NAME);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$safeDbName}`");
        } else {
            throw $e;
        }
    }

    // Auto-install core schema & demo seed data if `settings` table does not exist
    $check = $pdo->query("SHOW TABLES LIKE 'settings'")->fetch();
    if (!$check) {
        $sqlFile = __DIR__ . '/../database.sql';
        if (file_exists($sqlFile)) {
            $sql = file_get_contents($sqlFile);
            // Strip hardcoded CREATE DATABASE / USE statements so it installs into any configured DB_NAME
            $sql = preg_replace('/^\s*(CREATE\s+DATABASE|USE)\s+.*?;\s*$/im', '', $sql);
            $pdo->exec($sql);
        }
        require_once __DIR__ . '/seed_demo.php';
    }

    // Automatically run any pending migrations in /migrations/*.php
    require_once __DIR__ . '/migrate.php';

    // Global Authentication Guard (protects all web pages & POST actions)
    if (php_sapi_name() !== 'cli') {
        $scriptName = basename($_SERVER['PHP_SELF'] ?? '');
        if (!in_array($scriptName, ['login.php', 'logout.php'], true) && empty($_SESSION['user_id'])) {
            header('Location: login.php');
            exit;
        }
    }
} catch (PDOException $e) {
    die("<div style='font-family:sans-serif;padding:20px;background:#fee;color:#900;border:1px solid #c00;margin:20px;border-radius:8px;'>
        <h3>Database Connection / Setup Error</h3>
        <p>" . htmlspecialchars($e->getMessage()) . "</p>
        <p>Check your database credentials in <code>config/config.local.php</code> or <code>config/db.php</code>.</p>
    </div>");
}

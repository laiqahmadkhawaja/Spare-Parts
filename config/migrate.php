<?php
// Automatic Migration Runner
// Tracks executed migrations in `migrations` table and automatically runs any new files in /migrations/*.php

$pdo->exec("CREATE TABLE IF NOT EXISTS `migrations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `migration` VARCHAR(180) NOT NULL UNIQUE,
    `batch` INT NOT NULL DEFAULT 1,
    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$executed = $pdo->query("SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN);
$executedMap = array_flip($executed);

$migrationFiles = glob(__DIR__ . '/../migrations/*.php');
if ($migrationFiles) {
    sort($migrationFiles, SORT_STRING);
    $pending = [];
    foreach ($migrationFiles as $file) {
        $name = basename($file);
        if (!isset($executedMap[$name])) {
            $pending[$name] = $file;
        }
    }

    if (!empty($pending)) {
        $nextBatch = (int)$pdo->query("SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations")->fetchColumn();
        $insMig = $pdo->prepare("INSERT INTO migrations (migration, batch) VALUES (?, ?)");

        foreach ($pending as $name => $file) {
            $runner = require $file;
            if (is_callable($runner)) {
                $runner($pdo);
            }
            $insMig->execute([$name, $nextBatch]);
        }
    }
}

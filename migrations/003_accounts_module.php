<?php
/**
 * Migration 003: Accounts Module (Cash, JazzCash, EasyPaisa, Bank)
 * Adds `accounts`, `account_transfers`, and `account_id` foreign keys on transactions.
 */
return function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `accounts` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `account_name` VARCHAR(120) NOT NULL,
        `account_type` ENUM('Cash','JazzCash','EasyPaisa','Bank') NOT NULL DEFAULT 'Cash',
        `account_number` VARCHAR(80) DEFAULT NULL,
        `opening_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `current_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        `notes` VARCHAR(255) DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `account_transfers` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `transfer_date` DATE NOT NULL,
        `from_account_id` INT NOT NULL,
        `to_account_id` INT NOT NULL,
        `amount` DECIMAL(12,2) NOT NULL,
        `notes` VARCHAR(255) DEFAULT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT `fk_tr_from` FOREIGN KEY (`from_account_id`) REFERENCES `accounts`(`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_tr_to` FOREIGN KEY (`to_account_id`) REFERENCES `accounts`(`id`) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Seed default accounts if empty
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM accounts")->fetchColumn();
    if ($cnt === 0) {
        $pdo->exec("INSERT INTO accounts (account_name, account_type, account_number, opening_balance, current_balance, notes) VALUES
            ('Shop Cash Counter', 'Cash', 'Counter', 0.00, 0.00, 'Main shop cash drawer'),
            ('JazzCash Business', 'JazzCash', '0300-4567890', 0.00, 0.00, 'Shop JazzCash mobile account'),
            ('EasyPaisa Merchant', 'EasyPaisa', '0345-4567890', 0.00, 0.00, 'Shop EasyPaisa mobile account'),
            ('Bank Account', 'Bank', 'Meezan Bank - 0123456789', 0.00, 0.00, 'Main business bank account')");
    }

    // Add account_id column to transaction tables if not present
    $tables = ['sales', 'sale_returns', 'purchases', 'payments', 'expenses'];
    foreach ($tables as $tbl) {
        $col = $pdo->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'account_id'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE `{$tbl}` ADD COLUMN `account_id` INT DEFAULT NULL, ADD CONSTRAINT `fk_{$tbl}_acc` FOREIGN KEY (`account_id`) REFERENCES `accounts`(`id`) ON DELETE SET NULL");
        }
    }

    // Backfill existing records to matching default accounts based on payment_method
    $accMap = [];
    foreach ($pdo->query("SELECT id, account_type FROM accounts ORDER BY id ASC") as $row) {
        if (!isset($accMap[$row['account_type']])) {
            $accMap[$row['account_type']] = (int)$row['id'];
        }
    }
    $cashId = $accMap['Cash'] ?? null;
    $jazzId = $accMap['JazzCash'] ?? $cashId;
    $easyId = $accMap['EasyPaisa'] ?? $cashId;
    $bankId = $accMap['Bank'] ?? $cashId;

    if ($cashId) {
        foreach (['sales', 'purchases', 'payments', 'expenses'] as $tbl) {
            $pdo->prepare("UPDATE `{$tbl}` SET account_id = ? WHERE account_id IS NULL AND payment_method LIKE '%Cash%' AND payment_method NOT LIKE '%JazzCash%'")->execute([$cashId]);
            $pdo->prepare("UPDATE `{$tbl}` SET account_id = ? WHERE account_id IS NULL AND payment_method LIKE '%JazzCash%'")->execute([$jazzId]);
            $pdo->prepare("UPDATE `{$tbl}` SET account_id = ? WHERE account_id IS NULL AND payment_method LIKE '%Easypaisa%'")->execute([$easyId]);
            $pdo->prepare("UPDATE `{$tbl}` SET account_id = ? WHERE account_id IS NULL AND payment_method LIKE '%Bank%'")->execute([$bankId]);
        }
        $pdo->prepare("UPDATE sale_returns SET account_id = ? WHERE account_id IS NULL AND refund_method = 'cash_refund'")->execute([$cashId]);
    }
};

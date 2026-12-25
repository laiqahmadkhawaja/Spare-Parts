<?php
/**
 * Migration 002: Companies / Brands & Expense Categories
 * Adds `companies` table, `products.company_id`, and `expense_categories` table.
 */
return function (PDO $pdo): void {
    $hasCompanies = $pdo->query("SHOW TABLES LIKE 'companies'")->fetch();
    if (!$hasCompanies) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `companies` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(120) NOT NULL UNIQUE,
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    $colCheck = $pdo->query("SHOW COLUMNS FROM `products` LIKE 'company_id'")->fetch();
    if (!$colCheck) {
        $pdo->exec("ALTER TABLE `products` ADD COLUMN `company_id` INT DEFAULT NULL AFTER `brand`, ADD CONSTRAINT `fk_prod_comp` FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE SET NULL");
    }

    // Backfill companies from existing products.brand if any
    $brands = $pdo->query("SELECT DISTINCT TRIM(brand) AS b FROM products WHERE brand IS NOT NULL AND TRIM(brand) != ''")->fetchAll(PDO::FETCH_COLUMN);
    $insComp = $pdo->prepare("INSERT IGNORE INTO companies (name) VALUES (?)");
    foreach ($brands as $b) {
        $insComp->execute([$b]);
    }
    $pdo->exec("UPDATE products p JOIN companies c ON TRIM(p.brand) = c.name SET p.company_id = c.id WHERE p.company_id IS NULL");

    $hasExpCat = $pdo->query("SHOW TABLES LIKE 'expense_categories'")->fetch();
    if (!$hasExpCat) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `expense_categories` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL UNIQUE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    $defaultExpCats = ['Shop Rent', 'Electricity / Bills', 'Staff Salary', 'Freight / Bilty', 'Tea & Refreshment', 'Maintenance', 'Miscellaneous'];
    $insExpCat = $pdo->prepare("INSERT IGNORE INTO expense_categories (name) VALUES (?)");
    foreach ($defaultExpCats as $ec) {
        $insExpCat->execute([$ec]);
    }

    $existingExpCats = $pdo->query("SELECT DISTINCT TRIM(category) FROM expenses WHERE category IS NOT NULL AND TRIM(category) != ''")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($existingExpCats as $ec) {
        $insExpCat->execute([$ec]);
    }
};

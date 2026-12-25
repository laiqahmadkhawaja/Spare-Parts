<?php
/**
 * Migration 001: Baseline Schema & Seed Check
 * Records the initial schema as migrated if tables were created via database.sql.
 */
return function (PDO $pdo): void {
    // Tables from database.sql are already ensured before migrations run.
    // This baseline entry marks v1.0.0 schema as applied.
};

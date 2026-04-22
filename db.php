<?php
/*
 * Run once to create the income table:
 *
 * CREATE TABLE IF NOT EXISTS income (
 *   id           SERIAL PRIMARY KEY,
 *   user_id      INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
 *   description  TEXT NOT NULL,
 *   amount       NUMERIC(12,2) NOT NULL CHECK (amount > 0),
 *   income_date  DATE NOT NULL DEFAULT CURRENT_DATE,
 *   source       TEXT NOT NULL DEFAULT 'Other',
 *   created_at   TIMESTAMPTZ NOT NULL DEFAULT NOW(),
 *   updated_at   TIMESTAMPTZ NOT NULL DEFAULT NOW()
 * );
 */

define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 'expense_tracker');
define('DB_USER', 'postgres');
define('DB_PASS', 'caincay');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            DB_HOST, DB_PORT, DB_NAME
        );
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die(json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]));
        }
    }
    return $pdo;
}
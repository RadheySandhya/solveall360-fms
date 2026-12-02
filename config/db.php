<?php
/**
 * SolveAll360 FMS — PDO Database Layer & Auto-Schema Bootstrap
 */

require_once __DIR__ . '/config.php';

class FMS_DB {
    private static ?PDO $pdo = null;

    public static function connect(): PDO {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $opts = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ];

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
        try {
            self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        } catch (PDOException $e) {
            // In local development, create the local database automatically if missing
            if (APP_ENV === 'development' && strpos($e->getMessage(), '1049') !== false) {
                $rootDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
                $tmp = new PDO($rootDsn, DB_USER, DB_PASS, $opts);
                $dbSafe = preg_replace('/[^a-zA-Z0-9_]/', '', DB_NAME);
                $tmp->exec("CREATE DATABASE IF NOT EXISTS `{$dbSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
            } else {
                error_log('FMS DB error: ' . $e->getMessage());
                throw new RuntimeException('Database connection error.');
            }
        }

        self::$pdo->exec("SET time_zone = '+05:30'");
        return self::$pdo;
    }

    public static function ensureSchema(): void {
        static $checked = false;
        if ($checked) {
            return;
        }
        $pdo = self::connect();
        try {
            $exists = $pdo->query("SHOW TABLES LIKE 'fms_flows'")->fetchColumn();
            if (!$exists) {
                $sql = file_get_contents(FMS_ROOT_DIR . '/database/schema.sql');
                if ($sql !== false) {
                    $cleanSql = preg_replace('/^\s*--.*$/m', '', $sql);
                    foreach (array_filter(array_map('trim', explode(';', (string)$cleanSql))) as $stmt) {
                        if ($stmt !== '') {
                            $pdo->exec($stmt);
                        }
                    }
                }
            }
        } catch (Throwable $ex) {
            error_log('FMS schema init: ' . $ex->getMessage());
        }
        self::migrate();
        $checked = true;
    }

    /** Schema version of this code. Raise it and add a step in migrate() for every change to existing databases. */
    public const SCHEMA_VERSION = 2;

    /**
     * Versioned, idempotent upgrades for databases created by an older schema.sql (live and local).
     * Runs at most once per version: the version is kept in fms_meta.
     */
    public static function migrate(): void {
        $pdo = self::connect();
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `fms_meta` (`k` VARCHAR(64) NOT NULL PRIMARY KEY, `v` VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $cur = (int)($pdo->query("SELECT v FROM fms_meta WHERE k = 'schema_version'")->fetchColumn() ?: 1);
            if ($cur >= self::SCHEMA_VERSION) return;
            $hasCol = static function (string $t, string $c) use ($pdo): bool {
                $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
                $s->execute([$t, $c]);
                return (int)$s->fetchColumn() > 0;
            };
            if ($cur < 2) {
                // Phase 1 of the coaching FMS method: working calendar, TAT unit, "How" per step, delay on completion
                if (!$hasCol('fms_flow_nodes', 'how_text')) $pdo->exec("ALTER TABLE fms_flow_nodes ADD COLUMN how_text TEXT DEFAULT NULL AFTER title");
                if (!$hasCol('fms_flow_nodes', 'tat_unit')) $pdo->exec("ALTER TABLE fms_flow_nodes ADD COLUMN tat_unit ENUM('hours','days') NOT NULL DEFAULT 'hours' AFTER sla_hours");
                if (!$hasCol('fms_task_runs', 'how_text')) $pdo->exec("ALTER TABLE fms_task_runs ADD COLUMN how_text TEXT DEFAULT NULL AFTER task_title");
                if (!$hasCol('fms_task_runs', 'delay_minutes')) $pdo->exec("ALTER TABLE fms_task_runs ADD COLUMN delay_minutes INT DEFAULT NULL AFTER completed_at");
                $pdo->exec("CREATE TABLE IF NOT EXISTS `fms_calendar` (
                    `company_id` INT UNSIGNED NOT NULL PRIMARY KEY,
                    `week_offs` VARCHAR(20) NOT NULL DEFAULT '0',
                    `work_start` TIME NOT NULL DEFAULT '10:00:00',
                    `work_end` TIME NOT NULL DEFAULT '19:00:00',
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    CONSTRAINT `fk_cal_company` FOREIGN KEY (`company_id`) REFERENCES `fms_companies` (`id`) ON DELETE CASCADE
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                $pdo->exec("CREATE TABLE IF NOT EXISTS `fms_holidays` (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `company_id` INT UNSIGNED NOT NULL,
                    `holiday_date` DATE NOT NULL,
                    `title` VARCHAR(120) NOT NULL DEFAULT 'Holiday',
                    UNIQUE KEY `uq_holiday` (`company_id`, `holiday_date`),
                    CONSTRAINT `fk_hol_company` FOREIGN KEY (`company_id`) REFERENCES `fms_companies` (`id`) ON DELETE CASCADE
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }
            $pdo->prepare("INSERT INTO fms_meta (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([(string)self::SCHEMA_VERSION]);
        } catch (Throwable $ex) {
            error_log('FMS migrate: ' . $ex->getMessage());
        }
    }

    public static function query(string $sql, array $params = []): array {
        $st = self::connect()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function queryOne(string $sql, array $params = []): ?array {
        $st = self::connect()->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function execute(string $sql, array $params = []): int {
        $st = self::connect()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    public static function lastInsertId(): int {
        return (int)self::connect()->lastInsertId();
    }
}

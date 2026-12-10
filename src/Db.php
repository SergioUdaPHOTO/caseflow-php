<?php
declare(strict_types=1);

final class Db
{
    public PDO $pdo;
    public string $driver;

    public function __construct(array $config)
    {
        $this->driver = $config['driver'] ?? 'sqlite';
        if ($this->driver === 'mysql') {
            $m = $config['mysql'];
            $this->pdo = new PDO(
                "mysql:host={$m['host']};dbname={$m['name']};charset=utf8mb4",
                $m['user'],
                $m['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        } else {
            $path = $config['sqlite'];
            $dir = dirname($path);
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $this->pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $this->pdo->exec('PRAGMA foreign_keys = ON');
        }
        $this->install();
        $this->migrate();
    }

    public function all(string $sql, array $args = []): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }

    public function one(string $sql, array $args = []): ?array
    {
        $rows = $this->all($sql, $args);
        return $rows[0] ?? null;
    }

    public function exec(string $sql, array $args = []): void
    {
        $this->pdo->prepare($sql)->execute($args);
    }

    private function install(): void
    {
        try {
            $exists = $this->one('SELECT 1 AS ok FROM users LIMIT 1');
            if ($exists) return;
        } catch (Throwable) {
            $exists = null;
        }
        $auto = $this->driver === 'mysql' ? 'VARCHAR(40) PRIMARY KEY' : 'TEXT PRIMARY KEY';
        $bool = $this->driver === 'mysql' ? 'TINYINT(1)' : 'INTEGER';
        $now = $this->driver === 'mysql' ? 'CURRENT_TIMESTAMP' : "(datetime('now'))";
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS locations (id $auto, name TEXT NOT NULL UNIQUE, is_hq $bool NOT NULL DEFAULT 0, active $bool NOT NULL DEFAULT 1);
            CREATE TABLE IF NOT EXISTS users (
              id $auto, first_name TEXT NOT NULL, last_name TEXT NOT NULL, display_name TEXT NOT NULL,
              role TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'active', password_hash TEXT NOT NULL, password_reveal TEXT,
              location_id TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS sessions (token TEXT PRIMARY KEY, user_id TEXT NOT NULL, location_id TEXT NOT NULL, created_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS categories (id $auto, name TEXT NOT NULL UNIQUE, active $bool NOT NULL DEFAULT 1);
            CREATE TABLE IF NOT EXISTS reasons (id $auto, name TEXT NOT NULL UNIQUE, active $bool NOT NULL DEFAULT 1);
            CREATE TABLE IF NOT EXISTS websites (id $auto, name TEXT NOT NULL, url TEXT NOT NULL, active $bool NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0);
            CREATE TABLE IF NOT EXISTS settings (key_name TEXT PRIMARY KEY, value TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS cases (
              id $auto, internal_ref TEXT NOT NULL UNIQUE, service_case_number TEXT, route TEXT NOT NULL, phase TEXT NOT NULL,
              customer_name TEXT NOT NULL, customer_number TEXT NOT NULL, phone TEXT NOT NULL, email TEXT,
              description TEXT NOT NULL, category_id TEXT, category_name TEXT, reason_id TEXT, reason_name TEXT,
              origin_user_id TEXT NOT NULL, origin_user_name TEXT NOT NULL, origin_location_id TEXT NOT NULL, origin_location_name TEXT NOT NULL,
              contact_step INTEGER NOT NULL DEFAULT 0, last_contact_kind TEXT, close_ready $bool NOT NULL DEFAULT 0,
              followup_active $bool NOT NULL DEFAULT 0, followup_by_name TEXT,
              escalated_tbo $bool NOT NULL DEFAULT 0, escalated_48 $bool NOT NULL DEFAULT 0, escalated_72 $bool NOT NULL DEFAULT 0,
              closed_at TEXT, closed_by_name TEXT, closed_by_kind TEXT,
              overname_name TEXT, overname_path TEXT,
              created_at TEXT NOT NULL, updated_at TEXT NOT NULL, last_activity_at TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS contact_logs (id $auto, case_id TEXT NOT NULL, attempt_label TEXT NOT NULL, comment TEXT, user_name TEXT NOT NULL, created_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS case_events (id $auto, case_id TEXT NOT NULL, actor_name TEXT NOT NULL, detail TEXT NOT NULL, created_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS audit_log (id $auto, actor_name TEXT NOT NULL, action TEXT NOT NULL, ref TEXT, detail TEXT, created_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS notifications (id $auto, user_id TEXT NOT NULL, case_id TEXT, message TEXT NOT NULL, read_at TEXT, created_at TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS deleted_cases (id $auto, ref TEXT NOT NULL, message TEXT NOT NULL, deleted_at TEXT NOT NULL);
        ");
        $hash = password_hash('Test123456789', PASSWORD_DEFAULT);
        $locations = [
            ['hq', 'HQ', 1], ['diest', 'Diest', 0], ['heusden', 'Heusden-Zolder', 0],
            ['maas', 'Maasmechelen', 0], ['mol', 'Mol', 0], ['tongeren', 'Tongeren', 0], ['zonhoven', 'Zonhoven', 0],
        ];
        $ins = $this->pdo->prepare('INSERT INTO locations (id, name, is_hq) VALUES (?, ?, ?)');
        foreach ($locations as $row) $ins->execute($row);
        $users = [
            ['sergio', 'Sergio', 'Uda', 'Sergio Uda', 'superuser', 'hq'],
            ['kris', 'Kris', 'Lekens', 'Kris Lekens', 'admin', 'hq'],
            ['jurgen', 'Jurgen', 'Nijssen', 'Jurgen Nijssen', 'manager', 'hq'],
            ['esther', 'Esther', 'Calabro', 'Esther Calabro', 'manager', 'hq'],
            ['linsy', 'Linsy', 'Bruijlands', 'Linsy Bruijlands', 'backoffice', 'heusden'],
            ['gert', 'Gert', 'Paumen', 'Gert Paumen', 'backoffice', 'diest'],
            ['ken', 'Ken', 'Spooren', 'Ken Spooren', 'employee', 'mol'],
        ];
        $uins = $this->pdo->prepare('INSERT INTO users (id, first_name, last_name, display_name, role, password_hash, location_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($users as $row) $uins->execute([$row[0], $row[1], $row[2], $row[3], $row[4], $hash, $row[5]]);
        $cats = ['Abonnement aanpassen', 'Deactivatie', 'Domiciliëring', 'Facturatie', 'Inboeken nieuwe producten', 'Overname', 'PID', 'Technisch probleem', 'Verhuis'];
        $cins = $this->pdo->prepare('INSERT INTO categories (id, name) VALUES (?, ?)');
        foreach ($cats as $i => $name) $cins->execute(['c' . $i, $name]);
        $this->pdo->prepare('INSERT INTO reasons (id, name) VALUES (?, ?)')->execute(['r1', 'Onvoldoende kennis']);
        $this->pdo->prepare('INSERT INTO reasons (id, name) VALUES (?, ?)')->execute(['r2', 'Te druk in de winkel']);
        $this->exec('INSERT INTO settings (key_name, value) VALUES (?, ?)', ['tbo_hours', '48']);
        $this->exec('INSERT INTO settings (key_name, value) VALUES (?, ?)', ['hours_48', '48']);
        $this->exec('INSERT INTO settings (key_name, value) VALUES (?, ?)', ['hours_72', '72']);
        $this->exec('INSERT INTO settings (key_name, value) VALUES (?, ?)', ['shop_close', '19:05']);
        $this->exec("INSERT INTO audit_log (id, actor_name, action, ref, detail, created_at) VALUES ('seed', 'SYSTEM', 'install', 'CASEFLOW', 'PHP install', $now)");
        $reveal = Flow::seal('Test123456789');
        $this->pdo->prepare('UPDATE users SET password_reveal = ?')->execute([$reveal]);
    }

    private function migrate(): void
    {
        if ($this->driver === 'sqlite') {
            $cols = array_column($this->all('PRAGMA table_info(users)'), 'name');
            if (!in_array('password_reveal', $cols, true)) $this->pdo->exec('ALTER TABLE users ADD COLUMN password_reveal TEXT');
        } else {
            try { $this->pdo->exec('ALTER TABLE users ADD COLUMN password_reveal TEXT NULL'); } catch (Throwable) {}
        }
        $auto = $this->driver === 'mysql' ? 'VARCHAR(40) PRIMARY KEY' : 'TEXT PRIMARY KEY';
        $bool = $this->driver === 'mysql' ? 'TINYINT(1)' : 'INTEGER';
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS deleted_cases (id $auto, ref TEXT NOT NULL, message TEXT NOT NULL, deleted_at TEXT NOT NULL)");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS departments (id $auto, name TEXT NOT NULL UNIQUE, active $bool NOT NULL DEFAULT 1, sort_order INTEGER NOT NULL DEFAULT 0)");
        $this->addColumn('cases', 'department', 'TEXT');
        $this->addColumn('cases', 'tbo_outcome', 'TEXT');
        $this->addColumn('cases', 'tbo_outcome_reason', 'TEXT');
        $this->addColumn('cases', 'tbo_outcome_steps', 'TEXT');
        $this->addColumn('cases', 'linked_service_case', 'TEXT');
        $this->addColumn('cases', 'linked_department', 'TEXT');
        if (!$this->one("SELECT value FROM settings WHERE key_name = 'shop_close'")) {
            $this->exec('INSERT INTO settings (key_name, value) VALUES (?, ?)', ['shop_close', '19:05']);
        }
        if (!$this->one('SELECT id FROM departments WHERE name = ?', ['TBO'])) {
            $this->exec('INSERT INTO departments (id, name, sort_order) VALUES (?, ?, ?)', ['dep-tbo', 'TBO', 1]);
        }
        if (!$this->one('SELECT id FROM departments WHERE name = ?', ['Billing'])) {
            $this->exec('INSERT INTO departments (id, name, sort_order) VALUES (?, ?, ?)', ['dep-billing', 'Billing', 2]);
        }
        foreach ($this->all('SELECT id, password_hash, password_reveal FROM users') as $row) {
            if (!empty($row['password_reveal'])) continue;
            if (password_verify('Test123456789', (string) $row['password_hash'])) {
                $this->exec('UPDATE users SET password_reveal = ? WHERE id = ?', [Flow::seal('Test123456789'), $row['id']]);
            }
        }
    }

    private function addColumn(string $table, string $column, string $type): void
    {
        if ($this->driver === 'sqlite') {
            $cols = array_column($this->all("PRAGMA table_info($table)"), 'name');
            if (!in_array($column, $cols, true)) $this->pdo->exec("ALTER TABLE $table ADD COLUMN $column $type");
            return;
        }
        try { $this->pdo->exec("ALTER TABLE $table ADD COLUMN $column $type NULL"); } catch (Throwable) {}
    }
}

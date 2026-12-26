<?php
// Shared helpers for api.php and setup.php. Not meant to be opened directly.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'db.php') { http_response_code(404); exit; }

function config(): array {
    $f = __DIR__ . '/config.php';
    if (!is_file($f)) throw new RuntimeException('config.php belum ada. Salin config.sample.php menjadi config.php.');
    return require $f;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = config();
    $pdo = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement {
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}

function install(): void {
    // ids are case-sensitive, hence the binary collation
    $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin';
    db()->exec("CREATE TABLE IF NOT EXISTS docs (
        store VARCHAR(32) NOT NULL, id VARCHAR(128) NOT NULL, data LONGTEXT NULL,
        upd BIGINT NOT NULL, del TINYINT NOT NULL DEFAULT 0, rev BIGINT NOT NULL,
        PRIMARY KEY (store, id), KEY docs_rev (rev)) $opt");
    db()->exec("CREATE TABLE IF NOT EXISTS counter (id TINYINT PRIMARY KEY, val BIGINT NOT NULL) $opt");
    db()->exec('INSERT IGNORE INTO counter (id, val) VALUES (1, 0)');
    db()->exec("CREATE TABLE IF NOT EXISTS accounts (
        email VARCHAR(190) PRIMARY KEY, pass VARCHAR(255) NOT NULL, role VARCHAR(10) NOT NULL) $opt");
    db()->exec("CREATE TABLE IF NOT EXISTS tokens (
        hash CHAR(64) PRIMARY KEY, email VARCHAR(190) NOT NULL, used BIGINT NOT NULL, KEY tokens_email (email)) $opt");
    db()->exec("CREATE TABLE IF NOT EXISTS fails (
        k CHAR(64) PRIMARY KEY, n INT NOT NULL, until BIGINT NOT NULL) $opt");
}

/* Brute-force brake: after 5 wrong tries, wait 30 s, doubling each time (max 1 hour). */
function throttleKey(string $what): string { return hash('sha256', $what . '|' . ($_SERVER['REMOTE_ADDR'] ?? '')); }
function throttleWait(string $k): int {
    $until = (int) q('SELECT until FROM fails WHERE k = ?', [$k])->fetchColumn();
    return max(0, $until - time());
}
function throttleFail(string $k): void {
    q('INSERT INTO fails (k, n, until) VALUES (?, 1, 0) ON DUPLICATE KEY UPDATE n = n + 1', [$k]);
    $n = (int) q('SELECT n FROM fails WHERE k = ?', [$k])->fetchColumn();
    if ($n >= 5) q('UPDATE fails SET until = ? WHERE k = ?', [time() + min(3600, 30 * (2 ** min(10, $n - 5))), $k]);
}
function throttleClear(string $k): void { q('DELETE FROM fails WHERE k = ?', [$k]); }

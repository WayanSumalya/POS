<?php
// EPOS shop API (PHP 8 + MySQL/MariaDB). Every call is a POST with a JSON body: {"action": ...}.
// POST only, so the service worker never caches an answer.
declare(strict_types=1);
require __DIR__ . '/db.php';
ini_set('display_errors', '0');   // a PHP warning must never break the JSON answer

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const STORES = ['products', 'sales', 'log', 'suppliers', 'pos', 'counts', 'customers', 'grn', 'moves', 'meta', 'vault', 'creds'];
const PAGE_ROWS = 500;
const PAGE_BYTES = 4000000;   // product photos make rows large: keep one answer small
const TOKEN_DAYS = 180;       // a device unused this long has to sign in again

function out(array $body, int $code = 200): never {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function bad(string $msg, int $code = 400): never { out(['error' => $msg], $code); }

/** The signed-in shop account. The role comes from the database, never from the request. */
function account(): array {
    $t = $_SERVER['HTTP_X_EPOS_TOKEN'] ?? '';
    if ($t === '') bad('Masuk toko diperlukan', 401);
    $hash = hash('sha256', $t);
    $a = q('SELECT a.email, a.role, t.used FROM tokens t JOIN accounts a ON a.email = t.email WHERE t.hash = ?', [$hash])->fetch();
    if (!$a || $a['used'] < time() - TOKEN_DAYS * 86400) bad('Masuk toko telah berakhir', 401);
    if ($a['used'] < time() - 3600) q('UPDATE tokens SET used = ? WHERE hash = ?', [time(), $hash]);
    return $a;
}

function login(array $in): never {
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $pass = (string) ($in['password'] ?? '');
    $k = throttleKey('login|' . $email);
    if ($w = throttleWait($k)) bad("Terlalu banyak percobaan. Coba lagi dalam $w detik.", 429);
    $a = q('SELECT email, pass, role FROM accounts WHERE email = ?', [$email])->fetch();
    if (!$a || !password_verify($pass, $a['pass'])) { throttleFail($k); bad('Email atau kata sandi salah', 401); }
    throttleClear($k);
    $token = bin2hex(random_bytes(32));
    q('INSERT INTO tokens (hash, email, used) VALUES (?, ?, ?)', [hash('sha256', $token), $a['email'], time()]);
    out(['token' => $token, 'email' => $a['email'], 'role' => $a['role']]);
}

/**
 * What a cashier account may write. Returns the row to store, or null to skip it silently
 * (not an error, so a cashier tablet never gets stuck on one).
 */
function cashierRule(array $row, ?array $old): ?array {
    $data = $row['data'] === null ? null : json_decode($row['data'], true);
    switch ($row['store']) {
        case 'sales':   // add new sales only: no edit, void or delete
            return !$old && !$row['del'] && empty($data['void']) ? $row : null;
        case 'moves':   // only stock going out
            return !$old && !$row['del'] && (float) ($data['d'] ?? 0) < 0 ? $row : null;
        case 'log':
            return !$old ? $row : null;
        case 'customers':
            return !$row['del'] && !($old && $old['del']) ? $row : null;
        case 'vault':   // only the invoice counter may move forward
            if (!$old || $old['data'] === null) return null;
            $v = json_decode($old['data']);   // objects, so that {} stays {}
            $v->seq = max((int) ($v->seq ?? 0), (int) ($data['seq'] ?? 0));
            return ['data' => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'upd' => (int) $old['upd'], 'del' => (int) $old['del']] + $row;
        default:        // products, prices, users, settings, suppliers, orders, counts, receipts: admin only
            return null;
    }
}

function push(array $in, string $role): never {
    $rows = $in['rows'] ?? null;
    if (!is_array($rows) || count($rows) > 200) bad('Data tidak valid');
    $pdo = db();
    $pdo->beginTransaction();
    // Locking the counter until commit serialises writers, so a higher rev is always committed later
    // and a device asking "what changed since rev X" can never miss a row.
    $rev = (int) q('SELECT val FROM counter WHERE id = 1 FOR UPDATE')->fetchColumn();
    foreach ($rows as $r) {
        $store = $r['store'] ?? null; $id = $r['id'] ?? null; $data = $r['data'] ?? null;
        if (!in_array($store, STORES, true) || !is_string($id) || $id === '' || strlen($id) > 128 || !($data === null || is_string($data))) {
            $pdo->rollBack(); bad('Baris tidak valid');
        }
        // one unreadable record would stop every device from syncing
        if ($data !== null) { json_decode($data); if (json_last_error() !== JSON_ERROR_NONE) { $pdo->rollBack(); bad('Baris tidak valid'); } }
        $row = ['store' => $store, 'id' => $id, 'data' => $data, 'upd' => (int) ($r['upd'] ?? 0), 'del' => empty($r['del']) ? 0 : 1];
        $old = q('SELECT data, upd, del FROM docs WHERE store = ? AND id = ?', [$store, $id])->fetch() ?: null;
        if ($role !== 'admin') { $row = cashierRule($row, $old); if (!$row) continue; }
        if ($old && $row['upd'] < (int) $old['upd']) continue;   // never overwrite a newer version with an older one
        if ($old && $row['upd'] === (int) $old['upd'] && $row['del'] === (int) $old['del'] && $row['data'] === $old['data']) continue;
        q('INSERT INTO docs (store, id, data, upd, del, rev) VALUES (?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE data = VALUES(data), upd = VALUES(upd), del = VALUES(del), rev = VALUES(rev)',
          [$store, $id, $row['data'], $row['upd'], $row['del'], ++$rev]);
    }
    q('UPDATE counter SET val = ? WHERE id = 1', [$rev]);
    $pdo->commit();
    out(['ok' => true]);
}

function pull(array $in, string $role): never {
    $since = max(0, (int) ($in['since'] ?? 0));
    $head = (int) q('SELECT val FROM counter WHERE id = 1')->fetchColumn();
    if ($since > $head) $since = 0;   // the database was restored from an older backup: send everything again
    $st = q('SELECT store, id, data, upd, del, rev FROM docs WHERE rev > ? ORDER BY rev LIMIT ' . PAGE_ROWS, [$since]);
    $rows = []; $bytes = 0; $scanned = 0; $more = false;
    while ($r = $st->fetch()) {
        $scanned++; $since = (int) $r['rev'];
        // password/PIN verifiers of administrators never leave an admin account
        if ($role !== 'admin' && $r['store'] === 'creds' && (json_decode($r['data'] ?? 'null', true)['role'] ?? '') !== 'cashier') continue;
        $rows[] = ['store' => $r['store'], 'id' => $r['id'], 'data' => $r['data'], 'upd' => (int) $r['upd'], 'del' => (bool) $r['del']];
        $bytes += strlen($r['data'] ?? '');
        if ($bytes >= PAGE_BYTES) { $more = true; break; }
    }
    out(['rows' => $rows, 'rev' => $since, 'more' => $more || $scanned === PAGE_ROWS]);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') bad('Hanya POST', 405);
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) bad('Data tidak valid');
    switch ($in['action'] ?? '') {
        case 'login':
            login($in);
        case 'logout':
            account();
            q('DELETE FROM tokens WHERE hash = ?', [hash('sha256', $_SERVER['HTTP_X_EPOS_TOKEN'])]);
            out(['ok' => true]);
        case 'push':
            push($in, account()['role']);
        case 'pull':
            pull($in, account()['role']);
        default:
            bad('Aksi tidak dikenal');
    }
} catch (Throwable $e) {
    if (db_in_transaction()) db()->rollBack();
    error_log('EPOS api: ' . $e->getMessage());
    bad('Kesalahan server. Periksa config.php dan jalankan setup.php.', 500);
}

function db_in_transaction(): bool { try { return db()->inTransaction(); } catch (Throwable $e) { return false; } }

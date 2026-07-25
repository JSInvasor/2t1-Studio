<?php
// ============================================================
// 2T1 / EPSILON HUB — CONFIG
// Central place for every path so nothing drifts out of sync
// ============================================================

define('SITE_NAME', '2T1');
define('SITE_ROOT', __DIR__);

define('DB_SQLITE_FILE', __DIR__ . '/data/database.sqlite');
define('LEGACY_DB_JSON_FILE', __DIR__ . '/data/database.json');

define('SCRIPT_FILE', __DIR__ . '/scripts/main.lua');

define('WEBHOOK_FILE', __DIR__ . '/webhook_url.txt');
define('AUTH_LOG_FILE', __DIR__ . '/logs/auth.log');
define('TAMPER_LOG_FILE', __DIR__ . '/logs/tamper.log');

// Local companion service (Discord bot / reset-request API)
define('API_URL', 'http://127.0.0.1:3001');

// NOTE: session_start() is intentionally NOT called here.
// Pages that need a session must call startSession() from includes/session.php.
// This prevents unnecessary session file locking on stateless API endpoints
// (api.php, loader.php, verify.php, ping.php, api/v2/report.php).

// ============================================
// DATABASE — SQLite PDO Connection & Migration
// ============================================

function getDB() {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dir = dirname(DB_SQLITE_FILE);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);

    $isNew = !file_exists(DB_SQLITE_FILE);

    try {
        $pdo = new PDO('sqlite:' . DB_SQLITE_FILE);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // Enable WAL mode for high performance and concurrency
        $pdo->exec('PRAGMA journal_mode = WAL;');

        if ($isNew) {
            initDatabaseSchema($pdo);
            migrateLegacyJsonDatabase($pdo);
        } else {
            ensureSchemaUpgrades($pdo);
        }
    } catch (PDOException $e) {
        logLine(AUTH_LOG_FILE, "DB CONNECTION ERROR: " . $e->getMessage());
        die('Database connection error');
    }

    return $pdo;
}

function initDatabaseSchema($pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id TEXT PRIMARY KEY,
            roblox_id TEXT,
            roblox_name TEXT,
            discord_tag TEXT,
            web_user TEXT UNIQUE,
            web_pass TEXT,
            hwid TEXT,
            expiry INTEGER,
            logins INTEGER DEFAULT 0,
            last_login INTEGER,
            last_ip TEXT,
            created_at INTEGER
        );

        CREATE TABLE IF NOT EXISTS keys (
            key_code TEXT PRIMARY KEY,
            used INTEGER DEFAULT 0,
            used_by TEXT,
            duration_days INTEGER,
            created_at INTEGER
        );

        CREATE TABLE IF NOT EXISTS blacklist (
            value TEXT PRIMARY KEY,
            type TEXT DEFAULT 'hwid',
            reason TEXT,
            created_at INTEGER
        );

        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'admin',
            created_at INTEGER NOT NULL,
            last_login INTEGER,
            last_ip TEXT
        );

        CREATE TABLE IF NOT EXISTS admin_audit_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            admin_id INTEGER NOT NULL,
            admin_username TEXT NOT NULL,
            action TEXT NOT NULL,
            target TEXT,
            details TEXT,
            ip TEXT,
            created_at INTEGER NOT NULL
        );

        CREATE TABLE IF NOT EXISTS failed_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL,
            subject TEXT NOT NULL,
            ip TEXT,
            created_at INTEGER NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_users_hwid ON users(hwid);
        CREATE INDEX IF NOT EXISTS idx_users_web_user ON users(web_user);
        CREATE INDEX IF NOT EXISTS idx_users_expiry ON users(expiry);
        CREATE INDEX IF NOT EXISTS idx_users_last_login ON users(last_login);
        CREATE INDEX IF NOT EXISTS idx_keys_used ON keys(used);
        CREATE INDEX IF NOT EXISTS idx_keys_used_by ON keys(used_by);
        CREATE INDEX IF NOT EXISTS idx_audit_created ON admin_audit_log(created_at);
        CREATE INDEX IF NOT EXISTS idx_failed_subject ON failed_attempts(kind, subject, created_at);
    ");
}

function ensureSchemaUpgrades($pdo) {
    $tables = [];
    $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'");
    while ($row = $stmt->fetch()) {
        $tables[$row['name']] = true;
    }

    $needed = ['admins', 'admin_audit_log', 'failed_attempts'];
    foreach ($needed as $t) {
        if (!isset($tables[$t])) {
            initDatabaseSchema($pdo);
            return;
        }
    }
}

function migrateLegacyJsonDatabase($pdo) {
    if (!file_exists(LEGACY_DB_JSON_FILE)) return;

    $jsonContent = @file_get_contents(LEGACY_DB_JSON_FILE);
    if (!$jsonContent) return;

    $data = json_decode($jsonContent, true);
    if (!is_array($data)) return;

    $pdo->beginTransaction();

    try {
        if (!empty($data['users']) && is_array($data['users'])) {
            $stmt = $pdo->prepare("
                INSERT OR IGNORE INTO users (id, roblox_id, roblox_name, discord_tag, web_user, web_pass, hwid, expiry, logins, last_login, last_ip, created_at)
                VALUES (:id, :roblox_id, :roblox_name, :discord_tag, :web_user, :web_pass, :hwid, :expiry, :logins, :last_login, :last_ip, :created_at)
            ");
            foreach ($data['users'] as $uid => $u) {
                $stmt->execute([
                    ':id' => (string)$uid,
                    ':roblox_id' => (string)($u['robloxId'] ?? $uid),
                    ':roblox_name' => $u['robloxName'] ?? null,
                    ':discord_tag' => $u['discordTag'] ?? null,
                    ':web_user' => $u['webUser'] ?? null,
                    ':web_pass' => $u['webPass'] ?? null,
                    ':hwid' => $u['hwid'] ?? null,
                    ':expiry' => (int)($u['expiry'] ?? 0),
                    ':logins' => (int)($u['logins'] ?? 0),
                    ':last_login' => (int)($u['lastLogin'] ?? 0),
                    ':last_ip' => $u['lastIP'] ?? null,
                    ':created_at' => (int)($u['createdAt'] ?? time() * 1000)
                ]);
            }
        }

        if (!empty($data['keys']) && is_array($data['keys'])) {
            $stmtKey = $pdo->prepare("
                INSERT OR IGNORE INTO keys (key_code, used, used_by, duration_days, created_at)
                VALUES (:key_code, :used, :used_by, :duration_days, :created_at)
            ");
            foreach ($data['keys'] as $k => $kd) {
                $stmtKey->execute([
                    ':key_code' => (string)$k,
                    ':used' => !empty($kd['used']) ? 1 : 0,
                    ':used_by' => $kd['usedBy'] ?? null,
                    ':duration_days' => (int)($kd['durationDays'] ?? 30),
                    ':created_at' => (int)($kd['createdAt'] ?? time() * 1000)
                ]);
            }
        }

        if (!empty($data['blacklist']) && is_array($data['blacklist'])) {
            $stmtBl = $pdo->prepare("
                INSERT OR IGNORE INTO blacklist (value, type, created_at)
                VALUES (:value, 'hwid_or_ip', :created_at)
            ");
            foreach ($data['blacklist'] as $blItem) {
                $stmtBl->execute([
                    ':value' => (string)$blItem,
                    ':created_at' => time() * 1000
                ]);
            }
        }

        $pdo->commit();
        @rename(LEGACY_DB_JSON_FILE, LEGACY_DB_JSON_FILE . '.bak');
    } catch (Exception $e) {
        $pdo->rollBack();
        logLine(AUTH_LOG_FILE, "MIGRATION ERROR: " . $e->getMessage());
    }
}

function loadDB() {
    $db = getDB();

    $users = [];
    $stmt = $db->query("SELECT * FROM users");
    while ($row = $stmt->fetch()) {
        $uid = $row['id'];
        $users[$uid] = [
            'robloxId' => $row['roblox_id'],
            'robloxName' => $row['roblox_name'],
            'discordTag' => $row['discord_tag'],
            'webUser' => $row['web_user'],
            'webPass' => $row['web_pass'],
            'hwid' => $row['hwid'],
            'expiry' => (int)$row['expiry'],
            'logins' => (int)$row['logins'],
            'lastLogin' => (int)$row['last_login'],
            'lastIP' => $row['last_ip'],
            'createdAt' => (int)$row['created_at'],
        ];
    }

    $keys = [];
    $stmtKey = $db->query("SELECT * FROM keys");
    while ($row = $stmtKey->fetch()) {
        $k = $row['key_code'];
        $keys[$k] = [
            'used' => (bool)$row['used'],
            'usedBy' => $row['used_by'],
            'durationDays' => (int)$row['duration_days'],
            'createdAt' => (int)$row['created_at'],
        ];
    }

    $blacklist = [];
    $stmtBl = $db->query("SELECT value FROM blacklist");
    while ($row = $stmtBl->fetch()) {
        $blacklist[] = $row['value'];
    }

    return [
        'users' => $users,
        'keys' => $keys,
        'blacklist' => $blacklist,
    ];
}

function saveDB($data) {
    $db = getDB();
    $db->beginTransaction();
    try {
        if (isset($data['users']) && is_array($data['users'])) {
            $stmt = $db->prepare("
                INSERT INTO users (id, roblox_id, roblox_name, discord_tag, web_user, web_pass, hwid, expiry, logins, last_login, last_ip, created_at)
                VALUES (:id, :roblox_id, :roblox_name, :discord_tag, :web_user, :web_pass, :hwid, :expiry, :logins, :last_login, :last_ip, :created_at)
                ON CONFLICT(id) DO UPDATE SET
                    roblox_id = excluded.roblox_id,
                    roblox_name = excluded.roblox_name,
                    discord_tag = excluded.discord_tag,
                    web_user = excluded.web_user,
                    web_pass = excluded.web_pass,
                    hwid = excluded.hwid,
                    expiry = excluded.expiry,
                    logins = excluded.logins,
                    last_login = excluded.last_login,
                    last_ip = excluded.last_ip;
            ");
            foreach ($data['users'] as $uid => $u) {
                $stmt->execute([
                    ':id' => (string)$uid,
                    ':roblox_id' => (string)($u['robloxId'] ?? $uid),
                    ':roblox_name' => $u['robloxName'] ?? null,
                    ':discord_tag' => $u['discordTag'] ?? null,
                    ':web_user' => $u['webUser'] ?? null,
                    ':web_pass' => $u['webPass'] ?? null,
                    ':hwid' => $u['hwid'] ?? null,
                    ':expiry' => (int)($u['expiry'] ?? 0),
                    ':logins' => (int)($u['logins'] ?? 0),
                    ':last_login' => (int)($u['lastLogin'] ?? 0),
                    ':last_ip' => $u['lastIP'] ?? null,
                    ':created_at' => (int)($u['createdAt'] ?? time() * 1000)
                ]);
            }
        }

        if (isset($data['keys']) && is_array($data['keys'])) {
            $stmtKey = $db->prepare("
                INSERT INTO keys (key_code, used, used_by, duration_days, created_at)
                VALUES (:key_code, :used, :used_by, :duration_days, :created_at)
                ON CONFLICT(key_code) DO UPDATE SET
                    used = excluded.used,
                    used_by = excluded.used_by;
            ");
            foreach ($data['keys'] as $k => $kd) {
                $stmtKey->execute([
                    ':key_code' => (string)$k,
                    ':used' => !empty($kd['used']) ? 1 : 0,
                    ':used_by' => $kd['usedBy'] ?? null,
                    ':duration_days' => (int)($kd['durationDays'] ?? 30),
                    ':created_at' => (int)($kd['createdAt'] ?? time() * 1000)
                ]);
            }
        }

        if (isset($data['blacklist']) && is_array($data['blacklist'])) {
            $stmtBl = $db->prepare("
                INSERT INTO blacklist (value, type, created_at)
                VALUES (:value, 'hwid_or_ip', :created_at)
                ON CONFLICT(value) DO NOTHING;
            ");
            foreach ($data['blacklist'] as $blItem) {
                $stmtBl->execute([
                    ':value' => (string)$blItem,
                    ':created_at' => time() * 1000
                ]);
            }
        }

        $db->commit();
        return true;
    } catch (Exception $e) {
        $db->rollBack();
        logLine(AUTH_LOG_FILE, "saveDB ERROR: " . $e->getMessage());
        return false;
    }
}

// ============================================
// DISCORD WEBHOOK
// ============================================
function sendWebhook($title, $fields, $color = 16711680) {
    if (!file_exists(WEBHOOK_FILE)) return;
    $url = trim(file_get_contents(WEBHOOK_FILE));
    if (!$url) return;

    $embedFields = [];
    foreach ($fields as $name => $value) {
        $embedFields[] = ['name' => $name, 'value' => (string)$value, 'inline' => true];
    }

    $data = json_encode(['embeds' => [[
        'title' => $title,
        'color' => $color,
        'fields' => $embedFields,
        'timestamp' => date('c'),
    ]]]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $data,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 3,
    ]);
    @curl_exec($ch);
    curl_close($ch);
}

function logLine($file, $line) {
    $dir = dirname($file);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    @file_put_contents($file, date('Y-m-d H:i:s') . " | $line\n", FILE_APPEND | LOCK_EX);
}

<?php
require_once __DIR__ . '/config.php';

header('Content-Type: text/plain');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');

// ============================================
// PARAMETRELER
// ============================================

$key = $_GET['key'] ?? null;
$discordId = $_GET['id'] ?? null;
$hwid = $_GET['hwid'] ?? null;
$robloxId = $_GET['rid'] ?? null;
$robloxName = $_GET['rname'] ?? null;

// ============================================
// USER-AGENT KONTROLU
// ============================================

$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$blocked = ['Mozilla','Chrome','Safari','Edge','Firefox','Opera','Trident','Gecko','WebKit','curl','wget','PostmanRuntime','HTTPie','insomnia'];
foreach ($blocked as $b) {
    if (stripos($ua, $b) !== false) {
        die('error("Access denied")');
    }
}
if (strlen($ua) > 200) die('error("Access denied")');

// ============================================
// TEMEL PARAMETRE DOGRULAMA
// ============================================

if (!$hwid || strlen($hwid) < 5 || !$robloxId || !$robloxName) {
    die('error("Invalid request")');
}

if (!$key && !$discordId) {
    die('error("No credentials")');
}

// Sanitize
$hwid = preg_replace('/[^a-zA-Z0-9\-_]/', '', $hwid);
$robloxId = preg_replace('/[^0-9]/', '', $robloxId);
$robloxName = preg_replace('/[^a-zA-Z0-9_]/', '', $robloxName);
if ($key) $key = preg_replace('/[^a-zA-Z0-9\-]/', '', $key);
if ($discordId) $discordId = preg_replace('/[^0-9]/', '', $discordId);

// ============================================
// RATE LIMITING
// ============================================

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateFile = '/tmp/2t1_rl_' . md5($ip) . '.json';
$rateData = file_exists($rateFile) ? json_decode(file_get_contents($rateFile), true) : null;

if (!$rateData || $rateData['reset'] < time()) {
    $rateData = ['count' => 0, 'reset' => time() + 60];
}

if ($rateData['count'] >= 15) {
    die('error("Rate limited")');
}

$rateData['count']++;
@file_put_contents($rateFile, json_encode($rateData));

// ============================================
// ============================================
// DATABASE YUKLE & BLACKLIST KONTROLU
// ============================================

$pdo = getDB();

// Blacklist kontrolu
$blStmt = $pdo->prepare("SELECT COUNT(*) FROM blacklist WHERE value = :hwid OR value = :ip");
$blStmt->execute([':hwid' => $hwid, ':ip' => $ip]);
if ((int)$blStmt->fetchColumn() > 0) {
    logLine(AUTH_LOG_FILE, "BLACKLISTED | HWID: $hwid | User: " . ($discordId ?? $key) . " | IP: $ip");
    die('error("Access denied")');
}

// ============================================
// KULLANICI BUL (Key veya Discord ID ile)
// ============================================

$userId = null;
$user = null;

if ($key) {
    $keyStmt = $pdo->prepare("SELECT * FROM keys WHERE key_code = :key LIMIT 1");
    $keyStmt->execute([':key' => $key]);
    $keyData = $keyStmt->fetch();

    if ($keyData) {
        if (!$keyData['used']) {
            die('error("Key not activated")');
        }
        $usedBy = $keyData['used_by'];
        if ($usedBy) {
            $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
            $uStmt->execute([':id' => $usedBy]);
            $user = $uStmt->fetch();
            if ($user) $userId = $user['id'];
        }
    }

    if (!$user) {
        $uStmt = $pdo->prepare("SELECT * FROM users WHERE hwid = :hwid LIMIT 1");
        $uStmt->execute([':hwid' => $hwid]);
        $user = $uStmt->fetch();
        if ($user) $userId = $user['id'];
    }

    if (!$user) {
        die('error("Invalid key")');
    }

} elseif ($discordId) {
    $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
    $uStmt->execute([':id' => $discordId]);
    $user = $uStmt->fetch();

    if (!$user) {
        die('error("User not found")');
    }
    $userId = $user['id'];
}

if (!$user) {
    die('error("Authentication failed")');
}

// ============================================
// EXPIRY KONTROLU
// ============================================

if ((int)$user['expiry'] < (time() * 1000)) {
    die('error("License expired")');
}

// ============================================
// HWID KONTROLU
// ============================================

if ($user['hwid'] && $user['hwid'] !== $hwid) {
    logLine(AUTH_LOG_FILE, "HWID_MISMATCH | HWID: $hwid | User: $userId | IP: $ip");
    sendWebhook('🚨 HWID_MISMATCH', ['HWID' => substr($hwid, 0, 25), 'User' => $userId, 'IP' => $ip]);
    die('error("HWID mismatch")');
}

// Ilk kullanim - bilgileri kaydet & Login guncelle
$newHwid = $user['hwid'] ? $user['hwid'] : $hwid;
$newRobloxId = $user['roblox_id'] ? $user['roblox_id'] : $robloxId;
$newRobloxName = $user['roblox_name'] ? $user['roblox_name'] : $robloxName;
$newLogins = (int)($user['logins'] ?? 0) + 1;
$nowMs = time() * 1000;

$upUserStmt = $pdo->prepare("
    UPDATE users SET 
        hwid = :hwid,
        roblox_id = :roblox_id,
        roblox_name = :roblox_name,
        logins = :logins,
        last_login = :last_login,
        last_ip = :last_ip
    WHERE id = :id
");
$upUserStmt->execute([
    ':hwid' => $newHwid,
    ':roblox_id' => $newRobloxId,
    ':roblox_name' => $newRobloxName,
    ':logins' => $newLogins,
    ':last_login' => $nowMs,
    ':last_ip' => $ip,
    ':id' => $userId
]);

// ============================================
// SCRIPT YUKLE
// ============================================

if (!file_exists(SCRIPT_FILE)) {
    die('error("Script unavailable")');
}

$rawScript = file_get_contents(SCRIPT_FILE);

// ============================================
// POLYMORPHIC OBFUSCATION (4-Layer Engine)
// ============================================

require_once __DIR__ . '/obfuscation.php';
$obfuscator = new LuaObfuscator();
echo $obfuscator->obfuscate($rawScript);


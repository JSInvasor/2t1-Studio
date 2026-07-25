<?php
require_once 'config.php';

header('Content-Type: text/plain');
header('Cache-Control: no-cache, no-store, must-revalidate');

$hwid = $_GET['hwid'] ?? null;

if (!$hwid || strlen($hwid) < 5) {
    die('invalid');
}

// User-Agent kontrolÃ¼
$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
if (strlen($ua) > 150 || strpos($ua, 'Mozilla') !== false || strpos($ua, 'Chrome') !== false) {
    die('invalid');
}

$pdo = getDB();
$stmt = $pdo->prepare("SELECT expiry FROM users WHERE hwid = :hwid LIMIT 1");
$stmt->execute([':hwid' => $hwid]);
$row = $stmt->fetch();

if ($row) {
    if ((int)$row['expiry'] > (time() * 1000)) {
        die('valid');
    } else {
        die('expired');
    }
}

die('invalid');

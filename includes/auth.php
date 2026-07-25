<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/session.php';

function isLoggedIn() {
    return session_status() === PHP_SESSION_ACTIVE
        && !empty($_SESSION['user_id']);
}

function requireLogin() {
    startSession('EPS_USER_SID');
    if (!isLoggedIn()) {
        header('Location: /');
        exit;
    }

    $userId = $_SESSION['user_id'];
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();

    if (!$row) {
        destroySession();
        header('Location: /');
        exit;
    }

    if ((int)$row['expiry'] < (time() * 1000)) {
        destroySession();
        header('Location: /?error=expired');
        exit;
    }

    return [
        'id' => $row['id'],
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

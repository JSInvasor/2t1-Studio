<?php
// ============================================================
// ADMIN AUTHENTICATION & AUDIT
// Separate session key from user auth (both can coexist).
// ============================================================

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/session.php';

function isAdmin() {
    return session_status() === PHP_SESSION_ACTIVE
        && !empty($_SESSION['admin_id']);
}

function requireAdmin() {
    startSession('EPS_ADMIN_SID');
    if (!isAdmin()) {
        header('Location: /admin/');
        exit;
    }
    $adminId = (int)$_SESSION['admin_id'];
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT id, username, role, created_at, last_login FROM admins WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $adminId]);
    $row = $stmt->fetch();
    if (!$row) {
        destroySession();
        header('Location: /admin/');
        exit;
    }
    return $row;
}

function getCurrentAdmin() {
    if (!isAdmin()) return null;
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT id, username, role FROM admins WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => (int)$_SESSION['admin_id']]);
    return $stmt->fetch() ?: null;
}

function verifyAdminLogin($username, $password) {
    $pdo = getDB();
    $stmt = $pdo->prepare("SELECT id, username, password_hash FROM admins WHERE username = :u LIMIT 1");
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();

    $dummy = '$2y$10$abcdefghijklmnopqrstuu4LlPq/H0NfXV.YbP.7Vhz.a7dxRxDe';
    $hash = $row ? $row['password_hash'] : $dummy;

    if (password_verify($password, $hash) && $row) {
        return $row;
    }
    return null;
}

function auditLog($action, $target = null, $details = null) {
    $admin = getCurrentAdmin();
    if (!$admin) return;
    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO admin_audit_log (admin_id, admin_username, action, target, details, ip, created_at)
        VALUES (:aid, :au, :act, :tgt, :det, :ip, :ts)
    ");
    $stmt->execute([
        ':aid' => (int)$admin['id'],
        ':au'  => $admin['username'],
        ':act' => $action,
        ':tgt' => $target !== null ? (string)$target : null,
        ':det' => $details !== null ? (is_string($details) ? $details : json_encode($details)) : null,
        ':ip'  => $_SERVER['REMOTE_ADDR'] ?? null,
        ':ts'  => time(),
    ]);
}

function createAdmin($username, $password, $role = 'admin') {
    $pdo = getDB();
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("
        INSERT INTO admins (username, password_hash, role, created_at)
        VALUES (:u, :p, :r, :ts)
    ");
    $stmt->execute([
        ':u' => $username,
        ':p' => $hash,
        ':r' => $role,
        ':ts' => time(),
    ]);
    return (int)$pdo->lastInsertId();
}

function adminCount() {
    $pdo = getDB();
    return (int)$pdo->query("SELECT COUNT(*) FROM admins")->fetchColumn();
}

function logFailedLogin($kind, $subject) {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        INSERT INTO failed_attempts (kind, subject, ip, created_at)
        VALUES (:k, :s, :ip, :ts)
    ");
    $stmt->execute([
        ':k' => $kind,
        ':s' => (string)$subject,
        ':ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        ':ts' => time(),
    ]);
}

function failedAttemptsCount($kind, $subject, $windowSeconds = 300) {
    $pdo = getDB();
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM failed_attempts
        WHERE kind = :k AND subject = :s AND created_at > :since
    ");
    $stmt->execute([
        ':k' => $kind,
        ':s' => (string)$subject,
        ':since' => time() - $windowSeconds,
    ]);
    return (int)$stmt->fetchColumn();
}

function clearFailedAttempts($kind, $subject) {
    $pdo = getDB();
    $stmt = $pdo->prepare("DELETE FROM failed_attempts WHERE kind = :k AND subject = :s");
    $stmt->execute([':k' => $kind, ':s' => (string)$subject]);
}

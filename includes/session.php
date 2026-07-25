<?php
// ============================================================
// SESSION BOOTSTRAP
// Hardened session start with secure cookie params, fingerprint,
// and separate cookie names for user vs admin panels.
// Only called when a session is actually needed (not for API endpoints).
// ============================================================

if (!defined('SESSION_INCLUDED')) {
    define('SESSION_INCLUDED', true);
}

function startSession($name = 'EPS_SESSID') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
           || ($_SERVER['SERVER_PORT'] ?? '') == 443;

    session_name($name);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_start();

    $fp = sessionFingerprint();
    if (!isset($_SESSION['_fp'])) {
        $_SESSION['_fp'] = $fp;
    } elseif (!hash_equals($_SESSION['_fp'], $fp)) {
        session_unset();
        session_destroy();
        session_start();
        $_SESSION['_fp'] = $fp;
    }

    if (!isset($_SESSION['_created'])) {
        $_SESSION['_created'] = time();
    } elseif (time() - $_SESSION['_created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
    }
}

function sessionFingerprint() {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $ipClass = ipClass($_SERVER['REMOTE_ADDR'] ?? '');
    return hash('sha256', $ua . '|' . $ipClass);
}

function ipClass($ip) {
    if (strpos($ip, ':') !== false) {
        $parts = explode(':', $ip);
        return implode(':', array_slice($parts, 0, 4));
    }
    $parts = explode('.', $ip);
    return count($parts) === 4 ? "$parts[0].$parts[1].$parts[2]" : $ip;
}

function loginSession($userId) {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['_created'] = time();
    $_SESSION['_fp'] = sessionFingerprint();
}

function loginAdminSession($adminId) {
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['_created'] = time();
    $_SESSION['_fp'] = sessionFingerprint();
}

function destroySession() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        session_destroy();
    }
}

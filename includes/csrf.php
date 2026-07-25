<?php
// ============================================================
// CSRF PROTECTION
// Per-session token, constant-time verify.
// Usage:
//   In form: <?= csrfField() ?>
//   In handler: requireCsrf();  (throws 403 on failure)
// ============================================================

function csrfToken() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrfField() {
    $t = csrfToken();
    return '<input type="hidden" name="_csrf" value="' . htmlspecialchars($t, ENT_QUOTES) . '">';
}

function verifyCsrf($token) {
    if (session_status() !== PHP_SESSION_ACTIVE) return false;
    if (empty($_SESSION['_csrf']) || !is_string($token)) return false;
    return hash_equals($_SESSION['_csrf'], $token);
}

function requireCsrf() {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'POST' && $method !== 'DELETE' && $method !== 'PUT') return;

    $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!verifyCsrf($token)) {
        http_response_code(403);
        header('Content-Type: text/plain');
        die('CSRF token invalid or missing.');
    }
}

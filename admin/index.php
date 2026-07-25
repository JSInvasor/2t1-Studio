<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/rate_limit.php';
require_once __DIR__ . '/../includes/admin_auth.php';

startSession('EPS_ADMIN_SID');
sendSecurityHeaders();

if (isAdmin()) {
    header('Location: /admin/dashboard.php');
    exit;
}

$error = '';
$success = '';
$isSetup = adminCount() === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    if ($isSetup) {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm'] ?? '';

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username)) {
            $error = 'Username must be 3-32 chars: letters, digits, . _ -';
        } elseif (strlen($password) < 10) {
            $error = 'Password must be at least 10 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $newId = createAdmin($username, $password, 'owner');
            loginAdminSession($newId);
            logLine(AUTH_LOG_FILE, "ADMIN_BOOTSTRAP | $username | IP: $ip");
            header('Location: /admin/dashboard.php');
            exit;
        }
    } else {
        if (!rateLimitAllow('admin_login:' . $ip, 8, 300)) {
            $error = 'Too many attempts. Please wait a few minutes.';
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';

            if (failedAttemptsCount('admin_login', strtolower($username), 900) >= 6) {
                $error = 'Account temporarily locked. Try again later.';
            } elseif ($username && $password) {
                $row = verifyAdminLogin($username, $password);
                if ($row) {
                    clearFailedAttempts('admin_login', strtolower($username));
                    $upStmt = getDB()->prepare("UPDATE admins SET last_login = :ts, last_ip = :ip WHERE id = :id");
                    $upStmt->execute([':ts' => time(), ':ip' => $ip, ':id' => (int)$row['id']]);
                    loginAdminSession((int)$row['id']);
                    logLine(AUTH_LOG_FILE, "ADMIN_LOGIN | {$row['username']} | IP: $ip");
                    header('Location: /admin/dashboard.php');
                    exit;
                } else {
                    logFailedLogin('admin_login', strtolower($username));
                    logLine(AUTH_LOG_FILE, "ADMIN_LOGIN_FAIL | $username | IP: $ip");
                    $error = 'Invalid credentials.';
                }
            } else {
                $error = 'Please fill all fields.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Epsilon Admin — <?= $isSetup ? 'Setup' : 'Sign In' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --accent: #1f2340;
            --accent-light: #2a3158;
            --accent-glow: #3d4a7a;
            --bg-primary: #08090c;
            --bg-card: #111318;
            --bg-input: #0a0b10;
            --border: #1a1c24;
            --text-primary: #e8e9ed;
            --text-secondary: #6b6f80;
            --text-muted: #3d4050;
            --error: #e04058;
            --success: #38c97a;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            min-height: 100vh;
            background: var(--bg-primary);
            font-family: 'Outfit', sans-serif;
            color: var(--text-primary);
            display: flex; align-items: center; justify-content: center;
        }
        .card {
            width: 400px; max-width: calc(100% - 32px);
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.4);
        }
        .brand {
            display: flex; align-items: center; gap: 12px;
            margin-bottom: 24px;
        }
        .brand-mark {
            width: 40px; height: 40px; border-radius: 10px;
            background: linear-gradient(135deg, var(--accent), var(--accent-glow));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Space Mono', monospace; font-weight: 700; color: #fff;
        }
        .brand-name {
            font-family: 'Space Mono', monospace;
            font-size: 16px; font-weight: 700; letter-spacing: 2px;
        }
        .brand-sub {
            font-size: 10px; color: var(--text-muted);
            text-transform: uppercase; letter-spacing: 1.5px;
        }
        h1 { font-size: 20px; margin-bottom: 8px; }
        .subtitle { font-size: 13px; color: var(--text-secondary); margin-bottom: 24px; }
        .field { margin-bottom: 14px; }
        .field label {
            display: block; font-size: 10px; font-weight: 500;
            color: var(--text-muted); text-transform: uppercase;
            letter-spacing: 1.5px; margin-bottom: 6px;
        }
        .field input {
            width: 100%; background: var(--bg-input);
            border: 1px solid var(--border);
            padding: 12px 14px; border-radius: 10px;
            color: var(--text-primary);
            font-family: 'Outfit', sans-serif;
            font-size: 13px; outline: none;
        }
        .field input:focus { border-color: var(--accent-glow); }
        .btn {
            width: 100%; padding: 12px;
            background: linear-gradient(135deg, var(--accent), var(--accent-light));
            border: 1px solid var(--accent-glow);
            border-radius: 10px; color: #fff;
            font-family: 'Outfit', sans-serif; font-size: 13px;
            font-weight: 600; cursor: pointer; margin-top: 8px;
        }
        .btn:hover { background: linear-gradient(135deg, var(--accent-light), var(--accent-glow)); }
        .msg {
            padding: 10px 14px; border-radius: 8px;
            font-size: 12px; margin-bottom: 14px;
            display: flex; align-items: center; gap: 8px;
        }
        .msg-error { background: rgba(224,64,88,0.08); border: 1px solid rgba(224,64,88,0.15); color: var(--error); }
        .msg-info { background: rgba(232,163,60,0.08); border: 1px solid rgba(232,163,60,0.15); color: #e8a33c; }
        .setup-hint {
            font-size: 11px; color: var(--text-muted);
            text-align: center; margin-top: 14px;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">
            <div class="brand-mark">E</div>
            <div>
                <div class="brand-name">EPSILON</div>
                <div class="brand-sub">Admin Panel</div>
            </div>
        </div>

        <?php if ($isSetup): ?>
            <h1>Initial Setup</h1>
            <p class="subtitle">No admins exist yet. Create the owner account to continue.</p>
            <div class="msg msg-info"><i class="fa-solid fa-triangle-exclamation"></i> This screen is only visible until the first admin is created.</div>
        <?php else: ?>
            <h1>Admin Sign In</h1>
            <p class="subtitle">Restricted access. All actions are audited.</p>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="msg msg-error"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <?= csrfField() ?>
            <div class="field">
                <label>Username</label>
                <input type="text" name="username" required autocomplete="username" autofocus>
            </div>
            <div class="field">
                <label>Password</label>
                <input type="password" name="password" required autocomplete="<?= $isSetup ? 'new-password' : 'current-password' ?>">
            </div>
            <?php if ($isSetup): ?>
                <div class="field">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm" required autocomplete="new-password">
                </div>
            <?php endif; ?>
            <button type="submit" class="btn"><?= $isSetup ? 'Create Owner Account' : 'Sign In' ?></button>
        </form>

        <?php if ($isSetup): ?>
            <div class="setup-hint">Password: min 10 chars. Choose a strong one.</div>
        <?php endif; ?>
    </div>
</body>
</html>

<?php
// ============================================================
// ADMIN PANEL SHARED LAYOUT
// Renders header (opening HTML + sidebar) or footer.
// Usage:
//   $pageTitle = 'Users'; $navActive = 'users';
//   include __DIR__ . '/_layout.php'; renderAdminHeader();
//   ... page content ...
//   renderAdminFooter();
// ============================================================

if (!function_exists('renderAdminHeader')) {

function adminNavItems() {
    return [
        'dashboard' => ['label' => 'Dashboard', 'icon' => 'fa-gauge-high', 'href' => '/admin/dashboard.php'],
        'users'     => ['label' => 'Users',     'icon' => 'fa-users',      'href' => '/admin/users.php'],
        'keys'      => ['label' => 'Keys',      'icon' => 'fa-key',        'href' => '/admin/keys.php'],
        'blacklist' => ['label' => 'Blacklist', 'icon' => 'fa-ban',        'href' => '/admin/blacklist.php'],
        'logs'      => ['label' => 'Logs',      'icon' => 'fa-file-lines', 'href' => '/admin/logs.php'],
        'audit'     => ['label' => 'Audit',     'icon' => 'fa-clipboard-list', 'href' => '/admin/audit.php'],
    ];
}

function renderAdminHeader($title, $active, $admin) {
    $items = adminNavItems();
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Epsilon Admin — <?= htmlspecialchars($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --accent: #1f2340;
            --accent-light: #2a3158;
            --accent-glow: #3d4a7a;
            --accent-bright: #5a6aaa;
            --bg-primary: #08090c;
            --bg-secondary: #0d0f14;
            --bg-card: #111318;
            --bg-input: #0a0b10;
            --border: #1a1c24;
            --border-hover: #252836;
            --text-primary: #e8e9ed;
            --text-secondary: #6b6f80;
            --text-muted: #3d4050;
            --error: #e04058;
            --success: #38c97a;
            --warning: #e8a33c;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            min-height: 100vh;
            background: var(--bg-primary);
            font-family: 'Outfit', sans-serif;
            color: var(--text-primary);
            display: flex;
        }
        a { color: inherit; text-decoration: none; }

        .sidebar {
            width: 240px;
            background: var(--bg-secondary);
            border-right: 1px solid var(--border);
            padding: 24px 16px;
            display: flex;
            flex-direction: column;
            gap: 4px;
            position: sticky;
            top: 0;
            height: 100vh;
        }
        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0 12px 20px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 16px;
        }
        .sidebar-brand-mark {
            width: 32px; height: 32px; border-radius: 8px;
            background: linear-gradient(135deg, var(--accent), var(--accent-glow));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Space Mono', monospace; font-weight: 700; color: #fff;
        }
        .sidebar-brand-name {
            font-family: 'Space Mono', monospace;
            font-size: 13px; font-weight: 700; letter-spacing: 2px;
        }
        .sidebar-brand-sub {
            font-size: 10px; color: var(--text-muted);
            text-transform: uppercase; letter-spacing: 1.5px;
        }
        .sidenav-item {
            display: flex; align-items: center; gap: 12px;
            padding: 10px 14px; border-radius: 8px;
            color: var(--text-secondary); font-size: 13px;
            transition: all 0.2s;
        }
        .sidenav-item:hover {
            background: var(--bg-card); color: var(--text-primary);
        }
        .sidenav-item.active {
            background: rgba(31,35,64,0.4);
            color: var(--text-primary);
            border: 1px solid var(--accent-glow);
        }
        .sidenav-item i { width: 16px; text-align: center; color: var(--accent-bright); }
        .sidebar-bottom { margin-top: auto; padding-top: 16px; border-top: 1px solid var(--border); }
        .sidebar-me {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 12px; font-size: 12px; color: var(--text-secondary);
        }
        .sidebar-me i { color: var(--accent-glow); }
        .sidebar-logout {
            display: flex; align-items: center; gap: 8px;
            padding: 10px 14px; border-radius: 8px;
            color: var(--error); font-size: 12px; margin-top: 4px;
            border: 1px solid rgba(224,64,88,0.15); background: transparent;
        }
        .sidebar-logout:hover { background: rgba(224,64,88,0.08); }

        .main {
            flex: 1;
            padding: 32px 40px 60px;
            overflow-x: hidden;
        }
        .page-header {
            display: flex; justify-content: space-between; align-items: center;
            padding-bottom: 20px; border-bottom: 1px solid var(--border);
            margin-bottom: 24px;
        }
        .page-title { font-size: 22px; font-weight: 600; letter-spacing: -0.3px; }
        .page-sub { font-size: 12px; color: var(--text-muted); margin-top: 4px; }

        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 16px;
        }
        .card-header {
            display: flex; align-items: center; gap: 10px;
            padding-bottom: 14px; margin-bottom: 14px;
            border-bottom: 1px solid var(--border);
        }
        .card-header i { color: var(--accent-glow); }
        .card-title { font-size: 13px; font-weight: 600; letter-spacing: 0.5px; }

        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th {
            text-align: left; padding: 12px 14px;
            font-weight: 500; color: var(--text-muted);
            font-size: 11px; text-transform: uppercase; letter-spacing: 1.5px;
            border-bottom: 1px solid var(--border);
        }
        td { padding: 12px 14px; border-bottom: 1px solid var(--border); vertical-align: middle; }
        tr:last-child td { border-bottom: none; }
        tr:hover td { background: rgba(31,35,64,0.08); }

        .mono { font-family: 'Space Mono', monospace; font-size: 12px; }
        .muted { color: var(--text-muted); }
        .pill {
            display: inline-block; padding: 3px 10px; border-radius: 10px;
            font-size: 10px; font-weight: 600; letter-spacing: 0.5px;
        }
        .pill-green { background: rgba(56,201,122,0.12); color: var(--success); }
        .pill-red { background: rgba(224,64,88,0.12); color: var(--error); }
        .pill-warn { background: rgba(232,163,60,0.12); color: var(--warning); }
        .pill-blue { background: rgba(61,74,122,0.15); color: var(--accent-bright); }

        input[type=text], input[type=password], input[type=number], input[type=search], select, textarea {
            background: var(--bg-input);
            border: 1px solid var(--border);
            padding: 10px 12px;
            border-radius: 8px;
            color: var(--text-primary);
            font-family: 'Outfit', sans-serif;
            font-size: 13px;
            outline: none;
            transition: border-color 0.2s;
        }
        input:focus, select:focus, textarea:focus { border-color: var(--accent-glow); }
        input::placeholder, textarea::placeholder { color: var(--text-muted); }

        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 9px 16px; border-radius: 8px;
            font-family: 'Outfit', sans-serif;
            font-size: 12px; font-weight: 600;
            cursor: pointer; border: none; text-decoration: none;
            transition: all 0.2s;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--accent), var(--accent-light));
            border: 1px solid var(--accent-glow);
            color: #fff;
        }
        .btn-primary:hover { background: linear-gradient(135deg, var(--accent-light), var(--accent-glow)); }
        .btn-danger {
            background: transparent;
            border: 1px solid rgba(224,64,88,0.3);
            color: var(--error);
        }
        .btn-danger:hover { background: rgba(224,64,88,0.08); }
        .btn-ghost {
            background: transparent; border: 1px solid var(--border);
            color: var(--text-secondary);
        }
        .btn-ghost:hover { color: var(--text-primary); border-color: var(--border-hover); }
        .btn-sm { padding: 6px 10px; font-size: 11px; }

        .msg {
            padding: 12px 16px; border-radius: 8px;
            font-size: 12px; margin-bottom: 16px;
            display: flex; align-items: center; gap: 10px;
        }
        .msg-success { background: rgba(56,201,122,0.08); border: 1px solid rgba(56,201,122,0.15); color: var(--success); }
        .msg-error { background: rgba(224,64,88,0.08); border: 1px solid rgba(224,64,88,0.15); color: var(--error); }
        .msg-info { background: rgba(61,74,122,0.08); border: 1px solid rgba(61,74,122,0.15); color: var(--accent-bright); }

        .row-actions { display: flex; gap: 6px; }
        .toolbar {
            display: flex; gap: 10px; align-items: center;
            margin-bottom: 16px; flex-wrap: wrap;
        }
        .toolbar-grow { flex: 1; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }
        .stat {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 18px;
        }
        .stat-label {
            font-size: 10px; font-weight: 500; color: var(--text-muted);
            text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 8px;
        }
        .stat-value {
            font-family: 'Space Mono', monospace;
            font-size: 22px; font-weight: 700;
        }
        .stat-value.green { color: var(--success); }
        .stat-value.red { color: var(--error); }
        .stat-value.warn { color: var(--warning); }
        .stat-value.blue { color: var(--accent-bright); }

        .pagination {
            display: flex; gap: 6px; justify-content: center;
            margin-top: 20px;
        }
        .page-btn {
            padding: 6px 12px; border-radius: 6px;
            border: 1px solid var(--border); background: var(--bg-card);
            color: var(--text-secondary); font-size: 12px; text-decoration: none;
        }
        .page-btn:hover { color: var(--text-primary); }
        .page-btn.active { border-color: var(--accent-glow); color: var(--text-primary); }

        @media (max-width: 860px) {
            body { flex-direction: column; }
            .sidebar { width: 100%; height: auto; position: relative; }
            .main { padding: 24px 16px 40px; }
        }
    </style>
</head>
<body>
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="sidebar-brand-mark">E</div>
            <div>
                <div class="sidebar-brand-name">EPSILON</div>
                <div class="sidebar-brand-sub">Admin Panel</div>
            </div>
        </div>
        <?php foreach ($items as $key => $it): ?>
            <a class="sidenav-item <?= $key === $active ? 'active' : '' ?>" href="<?= $it['href'] ?>">
                <i class="fa-solid <?= $it['icon'] ?>"></i>
                <span><?= $it['label'] ?></span>
            </a>
        <?php endforeach; ?>
        <div class="sidebar-bottom">
            <div class="sidebar-me">
                <i class="fa-solid fa-user-shield"></i>
                <span><?= htmlspecialchars($admin['username']) ?><br><span class="muted"><?= htmlspecialchars($admin['role']) ?></span></span>
            </div>
            <a href="/admin/logout.php" class="sidebar-logout">
                <i class="fa-solid fa-arrow-right-from-bracket"></i> Sign Out
            </a>
        </div>
    </aside>
    <main class="main">
    <?php
}

function renderAdminFooter() {
    ?>
    </main>
</body>
</html>
    <?php
}

}

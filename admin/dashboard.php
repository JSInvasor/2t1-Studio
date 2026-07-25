<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';

sendSecurityHeaders();
$admin = requireAdmin();
$pdo = getDB();

$nowMs = time() * 1000;
$day = 24 * 60 * 60;

$totalUsers    = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$activeUsers   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE expiry > $nowMs")->fetchColumn();
$expiringSoon  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE expiry > $nowMs AND expiry < " . ($nowMs + 3 * $day * 1000))->fetchColumn();
$hwidLocked    = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE hwid IS NOT NULL AND hwid != ''")->fetchColumn();
$totalExecs    = (int)$pdo->query("SELECT COALESCE(SUM(logins), 0) FROM users")->fetchColumn();
$keysTotal     = (int)$pdo->query("SELECT COUNT(*) FROM keys")->fetchColumn();
$keysUnused    = (int)$pdo->query("SELECT COUNT(*) FROM keys WHERE used = 0")->fetchColumn();
$blCount       = (int)$pdo->query("SELECT COUNT(*) FROM blacklist")->fetchColumn();

$tamperCount24h = 0;
if (defined('TAMPER_LOG_FILE') && file_exists(TAMPER_LOG_FILE)) {
    $cutoff = date('Y-m-d H:i:s', time() - $day);
    $lines = @file(TAMPER_LOG_FILE, FILE_IGNORE_NEW_LINES);
    if ($lines) {
        foreach ($lines as $l) {
            if (substr($l, 0, 19) >= $cutoff) $tamperCount24h++;
        }
    }
}

$recentUsers = $pdo->query("SELECT id, discord_tag, roblox_name, expiry, last_login FROM users ORDER BY COALESCE(last_login, 0) DESC LIMIT 8")->fetchAll();
$recentAudit = $pdo->query("SELECT admin_username, action, target, created_at FROM admin_audit_log ORDER BY id DESC LIMIT 8")->fetchAll();

require_once __DIR__ . '/_layout.php';
renderAdminHeader('Dashboard', 'dashboard', $admin);
?>

<div class="page-header">
    <div>
        <div class="page-title">Dashboard</div>
        <div class="page-sub">Overview of platform activity</div>
    </div>
    <div class="mono muted"><?= date('D, M d Y H:i') ?></div>
</div>

<div class="stats-grid">
    <div class="stat"><div class="stat-label">Total Users</div><div class="stat-value"><?= $totalUsers ?></div></div>
    <div class="stat"><div class="stat-label">Active</div><div class="stat-value green"><?= $activeUsers ?></div></div>
    <div class="stat"><div class="stat-label">Expiring &lt; 3d</div><div class="stat-value warn"><?= $expiringSoon ?></div></div>
    <div class="stat"><div class="stat-label">HWID Locked</div><div class="stat-value blue"><?= $hwidLocked ?></div></div>
    <div class="stat"><div class="stat-label">Executions</div><div class="stat-value"><?= number_format($totalExecs) ?></div></div>
    <div class="stat"><div class="stat-label">Keys (Unused / Total)</div><div class="stat-value"><?= $keysUnused ?> / <?= $keysTotal ?></div></div>
    <div class="stat"><div class="stat-label">Blacklisted</div><div class="stat-value red"><?= $blCount ?></div></div>
    <div class="stat"><div class="stat-label">Tamper (24h)</div><div class="stat-value <?= $tamperCount24h > 0 ? 'red' : 'muted' ?>"><?= $tamperCount24h ?></div></div>
</div>

<div class="card">
    <div class="card-header">
        <i class="fa-solid fa-clock-rotate-left"></i>
        <div class="card-title">Recent Activity</div>
    </div>
    <?php if (empty($recentUsers)): ?>
        <div class="muted" style="padding: 8px;">No users yet.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Discord</th>
                    <th>Roblox</th>
                    <th>Expiry</th>
                    <th>Last Login</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentUsers as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['discord_tag'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($u['roblox_name'] ?? '—') ?></td>
                        <td>
                            <?php
                            $exp = (int)$u['expiry'];
                            $isActive = $exp > $nowMs;
                            $daysLeft = $isActive ? max(0, floor(($exp - $nowMs) / (86400 * 1000))) : 0;
                            ?>
                            <?php if ($isActive): ?>
                                <span class="pill pill-green"><?= $daysLeft ?>d</span>
                            <?php else: ?>
                                <span class="pill pill-red">expired</span>
                            <?php endif; ?>
                        </td>
                        <td class="mono muted"><?= $u['last_login'] ? date('M d H:i', (int)$u['last_login'] / 1000) : 'never' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header">
        <i class="fa-solid fa-clipboard-list"></i>
        <div class="card-title">Recent Admin Actions</div>
    </div>
    <?php if (empty($recentAudit)): ?>
        <div class="muted" style="padding: 8px;">No admin actions yet.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Admin</th><th>Action</th><th>Target</th><th>When</th></tr>
            </thead>
            <tbody>
                <?php foreach ($recentAudit as $a): ?>
                    <tr>
                        <td><?= htmlspecialchars($a['admin_username']) ?></td>
                        <td><span class="pill pill-blue"><?= htmlspecialchars($a['action']) ?></span></td>
                        <td class="mono muted"><?= htmlspecialchars($a['target'] ?? '—') ?></td>
                        <td class="mono muted"><?= date('M d H:i', (int)$a['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php renderAdminFooter(); ?>

<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';

sendSecurityHeaders();
$admin = requireAdmin();
$pdo = getDB();

$q = trim($_GET['q'] ?? '');
$actionFilter = trim($_GET['action'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$where = '1=1';
$params = [];
if ($q !== '') {
    $where .= " AND (LOWER(admin_username) LIKE :q OR LOWER(target) LIKE :q OR LOWER(details) LIKE :q)";
    $params[':q'] = '%' . strtolower($q) . '%';
}
if ($actionFilter !== '') {
    $where .= " AND action = :a";
    $params[':a'] = $actionFilter;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM admin_audit_log WHERE $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));

$listStmt = $pdo->prepare("
    SELECT * FROM admin_audit_log WHERE $where
    ORDER BY id DESC
    LIMIT $perPage OFFSET $offset
");
$listStmt->execute($params);
$rows = $listStmt->fetchAll();

$actions = $pdo->query("SELECT DISTINCT action FROM admin_audit_log ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/_layout.php';
renderAdminHeader('Audit', 'audit', $admin);
?>

<div class="page-header">
    <div>
        <div class="page-title">Audit Log</div>
        <div class="page-sub"><?= number_format($total) ?> entries</div>
    </div>
</div>

<div class="card">
    <form method="GET" class="toolbar">
        <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search username, target, or details..." class="toolbar-grow" style="min-width: 280px;">
        <select name="action">
            <option value="">All actions</option>
            <?php foreach ($actions as $a): ?>
                <option value="<?= htmlspecialchars($a) ?>" <?= $a === $actionFilter ? 'selected' : '' ?>><?= htmlspecialchars($a) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($q !== '' || $actionFilter !== ''): ?>
            <a href="/admin/audit.php" class="btn btn-ghost btn-sm">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (empty($rows)): ?>
        <div class="muted" style="padding: 24px; text-align: center;">No audit entries.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>When</th>
                    <th>Admin</th>
                    <th>Action</th>
                    <th>Target</th>
                    <th>Details</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="mono muted"><?= date('M d H:i:s', (int)$r['created_at']) ?></td>
                        <td><?= htmlspecialchars($r['admin_username']) ?></td>
                        <td><span class="pill pill-blue"><?= htmlspecialchars($r['action']) ?></span></td>
                        <td class="mono muted"><?= htmlspecialchars($r['target'] ?? '—') ?></td>
                        <td class="muted" style="font-size:11px; max-width:300px; word-break:break-all;"><?= htmlspecialchars($r['details'] ?? '—') ?></td>
                        <td class="mono muted"><?= htmlspecialchars($r['ip'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php
            $window = 5;
            $start = max(1, $page - $window);
            $end = min($totalPages, $page + $window);
            if ($start > 1): ?>
                <a class="page-btn" href="?<?= http_build_query(array_filter(['q' => $q, 'action' => $actionFilter, 'page' => 1])) ?>">1</a>
                <?php if ($start > 2): ?><span class="muted" style="padding: 0 6px;">...</span><?php endif; ?>
            <?php endif; ?>
            <?php for ($p = $start; $p <= $end; $p++): ?>
                <a class="page-btn <?= $p === $page ? 'active' : '' ?>"
                   href="?<?= http_build_query(array_filter(['q' => $q, 'action' => $actionFilter, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($end < $totalPages): ?>
                <?php if ($end < $totalPages - 1): ?><span class="muted" style="padding: 0 6px;">...</span><?php endif; ?>
                <a class="page-btn" href="?<?= http_build_query(array_filter(['q' => $q, 'action' => $actionFilter, 'page' => $totalPages])) ?>"><?= $totalPages ?></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php renderAdminFooter(); ?>

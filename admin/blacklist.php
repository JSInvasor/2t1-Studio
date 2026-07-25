<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';

sendSecurityHeaders();
$admin = requireAdmin();
$pdo = getDB();

$flash = '';
$flashType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add') {
            $value  = trim($_POST['value'] ?? '');
            $type   = in_array($_POST['type'] ?? '', ['hwid','ip','other']) ? $_POST['type'] : 'hwid';
            $reason = trim($_POST['reason'] ?? '');

            if ($value === '') {
                $flash = 'Value required.'; $flashType = 'error';
            } else {
                $ins = $pdo->prepare("
                    INSERT OR REPLACE INTO blacklist (value, type, reason, created_at)
                    VALUES (:v, :t, :r, :ts)
                ");
                $ins->execute([
                    ':v' => $value,
                    ':t' => $type,
                    ':r' => $reason !== '' ? $reason : "Manual by " . $admin['username'],
                    ':ts' => time() * 1000,
                ]);
                auditLog('blacklist.add', $value, ['type' => $type, 'reason' => $reason]);
                $flash = "Added $value to blacklist."; $flashType = 'success';
            }
        } elseif ($action === 'remove') {
            $value = $_POST['value'] ?? '';
            $del = $pdo->prepare("DELETE FROM blacklist WHERE value = :v");
            $del->execute([':v' => $value]);
            auditLog('blacklist.remove', $value);
            $flash = "Removed $value from blacklist."; $flashType = 'success';
        }
    } catch (Exception $e) {
        $flash = 'Action failed: ' . $e->getMessage(); $flashType = 'error';
    }
}

$q = trim($_GET['q'] ?? '');
$typeFilter = $_GET['type'] ?? 'all';

$where = '1=1';
$params = [];
if ($q !== '') {
    $where .= " AND (LOWER(value) LIKE :q OR LOWER(reason) LIKE :q)";
    $params[':q'] = '%' . strtolower($q) . '%';
}
if ($typeFilter !== 'all') {
    $where .= " AND type = :t";
    $params[':t'] = $typeFilter;
}

$stmt = $pdo->prepare("SELECT * FROM blacklist WHERE $where ORDER BY created_at DESC LIMIT 300");
$stmt->execute($params);
$entries = $stmt->fetchAll();

$stats = [
    'total' => (int)$pdo->query("SELECT COUNT(*) FROM blacklist")->fetchColumn(),
    'hwid'  => (int)$pdo->query("SELECT COUNT(*) FROM blacklist WHERE type = 'hwid' OR type = 'hwid_or_ip'")->fetchColumn(),
    'ip'    => (int)$pdo->query("SELECT COUNT(*) FROM blacklist WHERE type = 'ip'")->fetchColumn(),
];

require_once __DIR__ . '/_layout.php';
renderAdminHeader('Blacklist', 'blacklist', $admin);
?>

<div class="page-header">
    <div>
        <div class="page-title">Blacklist</div>
        <div class="page-sub"><?= $stats['total'] ?> total &middot; <?= $stats['hwid'] ?> HWID &middot; <?= $stats['ip'] ?> IP</div>
    </div>
</div>

<?php if ($flash): ?>
    <div class="msg msg-<?= $flashType ?>"><i class="fa-solid fa-<?= $flashType === 'success' ? 'circle-check' : 'circle-exclamation' ?>"></i> <?= htmlspecialchars($flash) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <i class="fa-solid fa-plus"></i>
        <div class="card-title">Add Entry</div>
    </div>
    <form method="POST" class="toolbar">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add">
        <input type="text" name="value" placeholder="HWID, IP address, or other identifier" required class="toolbar-grow" style="min-width: 240px;">
        <select name="type">
            <option value="hwid">HWID</option>
            <option value="ip">IP</option>
            <option value="other">Other</option>
        </select>
        <input type="text" name="reason" placeholder="Reason (optional)" style="min-width: 200px;">
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-ban"></i> Block</button>
    </form>
</div>

<div class="card">
    <form method="GET" class="toolbar">
        <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search value or reason..." class="toolbar-grow" style="min-width: 280px;">
        <select name="type">
            <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All types</option>
            <option value="hwid" <?= $typeFilter === 'hwid' ? 'selected' : '' ?>>HWID</option>
            <option value="ip" <?= $typeFilter === 'ip' ? 'selected' : '' ?>>IP</option>
            <option value="hwid_or_ip" <?= $typeFilter === 'hwid_or_ip' ? 'selected' : '' ?>>Legacy</option>
            <option value="other" <?= $typeFilter === 'other' ? 'selected' : '' ?>>Other</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($q !== '' || $typeFilter !== 'all'): ?>
            <a href="/admin/blacklist.php" class="btn btn-ghost btn-sm">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (empty($entries)): ?>
        <div class="muted" style="padding: 24px; text-align: center;">No entries found.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Value</th>
                    <th>Type</th>
                    <th>Reason</th>
                    <th>Added</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entries as $e): ?>
                    <tr>
                        <td class="mono"><?= htmlspecialchars($e['value']) ?></td>
                        <td><span class="pill pill-red"><?= htmlspecialchars($e['type']) ?></span></td>
                        <td class="muted" style="font-size:12px;"><?= htmlspecialchars($e['reason'] ?? '—') ?></td>
                        <td class="mono muted"><?= date('M d, Y H:i', (int)$e['created_at'] / 1000) ?></td>
                        <td style="text-align:right;">
                            <form method="POST" onsubmit="return confirm('Remove this entry from blacklist?')" style="display:inline;">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="value" value="<?= htmlspecialchars($e['value']) ?>">
                                <button type="submit" class="btn btn-ghost btn-sm"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php renderAdminFooter(); ?>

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
$generatedKeys = [];

function makeKeyCode() {
    $bytes = random_bytes(16);
    $hex = strtoupper(bin2hex($bytes));
    return 'EPS-' . substr($hex, 0, 4) . '-' . substr($hex, 4, 4) . '-'
         . substr($hex, 8, 4) . '-' . substr($hex, 12, 4);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'generate') {
            $count = max(1, min(500, (int)($_POST['count'] ?? 1)));
            $days  = max(1, min(3650, (int)($_POST['days'] ?? 30)));
            $now = time() * 1000;
            $ins = $pdo->prepare("
                INSERT INTO keys (key_code, used, used_by, duration_days, created_at)
                VALUES (:k, 0, NULL, :d, :ts)
            ");
            $pdo->beginTransaction();
            for ($i = 0; $i < $count; $i++) {
                $code = makeKeyCode();
                $ins->execute([':k' => $code, ':d' => $days, ':ts' => $now]);
                $generatedKeys[] = $code;
            }
            $pdo->commit();
            auditLog('key.generate', null, ['count' => $count, 'days' => $days]);
            $flash = "Generated $count key(s) with $days day duration.";
            $flashType = 'success';

        } elseif ($action === 'delete') {
            $code = $_POST['key_code'] ?? '';
            $chk = $pdo->prepare("SELECT used FROM keys WHERE key_code = :k");
            $chk->execute([':k' => $code]);
            $r = $chk->fetch();
            if ($r && (int)$r['used'] === 1) {
                $flash = 'Cannot delete a used key. Blacklist the user instead.';
                $flashType = 'error';
            } else {
                $del = $pdo->prepare("DELETE FROM keys WHERE key_code = :k");
                $del->execute([':k' => $code]);
                auditLog('key.delete', $code);
                $flash = 'Key deleted.'; $flashType = 'success';
            }

        } elseif ($action === 'delete_all_unused') {
            $del = $pdo->query("DELETE FROM keys WHERE used = 0");
            auditLog('key.delete_all_unused', null, ['deleted' => $del->rowCount()]);
            $flash = "Deleted {$del->rowCount()} unused key(s)."; $flashType = 'success';
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $flash = 'Action failed: ' . $e->getMessage(); $flashType = 'error';
    }
}

$filter = $_GET['filter'] ?? 'all';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$offset = ($page - 1) * $perPage;

$where = '1=1';
$params = [];
if ($filter === 'unused') { $where .= ' AND used = 0'; }
elseif ($filter === 'used') { $where .= ' AND used = 1'; }
if ($q !== '') {
    $where .= " AND (LOWER(key_code) LIKE :q OR LOWER(used_by) LIKE :q)";
    $params[':q'] = '%' . strtolower($q) . '%';
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM keys WHERE $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));

$listStmt = $pdo->prepare("
    SELECT * FROM keys WHERE $where
    ORDER BY created_at DESC
    LIMIT $perPage OFFSET $offset
");
$listStmt->execute($params);
$keys = $listStmt->fetchAll();

$stats = [
    'total'  => (int)$pdo->query("SELECT COUNT(*) FROM keys")->fetchColumn(),
    'used'   => (int)$pdo->query("SELECT COUNT(*) FROM keys WHERE used = 1")->fetchColumn(),
    'unused' => (int)$pdo->query("SELECT COUNT(*) FROM keys WHERE used = 0")->fetchColumn(),
];

require_once __DIR__ . '/_layout.php';
renderAdminHeader('Keys', 'keys', $admin);
?>

<div class="page-header">
    <div>
        <div class="page-title">Keys</div>
        <div class="page-sub"><?= $stats['total'] ?> total &middot; <?= $stats['used'] ?> used &middot; <?= $stats['unused'] ?> unused</div>
    </div>
</div>

<?php if ($flash): ?>
    <div class="msg msg-<?= $flashType ?>"><i class="fa-solid fa-<?= $flashType === 'success' ? 'circle-check' : 'circle-exclamation' ?>"></i> <?= htmlspecialchars($flash) ?></div>
<?php endif; ?>

<?php if (!empty($generatedKeys)): ?>
    <div class="card">
        <div class="card-header">
            <i class="fa-solid fa-sparkles"></i>
            <div class="card-title">Generated Keys (copy now — this is your only chance to bulk-copy)</div>
        </div>
        <textarea readonly rows="<?= min(20, count($generatedKeys) + 1) ?>" style="width:100%; font-family:'Space Mono',monospace; font-size:12px; line-height:1.6;" onclick="this.select()"><?= htmlspecialchars(implode("\n", $generatedKeys)) ?></textarea>
        <div style="margin-top:10px;">
            <button type="button" class="btn btn-primary btn-sm" onclick="navigator.clipboard.writeText(this.parentElement.previousElementSibling.value); this.innerHTML='<i class=\'fa-solid fa-check\'></i> Copied!'"><i class="fa-solid fa-copy"></i> Copy All</button>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <i class="fa-solid fa-plus"></i>
        <div class="card-title">Generate Keys</div>
    </div>
    <form method="POST" class="toolbar">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="generate">
        <label class="muted" style="font-size:11px;">Count</label>
        <input type="number" name="count" min="1" max="500" value="10" style="width:80px;">
        <label class="muted" style="font-size:11px;">Days</label>
        <input type="number" name="days" min="1" max="3650" value="30" style="width:80px;">
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Generate</button>
    </form>
</div>

<div class="card">
    <form method="GET" class="toolbar">
        <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search key code or used_by..." class="toolbar-grow" style="min-width: 280px;">
        <select name="filter">
            <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All</option>
            <option value="unused" <?= $filter === 'unused' ? 'selected' : '' ?>>Unused</option>
            <option value="used" <?= $filter === 'used' ? 'selected' : '' ?>>Used</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
        <?php if ($q !== '' || $filter !== 'all'): ?>
            <a href="/admin/keys.php" class="btn btn-ghost btn-sm">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (empty($keys)): ?>
        <div class="muted" style="padding: 24px; text-align: center;">No keys found.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Key Code</th>
                    <th>Duration</th>
                    <th>Status</th>
                    <th>Used By</th>
                    <th>Created</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($keys as $k): ?>
                    <tr>
                        <td class="mono"><?= htmlspecialchars($k['key_code']) ?></td>
                        <td class="mono"><?= (int)$k['duration_days'] ?>d</td>
                        <td>
                            <?php if ((int)$k['used'] === 1): ?>
                                <span class="pill pill-blue">used</span>
                            <?php else: ?>
                                <span class="pill pill-green">unused</span>
                            <?php endif; ?>
                        </td>
                        <td class="mono muted"><?= htmlspecialchars($k['used_by'] ?? '—') ?></td>
                        <td class="mono muted"><?= date('M d, Y', (int)$k['created_at'] / 1000) ?></td>
                        <td style="text-align:right;">
                            <?php if ((int)$k['used'] === 0): ?>
                                <form method="POST" onsubmit="return confirm('Delete this key?')" style="display:inline;">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="key_code" value="<?= htmlspecialchars($k['key_code']) ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php else: ?>
                                <span class="muted" style="font-size:11px;">locked</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a class="page-btn <?= $p === $page ? 'active' : '' ?>"
                   href="?<?= http_build_query(array_filter(['q' => $q, 'filter' => $filter, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>

    <?php if ($stats['unused'] > 0): ?>
        <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #1a1c24;">
            <form method="POST" onsubmit="return confirm('Delete ALL <?= $stats['unused'] ?> unused keys? This cannot be undone.')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_all_unused">
                <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash-can"></i> Delete All Unused (<?= $stats['unused'] ?>)</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php renderAdminFooter(); ?>

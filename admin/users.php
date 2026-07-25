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
    $uid = $_POST['user_id'] ?? '';

    if ($uid === '') {
        $flash = 'Missing user id.'; $flashType = 'error';
    } else {
        try {
            if ($action === 'extend') {
                $days = max(1, min(3650, (int)($_POST['days'] ?? 0)));
                $stmt = $pdo->prepare("
                    UPDATE users SET expiry = MAX(COALESCE(expiry,0), :now) + :ms WHERE id = :id
                ");
                $stmt->execute([
                    ':now' => time() * 1000,
                    ':ms'  => $days * 86400 * 1000,
                    ':id'  => $uid,
                ]);
                auditLog('user.extend', $uid, ['days' => $days]);
                $flash = "Extended by $days day(s)."; $flashType = 'success';

            } elseif ($action === 'set_expiry') {
                $date = trim($_POST['date'] ?? '');
                $ts = strtotime($date . ' 23:59:59 UTC');
                if (!$ts) {
                    $flash = 'Invalid date.'; $flashType = 'error';
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET expiry = :e WHERE id = :id");
                    $stmt->execute([':e' => $ts * 1000, ':id' => $uid]);
                    auditLog('user.set_expiry', $uid, ['date' => $date]);
                    $flash = "Expiry set to $date."; $flashType = 'success';
                }

            } elseif ($action === 'reset_hwid') {
                $stmt = $pdo->prepare("UPDATE users SET hwid = NULL WHERE id = :id");
                $stmt->execute([':id' => $uid]);
                auditLog('user.reset_hwid', $uid);
                $flash = 'HWID cleared.'; $flashType = 'success';

            } elseif ($action === 'blacklist_hwid') {
                $row = $pdo->prepare("SELECT hwid FROM users WHERE id = :id");
                $row->execute([':id' => $uid]);
                $hw = $row->fetchColumn();
                if ($hw) {
                    $ins = $pdo->prepare("
                        INSERT OR REPLACE INTO blacklist (value, type, reason, created_at)
                        VALUES (:v, 'hwid', :r, :ts)
                    ");
                    $ins->execute([
                        ':v' => $hw,
                        ':r' => 'Manual by admin: ' . $admin['username'],
                        ':ts' => time() * 1000,
                    ]);
                    auditLog('user.blacklist_hwid', $uid, ['hwid' => $hw]);
                    $flash = 'HWID blacklisted.'; $flashType = 'success';
                } else {
                    $flash = 'User has no HWID to blacklist.'; $flashType = 'error';
                }

            } elseif ($action === 'blacklist_ip') {
                $row = $pdo->prepare("SELECT last_ip FROM users WHERE id = :id");
                $row->execute([':id' => $uid]);
                $ip = $row->fetchColumn();
                if ($ip) {
                    $ins = $pdo->prepare("
                        INSERT OR REPLACE INTO blacklist (value, type, reason, created_at)
                        VALUES (:v, 'ip', :r, :ts)
                    ");
                    $ins->execute([
                        ':v' => $ip,
                        ':r' => 'Manual by admin: ' . $admin['username'],
                        ':ts' => time() * 1000,
                    ]);
                    auditLog('user.blacklist_ip', $uid, ['ip' => $ip]);
                    $flash = 'IP blacklisted.'; $flashType = 'success';
                } else {
                    $flash = 'User has no last IP recorded.'; $flashType = 'error';
                }

            } elseif ($action === 'reset_password') {
                $newPass = bin2hex(random_bytes(6));
                $hash = password_hash($newPass, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("UPDATE users SET web_pass = :p WHERE id = :id");
                $stmt->execute([':p' => $hash, ':id' => $uid]);
                auditLog('user.reset_password', $uid);
                $flash = "New password: $newPass"; $flashType = 'success';

            } elseif ($action === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
                $stmt->execute([':id' => $uid]);
                $pdo->prepare("UPDATE keys SET used = 0, used_by = NULL WHERE used_by = :id")
                    ->execute([':id' => $uid]);
                auditLog('user.delete', $uid);
                $flash = 'User deleted.'; $flashType = 'success';
            }
        } catch (Exception $e) {
            $flash = 'Action failed: ' . $e->getMessage(); $flashType = 'error';
        }
    }
}

$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$offset = ($page - 1) * $perPage;

$where = '1=1';
$params = [];
if ($q !== '') {
    $where = "(LOWER(discord_tag) LIKE :q
              OR LOWER(roblox_name) LIKE :q
              OR LOWER(web_user) LIKE :q
              OR LOWER(id) LIKE :q
              OR LOWER(hwid) LIKE :q)";
    $params[':q'] = '%' . strtolower($q) . '%';
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));

$listStmt = $pdo->prepare("
    SELECT * FROM users WHERE $where
    ORDER BY COALESCE(last_login, created_at) DESC
    LIMIT $perPage OFFSET $offset
");
$listStmt->execute($params);
$users = $listStmt->fetchAll();

$nowMs = time() * 1000;

require_once __DIR__ . '/_layout.php';
renderAdminHeader('Users', 'users', $admin);
?>

<div class="page-header">
    <div>
        <div class="page-title">Users</div>
        <div class="page-sub"><?= number_format($total) ?> total</div>
    </div>
</div>

<?php if ($flash): ?>
    <div class="msg msg-<?= $flashType ?>"><i class="fa-solid fa-<?= $flashType === 'success' ? 'circle-check' : ($flashType === 'error' ? 'circle-exclamation' : 'circle-info') ?>"></i> <?= htmlspecialchars($flash) ?></div>
<?php endif; ?>

<div class="card">
    <form method="GET" class="toolbar">
        <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search by Discord tag, Roblox name, username, ID, HWID..." class="toolbar-grow" style="min-width: 320px;">
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
        <?php if ($q !== ''): ?><a href="/admin/users.php" class="btn btn-ghost">Clear</a><?php endif; ?>
    </form>

    <?php if (empty($users)): ?>
        <div class="muted" style="padding: 24px; text-align: center;">No users found.</div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>User</th>
                    <th>Discord</th>
                    <th>Roblox</th>
                    <th>Expiry</th>
                    <th>HWID</th>
                    <th>Last Login</th>
                    <th>Logins</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u):
                    $exp = (int)$u['expiry'];
                    $isActive = $exp > $nowMs;
                    $daysLeft = $isActive ? max(0, floor(($exp - $nowMs) / (86400 * 1000))) : 0;
                    $hasHwid = !empty($u['hwid']);
                ?>
                    <tr>
                        <td>
                            <div><?= htmlspecialchars($u['web_user'] ?? '—') ?></div>
                            <div class="mono muted"><?= htmlspecialchars($u['id']) ?></div>
                        </td>
                        <td><?= htmlspecialchars($u['discord_tag'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($u['roblox_name'] ?? '—') ?></td>
                        <td>
                            <?php if ($isActive): ?>
                                <span class="pill pill-<?= $daysLeft < 3 ? 'warn' : 'green' ?>"><?= $daysLeft ?>d</span>
                            <?php else: ?>
                                <span class="pill pill-red">expired</span>
                            <?php endif; ?>
                            <div class="mono muted" style="font-size:10px; margin-top:4px;"><?= $exp ? date('M d, Y', $exp / 1000) : '—' ?></div>
                        </td>
                        <td>
                            <?php if ($hasHwid): ?>
                                <span class="pill pill-blue" title="<?= htmlspecialchars($u['hwid']) ?>">Locked</span>
                            <?php else: ?>
                                <span class="pill" style="background:rgba(107,111,128,0.12);color:#6b6f80;">Open</span>
                            <?php endif; ?>
                        </td>
                        <td class="mono muted"><?= $u['last_login'] ? date('M d H:i', (int)$u['last_login'] / 1000) : 'never' ?></td>
                        <td class="mono"><?= (int)$u['logins'] ?></td>
                        <td>
                            <div class="row-actions" style="justify-content: flex-end;">
                                <button type="button" class="btn btn-ghost btn-sm" onclick='openModal(<?= htmlspecialchars(json_encode([
                                    "id" => $u["id"],
                                    "user" => $u["web_user"],
                                    "discord" => $u["discord_tag"],
                                    "roblox" => $u["roblox_name"],
                                    "hwid" => $u["hwid"],
                                    "last_ip" => $u["last_ip"],
                                    "expiry" => (int)$u["expiry"],
                                ]), ENT_QUOTES) ?>)'>
                                    <i class="fa-solid fa-pen"></i> Manage
                                </button>
                            </div>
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
                   href="?<?= http_build_query(array_filter(['q' => $q, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Manage Modal -->
<div id="modal" style="display:none; position:fixed; inset:0; z-index:100; background:rgba(0,0,0,0.7); align-items:flex-start; justify-content:center; overflow-y:auto; padding:40px 16px;">
    <div style="background:#111318; border:1px solid #1a1c24; border-radius:12px; width:540px; max-width:100%; padding:24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
            <div>
                <div style="font-size:16px; font-weight:600;" id="m-title">Manage User</div>
                <div class="mono muted" id="m-id" style="font-size:11px; margin-top:4px;"></div>
            </div>
            <button type="button" onclick="closeModal()" class="btn btn-ghost btn-sm"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <div class="mono muted" id="m-info" style="font-size:11px; margin-bottom:16px; padding:12px; background:#0a0b10; border-radius:8px; border:1px solid #1a1c24;"></div>

        <div style="margin-bottom:20px;">
            <div style="font-size:11px; color:#3d4050; text-transform:uppercase; letter-spacing:1.5px; margin-bottom:10px;">Extend Expiry</div>
            <form method="POST" style="display:flex; gap:8px;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="extend">
                <input type="hidden" name="user_id" id="f-ext-uid">
                <input type="number" name="days" min="1" max="3650" value="30" style="width:100px;">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Add Days</button>
            </form>
        </div>

        <div style="margin-bottom:20px;">
            <div style="font-size:11px; color:#3d4050; text-transform:uppercase; letter-spacing:1.5px; margin-bottom:10px;">Set Expiry Date</div>
            <form method="POST" style="display:flex; gap:8px;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="set_expiry">
                <input type="hidden" name="user_id" id="f-set-uid">
                <input type="date" name="date" required style="background:#0a0b10; border:1px solid #1a1c24; padding:10px 12px; border-radius:8px; color:#e8e9ed; font-family:'Outfit',sans-serif; font-size:13px;">
                <button type="submit" class="btn btn-ghost btn-sm">Set Date</button>
            </form>
        </div>

        <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:20px;">
            <form method="POST" onsubmit="return confirm('Clear this user\'s HWID lock?')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reset_hwid">
                <input type="hidden" name="user_id" id="f-hwid-uid">
                <button type="submit" class="btn btn-ghost btn-sm"><i class="fa-solid fa-fingerprint"></i> Reset HWID</button>
            </form>
            <form method="POST" onsubmit="return confirm('Reset web password? A new one will be generated.')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="user_id" id="f-pass-uid">
                <button type="submit" class="btn btn-ghost btn-sm"><i class="fa-solid fa-key"></i> Reset Password</button>
            </form>
        </div>

        <div style="border-top:1px solid #1a1c24; padding-top:16px;">
            <div style="font-size:11px; color:#e04058; text-transform:uppercase; letter-spacing:1.5px; margin-bottom:10px;">Danger Zone</div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <form method="POST" onsubmit="return confirm('Blacklist this user\'s HWID?')">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="blacklist_hwid">
                    <input type="hidden" name="user_id" id="f-blh-uid">
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-ban"></i> Blacklist HWID</button>
                </form>
                <form method="POST" onsubmit="return confirm('Blacklist this user\'s last IP?')">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="blacklist_ip">
                    <input type="hidden" name="user_id" id="f-blip-uid">
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-ban"></i> Blacklist IP</button>
                </form>
                <form method="POST" onsubmit="return confirm('DELETE this user permanently? This cannot be undone.')">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" id="f-del-uid">
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i> Delete User</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function openModal(u) {
    document.getElementById('m-title').textContent = 'Manage: ' + (u.user || u.discord || u.id);
    document.getElementById('m-id').textContent = 'ID: ' + u.id;
    var info = [
        'Discord: ' + (u.discord || '—'),
        'Roblox: ' + (u.roblox || '—'),
        'HWID: ' + (u.hwid || '—'),
        'Last IP: ' + (u.last_ip || '—'),
        'Expiry: ' + (u.expiry ? new Date(u.expiry).toISOString().slice(0,10) : '—'),
    ].join('\n');
    document.getElementById('m-info').textContent = info;
    ['f-ext-uid','f-set-uid','f-hwid-uid','f-pass-uid','f-blh-uid','f-blip-uid','f-del-uid'].forEach(function(id){
        document.getElementById(id).value = u.id;
    });
    document.getElementById('modal').style.display = 'flex';
}
function closeModal() { document.getElementById('modal').style.display = 'none'; }
document.getElementById('modal').addEventListener('click', function(e){ if (e.target === this) closeModal(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeModal(); });
</script>

<?php renderAdminFooter(); ?>

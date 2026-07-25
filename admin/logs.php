<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';

sendSecurityHeaders();
$admin = requireAdmin();

$logs = [
    'auth'   => ['label' => 'Authentication', 'file' => defined('AUTH_LOG_FILE') ? AUTH_LOG_FILE : null],
    'tamper' => ['label' => 'Tamper Attempts', 'file' => defined('TAMPER_LOG_FILE') ? TAMPER_LOG_FILE : null],
];

$which = $_GET['file'] ?? 'auth';
if (!isset($logs[$which])) $which = 'auth';

$q = trim($_GET['q'] ?? '');
$maxLines = max(50, min(2000, (int)($_GET['lines'] ?? 500)));

$path = $logs[$which]['file'];
$entries = [];
$fileSize = 0;

if ($path && file_exists($path)) {
    $fileSize = filesize($path);
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if ($lines) {
        $lines = array_reverse($lines);
        foreach ($lines as $l) {
            if ($q !== '' && stripos($l, $q) === false) continue;
            $entries[] = $l;
            if (count($entries) >= $maxLines) break;
        }
    }
}

if (isset($_GET['download']) && $path && file_exists($path)) {
    header('Content-Type: text/plain');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    readfile($path);
    exit;
}

require_once __DIR__ . '/_layout.php';
renderAdminHeader('Logs', 'logs', $admin);
?>

<div class="page-header">
    <div>
        <div class="page-title">Logs</div>
        <div class="page-sub">
            <?= htmlspecialchars($logs[$which]['label']) ?>
            <?php if ($path && file_exists($path)): ?>
                &middot; <?= number_format($fileSize) ?> bytes
            <?php endif; ?>
        </div>
    </div>
    <?php if ($path && file_exists($path)): ?>
        <a href="?file=<?= $which ?>&download=1" class="btn btn-ghost btn-sm"><i class="fa-solid fa-download"></i> Download</a>
    <?php endif; ?>
</div>

<div class="card">
    <form method="GET" class="toolbar">
        <select name="file">
            <?php foreach ($logs as $key => $log): ?>
                <option value="<?= $key ?>" <?= $key === $which ? 'selected' : '' ?>><?= htmlspecialchars($log['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Filter (case-insensitive)..." class="toolbar-grow" style="min-width: 240px;">
        <select name="lines">
            <?php foreach ([100, 250, 500, 1000, 2000] as $n): ?>
                <option value="<?= $n ?>" <?= $n === $maxLines ? 'selected' : '' ?>><?= $n ?> lines</option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-filter"></i> Apply</button>
    </form>

    <?php if (!$path): ?>
        <div class="msg msg-error"><i class="fa-solid fa-circle-exclamation"></i> Log file constant is not defined.</div>
    <?php elseif (!file_exists($path)): ?>
        <div class="msg msg-info"><i class="fa-solid fa-circle-info"></i> Log file does not exist yet: <span class="mono"><?= htmlspecialchars($path) ?></span></div>
    <?php elseif (empty($entries)): ?>
        <div class="muted" style="padding: 24px; text-align: center;">
            <?= $q !== '' ? 'No lines match your filter.' : 'Log is empty.' ?>
        </div>
    <?php else: ?>
        <div style="background:#0a0b10; border:1px solid #1a1c24; border-radius:8px; padding:12px; max-height:70vh; overflow:auto; font-family:'Space Mono',monospace; font-size:11px; line-height:1.7;">
            <?php foreach ($entries as $line):
                $lineClass = '';
                if (stripos($line, 'ERROR') !== false || stripos($line, 'FAIL') !== false || stripos($line, 'MISMATCH') !== false || stripos($line, 'BLACKLISTED') !== false) {
                    $lineClass = 'style="color:#e04058;"';
                } elseif (stripos($line, 'BOOTSTRAP') !== false || stripos($line, 'LOGIN') !== false) {
                    $lineClass = 'style="color:#38c97a;"';
                }
            ?>
                <div <?= $lineClass ?>><?= htmlspecialchars($line) ?></div>
            <?php endforeach; ?>
        </div>
        <div class="muted" style="margin-top:10px; font-size:11px;">Showing <?= count($entries) ?> most-recent lines<?= $q !== '' ? ' matching your filter' : '' ?>.</div>
    <?php endif; ?>
</div>

<?php renderAdminFooter(); ?>

<?php
// ============================================================
// RATE LIMITER
// SQLite-backed, atomic. Fixes the /tmp file race condition.
// Usage:
//   if (!rateLimitAllow('api:'.$ip, 15, 60)) { die('Rate limited'); }
// ============================================================

function rateLimitAllow($bucket, $max, $windowSeconds) {
    $pdo = getDB();

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rate_limits (
            bucket TEXT PRIMARY KEY,
            count INTEGER NOT NULL DEFAULT 0,
            reset_at INTEGER NOT NULL
        )
    ");

    $now = time();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT count, reset_at FROM rate_limits WHERE bucket = :b LIMIT 1");
        $stmt->execute([':b' => $bucket]);
        $row = $stmt->fetch();

        if (!$row || (int)$row['reset_at'] <= $now) {
            $upStmt = $pdo->prepare("
                INSERT INTO rate_limits (bucket, count, reset_at)
                VALUES (:b, 1, :reset)
                ON CONFLICT(bucket) DO UPDATE SET count = 1, reset_at = excluded.reset_at
            ");
            $upStmt->execute([':b' => $bucket, ':reset' => $now + $windowSeconds]);
            $pdo->commit();
            return true;
        }

        if ((int)$row['count'] >= $max) {
            $pdo->commit();
            return false;
        }

        $incStmt = $pdo->prepare("UPDATE rate_limits SET count = count + 1 WHERE bucket = :b");
        $incStmt->execute([':b' => $bucket]);
        $pdo->commit();
        return true;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return true;
    }
}

function rateLimitReset($bucket) {
    $pdo = getDB();
    $stmt = $pdo->prepare("DELETE FROM rate_limits WHERE bucket = :b");
    $stmt->execute([':b' => $bucket]);
}

function rateLimitCleanup() {
    $pdo = getDB();
    $stmt = $pdo->prepare("DELETE FROM rate_limits WHERE reset_at < :now");
    $stmt->execute([':now' => time() - 3600]);
}

<?php
declare(strict_types=1);
require __DIR__.'/../app/http.php';

// An open customer tab only needs to know that something changed.
// No medicine names, receipt tokens, or personal details travel in the URL.
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json');
header('Cache-Control: private, no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
if (!isset($_COOKIE['dosemark'])) {
    echo '{"changedSession":true}';
    exit;
}
startSession();
if (!isset($_SESSION['w']) || $_SESSION['role'] !== 'customer'
    || !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_DOSEMARK_VIEW'] ?? '')) {
    // A role change, sign-out or expired session invalidates the previous view.
    echo '{"changedSession":true}';
    exit;
}
$workspaceId = (int)$_SESSION['w'];
session_write_close();
try {
    $status = one('SELECT
        (SELECT COALESCE(MAX(id),0) FROM alerts WHERE workspace_id=?) AS latestAlert,
        (SELECT COUNT(*) FROM alerts WHERE workspace_id=? AND read_at IS NULL) AS unread,
        (SELECT COALESCE(MAX(id),0) FROM purchases WHERE workspace_id=?) AS latestPurchase',
        [$workspaceId, $workspaceId, $workspaceId]);
    echo json_encode($status, JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(503);
    echo '{"unavailable":true}';
}

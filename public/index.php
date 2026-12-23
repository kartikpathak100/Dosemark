<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');
require __DIR__.'/../app/http.php';
require __DIR__.'/../app/ui.php';

set_exception_handler(static function (Throwable $error): void {
    if (ob_get_level()) {
        ob_clean();
    }
    http_response_code(500);
    // Log only the error class and source location — never SQL, credentials, or medicine details.
    error_log($error::class.' at '.basename($error->getFile()).':'.$error->getLine());
    echo '<h1>Dosemark is unavailable</h1><p>We could not check your medicines right now. Please try again shortly.</p>';
});

function queryParam(string $key): string
{
    $value = $_GET[$key] ?? null;
    return is_string($value) ? trim($value) : '';
}

function findById(array $items, int $id): ?array
{
    return array_find($items, static fn(array $item): bool => (int)$item['id'] === $id);
}

ob_start();
startSession();
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    http_response_code(405);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    // Do not create a sample workspace just for a link preview or header check.
    exit;
}
if (!isset($_SESSION['w']) && $_SERVER['REQUEST_METHOD'] === 'GET') {
    setWorkspace(newWorkspace());
}
$workspaceId = (int)($_SESSION['w'] ?? 0);
$role = $_SESSION['role'] ?? 'customer';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        handlePost($workspaceId, $role);
    } catch (DomainException $error) {
        $_SESSION['flash'] = [$error->getMessage(), 'error'];
        $back = is_string($_POST['back'] ?? null) ? $_POST['back'] : '';
        go(preg_match('/^[a-z0-9=&_-]{0,80}$/iD', $back) ? $back : '');
    }
}
$account = one('SELECT username, channels FROM workspaces WHERE id=?', [$workspaceId]);
if (!$account) {
    session_unset();
    go();
}
$who = $account['username'] ?? 'Guest';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$page = queryParam('page') ?: 'home';
$id = (int)queryParam('id');
$catalog = products($workspaceId);
$customer = $role === 'customer';
$unread = 0;
$focus = null;
$notices = [];
$latestPurchaseId = 0;
$activeById = [];

if ($customer) {
    $packets = purchases($workspaceId);
    $events = alerts($workspaceId);
    $unread = count(array_filter($events, static fn(array $alert): bool => !$alert['read_at']));
    $active = currentMatches($events);
    $activeById = array_flip(array_column($active, 'id'));
    $latestPurchaseId = $packets ? max(array_column($packets, 'id')) : 0;
    $byPacket = [];
    foreach ($active as $alert) {
        $byPacket[$alert['purchase_id']] ??= $alert;
    }
    $groups = groupPackets($packets, $byPacket);
    $marks = availableMarks($workspaceId);
    $views = [
        'home' => 'My medicines',
        'purchases' => 'Purchases',
        'alerts' => 'Alerts',
        'account' => 'Your account',
        'medicine' => 'Medicine history',
        'packet' => 'Packet details',
        'alert' => 'Recall details',
        'claim' => 'Review purchase',
    ];
    $focus = match ($page) {
        'medicine' => $groups[$id] ?? null,
        'packet' => findById($packets, $id),
        'alert' => findById($events, $id),
        default => null,
    };
    if ($page === 'claim') {
        try {
            $focus = receipt($workspaceId, $_SESSION['pending_receipt'] ?? '');
        } catch (DomainException $error) {
            $_SESSION['flash'] = [$error->getMessage(), 'error'];
            go('page=purchases');
        }
    }
    if (!isset($views[$page]) || (in_array($page, ['medicine', 'packet', 'alert'], true) && !$focus)) {
        http_response_code(404);
        $page = 'missing';
    }
    $title = $views[$page] ?? 'Unavailable';
} else {
    $notices = notices($workspaceId);
    $page = in_array($role, ['cedar', 'river'], true) ? 'pharmacy' : 'review';
    $title = ROLES[$role];
}
require __DIR__.'/../views/layout.php';

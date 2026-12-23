<?php
declare(strict_types=1);
require_once __DIR__.'/demo.php';

function startSession(): void
{
    ini_set('display_errors', '0');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_name('dosemark');
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'path' => '/',
        'secure' => getenv('SECURE_COOKIES') === '1' || $isHttps,
    ]);
    if (!session_start()) {
        throw new RuntimeException('Session storage is unavailable.');
    }
    header_remove('X-Powered-By');
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; font-src 'self'; manifest-src 'self'; img-src 'self' data: blob:; worker-src 'self' blob:; connect-src 'self' blob:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function setWorkspace(int $workspaceId): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'w' => $workspaceId,
        'role' => 'customer',
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

function go(string $query = '', string $info = ''): never
{
    if ($info !== '') {
        $_SESSION['flash'] = [$info, 'ok'];
    }
    header('Location: /'.($query !== '' ? '?'.$query : ''), true, 303);
    exit;
}

function input(string $field, int $max = 100, bool $required = true): string
{
    $value = $_POST[$field] ?? '';
    validate(is_string($value), 'Please check your entry and try again.');
    if ($field === 'reason') {
        $value = str_replace(["\r\n", "\r", "\n"], ' ', $value);
    }
    $value = trim($value);
    validate(!$required || $value !== '', 'Please fill in all required boxes.');
    // \p{C} blocks invisible control characters; /D stops a trailing newline from bypassing the end anchor.
    validate(
        preg_match('/^[^\p{C}]{0,'.$max.'}$/uD', $value) === 1,
        'Some characters or length are not allowed — please shorten or tidy your entry.'
    );
    return $value;
}

function idField(string $name = 'id'): int
{
    $id = filter_var($_POST[$name] ?? null, FILTER_VALIDATE_INT);
    validate($id !== false && $id > 0, 'Please pick an item from the list.');
    return $id;
}

function validDay(string $value): bool
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $day && $day->format('Y-m-d') === $value && $value >= '1900-01-01';
}

function actionsFor(string $role): array
{
    $common = ['role', 'logout'];
    $specific = match ($role) {
        'customer' => ['add', 'state', 'batch', 'read', 'read_all', 'settings', 'signup', 'login', 'lookup', 'claim', 'connect', 'disconnect'],
        'cedar', 'river' => ['sale'],
        'editor' => ['draft'],
        'reviewer' => ['publish', 'withdraw'],
        default => [],
    };
    return [...$common, ...$specific];
}

function throttle(string $scope, string $identifier, int $limit = 8, int $windowMinutes = 10): string
{
    $bucket = hash('sha256', $scope.':'.$identifier);
    $windowMinutes = max(1, $windowMinutes);
    $pruneMinutes = max(15, $windowMinutes);
    $maxStored = max(100, $limit + 1);
    run('DELETE FROM login_attempts WHERE started < NOW() - INTERVAL '.$pruneMinutes.' MINUTE LIMIT 20');
    $attempts = atomic(function () use ($bucket, $windowMinutes, $maxStored): int {
        run('INSERT IGNORE INTO login_attempts (bucket, attempts, started) VALUES (?, 0, NOW())', [$bucket]);
        $row = one(
            'SELECT attempts, (started < NOW() - INTERVAL '.$windowMinutes.' MINUTE) AS expired
             FROM login_attempts WHERE bucket=? FOR UPDATE',
            [$bucket]
        );
        if (!$row || (int)$row['expired'] === 1) {
            run('UPDATE login_attempts SET attempts=1, started=NOW() WHERE bucket=?', [$bucket]);
            return 1;
        }
        $nextAttempts = min((int)$row['attempts'] + 1, $maxStored);
        run('UPDATE login_attempts SET attempts=? WHERE bucket=?', [$nextAttempts, $bucket]);
        return $nextAttempts;
    });
    validate($attempts <= $limit, 'Too many tries. Please wait '.$windowMinutes.' minutes and try again.');
    return $bucket;
}

function clearThrottle(string $bucket): void
{
    run('DELETE FROM login_attempts WHERE bucket=?', [$bucket]);
}

function loginOrSave(int $workspaceId, string $action): never
{
    $username = strtolower(input('username', 30));
    $password = $_POST['password'] ?? '';
    // /D prevents a trailing newline from passing validation.
    validate(
        preg_match('/^[a-z0-9_-]{3,30}$/D', $username) === 1,
        'Please use 3–30 letters, numbers, hyphens, or underscores for the username.'
    );
    validate(
        is_string($password) && strlen($password) >= 12 && strlen($password) <= 72 && !str_contains($password, "\0"),
        'Please choose a password between 12 and 72 characters.'
    );

    // Keep signup and login buckets separate so failed signups never lock out an existing account.
    $scope = $action === 'signup' ? 'signup' : 'login';
    $bucket = throttle($scope, $username);

    $account = one('SELECT id, password_hash FROM workspaces WHERE username=?', [$username]);
    if ($action === 'signup') {
        validate(!$account, 'That username is already taken. Please pick another one.');
        try {
            $update = run(
                'UPDATE workspaces SET username=?, password_hash=? WHERE id=? AND username IS NULL',
                [$username, password_hash($password, PASSWORD_DEFAULT), $workspaceId]
            );
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                throw new DomainException('That username is already taken. Please pick another one.');
            }
            throw $error;
        }
        validate($update->rowCount() === 1, 'This visit already has a saved account.');
        setWorkspace($workspaceId);
    } else {
        // Always run password_verify against a dummy bcrypt hash to prevent timing-based username guessing.
        $dummy = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
        $valid = password_verify($password, $account['password_hash'] ?? $dummy) && $account !== null;
        validate($valid, 'Please check your username and password.');
        setWorkspace((int)$account['id']);
    }
    clearThrottle($bucket);
    go('', $action === 'login' ? 'Welcome back.' : 'Account saved! Sign in anytime to get back to your medicines.');
}

function handlePost(int $workspaceId, string $role): never
{
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Your session expired. Please refresh Dosemark and try again.');
    }
    $action = input('action', 20);
    if (!in_array($action, actionsFor($role), true)) {
        http_response_code(403);
        exit('That action is not available in the selected role.');
    }
    if ($action === 'role') {
        $nextRole = input('role', 15);
        validate(isset(ROLES[$nextRole]), 'Please pick a role from the list.');
        unset($_SESSION['pending_receipt'], $_SESSION['issued_receipt'], $_SESSION['synced_purchase']);
        $_SESSION['role'] = $nextRole;
        // Rotating the CSRF token forces stale polling tabs to show a refresh notice.
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        go();
    }
    if ($action === 'logout') {
        $current = one('SELECT username FROM workspaces WHERE id=?', [$workspaceId]);
        $freshWorkspaceId = newWorkspace();
        if ($current && $current['username'] === null) {
            run('DELETE FROM workspaces WHERE id=? AND username IS NULL', [$workspaceId]);
        }
        setWorkspace($freshWorkspaceId);
        go('', "You're signed out. A fresh sample list is ready.");
    }
    if ($action === 'login' || $action === 'signup') {
        loginOrSave($workspaceId, $action);
    }

    if ($action === 'lookup') {
        // Keep receipt codes inside POST and server session state, never inside URLs.
        unset($_SESSION['pending_receipt']);
        $bucket = throttle('lookup', (string)$workspaceId, 20);
        $receiptRow = receipt($workspaceId, strtoupper(input('code', 12)));
        clearThrottle($bucket);
        $_SESSION['pending_receipt'] = $receiptRow['code'];
        go('page=claim');
    }

    if ($action === 'sale') {
        $customerCode = strtoupper(input('customer_code', 11, false));
        if ($customerCode !== '') {
            $store = ROLES[$role];
            $bucket = throttle('store_code', (string)$workspaceId, 20);
            $link = one('SELECT customer_code FROM pharmacy_links WHERE workspace_id=? AND store=?', [$workspaceId, $store]);
            if ($link === null || !hash_equals($link['customer_code'], $customerCode)) {
                throw new DomainException('No active connection for that customer code at this pharmacy. No sale was recorded.');
            }
            clearThrottle($bucket);
        }
    }

    $result = atomic(function () use ($workspaceId, $role, $action) {
        // Lock only this visitor's workspace row so concurrent saves cannot collide.
        validate((bool)one('SELECT id FROM workspaces WHERE id=? FOR UPDATE', [$workspaceId]), 'Your session was not found. Please refresh the page.');
        run('UPDATE workspaces SET touched_at=NOW() WHERE id=?', [$workspaceId]);
        return change($workspaceId, $role, $action);
    });
    if ($action === 'claim') {
        unset($_SESSION['pending_receipt']);
    }
    [$targetQuery, $flashMessage] = [$result[0], $result[1] ?? ''];
    go($targetQuery, $flashMessage);
}

function change(int $workspaceId, string $role, string $action): array
{
    switch ($action) {
        case 'add':
            $requestKey = input('key', 32);
            validate((bool)preg_match('/^[0-9a-f]{32}$/D', $requestKey), 'Something went wrong saving that form. Please close and try again.');
            $isExisting = one('SELECT * FROM purchases WHERE workspace_id=? AND request_key=?', [$workspaceId, $requestKey]);
            $productId = input('product') === 'new'
                ? ($isExisting ? (int)$isExisting['product_id'] : newProduct($workspaceId, input('name', 58), input('maker', 48), input('form', 20)))
                : idField('product');
            $batch = isset($_POST['unknown']) ? null : input('batch', 32);
            $boughtOn = input('bought', 10);
            validate(validDay($boughtOn) && $boughtOn <= today(), 'Please enter a valid purchase date (today or earlier).');
            $expiryMonth = input('expiry', 7, false);
            validate(
                $expiryMonth === '' || (validDay($expiryMonth.'-01') && $expiryMonth >= substr($boughtOn, 0, 7)),
                'Please check that the expiry month is not before the purchase date.'
            );
            $source = isset($_POST['scanned']) ? 'Scan' : 'Manual';
            validate($source !== 'Scan' || isset($_POST['verified']), 'Please check the scanned details and tick the box before saving.');
            $pharmacy = input('pharmacy', 60, false) ?: 'Not recorded';
            $expiresOn = $expiryMonth !== '' ? date('Y-m-t', strtotime($expiryMonth.'-01')) : null;
            $quantity = idField('qty');
            $mark = idField('mark');
            if ($isExisting && input('product') === 'new') {
                $requestedProduct = one(
                    'SELECT id FROM products WHERE workspace_id=? AND name=? AND maker=? AND form=?',
                    [$workspaceId, input('name', 58), input('maker', 48), input('form', 20)]
                );
                validate($requestedProduct !== null && (int)$requestedProduct['id'] === (int)$isExisting['product_id'], 'That form was already submitted for a different packet. Please close and try again.');
            }
            $packetId = recordPacket($workspaceId, $productId, $batch, $quantity, $pharmacy, $boughtOn, $expiresOn, $mark, $requestKey, $source);
            if ($isExisting) {
                return ['page=packet&id='.$packetId, 'Already saved.'];
            }
            audit($workspaceId, ROLES[$role], 'Added a '.$source.' packet (#'.$packetId.').');
            return ["page=packet&id=$packetId&new=1"];

        case 'state':
            $state = input('state');
            $packetId = idField();
            validate(
                in_array($state, STATES, true) && one('SELECT id FROM purchases WHERE id=? AND workspace_id=?', [$packetId, $workspaceId]),
                'Could not find that packet or status.'
            );
            run('UPDATE purchases SET state=? WHERE workspace_id=? AND id=?', [$state, $workspaceId, $packetId]);
            audit($workspaceId, ROLES[$role], 'Set packet #'.$packetId.' status to '.$state.'.');
            return ["page=packet&id=$packetId", "Status updated. We'll keep watching this pack for future recalls."];

        case 'batch':
            $packetId = idField();
            addBatch($workspaceId, $packetId, input('batch', 32));
            audit($workspaceId, ROLES[$role], 'Added batch number for packet #'.$packetId.'.');
            return ["page=packet&id=$packetId", 'Batch saved and checked for recalls.'];

        case 'read':
            $alertId = idField();
            validate((bool)one('SELECT id FROM alerts WHERE workspace_id=? AND id=?', [$workspaceId, $alertId]), 'Could not find that alert.');
            run('UPDATE alerts SET read_at=COALESCE(read_at, NOW()) WHERE workspace_id=? AND id=?', [$workspaceId, $alertId]);
            return ["page=alert&id=$alertId", 'Marked as read. The recall warning stays active until resolved.'];

        case 'read_all':
            run('UPDATE alerts SET read_at=NOW() WHERE workspace_id=? AND read_at IS NULL', [$workspaceId]);
            return ['page=alerts', 'All alerts marked as read.'];

        case 'settings':
            $selected = array_filter(CHANNELS, static fn(string $channel): bool => isset($_POST[$channel]));
            run('UPDATE workspaces SET channels=? WHERE id=?', [implode(',', $selected), $workspaceId]);
            return ['page=account', 'Alert preferences saved.'];

        case 'connect':
            validate(isset($_POST['consent']), 'Please tick the box to allow automatic saving at this pharmacy.');
            connectStore($workspaceId, input('store', 60));
            return ['page=account#pharmacies', 'Pharmacy connected! Copy your code to use it at the demo checkout.'];

        case 'disconnect':
            disconnectStore($workspaceId, input('store', 60), input('customer_code', 11));
            return ['page=account#pharmacies', 'Pharmacy disconnected. Earlier medicines stay in your history.'];

        case 'sale':
            $store = ROLES[$role];
            $productId = idField('product');
            $batch = input('batch', 32);
            $quantity = idField('qty');
            $invoice = input('invoice', 25);
            $customerCode = strtoupper(input('customer_code', 11, false));
            [$receiptCode, $purchaseId] = checkout($workspaceId, $store, $productId, $batch, $quantity, $invoice, $customerCode);
            $_SESSION['issued_receipt'] = $receiptCode;
            if ($purchaseId) {
                $_SESSION['synced_purchase'] = $purchaseId;
                return ['', 'Purchase linked! Draw the symbol below on the outer envelope.'];
            }
            unset($_SESSION['synced_purchase']);
            return ['', 'Sale saved. Share the receipt code with the customer.'];

        case 'claim':
            validate(isset($_POST['consent']), 'Please tick the box to add this receipt to your medicine list.');
            $code = input('code', 12);
            validate(hash_equals($_SESSION['pending_receipt'] ?? '', $code), 'Please review your receipt again before adding it.');
            $packetId = claim($workspaceId, $code, idField('mark'));
            return ["page=packet&id=$packetId&new=1"];

        case 'draft':
            $reference = input('reference', 32);
            $productId = idField('product');
            $batch = isset($_POST['all_batches']) ? null : input('batch', 32);
            $reason = input('reason', 350);
            $noticeId = draft($workspaceId, $productId, $batch, $reference, $reason);
            audit($workspaceId, ROLES[$role], "Submitted draft $reference");
            return ['', 'Draft submitted. Switch to Reviewer to publish it.'];

        case 'publish':
        case 'withdraw':
            validate(isset($_POST['confirm']), 'Please tick the box to confirm you checked this notice.');
            $noticeId = idField();
            $notice = one('SELECT reference FROM notices WHERE workspace_id=? AND id=?', [$workspaceId, $noticeId]);
            review($workspaceId, $noticeId, $action === 'withdraw');
            $refLabel = $notice['reference'] ?? '#'.$noticeId;
            audit($workspaceId, ROLES[$role], ($action === 'withdraw' ? 'Withdrew ' : 'Published ').$refLabel);
            return ['', 'Notice updated. Switch to Customer to check the alerts inbox.'];
    }
    throw new DomainException('Unknown action.');
}

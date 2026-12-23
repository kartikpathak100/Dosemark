<?php
declare(strict_types=1);

require_once __DIR__.'/database.php';

const FORMS = [
    'Capsules' => 'capsules',
    'Tablets' => 'tablets',
    'Syrup' => 'syrup',
    'Inhaler' => 'inhaler',
    'Drops' => 'drops',
    'Cream' => 'cream',
    'Softgels' => 'vitamins',
    'Other' => 'bottle',
];
const STORES = ['Cedar Pharmacy', 'Riverbend Chemists'];
const ROLES = [
    'customer' => 'Customer',
    'cedar' => 'Cedar Pharmacy',
    'river' => 'Riverbend Chemists',
    'editor' => 'Notice editor',
    'reviewer' => 'Reviewer',
];
const STATES = ['Current', 'Finished', 'Returned', 'Disposed'];
const CHANNELS = ['SMS', 'WhatsApp', 'Email'];

function today(): string
{
    return date('Y-m-d');
}

function validate(bool $ok, string $message): void
{
    if (!$ok) {
        throw new DomainException($message);
    }
}

function cleanBatch(string $batch): string
{
    // Keep case, leading zeros, and O/0 distinct. The /D flag rejects a trailing newline.
    $batch = trim($batch);
    validate(
        (bool) preg_match('~^[A-Za-z0-9][A-Za-z0-9./_-]{0,31}$~D', $batch),
        'Please enter a batch code of 1–32 characters using letters, numbers, dots, slashes, underscores, or hyphens.'
    );
    return $batch;
}

function products(int $workspaceId): array
{
    return rows('SELECT * FROM products WHERE workspace_id=? ORDER BY name', [$workspaceId]);
}

function product(int $workspaceId, int $productId): array
{
    $row = one('SELECT * FROM products WHERE workspace_id=? AND id=?', [$workspaceId, $productId]);
    validate($row !== null, 'Please pick a medicine from your list.');
    return $row;
}

function newProduct(int $workspaceId, string $name, string $maker, string $form, ?string $art = null): int
{
    validate($name !== '' && $maker !== '' && isset(FORMS[$form]), 'Please check the medicine name, company, and type.');
    run(
        'INSERT INTO products (workspace_id, name, maker, form, art) VALUES (?,?,?,?,?)
         ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',
        [$workspaceId, $name, $maker, $form, $art ?? FORMS[$form]]
    );
    return (int) db()->lastInsertId();
}

function audit(int $workspaceId, string $actor, string $description): void
{
    $safeActor = function_exists('mb_substr') ? mb_substr($actor, 0, 30, 'UTF-8') : substr($actor, 0, 30);
    $safeDescription = function_exists('mb_substr') ? mb_substr($description, 0, 160, 'UTF-8') : substr($description, 0, 160);
    run('INSERT INTO activity (workspace_id, actor, description) VALUES (?,?,?)', [$workspaceId, $safeActor, $safeDescription]);
}

function purchases(int $workspaceId): array
{
    return rows(
        'SELECT p.*, m.name, m.maker, m.form, m.art
         FROM purchases p
         JOIN products m ON m.workspace_id=p.workspace_id AND m.id=p.product_id
         WHERE p.workspace_id=?
         ORDER BY p.bought_on DESC, p.id DESC',
        [$workspaceId]
    );
}

function availableMarks(int $workspaceId, int $limit = 6): array
{
    $limit = max(1, $limit);
    $usedMarks = run('SELECT mark FROM purchases WHERE workspace_id=?', [$workspaceId])->fetchAll(PDO::FETCH_COLUMN);
    $usedSet = array_flip($usedMarks);
    $options = [];
    for ($markId = 1; count($options) < $limit; $markId++) {
        if (!isset($usedSet[$markId])) {
            $options[] = $markId;
        }
    }
    return $options;
}

function alerts(int $workspaceId): array
{
    return rows(
        'SELECT a.*, n.reference, n.reason, n.batch AS target_batch, n.state AS notice_state,
                n.published_at, n.withdrawn_at, p.bought_on, p.pharmacy, p.mark, p.batch,
                p.product_id, p.quantity, p.state AS packet_state, m.name, m.maker, m.form, m.art
         FROM alerts a
         JOIN notices n ON a.workspace_id=n.workspace_id AND n.id=a.notice_id
         JOIN purchases p ON a.workspace_id=p.workspace_id AND p.id=a.purchase_id
         JOIN products m ON a.workspace_id=m.workspace_id AND m.id=p.product_id
         WHERE a.workspace_id=?
         ORDER BY a.id DESC',
        [$workspaceId]
    );
}

/** Project current active matches from the newest-first alert history. */
function currentMatches(array $history): array
{
    $seen = [];
    $active = [];
    foreach ($history as $alert) {
        $pairKey = $alert['purchase_id'].'/'.$alert['notice_id'];
        if (isset($seen[$pairKey])) {
            continue;
        }
        $seen[$pairKey] = true;
        if (in_array($alert['kind'], ['Exact', 'Possible'], true)) {
            $active[] = $alert;
        }
    }
    // Keep confirmed matches ahead of possible matches; PHP 8 usort preserves newest-first ties.
    $rank = static fn(array $row): int => match ($row['kind']) {
        'Exact' => 0,
        'Possible' => 1,
        default => 2,
    };
    usort($active, static fn(array $left, array $right): int => $rank($left) <=> $rank($right));
    return $active;
}

function matchKind(?string $packetBatch, ?string $noticeBatch): ?string
{
    if ($noticeBatch === null || $packetBatch === $noticeBatch) {
        return 'Exact';
    }
    return $packetBatch === null ? 'Possible' : null;
}

/**
 * Reconcile saved packets and non-draft notices for one product.
 * Optional $purchaseId / $noticeId scope the check to just the changed record.
 * NULL on a notice means all batches; NULL on a purchase means unknown batch.
 */
function reconcile(int $workspaceId, int $productId, ?int $purchaseId = null, ?int $noticeId = null): void
{
    $workspace = one('SELECT channels FROM workspaces WHERE id=?', [$workspaceId]);
    $channels = $workspace['channels'] ?? '';
    $sql = "SELECT p.id AS packet, p.batch, n.id AS notice, n.batch AS target, n.state,
                (SELECT a.kind FROM alerts a
                 WHERE a.workspace_id=p.workspace_id AND a.purchase_id=p.id AND a.notice_id=n.id
                 ORDER BY a.id DESC LIMIT 1) AS last_kind
            FROM purchases p
            JOIN notices n ON n.product_id=p.product_id AND p.workspace_id=n.workspace_id
            WHERE p.workspace_id=? AND p.product_id=? AND n.state<>'Draft'";
    $args = [$workspaceId, $productId];
    if ($purchaseId !== null) {
        $sql .= ' AND p.id=?';
        $args[] = $purchaseId;
    }
    if ($noticeId !== null) {
        $sql .= ' AND n.id=?';
        $args[] = $noticeId;
    }
    $sql .= ' ORDER BY p.id';

    foreach (rows($sql, $args) as $pair) {
        $lastKind = $pair['last_kind'];
        $nextKind = matchKind($pair['batch'], $pair['target']);
        if ($pair['state'] === 'Withdrawn') {
            $nextKind = in_array($lastKind, ['Exact', 'Possible'], true) ? 'Withdrawn' : null;
        } elseif (!$nextKind && $lastKind === 'Possible') {
            $nextKind = 'Different';
        }
        if (!$nextKind || $lastKind === $nextKind) {
            continue;
        }
        run(
            'UPDATE alerts SET read_at=COALESCE(read_at, NOW()) WHERE workspace_id=? AND purchase_id=? AND notice_id=?',
            [$workspaceId, $pair['packet'], $pair['notice']]
        );
        run(
            'INSERT INTO alerts (workspace_id, purchase_id, notice_id, kind, channels) VALUES (?,?,?,?,?)',
            [$workspaceId, $pair['packet'], $pair['notice'], $nextKind, $channels]
        );
    }
}

function recordPacket(
    int $workspaceId,
    int $productId,
    ?string $batch,
    int $quantity,
    string $pharmacy,
    string $boughtOn,
    ?string $expiresOn,
    int $mark,
    string $requestKey,
    string $source = 'Manual'
): int {
    $cleanBatchValue = $batch === null ? null : cleanBatch($batch);
    $existing = one('SELECT * FROM purchases WHERE workspace_id=? AND request_key=?', [$workspaceId, $requestKey]);
    if ($existing) {
        $matches = (int)$existing['product_id'] === $productId
            && $existing['batch'] === $cleanBatchValue
            && (int)$existing['quantity'] === $quantity
            && $existing['pharmacy'] === $pharmacy
            && $existing['bought_on'] === $boughtOn
            && $existing['expires_on'] === $expiresOn
            && (int)$existing['mark'] === $mark
            && $existing['source'] === $source;
        validate($matches, 'That form was already submitted for a different packet. Please close and try again.');
        return (int) $existing['id'];
    }
    product($workspaceId, $productId);
    validate($quantity >= 1 && $quantity <= 999, 'Please enter a quantity between 1 and 999.');
    validate($mark >= 1 && $mark <= 4294967295, 'Please pick a valid envelope mark.');
    validate(
        !one('SELECT id FROM purchases WHERE workspace_id=? AND mark=?', [$workspaceId, $mark]),
        'That envelope mark is already in use. Please choose another one.'
    );
    run(
        'INSERT INTO purchases
         (workspace_id, product_id, batch, quantity, pharmacy, bought_on, expires_on, mark, request_key, source)
         VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$workspaceId, $productId, $cleanBatchValue, $quantity, $pharmacy, $boughtOn, $expiresOn, $mark, $requestKey, $source]
    );
    $packetId = (int) db()->lastInsertId();
    reconcile($workspaceId, $productId, $packetId);
    return $packetId;
}

function addBatch(int $workspaceId, int $packetId, string $batch): void
{
    $packet = one('SELECT product_id FROM purchases WHERE workspace_id=? AND id=? AND batch IS NULL', [$workspaceId, $packetId]);
    validate((bool)$packet, 'A batch number is already saved for this packet.');
    run('UPDATE purchases SET batch=? WHERE workspace_id=? AND id=?', [cleanBatch($batch), $workspaceId, $packetId]);
    reconcile($workspaceId, (int)$packet['product_id'], $packetId);
}

function notices(int $workspaceId): array
{
    return rows(
        'SELECT n.*, m.name, m.maker, m.form, m.art
         FROM notices n
         JOIN products m ON m.workspace_id=n.workspace_id AND m.id=n.product_id
         WHERE n.workspace_id=?
         ORDER BY n.id DESC',
        [$workspaceId]
    );
}

function draft(int $workspaceId, int $productId, ?string $batch, string $reference, string $reason): int
{
    product($workspaceId, $productId);
    validate($reference !== '' && $reason !== '', 'Please enter a notice reference and reason.');
    validate(!one('SELECT id FROM notices WHERE workspace_id=? AND reference=?', [$workspaceId, $reference]), 'Please use a new notice reference.');
    $cleanBatchValue = $batch === null ? null : cleanBatch($batch);
    run(
        'INSERT INTO notices (workspace_id, product_id, batch, reference, reason) VALUES (?,?,?,?,?)',
        [$workspaceId, $productId, $cleanBatchValue, $reference, $reason]
    );
    return (int) db()->lastInsertId();
}

function review(int $workspaceId, int $noticeId, bool $withdraw): void
{
    $notice = one('SELECT product_id, state FROM notices WHERE workspace_id=? AND id=?', [$workspaceId, $noticeId]);
    if ($withdraw) {
        validate($notice !== null && $notice['state'] === 'Published', 'This notice is not published or was already cancelled.');
        run("UPDATE notices SET state='Withdrawn', withdrawn_at=NOW() WHERE workspace_id=? AND id=?", [$workspaceId, $noticeId]);
    } else {
        validate($notice !== null && $notice['state'] === 'Draft', 'This notice was already published or is unavailable.');
        run("UPDATE notices SET state='Published', published_at=NOW() WHERE workspace_id=? AND id=?", [$workspaceId, $noticeId]);
    }
    reconcile($workspaceId, (int)$notice['product_id'], null, $noticeId);
}

function blocked(int $workspaceId, int $productId, string $batch): bool
{
    return (bool) one(
        "SELECT id FROM notices
         WHERE workspace_id=? AND product_id=? AND state='Published' AND (batch IS NULL OR batch=?)",
        [$workspaceId, $productId, $batch]
    );
}

function sell(int $workspaceId, string $store, int $productId, string $batch, int $quantity, string $invoice): string
{
    validate(in_array($store, STORES, true), 'Please choose a demo pharmacy.');
    validate($invoice !== '', 'Please enter an invoice reference.');
    $productRow = product($workspaceId, $productId);
    $cleanBatchValue = cleanBatch($batch);
    validate($quantity >= 1 && $quantity <= 999, 'Please enter a quantity between 1 and 999.');
    $existing = one('SELECT * FROM receipts WHERE workspace_id=? AND store=? AND invoice=?', [$workspaceId, $store, $invoice]);
    if ($existing) {
        $sameSale = (int)$existing['product_id'] === $productId
            && $existing['batch'] === $cleanBatchValue
            && (int)$existing['quantity'] === $quantity;
        validate($sameSale, 'That invoice number was already used for a different sale.');
        return $existing['code'];
    }
    validate(
        !blocked($workspaceId, $productId, $cleanBatchValue),
        'Sale blocked. A published recall covers '.$productRow['name'].' batch '.$cleanBatchValue.'. Please check the notice before selling.'
    );
    $code = strtoupper(bin2hex(random_bytes(6)));
    run(
        'INSERT INTO receipts (workspace_id, store, product_id, batch, quantity, invoice, code) VALUES (?,?,?,?,?,?,?)',
        [$workspaceId, $store, $productId, $cleanBatchValue, $quantity, $invoice, $code]
    );
    return $code;
}

function receipt(int $workspaceId, string $code): array
{
    $receiptRow = one(
        'SELECT r.*, m.name, m.form, m.maker, m.art
         FROM receipts r
         JOIN products m ON m.workspace_id=r.workspace_id AND m.id=r.product_id
         WHERE r.workspace_id=? AND r.code=? AND r.claimed_at IS NULL',
        [$workspaceId, $code]
    );
    validate((bool)$receiptRow, 'This receipt code was not found or has already been claimed.');
    return $receiptRow;
}

function claim(int $workspaceId, string $code, int $mark): int
{
    $receiptRow = receipt($workspaceId, $code);
    $packetId = recordPacket(
        $workspaceId,
        (int)$receiptRow['product_id'],
        $receiptRow['batch'],
        (int)$receiptRow['quantity'],
        $receiptRow['store'],
        date('Y-m-d', strtotime($receiptRow['created_at'].' UTC')),
        null,
        $mark,
        bin2hex(random_bytes(16)),
        'Pharmacy'
    );
    run('UPDATE receipts SET claimed_at=NOW() WHERE workspace_id=? AND id=?', [$workspaceId, $receiptRow['id']]);
    return $packetId;
}

function connectStore(int $workspaceId, string $store): string
{
    validate(in_array($store, STORES, true), 'Please choose a demo pharmacy.');
    $link = one('SELECT customer_code FROM pharmacy_links WHERE workspace_id=? AND store=?', [$workspaceId, $store]);
    if ($link) {
        return $link['customer_code'];
    }
    $code = 'DM-'.strtoupper(bin2hex(random_bytes(4)));
    run('INSERT INTO pharmacy_links (workspace_id, store, customer_code) VALUES (?,?,?)', [$workspaceId, $store, $code]);
    audit($workspaceId, ROLES['customer'], 'Connected '.$store.' for automatic packet saving.');
    return $code;
}

function disconnectStore(int $workspaceId, string $store, string $code): void
{
    $result = run('DELETE FROM pharmacy_links WHERE workspace_id=? AND store=? AND customer_code=?', [$workspaceId, $store, $code]);
    validate($result->rowCount() === 1, 'This connection already changed. Please refresh your account page.');
    audit($workspaceId, ROLES['customer'], 'Disconnected '.$store.'.');
}

/**
 * With store-specific consent, issue and link the receipt in one transaction.
 * The caller holds the workspace lock across consent check, sale, and sync log.
 */
function checkout(
    int $workspaceId,
    string $store,
    int $productId,
    string $batch,
    int $quantity,
    string $invoice,
    string $customerCode = ''
): array {
    validate(in_array($store, STORES, true), 'Please choose a demo pharmacy.');
    $wantsAutoLink = $customerCode !== '';
    if ($wantsAutoLink) {
        $link = one('SELECT customer_code FROM pharmacy_links WHERE workspace_id=? AND store=?', [$workspaceId, $store]);
        validate(
            $link !== null && hash_equals($link['customer_code'], $customerCode),
            'No active connection for that customer code at this pharmacy. No sale was recorded.'
        );
    }
    $existing = one('SELECT code FROM receipts WHERE workspace_id=? AND store=? AND invoice=?', [$workspaceId, $store, $invoice]);
    $receiptCode = sell($workspaceId, $store, $productId, $batch, $quantity, $invoice);
    if ($existing) {
        $sync = one('SELECT purchase_id FROM synced_sales WHERE workspace_id=? AND receipt_code=?', [$workspaceId, $receiptCode]);
        $wasAutoLinked = (bool)$sync;
        validate($wasAutoLinked === $wantsAutoLink, 'That invoice already exists with a different linking method.');
        return [$receiptCode, $sync['purchase_id'] ?? null];
    }
    audit($workspaceId, $store, 'Issued invoice '.$invoice);
    if (!$wantsAutoLink) {
        return [$receiptCode, null];
    }
    $nextMark = availableMarks($workspaceId, 1)[0];
    $purchaseId = claim($workspaceId, $receiptCode, $nextMark);
    run(
        'INSERT INTO synced_sales (workspace_id, receipt_code, purchase_id, channels)
         SELECT id, ?, ?, channels FROM workspaces WHERE id=?',
        [$receiptCode, $purchaseId, $workspaceId]
    );
    return [$receiptCode, $purchaseId];
}

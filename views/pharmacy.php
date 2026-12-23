<?php
$store = ROLES[$role];
$issued = $_SESSION['issued_receipt'] ?? null;
unset($_SESSION['issued_receipt']);
$receipts = rows(
    'SELECT r.*, m.name, m.form, m.maker, m.art, p.mark
     FROM receipts r
     LEFT JOIN synced_sales s ON s.workspace_id=r.workspace_id AND s.receipt_code=r.code
     LEFT JOIN purchases p ON p.workspace_id=s.workspace_id AND p.id=s.purchase_id
     JOIN products m ON m.id=r.product_id AND m.workspace_id=r.workspace_id
     WHERE r.workspace_id=? AND r.store=?
     ORDER BY r.id DESC',
    [$workspaceId, $store]
);
$published = array_filter($notices, static fn(array $notice): bool => $notice['state'] === 'Published');
?>
<div class="page-title"><div><h1><?=h($store)?></h1><p>Pharmacy counter · One packet per sample receipt</p></div>
<button class="btn" type="button" data-open="roles"><?=icon('arrow-right-left')?>Switch role</button></div>
<?php foreach ($receipts as $receiptRow): if ($issued !== $receiptRow['code'] || !$receiptRow['mark']) continue; ?>
    <section class="panel checkout-mark">
        <span class="symbol"><?=mark($receiptRow['mark'])?></span>
        <div><h3><?=h(markName($receiptRow['mark']))?></h3>
        <p><?=h($receiptRow['name'])?> · Batch <?=h($receiptRow['batch'])?> · <?=h(quantity($receiptRow))?></p>
        <small>Keep the printed words visible and the seal intact. Switch to Customer to view the confirmation.</small></div>
    </section>
<?php endforeach ?>
<div class="split account-grid">
    <section class="panel">
        <h2>Record a sale</h2>
        <p>Active recalls are checked before a receipt is created.</p>
        <form method="post" class="stack separated">
            <?=fields('sale')?>
            <label>Invoice number<input type="text" name="invoice" value="RX-<?=strtoupper(bin2hex(random_bytes(3)))?>" required maxlength="25"></label>
            <label>Medicine<select name="product" required><option value="">Choose a medicine</option><?php productOptions($catalog); ?></select></label>
            <div class="pair">
                <label>Batch number<input name="batch" type="text" placeholder="As printed" required maxlength="32" autocomplete="off"></label>
                <label>Quantity<input name="qty" type="number" value="1" min="1" max="999" required></label>
            </div>
            <label>Customer code <span class="subtle">(optional)</span><input name="customer_code" pattern="[Dd][Mm]-[A-Fa-f0-9]{8}" placeholder="DM-XXXXXXXX" maxlength="11" autocomplete="off"></label>
            <small>Paste a code from Customer → Account &amp; preferences → Connected pharmacies to save automatically. Leave blank for a one-time receipt code.</small>
            <button class="btn primary"><?=icon('shield-check')?>Check and issue receipt</button>
        </form>
    </section>
    <section class="panel">
        <h2>Active demo recalls</h2>
        <p>Try entering a listed batch to see the sale block in action.</p>
        <?php foreach ($published as $notice): ?>
            <div class="mini-notice">
                <?=art($notice)?><div><b><?=h($notice['name'])?></b><small><?=h($notice['maker'])?> · <?=h($notice['reference'])?></small>
                <span class="badge exact"><?=icon('triangle-alert', 14)?><?=h($notice['batch'] === null ? 'All batches' : 'Batch '.$notice['batch'])?></span></div>
            </div>
        <?php endforeach ?>
        <?php if (!$published): ?><p>No active recalls right now.</p><?php endif ?>
    </section>
</div>
<div class="section-heading"><h2>Issued receipts</h2><p>For an unlinked sale, copy its code, switch to Customer, and choose Purchases → Link receipt.</p></div>
<?php if (!$receipts): blank('receipt-text', 'No sales yet', 'Record a sale above to get a one-time receipt code.'); else: ?>
<section class="panel rows">
<?php foreach ($receipts as $receiptRow): ?>
    <div class="event <?=$issued === $receiptRow['code'] ? 'highlight' : ''?>">
        <?=art($receiptRow)?><div class="event-main"><b><?=h($receiptRow['name'])?></b><small>Batch <?=h($receiptRow['batch'])?> · <?=h(quantity($receiptRow))?></small><small><?=h($receiptRow['invoice'])?> · <?=eventTime($receiptRow['created_at'])?></small></div>
        <?php if (!$receiptRow['claimed_at']): ?>
            <button class="btn small" type="button" data-copy="<?=h($receiptRow['code'])?>" title="Copy receipt code"><?=icon('copy', 16)?><span class="copy-label"><?=h($receiptRow['code'])?></span></button>
        <?php elseif ($receiptRow['mark']): ?><span class="badge monitor"><?=icon('check', 15)?>Linked · <?=h(markName($receiptRow['mark']))?></span>
        <?php else: ?><span class="badge monitor"><?=icon('check', 15)?>Linked</span><?php endif ?>
    </div>
<?php endforeach ?>
</section>
<?php endif ?>

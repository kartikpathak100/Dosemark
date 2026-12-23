<?php $packet = $focus; $match = $byPacket[$id] ?? null; $added = queryParam('new') === '1'; ?>
<a class="back" href="/?page=medicine&amp;id=<?=$packet['product_id']?>"><?=icon('arrow-left')?>Purchase history</a>
<div class="page-title">
    <div class="product-title"><?=art($packet)?><div><h1><?=h($packet['name'])?></h1><p><?=h($packet['form'].' · '.$packet['maker'])?></p></div></div>
    <?=badge(status($packet, $match))?>
</div>
<?php if ($added): ?>
<div role="status" class="flash ok"><?=icon('circle-check', 20)?><span>Packet saved! Draw your symbol on the outside of the box or envelope now.</span><button type="button" data-dismiss aria-label="Dismiss"><?=icon('x')?></button></div>
<?php endif ?>
<?php foreach ($active as $notice): if ($notice['purchase_id'] !== $id) continue; ?>
<a class="callout <?=$notice['kind'] === 'Exact' ? 'danger' : 'caution'?>" href="/?page=alert&amp;id=<?=$notice['id']?>">
    <?=icon('triangle-alert', 22)?><div><b><?=eventLabel($notice)?> · <?=h($notice['reference'])?></b><p><?=alertCopy($notice)?></p></div><strong>Review alert <?=icon('arrow-right')?></strong>
</a>
<?php endforeach ?>
<?php $auto = one('SELECT channels FROM synced_sales WHERE workspace_id=? AND purchase_id=?', [$workspaceId, $id]); ?>
<div class="split packet-layout">
    <section class="panel">
        <h2>Packet details</h2>
        <?php
        $addedVia = match (true) {
            (bool)$auto => 'Connected pharmacy',
            $packet['source'] === 'Pharmacy' => 'Pharmacy receipt',
            $packet['source'] === 'Scan' => 'Scanned from photo',
            default => 'Typed by hand',
        };
        ?>
        <dl class="facts">
            <dt>Batch number</dt><dd><?=h($packet['batch'] ?? 'Unknown')?></dd>
            <dt>Quantity</dt><dd><?=h(quantity($packet))?></dd>
            <dt>Purchase date</dt><dd><?=niceDate($packet['bought_on'])?></dd>
            <dt>Pharmacy</dt><dd><?=h($packet['pharmacy'])?></dd>
            <dt>Expiry month</dt><dd><?=$packet['expires_on'] ? date('M Y', strtotime($packet['expires_on'])) : 'Not recorded'?></dd>
            <dt>Added via</dt><dd><?=$addedVia?></dd>
        </dl>
        <?php if ($packet['batch'] === null): ?>
        <div class="callout caution compact"><?=icon('circle-alert')?><div><b>Batch missing</b><p>Look on the strip or bill for “B.No.” or “LOT”. If you cannot read it, leave it blank — the envelope symbol alone cannot identify the batch.</p></div></div>
        <form method="post" class="stack separated">
            <?=fields('batch', ['id' => $id, 'back' => 'page=packet&id='.$id])?>
            <label>Printed batch number<input name="batch" maxlength="32" required placeholder="Type exactly as printed" autocomplete="off"></label>
            <small>Double-check first — once saved, the batch number cannot be edited.</small>
            <button class="btn primary">Save and check batch</button>
        </form>
        <?php endif ?>
        <form method="post" class="stack separated">
            <?=fields('state', ['id' => $id, 'back' => 'page=packet&id='.$id])?>
            <label>Packet status<select name="state" data-initial-state="<?=h($packet['state'])?>"><?php foreach (STATES as $stateOption): ?><option <?=$stateOption === $packet['state'] ? 'selected' : ''?>><?=$stateOption?></option><?php endforeach ?></select></label>
            <small>Even finished, returned, or thrown-away packs stay in your history so you hear about late recalls.</small>
            <button class="btn" data-state-save>Update status</button>
        </form>
    </section>
    <aside class="panel aside centered">
        <h2>Your envelope symbol</h2>
        <div class="big-mark"><?=mark($packet['mark'])?></div>
        <h3><?=h(markName($packet['mark']))?></h3>
        <p>Draw this on the outside of the box or envelope. Keep the printed words visible and the seal intact.</p>
        <a class="btn" href="/">Back to my medicines</a>
        <div><button class="link" type="button" data-open="finder">Find another symbol <?=icon('arrow-right', 16)?></button></div>
        <?php if ($auto): ?>
            <section class="separated">
                <h3>Purchase confirmation</h3>
                <p>Sample previews only — nothing is actually sent and no personal details leave this app.</p>
                <?php messagePreviews($auto['channels'], 'Dosemark demo. '.$packet['pharmacy'].' saved a packet. Mark the outer envelope "'.markName($packet['mark']).'". Keep printed details visible. Ask the shop about errors.'); ?>
            </section>
        <?php endif ?>
    </aside>
</div>

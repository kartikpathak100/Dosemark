<?php
$alert = $focus;
$latest = array_find(
    $events,
    static fn(array $entry): bool => $entry['notice_id'] === $alert['notice_id'] && $entry['purchase_id'] === $alert['purchase_id']
) ?? $alert;
$stale = $latest['id'] !== $alert['id'];
$liveAlert = !$stale && in_array($alert['kind'], ['Exact', 'Possible'], true);
?>
<a class="back" href="/?page=alerts"><?=icon('arrow-left')?>All alerts</a>
<div class="page-title">
    <div><h1><?=$stale ? 'Updated alert' : eventLabel($alert)?></h1><p>Practice notice <?=h($alert['reference'])?> · <?=eventTime($alert['created_at'])?></p></div>
    <?php if (!$alert['read_at']): ?><form method="post"><?=fields('read', ['id' => $id])?><button class="btn"><?=icon('check-check')?>Mark as read</button></form><?php endif ?>
</div>
<?php if ($stale): ?>
    <a class="callout info" href="/?page=alert&amp;id=<?=$latest['id']?>">A newer update replaces this message. <strong>See update <?=icon('arrow-right')?></strong></a>
<?php else: ?>
    <div class="callout <?=$liveAlert ? ($alert['kind'] === 'Exact' ? 'danger' : 'caution') : 'info'?>"><?=icon($liveAlert ? 'triangle-alert' : 'info', 23)?><p><?=alertCopy($alert)?></p></div>
<?php endif ?>
<div class="split">
    <div class="stack">
        <section class="panel">
            <div class="product-title"><?=art($alert)?><div><h2><?=h($alert['name'])?></h2><p><?=h($alert['form'].' · '.$alert['maker'])?></p></div></div>
            <dl class="facts">
                <dt>Affected batches</dt><dd><?=h($alert['target_batch'] === null ? 'All batches' : 'Batch '.$alert['target_batch'])?></dd>
                <?php if ($alert['kind'] === 'Possible' && $alert['batch'] !== null): ?>
                    <dt>Batch when alerted</dt><dd>Not recorded yet</dd>
                <?php endif ?>
                <dt>Your saved batch</dt><dd><?=h($alert['batch'] ?? 'Unknown')?></dd>
                <dt>Purchase</dt><dd><?=niceDate($alert['bought_on'])?> · <?=h(quantity($alert))?></dd>
                <dt>Pharmacy</dt><dd><?=h($alert['pharmacy'])?></dd>
                <dt>Packet status</dt><dd><?=h($alert['packet_state'])?></dd>
            </dl>
            <?php if ($liveAlert && $alert['packet_state'] !== 'Current'): ?>
                <h3>This is a past purchase</h3>
                <p>Keep the batch number, purchase date, and notice reference. If you already took a medicine from a real recall, ask your pharmacist or doctor what to do next.</p>
            <?php endif ?>
            <h3>Why this recall was issued</h3>
            <p><?=h($alert['reason'])?></p>
            <p class="note">Practice notice only — not from a real health agency.</p>
            <a class="link" href="/?page=packet&amp;id=<?=$alert['purchase_id']?>">Open packet details <?=icon('arrow-right', 16)?></a>
        </section>
        <?php if (!$stale): ?>
        <section class="panel">
            <h2>Alert previews</h2>
            <p>Nothing is actually sent. Here is how this alert would look by text, WhatsApp, or email.</p>
            <?php messagePreviews($alert['channels'], alertMessage($alert)); ?>
        </section>
        <?php endif ?>
    </div>
    <aside class="panel aside centered">
        <h2>Find this packet</h2>
        <div class="big-mark"><?=mark($alert['mark'])?></div>
        <h3><?=h(markName($alert['mark']))?></h3>
        <p>Look for this symbol on your box or envelope. Check the name, strength, and company, then compare the printed batch.</p>
        <?php if ($liveAlert && $alert['target_batch'] !== null): ?>
            <form id="compare" class="stack" data-product="<?=$alert['product_id']?>" data-batch="<?=h($alert['target_batch'])?>">
                <label>Printed batch on this packet<input type="text" name="compare" placeholder="As printed, including zeros" autocomplete="off" required maxlength="32"></label>
                <button class="btn primary">Compare batch</button>
                <button type="button" class="btn" data-compare-scan><?=icon('scan-line')?>Read from photo</button>
                <output aria-live="polite"></output>
            </form>
        <?php endif ?>
        <small>If you cannot read a strip, do not guess. Check the bill or ask your pharmacist. Never change treatment based on this demo.</small>
        <button class="link" type="button" data-open="finder">See your other marks <?=icon('arrow-right', 16)?></button>
    </aside>
</div>

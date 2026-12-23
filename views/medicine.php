<?php $medicine = $focus['product']; $match = $focus['match']; ?>
<a class="back" href="/"><?=icon('arrow-left')?>My medicines</a>
<div class="page-title">
    <div class="product-title"><?=art($medicine)?><div><h1><?=h($medicine['name'])?></h1><p><?=h($medicine['form'].' · '.$medicine['maker'])?></p></div></div>
    <button class="btn primary" type="button" data-add="<?=$id?>"><?=icon('plus')?>Add another packet</button>
</div>
<?php if ($match): ?>
    <a class="callout <?=$match['kind'] === 'Exact' ? 'danger' : 'caution'?>" href="/?page=alert&amp;id=<?=$match['id']?>">
        <?=icon('triangle-alert', 22)?><div><b><?=eventLabel($match)?></b>
        <p><?=h($match['batch'] !== null ? 'Batch '.$match['batch'] : 'Batch unknown')?> · <?=niceDate($match['bought_on'])?> · <?=h(markName($match['mark']))?> · <?=h($match['packet_state'])?></p></div>
        <strong>Review alert <?=icon('arrow-right')?></strong>
    </a>
<?php endif ?>
<div class="split">
    <section class="panel">
        <h2>Purchase history</h2><p>Tap any purchase to check its envelope symbol and batch details.</p>
        <div class="timeline">
        <?php foreach ($focus['packets'] as $packet): ?>
            <a class="history-entry" href="/?page=packet&amp;id=<?=$packet['id']?>">
                <span class="symbol"><?=mark($packet['mark'])?></span>
                <div>
                    <b><?=niceDate($packet['bought_on'])?> · <?=h($packet['pharmacy'])?></b>
                    <small><?=h($packet['batch'] === null ? 'Unknown batch' : 'Batch '.$packet['batch'])?> · <?=h(quantity($packet))?> · <?=h($packet['state'])?></small>
                    <?=badge(status($packet, $byPacket[$packet['id']] ?? null))?>
                </div>
                <?=icon('chevron-right')?>
            </a>
        <?php endforeach ?>
        </div>
    </section>
    <aside class="panel aside">
        <div class="mark-line"><?php foreach (array_slice($focus['packets'], 0, 3) as $packet): ?><span class="symbol"><?=mark($packet['mark'])?></span><?php endforeach ?></div>
        <h2>Same medicine, different packs</h2>
        <p>Every purchase gets its own envelope symbol, even if the batch number matches. Always double-check the printed batch.</p>
        <button class="link" type="button" data-open="finder">Find a packet by mark <?=icon('arrow-right', 16)?></button>
    </aside>
</div>

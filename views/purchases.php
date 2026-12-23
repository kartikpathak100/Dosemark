<div class="page-title">
    <div><h1>Purchases</h1><p>Every packet you saved, including finished ones.</p></div>
    <div class="actions">
        <button class="btn" type="button" data-open="finder"><?=icon('pen-line')?>Find by mark</button>
        <button class="btn" type="button" data-open="receipt"><?=icon('receipt-text')?>Link receipt</button>
        <button class="btn primary" type="button" data-add><?=icon('plus')?>Add medicine</button>
    </div>
</div>
<section data-collection>
    <div class="toolbar">
        <div class="tabs" role="group" aria-label="Filter purchases">
            <button type="button" data-filter="all" aria-pressed="true">All purchases</button>
            <button type="button" data-filter="current" aria-pressed="false">Current</button>
            <button type="button" data-filter="past" aria-pressed="false">Past</button>
        </div>
        <label class="search"><?=icon('search')?><input type="search" data-search aria-label="Search purchases" placeholder="Medicine, shop, batch…"></label>
    </div>
    <div class="panel rows">
        <?php foreach ($packets as $packet): ?>
        <a class="record" data-item="<?=h(implode(' ', [$packet['batch'], $packet['name'], $packet['maker'], $packet['pharmacy'], markName($packet['mark'])]))?>" data-groups="all <?=$packet['state'] === 'Current' ? 'current' : 'past'?>" href="/?page=packet&amp;id=<?=$packet['id']?>">
            <?=art($packet)?>
            <div class="identity"><h3><?=h($packet['name'])?></h3><small><?=h(quantity($packet))?> · <?=h($packet['state'])?></small></div>
            <div class="bought"><?=niceDate($packet['bought_on'])?><small><?=h($packet['pharmacy'])?></small></div>
            <div class="batch-col"><span class="symbol"><?=mark($packet['mark'])?></span><?=h($packet['batch'] ?? 'Unknown')?></div>
            <div class="row-state"><?=badge(status($packet, $byPacket[$packet['id']] ?? null))?></div>
            <?=icon('chevron-right')?>
        </a>
        <?php endforeach ?>
    </div>
    <div data-empty hidden>
        <?php blank('receipt-text', 'No purchases match', 'Try clearing your search or picking another tab.'); ?>
        <div class="empty-actions"><button type="button" class="btn" data-reset-filter>Show all purchases</button></div>
    </div>
</section>

<?php
$live = array_filter($groups, static fn(array $group): bool => $group['active']);
// Past-only medicines stay accessible under the Past and Needs attention filters.
$attention = array_filter($groups, static fn(array $group): bool => $group['status'] !== 'monitor');
$currentCount = count(array_filter($packets, static fn(array $packet): bool => $packet['state'] === 'Current'));
$lead = $active[0] ?? null;
?>
<div class="page-title">
    <div><h1>My medicines</h1><p><?=plural(count($live), 'medicine')?> · <?=plural($currentCount, 'current packet')?></p></div>
    <div class="actions">
        <button class="btn" type="button" data-scan><?=icon('scan-line', 20)?> Scan packet</button>
        <button class="btn primary" type="button" data-add><?=icon('plus', 20)?> Add medicine</button>
    </div>
</div>
<?php
$syncedId = $_SESSION['synced_purchase'] ?? null;
unset($_SESSION['synced_purchase']);
if ($syncedId && ($sync = findById($packets, (int)$syncedId))): ?>
    <a class="callout info" href="/?page=packet&amp;id=<?=$sync['id']?>">
        <?=icon('package-check', 22)?><div><b><?=h($sync['pharmacy'])?> added <?=h($sync['name'])?></b>
        <p>Batch <?=h($sync['batch'])?> · <?=h(markName($sync['mark']))?></p></div><strong>View confirmation <?=icon('arrow-right')?></strong>
    </a>
<?php endif ?>
<?php if ($lead):
    $exact = $lead['kind'] === 'Exact'; ?>
    <section class="hero <?=$exact ? '' : 'warning'?>" aria-label="Priority notice">
        <div class="hero-copy">
            <div class="eyebrow"><?=icon($exact ? 'triangle-alert' : 'circle-alert', 17)?><?=$exact ? 'Simulated recall' : 'Demo batch check'?><?=$lead['packet_state'] === 'Current' ? '' : ' · Past purchase'?></div>
            <h2>Check your <?=h($lead['name'])?></h2>
            <p><?=$lead['batch'] !== null ? 'Batch <strong>'.h($lead['batch']).'</strong>' : 'Batch unknown'?><span>·</span> Bought <?=niceDate($lead['bought_on'])?><?=$lead['packet_state'] === 'Current' ? '' : ' · '.h($lead['packet_state'])?></p>
            <a class="btn dark" href="/?page=alert&amp;id=<?=$lead['id']?>">Review alert <?=icon('arrow-right', 17)?></a>
            <?php if (count($active) > 1): ?><a class="more" href="/?page=alerts">+<?=count($active) - 1?> more</a><?php endif ?>
        </div>
        <div class="hero-art">
            <div class="rings"></div>
            <?php if ($lead['art'] === 'capsules'): ?>
            <div class="blister"><img src="/assets/images/hero.webp" fetchpriority="high" alt=""><span class="ink"><?=mark($lead['mark'])?></span></div>
            <?php else: ?>
            <div class="hero-product"><?=art($lead)?><div class="tag"><?=mark($lead['mark'])?></div></div>
            <?php endif ?>
            <div class="annotation">
                <span>Your mark</span>
                <svg viewBox="0 0 115 53" fill="none" aria-hidden="true"><path d="M109 38C65 72 30 32 58 24C82 19 72 68 9 7M10 22L7 5L25 6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"/></svg>
            </div>
        </div>
    </section>
<?php else: ?>
    <div class="callout info"><?=icon('shield-check', 24)?><div><b>No active alerts in this practice demo</b><p>This practice app cannot guarantee safety. Check any box or strip missing a batch number.</p></div></div>
<?php endif ?>
<section class="collection" aria-label="Medicine list" data-collection>
    <div class="toolbar">
        <div class="tabs" role="group" aria-label="Filter medicines">
        <?php foreach (['current' => 'Current', 'attention' => 'Needs attention', 'past' => 'Past'] as $key => $label): ?>
            <button type="button" data-filter="<?=$key?>" aria-pressed="<?=$key === 'current' ? 'true' : 'false'?>"><?=$label?><?php if ($key === 'attention' && $attention): ?><span><?=count($attention)?></span><?php endif ?></button>
        <?php endforeach ?>
        </div>
        <div class="tools">
            <label class="search"><?=icon('search', 18)?><input type="search" data-search aria-label="Search medicines or batches" placeholder="Search medicines..." maxlength="80"></label>
            <div class="mode" role="group" aria-label="View">
                <button type="button" aria-label="Grid view" title="Grid view" data-mode="grid" aria-pressed="true"><?=icon('layout-grid', 18)?></button>
                <button type="button" aria-label="List view" title="List view" data-mode="list" aria-pressed="false"><?=icon('list', 20)?></button>
            </div>
        </div>
    </div>
    <div class="cards">
    <?php foreach ($groups as $group):
        $medicine = $group['product'];
        $groupPackets = $group['packets'];
        $groupId = $medicine['product_id'];
        $visible = $group['active'];
        $showPackets = cardPackets($group, $byPacket);
        $knownBatches = array_filter(array_column($groupPackets, 'batch'), static fn(?string $val): bool => $val !== null);
        $batchCount = count(array_unique($knownBatches));
        $groupStatus = $group['status'];
        $match = $group['match'];
        $showStatus = $visible || $match ? $groupStatus : 'archived';
        if ($match && $match['packet_state'] !== 'Current') {
            $showStatus = 'past-'.$groupStatus;
        }
        $keywords = implode(' ', [$medicine['name'], $medicine['form'], $medicine['maker'], ...array_column($groupPackets, 'batch'), ...array_column($groupPackets, 'pharmacy')]); ?>
        <article class="card" data-item="<?=h($keywords)?>" data-groups="<?=$visible ? 'current' : 'past'?> <?=$groupStatus !== 'monitor' ? 'attention' : ''?>" <?=$visible ? '' : 'hidden'?>>
            <div class="card-name">
                <?=art($medicine)?>
                <div>
                    <h3><a href="/?page=medicine&amp;id=<?=$groupId?>"><?=h($medicine['name'])?></a></h3>
                    <p><?=h($medicine['form'])?> · <?=h($medicine['maker'])?></p>
                </div>
            </div>
            <details class="dropdown card-options">
                <summary aria-label="Options for <?=h($medicine['name'])?>"><?=icon('ellipsis', 21)?></summary>
                <div class="menu right">
                    <a href="/?page=medicine&amp;id=<?=$groupId?>"><?=icon('history')?>View history</a>
                    <button type="button" data-add="<?=$groupId?>"><?=icon('plus')?>Add another packet</button>
                    <?php if ($match): ?><a href="/?page=alert&amp;id=<?=$match['id']?>"><?=icon('bell')?>Review alert</a><?php endif ?>
                    <a href="/?page=packet&amp;id=<?=$groupPackets[0]['id']?>"><?=icon('package')?>Latest packet</a>
                </div>
            </details>
            <div class="card-status">
                <?=badge($showStatus)?>
                <div class="symbols">
                    <?php foreach (array_slice($showPackets, 0, 3) as $packet): ?>
                        <?php $caption = markName($packet['mark']).' · '.($packet['batch'] ?? 'Unknown batch').' · '.$packet['state']; ?>
                        <a href="/?page=packet&amp;id=<?=$packet['id']?>" class="symbol <?=isset($byPacket[$packet['id']]) ? 'matched-mark' : ''?>" title="<?=h($caption)?>" aria-label="<?=h($caption)?>"><?=mark($packet['mark'])?></a>
                    <?php endforeach ?>
                    <?php if (count($showPackets) > 3): ?><span>+<?=count($showPackets) - 3?></span><?php endif ?>
                </div>
            </div>
            <a href="/?page=medicine&amp;id=<?=$groupId?>" class="card-foot">
                <?=plural(count($groupPackets), 'purchase')?> <span>·</span> <?=$batchCount ? plural($batchCount, 'batch') : 'No batch number'?>
                <?=icon('chevron-right', 17)?>
            </a>
        </article>
    <?php endforeach ?>
    </div>
    <div data-empty hidden>
        <?php blank('search', 'No medicines match', 'Try clearing your search or switching tabs, or add a new packet above.'); ?>
        <div class="empty-actions"><button type="button" class="btn" data-reset-filter>Clear search and show current</button></div>
    </div>
    <p class="note"><?=icon('info', 15)?>Checks sample notices only. Having no alert does not prove a medicine is safe.</p>
</section>

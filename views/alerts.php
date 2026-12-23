<div class="page-title"><div><h1>Alerts</h1><p><?=plural(count($active), 'active match')?> · <?=$unread?> unread</p></div>
    <div class="actions"><button class="btn" type="button" data-open="finder"><?=icon('pen-line')?>Find by mark</button>
    <?php if ($unread): ?><form method="post"><?=fields('read_all')?><button class="btn"><?=icon('check-check')?>Mark all as read</button></form><?php endif ?></div>
</div>
<?php if (!$events): blank('bell', 'No alerts yet', 'New recall warnings and updates will appear here.'); else: ?>
<section class="panel rows">
    <?php foreach ($events as $alert):
        $stale = !isset($activeById[$alert['id']]) && in_array($alert['kind'], ['Possible', 'Exact'], true);
        $batchLine = match (true) {
            $alert['kind'] === 'Possible' => "Batch wasn't recorded yet",
            $alert['batch'] === null => 'Batch unknown',
            default => 'Batch '.$alert['batch'],
        };
    ?>
        <a class="event" href="/?page=alert&amp;id=<?=$alert['id']?>">
            <span class="symbol"><?=mark($alert['mark'])?></span>
            <div class="event-main">
                <b><?=h($alert['name'])?> <?php if (!$alert['read_at']): ?><span class="unread">New</span><?php endif ?></b>
                <small><?=h($batchLine)?> · Bought <?=niceDate($alert['bought_on'])?></small>
                <small><?=eventTime($alert['created_at'])?></small>
            </div>
            <?php if ($stale): ?><span class="badge">Updated</span><?php else: ?><?=badge(match ($alert['kind']) { 'Exact' => 'exact', 'Possible' => 'possible', default => $alert['kind'] })?><?php endif ?>
            <?=icon('chevron-right')?>
        </a>
    <?php endforeach ?>
</section>
<?php endif ?>
<p class="note"><?=icon('info', 15)?>Marking an alert as read does not clear the recall. Each affected packet gets its own alert.</p>

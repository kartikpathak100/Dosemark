<?php $editor = $role === 'editor'; ?>
<div class="page-title"><div><h1><?=$editor ? 'Notice editor' : 'Recall review'?></h1><p>Sample notices only — all roles share this practice list.</p></div>
    <button class="btn" type="button" data-open="roles"><?=icon('arrow-right-left')?>Switch role</button>
</div>
<div class="split">
    <div class="stack">
        <?php if ($editor): ?>
        <section class="panel">
            <h2>Draft a recall</h2>
            <p>Pick the exact medicine and batch number. Customers are not alerted until a reviewer publishes it.</p>
            <form method="post" class="stack separated">
                <?=fields('draft')?>
                <label>Notice reference<input name="reference" value="DEMO-<?=strtoupper(bin2hex(random_bytes(3)))?>" maxlength="32" required></label>
                <label>Medicine<select name="product" required><option value="">Choose a medicine</option><?php productOptions($catalog); ?></select></label>
                <label>Batch number<input name="batch" type="text" maxlength="32" required placeholder="As printed"></label>
                <label class="tick"><input type="checkbox" name="all_batches">This notice applies to ALL batches of this medicine.</label>
                <label>Reason for recall<textarea name="reason" required rows="3" maxlength="350" placeholder="Explain the issue in plain words."></textarea></label>
                <button class="btn primary"><?=icon('file-text')?>Submit for review</button>
            </form>
        </section>
        <?php endif ?>
        <h2>All recall notices</h2>
        <?php foreach ($notices as $notice): ?>
        <section class="panel">
            <div class="modal-heading"><b><?=h($notice['reference'])?></b><?=badge($notice['state'])?></div>
            <div class="mini-notice"><?=art($notice)?><div><h3><?=h($notice['name'])?></h3><small><?=h($notice['maker'].' · '.$notice['form'])?></small>
                <b><?=h($notice['batch'] === null ? 'All batches' : 'Batch '.$notice['batch'])?></b></div></div>
            <p><?=h($notice['reason'])?></p>
            <?php if (!$editor && $notice['state'] !== 'Withdrawn'): $publish = $notice['state'] === 'Draft'; ?>
                <form method="post" class="stack separated">
                    <?=fields($publish ? 'publish' : 'withdraw', ['id' => $notice['id']])?>
                    <label class="tick"><input type="checkbox" name="confirm" required><?=$publish ? 'I double-checked the medicine name and affected batches.' : 'Cancel this notice and send an update to affected packets.'?></label>
                    <button class="btn <?=$publish ? 'primary' : ''?>"><?=$publish ? 'Publish demo recall' : 'Withdraw notice'?></button>
                </form>
            <?php endif ?>
        </section>
        <?php endforeach ?>
    </div>
    <aside class="stack">
        <section class="panel aside">
            <h2>Try a missing batch</h2>
            <p>Draft a notice for Cofnera 100 ml, batch <b>CF-103</b>. Switch to Reviewer, publish it, then open Customer alerts. The bottle without a batch number will show a possible match.</p>
            <p>Add the printed batch to that bottle to watch the result update.</p>
        </section>
        <section class="panel">
            <h2>Review activity</h2>
            <?php foreach (rows("SELECT * FROM activity WHERE workspace_id=? AND actor IN ('Notice editor','Reviewer') ORDER BY id DESC LIMIT 12", [$workspaceId]) as $event): ?>
            <div class="log"><b><?=h($event['description'])?></b><small><?=h($event['actor'])?> · <?=eventTime($event['created_at'])?></small></div>
            <?php endforeach ?>
        </section>
    </aside>
</div>

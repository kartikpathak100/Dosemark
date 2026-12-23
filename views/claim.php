<?php $receiptRow = $focus; ?>
<a class="back" href="/?page=purchases"><?=icon('arrow-left')?>Purchases</a>
<div class="page-title"><div><h1>Review purchase</h1><p>Check that this is your sample receipt before saving it.</p></div></div>
<div class="panel narrow">
    <div class="product-title"><?=art($receiptRow)?><div><h2><?=h($receiptRow['name'])?></h2><p><?=h($receiptRow['form'].' · '.$receiptRow['maker'])?></p></div></div>
    <dl class="facts">
        <dt>Pharmacy</dt><dd><?=h($receiptRow['store'])?></dd>
        <dt>Invoice</dt><dd><?=h($receiptRow['invoice'])?></dd>
        <dt>Batch</dt><dd><?=h($receiptRow['batch'])?></dd>
        <dt>Quantity</dt><dd><?=h(quantity($receiptRow))?></dd>
    </dl>
    <?php if (blocked($workspaceId, $receiptRow['product_id'], $receiptRow['batch'])): ?>
        <div class="callout danger"><?=icon('triangle-alert')?>This packet now matches a sample recall. Ask your pharmacist about any real medicine concerns.</div>
    <?php endif ?>
    <form method="post" class="stack">
        <?=fields('claim', ['code' => $receiptRow['code'], 'back' => 'page=purchases'])?>
        <?php markChooser($marks); ?>
        <label class="tick"><input type="checkbox" name="consent" required>Save this purchase to my medicine list for recall checks.</label>
        <button class="btn primary">Link to my medicines</button>
    </form>
</div>

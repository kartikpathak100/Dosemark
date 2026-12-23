<a class="back" href="/"><?=icon('arrow-left')?>My medicines</a>
<div class="page-title"><div><h1>Your account</h1><p>Practice account — use made-up details only.</p></div></div>
<div class="split account-grid">
    <section class="panel">
        <?php if (!$account['username']): ?>
        <h2>Save your medicine list</h2>
        <p>Pick a made-up username and password so you can come back to this list later. Without an account, your guest visit is temporary.</p>
        <form method="post" class="stack separated">
            <?=fields('signup', ['back' => 'page=account'])?>
            <label>Username<input name="username" type="text" autocomplete="username" placeholder="e.g. demo_student" required minlength="3" maxlength="30" pattern="[A-Za-z0-9_\-]{3,30}"></label>
            <label>Practice password<input name="password" autocomplete="new-password" type="password" minlength="12" maxlength="72" required placeholder="At least 12 characters"></label>
            <small>There is no “forgot password” reset here, so write it down — never reuse a real password.</small>
            <button class="btn primary">Save demo account</button>
        </form>
        <button class="link" type="button" data-open="login">Already have an account? Sign in</button>
        <?php else: ?>
        <h2><?=h($account['username'])?></h2><p>Your practice account is saved on this demo site.</p>
        <form class="separated" method="post"><?=fields('logout')?><button class="btn"><?=icon('log-out')?>Sign out</button></form>
        <?php endif ?>
    </section>
    <section class="panel">
        <h2>Alert previews</h2>
        <p>Pick how future sample alerts should look. Your inbox on this site is always on — no phone number or email is needed.</p>
        <form method="post" class="stack separated"><?=fields('settings')?>
            <?php foreach (CHANNELS as $channel): ?>
                <label class="tick"><input type="checkbox" name="<?=$channel?>" <?=in_array($channel, explode(',', $account['channels']), true) ? 'checked' : ''?>><?=$channel?></label>
            <?php endforeach ?>
            <button class="btn">Save preferences</button>
        </form>
    </section>
</div>

<section id="pharmacies">
    <div class="section-heading"><h2>Connected pharmacies</h2>
    <p>Let a participating demo pharmacy save packets for you automatically. Each shop gets its own code, and you can disconnect anytime without losing past medicines.</p></div>
    <div class="split account-grid">
    <?php
    $connections = array_column(rows('SELECT * FROM pharmacy_links WHERE workspace_id=?', [$workspaceId]), null, 'store');
    foreach (STORES as $store):
        $link = $connections[$store] ?? null; ?>
        <section class="panel">
            <h3><?=icon('store')?> <?=h($store)?></h3>
            <?php if ($link): ?>
                <p>Copy this code, switch to <?=h($store)?> in Demo mode, and paste it when recording a sale. It works only at this shop.</p>
                <button class="btn" type="button" data-copy="<?=h($link['customer_code'])?>" title="Copy customer code"><?=icon('copy')?><span class="copy-label"><?=h($link['customer_code'])?></span></button>
                <form method="post" class="separated">
                    <?=fields('disconnect', ['back' => 'page=account', 'store' => $store, 'customer_code' => $link['customer_code']])?>
                    <button class="link">Disconnect pharmacy</button>
                </form>
            <?php else: ?>
                <p>When this shop uses your code, Dosemark saves the packet, picks a symbol, and shows a confirmation preview.</p>
                <form method="post" class="stack">
                    <?=fields('connect', ['back' => 'page=account', 'store' => $store])?>
                    <label class="tick"><input type="checkbox" name="consent" required>Allow <?=h($store)?> to save future sample purchases with my code.</label>
                    <button class="btn"><?=icon('link-2')?>Connect pharmacy</button>
                </form>
            <?php endif ?>
        </section>
    <?php endforeach ?>
    </div>
</section>

<section id="display">
    <div class="section-heading"><h2>Reading comfort &amp; phone app</h2>
    <p>Make words and buttons easier to see, or add Dosemark to your phone’s home screen.</p></div>
    <div class="split account-grid">
        <section class="panel">
            <h3><?=icon('eye')?> Easy reading mode</h3>
            <p>Switch to bigger text, looser spacing, and easier-to-tap buttons across every page. Saved automatically in this browser.</p>
            <button class="btn" type="button" data-text-toggle aria-pressed="false"><?=icon('eye', 18)?><span>Turn on larger text</span></button>
        </section>
        <section class="panel">
            <h3><?=icon('smartphone')?> Add to your phone</h3>
            <p>On Android Chrome, tap <b>Install Dosemark app</b> below (when shown) or open the browser menu → Add to Home screen. On iPhone Safari, tap <b>Share → Add to Home Screen</b>.</p>
            <button class="btn primary" type="button" data-install hidden><?=icon('download', 18)?><span>Install Dosemark app</span></button>
        </section>
    </div>
</section>

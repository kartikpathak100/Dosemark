<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#6046e9">
<meta name="description" content="Track each medicine packet with a simple hand-drawn envelope symbol and check practice recall alerts.">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Dosemark">
<title><?=h($title)?> · Dosemark</title>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" type="image/svg+xml" href="/assets/logo.svg">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<link rel="preload" as="font" href="/assets/fonts/dmsans.woff2" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/style.css">
<script type="module" src="/assets/app.js"></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div id="announce" class="sr" aria-live="polite"></div>
<header class="top">
<div class="wrap bar">
    <a class="brand" href="/"><img src="/assets/logo.svg" width="37" height="37" alt="">Dosemark</a>
    <?php if ($customer):
    $navKey = match ($page) { 'purchases', 'claim', 'packet' => 'purchases', 'alerts', 'alert' => 'alerts', 'account' => 'account', 'missing' => '', default => 'home' }; ?>
    <nav aria-label="Main">
        <?php foreach (['home' => ['pill', 'My medicines'], 'purchases' => ['receipt-text', 'Purchases'], 'alerts' => ['bell', 'Alerts']] as $key => [$ico, $text]): ?>
        <a href="<?=$key === 'home' ? '/' : '/?page='.$key?>" <?=$key === $navKey ? 'aria-current="page"' : ''?>>
            <?=icon($ico, 19)?><?=$text?><?php if ($key === 'alerts' && $unread): ?><span class="count"><?=$unread?></span><span class="sr unread-sr"> unread</span><?php endif ?>
        </a>
        <?php endforeach ?>
    </nav>
    <?php endif ?>
    <div class="bar-actions">
        <button class="demo-switch" type="button" data-open="roles"><?=icon('arrow-right-left', 16)?><span><?=$customer ? 'Demo mode' : h(ROLES[$role])?></span><?=icon('chevron-down', 15)?></button>
        <?php if ($customer): ?>
        <details class="dropdown">
            <summary class="profile" aria-label="Account menu"><span><?=h(strtoupper(substr($who, 0, 1)))?></span><?=icon('chevron-down', 16)?></summary>
            <div class="menu right">
                <div class="menu-title"><?=h($who)?><small><?=$account['username'] ? 'Saved practice account' : 'Temporary guest visit'?></small></div>
                <a href="/?page=account"><?=icon('settings')?>Account &amp; preferences</a>
                <button type="button" data-text-toggle aria-pressed="false"><?=icon('eye')?><span>Larger text</span></button>
                <button type="button" data-install hidden><?=icon('download')?><span>Install phone app</span></button>
                <button type="button" data-open="about"><?=icon('circle-question-mark')?>How it works</button>
                <?php if (!$account['username']): ?><button type="button" data-open="login"><?=icon('log-in')?>Sign in</button><?php else: ?>
                <form method="post"><?=fields('logout')?><button><?=icon('log-out')?>Sign out</button></form>
                <?php endif ?>
            </div>
        </details>
        <?php endif ?>
    </div>
</div>
</header>
<main id="main" class="wrap">
    <?php if ($customer): ?>
        <div role="status" id="updates" class="callout" hidden data-alert="<?=$events[0]['id'] ?? 0?>" data-purchase="<?=$latestPurchaseId?>">
            <?=icon('bell-ring', 20)?><a href="/"></a><?=icon('arrow-right', 17)?>
        </div>
    <?php endif ?>
    <?php if ($flash): ?><div role="alert" class="flash <?=h($flash[1])?>"><?=icon($flash[1] === 'ok' ? 'circle-check' : 'circle-alert', 20)?><span><?=h($flash[0])?></span><button type="button" aria-label="Dismiss" data-dismiss><?=icon('x')?></button></div><?php endif ?>
    <?php require __DIR__.'/'.$page.'.php'; ?>
</main>
<footer class="wrap">
    <span><?=icon('flask-conical', 15)?> Practice demo · Sample medicines only (not real medical alerts)</span>
    <div class="footer-actions">
        <button type="button" data-text-toggle aria-pressed="false"><?=icon('eye', 16)?><span>Larger text</span></button>
        <button type="button" data-install hidden><?=icon('download', 16)?><span>Install app</span></button>
        <button type="button" data-open="about"><?=icon('circle-question-mark', 16)?>How Dosemark works</button>
    </div>
</footer>
<dialog id="roles" aria-labelledby="role-title">
    <div class="modal-heading"><h2 id="role-title">Switch demo role</h2><button type="button" data-close aria-label="Close"><?=icon('x')?></button></div>
    <p>Try the app from different viewpoints using sample medicines. Nothing here sends real alerts.</p>
    <form method="post" class="choices-list"><?=fields('role')?>
        <?php foreach (ROLES as $key => $label):
            [$ico, $info] = match ($key) {
                'customer' => ['user-round', 'Save packets and check alerts'],
                'editor' => ['file-text', 'Write a sample recall notice'],
                'reviewer' => ['clipboard-check', 'Publish or cancel a sample notice'],
                default => ['store', 'Record a sale and give a receipt code'],
            }; ?>
            <button name="role" value="<?=$key?>" class="choice <?=$key === $role ? 'chosen' : ''?>">
                <?=icon($ico, 22)?><span><b><?=h($label)?></b><small><?=$info?></small></span><?=icon($key === $role ? 'check' : 'chevron-right')?>
            </button>
        <?php endforeach ?>
    </form>
    <a class="link separated" download href="/assets/classroom-kit.pdf"><?=icon('download', 16)?>Download the printable paper kit (PDF)</a>
</dialog>
<dialog id="about" aria-labelledby="about-title">
    <div class="modal-heading"><h2 id="about-title">How Dosemark works</h2><button type="button" data-close aria-label="Close"><?=icon('x')?></button></div>
    <p>This is a practice app. Use sample medicines only — it is not connected to real health agencies and cannot tell if a real medicine is safe.</p>
    <ol class="steps">
        <li><b>Save one packet at a time.</b> Type the printed batch number, or tick “I can’t find it” for a cut strip. Always double-check scanned text.</li>
        <li><b>Draw your symbol</b> on the outside of the box or envelope. Keep the printed words visible and the seal intact.</li>
        <li><b>Watch for recalls.</b> Even a finished packet can match a later recall. “Monitoring” only means no match right now in this demo.</li>
        <li><b>Connect a pharmacy</b> in Account &amp; preferences to save future sample purchases automatically with your personal code.</li>
        <li><b>Add Dosemark to your phone.</b> On Android Chrome, tap <b>Install app</b> (when shown, or open the browser menu → Add to Home screen). On iPhone Safari, tap <b>Share → Add to Home Screen</b>.</li>
    </ol>
    <p>For real medicine questions, speak with your pharmacist or doctor. Never start, stop, or change treatment based on this demo.</p>
    <button type="button" class="btn full" data-install hidden><?=icon('download', 17)?>Install Dosemark on this device</button>
    <a class="btn full" download href="/assets/classroom-kit.pdf"><?=icon('download', 17)?>Printable paper kit · 2-page PDF</a>
    <button type="button" class="btn primary full" data-close>Got it</button>
</dialog>
<?php if ($customer) { require __DIR__.'/dialogs.php'; } ?>
</body>
</html>

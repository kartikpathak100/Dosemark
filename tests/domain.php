<?php
declare(strict_types=1);

require __DIR__.'/../app/http.php';
require __DIR__.'/../app/ui.php';
date_default_timezone_set('Asia/Kolkata');

$checks=0;
function check(bool $condition, string $description): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAILED: '.$description);
    }
    echo 'ok '.(++$checks).' - '.$description.PHP_EOL;
}

function rejects(callable $operation, string $description): void
{
    try { $operation(); } catch (DomainException) {
        check(true, $description);
        return;
    }
    check(false, $description);
}

check(matchKind('NV-2841','NV-2841')==='Exact','Exact batch match');
check(matchKind('00001','1')===null,'Leading zeros matter');
check(matchKind('N0','NO')===null,'Zero and letter O are distinct');
check(matchKind('A1','a1')===null,'Batch case is preserved');
check(matchKind(null,'A1')==='Possible','Missing batch is only a possible match');
check(matchKind(null,null)==='Exact','All-batches notice covers even unrecorded batches for the same product');
check(matchKind('X7',null)==='Exact','All-batches notice covers any batch of a given product');
check(validDay('2024-02-29') && !validDay('2025-02-29'),'Reject impossible dates');
check(!in_array('draft',actionsFor('cedar'),true) && !in_array('publish',actionsFor('editor'),true),'Customer, pharmacy and review permissions are separate');
check(count(array_unique(array_map('markName',range(1,100))))===100,'Symbols and numeric fallback are unique');
rejects(fn()=>cleanBatch(''),'Reject empty explicit batch');
check(h('<b>')==='&lt;b&gt;', 'Escape HTML on display');

$w=newWorkspace(false);
$other=newWorkspace();
try {
    check(count(purchases($other))===11 && count(alerts($other))===1, 'Sample workspace starts with eleven packets and one alert');
    $a=newProduct($w,'Testmed 50 mg','A Labs','Tablets');
    $b=newProduct($w,'Testmed 50 mg','B Labs','Tablets');
    $c=newProduct($w,'Testmed 500 mg','A Labs','Tablets');
    check(newProduct($w,'Testmed 50 mg','A Labs','Tablets')===$a,'Consolidate repeated product inside a workspace');
    $key=bin2hex(random_bytes(16));
    $save=static fn($product,$batch,$mark,$req=null)=>recordPacket($w,$product,$batch,3,'Test',today(),null,$mark,$req??bin2hex(random_bytes(16)));
    $p=$save($a,'0042',1,$key);
    $same=$save($a,'0042',1,$key);
    check($p===$same && count(purchases($w))===1, 'Retry does not duplicate a purchase');
    $save($b,'0042',2);
    $save($c,'0042',3);
    $save($a,'42',4);
    $missing=$save($a,null,5);
    $missing2=$save($a,null,6);
    rejects(fn()=>$save($a,'101',3),'Do not reuse packet marks');
    run("UPDATE purchases SET state='Finished' WHERE id=? AND workspace_id=?",[$p,$w]);
    $notice=draft($w,$a,'0042','D-1','Simulated contamination notice.');
    check(!alerts($w) && !blocked($w,$a,'0042'),'Draft has no effect before review');
    rejects(fn()=>review($other,$notice,false),'Cannot publish a notice across workspaces');
    review($w,$notice,false);
    $matches=currentMatches(alerts($w));
    check(count($matches)===3,'Only same product + matching or unknown batches are flagged');
    check($matches[0]['purchase_id']===$p && $matches[0]['packet_state']==='Finished','Finished packets still match');
    check($matches[1]['kind']==='Possible' && $matches[2]['kind']==='Possible','Two missing batches stay uncertain');
    check(blocked($w,$a,'0042') && !blocked($w,$b,'0042') && !blocked($w,$a,'42'),'Sale checks manufacturer, product and exact batch');
    rejects(fn()=>sell($w,STORES[0],$a,'0042',2,'A1'),'Block recalled sales');
    rejects(fn()=>review($w,$notice,false),'Block repeated publication');
    reconcile($w,$a);
    check(count(alerts($w))===3,'Reconciliation is idempotent');
    addBatch($w,$missing,'0042');
    addBatch($w,$missing2,'77');
    rejects(fn()=>addBatch($w,$missing,'0077'),'Prevent silent replacement of a recorded batch');
    $matches=currentMatches(alerts($w));
    check(count($matches)===2 && $matches[1]['kind']==='Exact','Unknown can become exact or different');
    check(alerts($w)[0]['kind']==='Different','Withdraw a possible match when a different batch is supplied');
    $save($a,'0042',7);
    check(count(currentMatches(alerts($w)))===3,'A new purchase matches a pre-existing notice');
    review($w,$notice,true);
    check(!currentMatches(alerts($w)) && count(alerts($w))===9,'Withdrawal creates updates and keeps history');
    check(!blocked($w,$a,'0042'),'Withdrawal removes this sale block');
    $all=draft($w,$b,null,'D-2','All batches of manufacturer B');
    review($w,$all,false);
    check(count(currentMatches(alerts($w)))===1 && blocked($w,$b,'ZZ9'),'All-batches notice still scopes by product');
    $code=sell($w,STORES[0],$a,'K99',2,'AA');
    check(sell($w,STORES[0],$a,'K99',2,'AA')===$code,'Retry sale returns original receipt');
    rejects(fn()=>sell($w,STORES[0],$a,'K99',1,'AA'),'Reject conflicting reuse of an invoice');
    rejects(fn()=>receipt($other,$code),'Other workspaces cannot see a receipt');
    $n=draft($w,$a,'K99','D-3','Notice after sale, before claim');
    review($w,$n,false);
    $linked=claim($w,$code,8);
    check(currentMatches(alerts($w))[0]['purchase_id']===$linked,'Recheck outstanding receipts on claim');
    rejects(fn()=>claim($w,$code,9),'Receipt can only be linked once');
    $customerCode=connectStore($w,STORES[0]);
    check(connectStore($w,STORES[0])===$customerCode, 'Double submit retains one store connection');
    $buy=static fn($shop,$batch,$invoice)=>atomic(fn()=>checkout($w,$shop,$a,$batch,3,$invoice,$customerCode));
    rejects(fn()=>$buy(STORES[1],'OK12','A03'),'A code cannot be used at a different store');
    rejects(fn()=>checkout($other,STORES[0],products($other)[0]['id'],'OK12',3,'A03',$customerCode),'A code cannot cross practice workspaces');
    rejects(fn()=>$buy(STORES[0],'K99','A03'),'Automatic registration still blocks a recalled batch');
    check(!one('SELECT id FROM receipts WHERE workspace_id=? AND invoice=?',[$w,'A03']),'No receipt is left by a rejected sale');
    $before=count(purchases($w));
    [$receiptCode,$synced]=$buy(STORES[0],'OK12','A03');
    $linkedPacket=one('SELECT mark,quantity FROM purchases WHERE workspace_id=? AND id=?',[$w,$synced]);
    check($linkedPacket && $linkedPacket['mark']===9 && $linkedPacket['quantity']===3,'Automatic sale assigns the next free mark to the correct quantity');
    rejects(fn()=>receipt($w,$receiptCode),'A synced purchase cannot be linked a second time');
    check($buy(STORES[0],'OK12','A03')===[$receiptCode,$synced] && count(purchases($w))===$before+1,'An automatic checkout retry does not duplicate the purchase');
    rejects(fn()=>checkout($w,STORES[0],$a,'OK12',3,'A03'),'Cannot change the linking method on an invoice retry');
    run("UPDATE workspaces SET channels='WhatsApp' WHERE id=?",[$w]);
    check(one('SELECT channels FROM synced_sales WHERE workspace_id=? AND purchase_id=?',[$w,$synced])['channels']==='SMS,Email',
        'Purchase confirmation retains the original channel preferences');
    disconnectStore($w,STORES[0],$customerCode);
    rejects(fn()=>$buy(STORES[0],'OK12','A04'),'Disconnect disables the old customer code');
    check(count(purchases($w))===$before+1,'Disconnect keeps earlier packet records');
    $renewed=connectStore($w,STORES[0]);
    check($renewed!==$customerCode,'Reconnecting issues a new customer code');
    rejects(fn()=>disconnectStore($w,STORES[0],$customerCode),'A stale disconnect cannot remove a new consent');
    $late=draft($w,$a,'OK12','D-4','A notice published after disconnection.');
    review($w,$late,false);
    check(in_array($synced,array_column(currentMatches(alerts($w)),'purchase_id'),true),'A later notice still matches earlier linked sales');
    check(count(alerts($other))===1,'One visitor’s changes never affect another workspace');
    rejects(fn()=>product($other,$a),'Do not expose another workspace’s product');
    try {
        atomic(function () use ($w) {
            audit($w,'Test','rollback');
            throw new RuntimeException('Simulate interruption');
        });
    } catch (RuntimeException $e) {
        check(!one("SELECT id FROM activity WHERE workspace_id=? AND description='rollback'",[$w]),'Interrupted write rolls back');
    }
    rejects(fn()=>$save($a,'9999',12,$key),'Reject request_key reused with a different packet payload');
    $mark15=$save($a,'M15-OK',15);
    check($mark15>0,'Accept any unused valid mark even outside the lowest six');
    rejects(fn()=>sell($w,'Invalid Shop',$a,'OK12',1,'INV-X'),'Reject unknown pharmacy in sell()');
    rejects(fn()=>draft($w,$a,'OK12','','Missing ref'),'Reject empty notice reference in draft()');
    audit($w,str_repeat('A',45),str_repeat('B',200));
    $clamped=one('SELECT CHAR_LENGTH(actor) AS a, CHAR_LENGTH(description) AS d FROM activity WHERE workspace_id=? ORDER BY id DESC LIMIT 1',[$w]);
    check((int)$clamped['a']===30 && (int)$clamped['d']===160,'Clamp audit actor and description lengths safely');
    $nested=atomic(fn()=>atomic(fn()=>42));
    check($nested===42,'Nested atomic() reuses outer transaction cleanly');
    echo "All $checks checks passed.\n";
} finally {
    run('DELETE FROM workspaces WHERE id IN (?,?)',[$w,$other]);
}

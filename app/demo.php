<?php
declare(strict_types=1);

require_once __DIR__.'/domain.php';

/** Numbers are relative to the day the visitor opens the classroom demo. */
function newWorkspace(bool $populate = true): int
{
    return atomic(function () use ($populate) {
        run('DELETE FROM workspaces WHERE username IS NULL AND touched_at < NOW() - INTERVAL 30 DAY LIMIT 5');
        run('INSERT INTO workspaces () VALUES ()');
        $workspaceId = (int)db()->lastInsertId();
        if ($populate) {
            seed($workspaceId);
        }
        return $workspaceId;
    });
}

function seed(int $workspaceId): void
{
    $products = [
        ['Novacil 500 mg', 'Cresta Labs', 'Capsules'],
        ['Velora 10 mg', 'Juniper Pharma', 'Tablets'],
        ['Cofnera 100 ml', 'Valecrest', 'Syrup'],
        ['Aerivo 100 mcg', 'Juniper Pharma', 'Inhaler'],
        ['Lumera D3', 'Halden Labs', 'Softgels'],
        ['Optira 5 ml', 'Cresta Labs', 'Drops'],
        ['Silvare 1%', 'Valecrest', 'Cream'],
        ['Velora 20 mg', 'Juniper Pharma', 'Tablets', 'round'],
        ['Lumera B12', 'Halden Labs', 'Tablets', 'bottle'],
    ];
    $ids = [];
    foreach ($products as $productSpec) {
        $ids[] = newProduct($workspaceId, ...$productSpec);
    }
    // Product index, batch, quantity, days ago, mark number, state, store index.
    $examples = [
        [0, 'NV-2841', 6,  4,  1, 'Current',  0],
        [1, 'VL-9308', 10, 6,  2, 'Current',  1],
        [2, null,      1,  9,  3, 'Current',  2],
        [3, 'AR1042',  1, 12,  4, 'Current',  1],
        [4, 'LU-103',  15, 16, 5, 'Current',  0],
        [5, 'OC7280',  1, 19,  6, 'Current',  1],
        [0, 'NV-3012', 3,  2,  7, 'Current',  2],
        [1, 'VL-9253', 10, 23, 8, 'Finished', 0],
        [0, 'NV-1011', 6, 38,  9, 'Finished', 0],
        [6, 'SV-812',  1, 43, 10, 'Finished', 2],
        [4, 'LU-099',  15, 47, 11, 'Finished', 1],
    ];
    foreach ($examples as [$index, $batch, $quantity, $daysAgo, $mark, $state, $shop]) {
        run('INSERT INTO purchases
            (workspace_id, product_id, batch, quantity, pharmacy, bought_on, expires_on, state, mark, request_key, source)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
            $workspaceId,
            $ids[$index],
            $batch,
            $quantity,
            STORES[$shop] ?? 'Local pharmacy',
            date('Y-m-d', strtotime("-$daysAgo days")),
            $batch ? date('Y-m-t', strtotime('+'.(14 + $index).' months')) : null,
            $state,
            $mark,
            bin2hex(random_bytes(16)),
            $shop === 2 ? 'Manual' : 'Pharmacy',
        ]);
    }
    $noticeId = draft(
        $workspaceId,
        $ids[0],
        'NV-2841',
        'DEMO-041',
        'A packaging check found an incorrect strength on some cartons. Only the listed batch is included in this sample example.'
    );
    review($workspaceId, $noticeId, false);
    audit($workspaceId, 'Reviewer', 'Published DEMO-041 for the sample exercise.');
}

<?php
declare(strict_types=1);

function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name, int $size = 18): string
{
    return '<svg aria-hidden="true" class="icon" width="'.$size.'" height="'.$size.'"><use href="/assets/icons.svg#'.h($name).'"></use></svg>';
}

function fields(string $action, array $values = []): string
{
    // Union (+) keeps the reserved csrf and action keys from being overridden by $values.
    $html = '';
    foreach (['csrf' => $_SESSION['csrf'], 'action' => $action] + $values as $name => $value) {
        $html .= '<input type="hidden" name="'.h($name).'" value="'.h($value).'">';
    }
    return $html;
}

function niceDate(string $value): string
{
    return date('j M Y', strtotime(substr($value, 0, 10)));
}

function eventTime(string $value): string
{
    return date('j M Y, g:i a', strtotime($value.' UTC')).' IST';
}

function quantity(array $packet): string
{
    $unit = match ($packet['form']) {
        'Tablets' => 'tablet',
        'Capsules' => 'capsule',
        'Softgels' => 'softgel',
        'Inhaler' => 'inhaler',
        'Syrup', 'Drops' => 'bottle',
        'Cream' => 'tube',
        default => 'unit',
    };
    $count = (int)$packet['quantity'];
    return $count.' '.$unit.($count > 1 ? 's' : '');
}

function plural(int $count, string $word): string
{
    if ($count === 1) {
        return $count.' '.$word;
    }
    $suffix = match ($word) {
        'batch', 'active match' => 'es',
        default => 's',
    };
    return $count.' '.$word.$suffix;
}

function art(array $product, string $class = ''): string
{
    $artKey = h($product['art']);
    return '<span class="art art-'.$artKey.' '.h($class).'"><img src="/assets/images/'.$artKey.'.webp" width="80" height="80" alt=""></span>';
}

const MARKS = [
    1 => ['Triangle with a dot', 'M5 32Q11 20 19.7 5Q26 15 35 32Q21 31 5 32Z M20 22l.2 0'],
    2 => ['Circle with a plus', 'M20 5C-1 4 0 35 20 35C40 35 40 5 20 5Z M20 13v14 M13 20h14'],
    3 => ['Two lines', 'M13 7l-1 25 M28 7l-1 25'],
    4 => ['Square with a dot', 'M6 6l27 1 1 26-28 1z M20 20h.2'],
    5 => ['Zigzag', 'M4 26L12 11L20 27L28 11L36 26'],
    6 => ['Diamond', 'M20 4L35 20L20 36L5 20Z'],
    7 => ['Cross', 'M9 8L31 32M8 31L31 8'],
    8 => ['Open circle', 'M21 4C0 5 0 35 20 35S41 4 21 4Z'],
    9 => ['Plus', 'M20 6V34 M6 20H34'],
    10 => ['Square', 'M7 6H33V33H7Z'],
    11 => ['Triangle', 'M20 5L35 33H5Z'],
    12 => ['Star', 'M20 6V34M8 13L32 27M8 27L32 13'],
    13 => ['Three lines', 'M9 8V32 M20 8V32 M31 8V32'],
    14 => ['Circle with a dot', 'M20 5C0 5 0 35 20 35C40 35 40 5 20 5Z M20 20h.2'],
    15 => ['Tick', 'M6 20L17 31L34 8'],
    16 => ['Hash', 'M15 6L11 34M30 6L25 34M5 15H35M5 25H35'],
];

function markName(int $id): string
{
    return MARKS[$id][0] ?? 'M'.($id - count(MARKS));
}

function mark(int $id): string
{
    $label = markName($id);
    $fontSize = strlen($label) > 3 ? 13 : 19;
    $symbol = isset(MARKS[$id])
        ? '<path d="'.MARKS[$id][1].'"/>'
        : '<text x="20" y="28" font-size="'.$fontSize.'" text-anchor="middle">'.h($label).'</text>';
    return '<svg class="mark" viewBox="0 0 40 40" role="img" aria-label="'.h($label).'"><title>'.h($label).'</title>'.$symbol.'</svg>';
}

function markChooser(array $options): void
{ ?>
    <fieldset class="chooser"><legend>Pick a symbol to draw on the envelope</legend>
    <div class="choices">
        <?php foreach ($options as $index => $id): ?>
        <label title="<?=h(markName($id))?>">
          <input type="radio" name="mark" value="<?=$id?>" <?=$index === 0 ? 'checked' : ''?>>
          <span><?=mark($id)?></span>
        </label>
        <?php endforeach ?>
    </div>
    <small>Draw this on the outside of the box or envelope — keep the printed words visible and the seal intact.</small>
    </fieldset>
<?php }

function status(array $packet, ?array $match): string
{
    if ($match) {
        return $match['kind'] === 'Exact' ? 'exact' : 'possible';
    }
    return $packet['batch'] === null ? 'missing' : 'monitor';
}

function badge(string $status): string
{
    [$symbol, $label] = match ($status) {
        'exact' => ['triangle-alert', 'Recall match'],
        'past-exact' => ['history', 'Recall · past packet'],
        'past-possible' => ['history', 'Check past packet'],
        'possible' => ['circle-alert', 'Possible match'],
        'missing' => ['circle-alert', 'Batch missing'],
        'monitor' => ['shield-check', 'Monitoring'],
        'archived' => ['archive', 'Past purchase'],
        'Withdrawn' => ['rotate-ccw', 'Withdrawn'],
        'Different' => ['info', 'Different batch'],
        'Draft' => ['pencil', 'Draft'],
        'Published' => ['check', 'Published'],
        default => ['info', 'Check details'],
    };
    return '<span class="badge '.h($status).'">'.icon($symbol, 15).h($label).'</span>';
}

function eventLabel(array $alert): string
{
    return match ($alert['kind']) {
        'Exact' => 'Recall match',
        'Possible' => 'Possible recall match',
        'Withdrawn' => 'Recall withdrawn',
        'Different' => 'Different batch confirmed',
    };
}

function productOptions(array $catalog, int $selected = 0): void
{
    foreach ($catalog as $medicine) {
        $isSelected = $medicine['id'] === $selected ? 'selected' : '';
        echo '<option value="'.$medicine['id'].'" data-name="'.h($medicine['name']).'" data-maker="'.h($medicine['maker']).'" '.$isSelected.'>'.h($medicine['name'].' · '.$medicine['form'].' · '.$medicine['maker']).'</option>';
    }
}

function blank(string $iconName, string $title, string $subtitle): void
{ ?>
    <div class="blank"><?=icon($iconName, 30)?><h3><?=h($title)?></h3><p><?=h($subtitle)?></p></div>
<?php }

function alertCopy(array $alert): string
{
    return match ($alert['kind']) {
        'Exact' => 'Your saved medicine matches this practice recall. Check the real box or strip and speak with your pharmacist.',
        'Possible' => 'This medicine has a recall, and your batch number is missing. Check the box or bill before deciding anything.',
        'Withdrawn' => 'This practice recall was cancelled. You can ignore the earlier warning for this notice.',
        'Different' => 'Your saved batch does not match this notice. Always double-check the printed label — other notices may still apply.',
    };
}

function groupPackets(array $packets, array $matches): array
{
    $groups = [];
    foreach ($packets as $packet) {
        $productId = $packet['product_id'];
        $groups[$productId] ??= [
            'product' => $packet,
            'packets' => [],
            'status' => 'monitor',
            'active' => false,
            'match' => null,
        ];
        $groups[$productId]['packets'][] = $packet;
        if ($packet['state'] === 'Current') {
            $groups[$productId]['active'] = true;
            if ($packet['batch'] === null && $groups[$productId]['status'] === 'monitor') {
                $groups[$productId]['status'] = 'missing';
            }
        }
        if (isset($matches[$packet['id']])) {
            $candidate = $matches[$packet['id']];
            $existing = $groups[$productId]['match'];
            if (!$existing || matchPriority($candidate) > matchPriority($existing)) {
                $groups[$productId]['match'] = $candidate;
                $groups[$productId]['status'] = status($packet, $candidate);
            }
        }
    }
    return $groups;
}

/** Display only the channel choices saved when this event happened. */
function messagePreviews(string $channels, string $message): void
{
    $icons = ['Email' => 'mail', 'SMS' => 'smartphone', 'WhatsApp' => 'message-circle'];
    if ($channels === '') {
        echo '<p>Alert previews were off when this was saved.</p>';
    }
    foreach (array_filter(explode(',', $channels)) as $channel): ?>
        <details class="channel">
            <summary><?=icon($icons[$channel])?><?=h($channel)?> <?=icon('chevron-down', 16)?></summary>
            <p><?=h($message)?></p>
        </details>
    <?php endforeach ?>
    <a class="link" href="/?page=account">Change alert preferences <?=icon('arrow-right', 16)?></a>
<?php }

function alertMessage(array $alert): string
{
    $instruction = match ($alert['kind']) {
        'Withdrawn' => 'This replaces the earlier warning for this notice only.',
        'Different' => 'Your batch differs from this notice. Other notices can still apply.',
        default => 'Check the printed batch with your pharmacist.',
    };
    return 'Dosemark demo. '.eventLabel($alert).'. Envelope mark: '.markName($alert['mark']).'. '.$instruction.' Ref '.$alert['reference'].'.';
}

function matchPriority(array $event): int
{
    $isExact = $event['kind'] === 'Exact';
    $isCurrent = $event['packet_state'] === 'Current';
    return match (true) {
        $isExact && $isCurrent => 3,
        $isExact => 2,
        $isCurrent => 1,
        default => 0,
    };
}

/** Always keep affected packets visible on a card, even after newer purchases. */
function cardPackets(array $group, array $byPacket): array
{
    $items = array_values(array_filter(
        $group['packets'],
        static fn(array $packet): bool => !$group['active'] || $packet['state'] === 'Current' || isset($byPacket[$packet['id']])
    ));
    $rank = static fn(array $packet): int => isset($byPacket[$packet['id']]) ? matchPriority($byPacket[$packet['id']]) : -1;
    usort($items, static fn(array $left, array $right): int => $rank($right) <=> $rank($left));
    return $items;
}

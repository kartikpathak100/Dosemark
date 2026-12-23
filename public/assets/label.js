// Read one printed label or cropped invoice line. Never guess a fuzzy batch match.
function words(value) {
    return ' ' + value.normalize('NFKC').toLowerCase()
        .replace(/(\d)\s*(mg|mcg|ml|g|iu)\b/g, '$1 $2')
        .replace(/(\d)\s*%/g, '$1%')
        .replace(/[^\p{L}\p{N}.%]+/gu, ' ').trim() + ' ';
}

function findSpans(haystack, needle) {
    const spans = [];
    let index = haystack.indexOf(needle);
    while (index !== -1) {
        spans.push([index, index + needle.length]);
        index = haystack.indexOf(needle, index + 1);
    }
    return spans;
}

export function readLabel(text, products) {
    // Do not let the prefix match cross a newline so "Batch No.\nEXP 12/30" fails cleanly.
    const prefix = /\b(?:(?:batch|lot)(?:[ \t]*(?:number|no)\.?)?|b\.?[ \t]*no\.?)(?=[ \t:#\r\n-]|$)[ \t:#-]*/gi;
    const labels = Array.from(text.matchAll(prefix));
    const printed = words(text);

    const matched = products.flatMap(item => {
        const needle = words(item.name);
        if (!needle.trim()) return [];
        const spans = findSpans(printed, needle);
        return spans.length ? [{ item, needle, spans }] : [];
    });

    // Drop a shorter product name only when every occurrence sits inside a longer matched name
    // (for example, "Velora 10" inside "Velora 10 mg"). Independent mentions still count as multiple labels.
    const named = matched.filter(entry =>
        entry.spans.some(([start, end]) =>
            !matched.some(other =>
                other.needle.length > entry.needle.length &&
                other.spans.some(([oStart, oEnd]) => oStart <= start && end <= oEnd)
            )
        )
    );

    const seen = value => words(value).trim() && printed.includes(words(value));
    const candidates = named.filter(entry => seen(entry.item.maker)).map(entry => entry.item);

    // A strip can repeat its code, but never pair a first-line name with a second-line batch.
    if (labels.length > 1 || new Set(named.map(entry => entry.needle)).size > 1) {
        return { problem: 'Several labels detected. Move closer so only one medicine and one batch show in the photo.' };
    }
    const start = labels[0];
    const raw = start && text.slice(start.index + start[0].length);
    const batch = raw?.match(/^([A-Za-z0-9][A-Za-z0-9._/-]{0,31})(?=\s|$)/)?.[1] || '';
    // Leave the choice open when the maker or dosage form cannot distinguish the options.
    const product = candidates.length === 1 ? candidates[0].value : '';
    if (!batch && !product) {
        return { problem: 'No clear label found. Try a closer, well-lit photo or type the details by hand.' };
    }
    return { batch, product };
}

import { readLabel } from './label.js';

const get = (selector, root = document) => root.querySelector(selector);
const all = (selector, root = document) => Array.from(root.querySelectorAll(selector));
const announceEl = get('#announce');

function say(message) {
    if (!announceEl) return;
    announceEl.textContent = '';
    setTimeout(() => { announceEl.textContent = message; }, 10);
}

// Restore Easy Reading (larger text) preference immediately.
const TEXT_SIZE_KEY = 'dosemark-text-size';
function applyTextSize(large) {
    if (large) {
        document.documentElement.dataset.textSize = 'large';
    } else {
        delete document.documentElement.dataset.textSize;
    }
    for (const btn of all('[data-text-toggle]')) {
        btn.setAttribute('aria-pressed', String(large));
        const label = get('span', btn);
        if (label) {
            label.textContent = btn.closest('#display')
                ? (large ? 'Switch back to standard text' : 'Turn on larger text')
                : (large ? 'Standard text' : 'Larger text');
        }
    }
}
let savedLarge = document.documentElement.dataset.textSize === 'large';
try {
    const stored = localStorage.getItem(TEXT_SIZE_KEY);
    if (stored !== null) savedLarge = stored === 'large';
} catch {}
applyTextSize(savedLarge);

function freshKey() {
    const bytes = new Uint8Array(16);
    if (typeof crypto !== 'undefined' && crypto.getRandomValues) {
        crypto.getRandomValues(bytes);
    } else {
        for (let i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
    }
    return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
}

function openDialog(id) {
    const old = get('dialog[open]');
    if (old) old.close();
    get('#' + id).showModal();
}

document.addEventListener('click', event => {
    for (const menu of all('.dropdown[open]')) {
        if (!menu.contains(event.target) || event.target.closest('.menu button')) menu.open = false;
    }
    // Close a modal only when a pointer click lands outside its box (never inside modal padding).
    if (event.target.tagName === 'DIALOG' && event.target.open && event.detail !== 0) {
        const rect = event.target.getBoundingClientRect();
        const outside = event.clientX < rect.left || event.clientX > rect.right ||
            event.clientY < rect.top || event.clientY > rect.bottom;
        if (outside) {
            event.target.close();
            return;
        }
    }
    const button = event.target.closest('button');
    if (!button) return;
    if (button.dataset.open) openDialog(button.dataset.open);
    if (button.hasAttribute('data-close')) button.closest('dialog').close();
    if (button.hasAttribute('data-dismiss')) button.closest('.flash').remove();
    if (button.hasAttribute('data-text-toggle')) {
        const nextLarge = document.documentElement.dataset.textSize !== 'large';
        applyTextSize(nextLarge);
        try { localStorage.setItem(TEXT_SIZE_KEY, nextLarge ? 'large' : 'normal'); } catch {}
        say(nextLarge ? 'Larger text turned on.' : 'Standard text turned on.');
    }
});

document.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
        for (const dropdown of all('.dropdown[open]')) {
            dropdown.open = false;
            get('summary', dropdown).focus();
        }
    }
});

// Register the lightweight shell service worker for phone PWA offline support.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    });
}

let deferredInstall = null;
function setInstallVisible(visible) {
    for (const btn of all('[data-install]')) btn.hidden = !visible;
}
window.addEventListener('beforeinstallprompt', event => {
    event.preventDefault();
    deferredInstall = event;
    setInstallVisible(true);
});
window.addEventListener('appinstalled', () => {
    deferredInstall = null;
    setInstallVisible(false);
    say('Dosemark was added to your home screen.');
});
document.addEventListener('click', async event => {
    const installBtn = event.target.closest('[data-install]');
    if (!installBtn || !deferredInstall) return;
    deferredInstall.prompt();
    try { await deferredInstall.userChoice; } catch {}
    deferredInstall = null;
    setInstallVisible(false);
});

for (const section of all('[data-collection]')) {
    const filters = all('[data-filter]', section);
    const search = get('[data-search]', section);
    const cards = get('.cards', section);
    const items = all('[data-item]', section);
    const refresh = () => {
        const active = get('[data-filter][aria-pressed=true]', section).dataset.filter;
        const term = search.value.trim().toLowerCase();
        let matches = 0;
        for (const item of items) {
            item.hidden = !item.dataset.groups.split(' ').includes(active) || !item.dataset.item.toLowerCase().includes(term);
            if (!item.hidden) matches++;
        }
        get('[data-empty]', section).hidden = matches > 0;
    };
    for (const f of filters) {
        f.addEventListener('click', () => {
            for (const other of filters) other.setAttribute('aria-pressed', String(f === other));
            refresh();
        });
    }
    search.addEventListener('input', refresh);
    const resetBtn = get('[data-reset-filter]', section);
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            search.value = '';
            for (const other of filters) other.setAttribute('aria-pressed', String(other === filters[0]));
            refresh();
            search.focus();
        });
    }
    refresh();
    if (cards) {
        const display = mode => {
            cards.classList.toggle('list', mode === 'list');
            for (const b of all('[data-mode]', section)) b.setAttribute('aria-pressed', String(b.dataset.mode === mode));
        };
        for (const b of all('[data-mode]', section)) {
            b.addEventListener('click', () => {
                display(b.dataset.mode);
                try { localStorage.setItem('dosemark-view', b.dataset.mode); } catch {}
            });
        }
        try { if (localStorage.getItem('dosemark-view') === 'list') display('list'); } catch {}
    }
}

for (const button of all('[data-copy]')) {
    let resetTimer = null;
    button.addEventListener('click', async () => {
        const label = get('.copy-label', button);
        const value = button.dataset.copy;
        try {
            await navigator.clipboard.writeText(value);
            if (label) {
                label.textContent = 'Copied!';
            } else {
                button.textContent = 'Copied!';
            }
            say('Copied ' + value + ' to clipboard.');
            clearTimeout(resetTimer);
            resetTimer = setTimeout(() => {
                if (label) {
                    label.textContent = value;
                } else {
                    button.textContent = value;
                }
            }, 1800);
        } catch {
            const target = label || button;
            const range = document.createRange();
            range.selectNodeContents(target);
            window.getSelection().removeAllRanges();
            window.getSelection().addRange(range);
            say('Selected code. Tap copy on your device.');
        }
    });
}

for (const check of all('[name=unknown], [name=all_batches]')) {
    const update = () => {
        const input = check.form.elements.batch;
        input.disabled = check.checked;
        const hint = get('#unknown-hint', check.form);
        if (hint) hint.hidden = !check.checked;
    };
    check.addEventListener('change', update);
    update();
}

// Highlight the packet status save button when the user picks a different option.
const stateSelect = get('select[data-initial-state]');
if (stateSelect) {
    const saveButton = get('[data-state-save]', stateSelect.form);
    const syncStateCue = () => {
        const changed = stateSelect.value !== stateSelect.dataset.initialState;
        saveButton?.classList.toggle('primary', changed);
    };
    stateSelect.addEventListener('change', syncStateCue);
    syncStateCue();
}

const packet = get('#packet-form');
function refreshFormKey() {
    if (packet && packet.elements.key) {
        packet.elements.key.value = freshKey();
    }
}
function resetEntry(scanned) {
    packet.reset();
    refreshFormKey();
    const f = packet.elements;
    f.scanned.disabled = f.verified.disabled = !scanned;
    get('#ocr-result').hidden = get('#ocr-confirm').hidden = !scanned;
    f.unknown.dispatchEvent(new Event('change'));
}
if (packet) {
    const select = packet.elements.product;
    const custom = get('#custom');
    const update = () => {
        custom.hidden = custom.disabled = select.value !== 'new';
        if (custom.disabled) get('[name=qty]', packet).title = 'Number of units in this packet';
    };
    select.addEventListener('change', update);
    for (const add of all('[data-add]')) {
        add.addEventListener('click', () => {
            resetEntry(false);
            if (add.dataset.add) select.value = add.dataset.add;
            update();
            openDialog('add');
        });
    }
    window.addEventListener('pageshow', event => {
        if (event.persisted) refreshFormKey();
    });
    update();
}

const compare = get('#compare');
if (compare) {
    const output = get('output', compare);
    const setCompareMessage = (text, tone = '') => {
        output.textContent = text;
        output.className = tone;
    };
    compare.addEventListener('input', () => setCompareMessage(''));
    compare.addEventListener('submit', e => {
        e.preventDefault();
        const raw = compare.elements.compare.value.trim();
        if (!/^[a-zA-Z0-9][a-zA-Z0-9.\/_-]{0,31}$/.test(raw)) {
            setCompareMessage('Enter the exact printed batch without spaces.', 'caution');
        } else if (raw === compare.dataset.batch) {
            setCompareMessage('Batch matches this notice. Check the medicine name and talk to your pharmacist.', 'danger');
        } else {
            setCompareMessage('Different batch text. Check capital letters and zeros carefully — this alone cannot prove safety.', 'caution');
        }
    });
}

// Load OCR only when requested. The worker, model, and photo all stay on this device.
if (get('#scan')) {
    const modal = get('#scan');
    const photo = get('#photo');
    const status = get('#scan-status');
    const progress = get('#scan-progress');
    const scanBox = get('.scan-box', modal);
    const sample = get('#try-scan');
    const preview = get('#scan-preview');
    const example = preview.src;
    let useCompare = false;
    let generation = 0;
    let worker;
    let imageURL = null;
    function setProgress(pct, show) {
        if (!progress) return;
        progress.hidden = !show;
        progress.value = pct;
        scanBox?.classList.toggle('is-busy', show);
    }
    function openScan(forCompare) {
        useCompare = forCompare;
        if (forCompare) {
            compare.reset();
            const out = get('output', compare);
            out.textContent = '';
            out.className = '';
        }
        get('[data-add]', modal).hidden = forCompare;
        status.textContent = 'Try the sample pack or a made-up test photo. Check every letter and digit before saving.';
        setProgress(0, false);
        photo.value = '';
        preview.src = example;
        sample.disabled = photo.disabled = false;
        openDialog('scan');
    }
    for (const trigger of all('[data-scan]')) trigger.addEventListener('click', () => openScan(false));
    get('[data-compare-scan]')?.addEventListener('click', () => openScan(true));
    modal.addEventListener('close', () => {
        generation++;
        worker?.terminate();
        worker = null;
        setProgress(0, false);
        if (imageURL) {
            URL.revokeObjectURL(imageURL);
            imageURL = null;
        }
    });
    function acceptResult(text) {
        const f = packet.elements;
        const catalog = Array.from(f.product.options).filter(o => o.dataset.name)
            .map(o => ({ value: o.value, name: o.dataset.name, maker: o.dataset.maker }));
        const { batch, product, problem } = readLabel(text, catalog);
        if (problem) {
            status.textContent = problem;
            return;
        }
        if (useCompare) {
            if (product && product !== compare.dataset.product) {
                status.textContent = 'This looks like a different medicine. Check the name, strength, and company.';
                return;
            }
            if (!batch) {
                status.textContent = 'No clear batch detected. Try a closer photo of the printed batch.';
                return;
            }
            compare.elements.compare.value = batch;
            const out = get('output', compare);
            out.textContent = 'Check the medicine and scanned text before comparing.';
            out.className = 'caution';
            modal.close();
            compare.elements.compare.focus();
            return;
        }
        resetEntry(true);
        f.product.value = product;
        f.product.dispatchEvent(new Event('change'));
        f.batch.value = batch;
        get('#ocr-result').textContent = 'Photo read privately on this device. ' +
            (!batch ? 'No clear batch detected. ' : '') +
            (!product ? 'Pick the medicine from the list. ' : '') +
            'Check every box against the real packet.';
        openDialog('add');
    }
    async function read(file) {
        const token = ++generation;
        sample.disabled = photo.disabled = true;
        status.textContent = 'Getting the photo reader ready (first time takes a few seconds)…';
        setProgress(5, true);
        try {
            if (file && (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 10 * 1024 * 1024)) {
                status.textContent = 'Please choose a JPEG, PNG, or WebP photo under 10 MB.';
                return;
            }
            if (imageURL) {
                URL.revokeObjectURL(imageURL);
                imageURL = null;
            }
            preview.src = file ? (imageURL = URL.createObjectURL(file)) : example;
            await preview.decode();
            if (token !== generation) return;
            const scale = Math.min(1, 1900 / Math.max(preview.naturalWidth, preview.naturalHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(preview.naturalWidth * scale);
            canvas.height = Math.round(preview.naturalHeight * scale);
            canvas.getContext('2d').drawImage(preview, 0, 0, canvas.width, canvas.height);
            if (!window.Tesseract) {
                await new Promise((resolve, reject) => {
                    const lib = document.createElement('script');
                    lib.src = '/assets/reader/tesseract.min.js';
                    lib.onload = resolve;
                    lib.onerror = () => {
                        lib.remove();
                        reject(new Error('Could not load reader'));
                    };
                    document.head.append(lib);
                });
            }
            if (token !== generation) return;
            const path = location.origin + '/assets/reader';
            const reader = await Tesseract.createWorker('eng', 1, {
                workerPath: path + '/worker.min.js',
                workerBlobURL: false,
                corePath: path + '/tesseract-core-lstm.wasm.js',
                langPath: path,
                cacheMethod: 'none',
                logger: msg => {
                    if (msg.status === 'recognizing text' && token === generation) {
                        const pct = Math.round(msg.progress * 100);
                        status.textContent = 'Reading your photo… ' + pct + '%';
                        setProgress(Math.max(10, pct), true);
                    }
                }
            });
            if (token !== generation) { reader.terminate(); return; }
            worker = reader;
            const result = await reader.recognize(canvas);
            if (token === generation) acceptResult(result.data.text);
        } catch {
            if (token === generation) {
                status.textContent = 'Could not read this photo. Try a closer, clearer photo or type the batch by hand.';
            }
        } finally {
            if (token === generation) {
                worker?.terminate();
                worker = null;
                setProgress(0, false);
                sample.disabled = photo.disabled = false;
                photo.value = '';
            }
        }
    }
    sample.addEventListener('click', () => read(null));
    photo.addEventListener('change', () => { if (photo.files[0]) read(photo.files[0]); });
}

// Poll only while a customer tab is visible so drafts and scans stay intact.
const updates = get('#updates');
if (updates) {
    const link = get('a', updates);
    const nav = get('nav a[href="/?page=alerts"]');
    const token = get('input[name=csrf]').value;
    const announce = (message, href = '/') => {
        if (link.textContent !== message) {
            link.href = href;
            link.textContent = message;
        }
        updates.hidden = false;
    };
    let pending = false;
    const checkUpdates = async () => {
        if (pending || document.hidden) return;
        if (navigator.onLine === false) {
            announce('You appear to be offline. Reconnect to check for alerts.', location.href);
            return;
        }
        pending = true;
        const request = new AbortController();
        const timeout = setTimeout(() => request.abort(), 8000);
        try {
            const response = await fetch('/updates.php', {
                cache: 'no-store',
                headers: { 'X-Dosemark-View': token },
                signal: request.signal,
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (data.changedSession) {
                announce('Your view changed in another tab. Tap to refresh.');
                return;
            }
            let count = get('.count', nav);
            let unreadSr = get('.unread-sr', nav);
            if (data.unread) {
                if (!count) {
                    count = document.createElement('span');
                    count.className = 'count';
                    nav.append(count);
                }
                count.textContent = data.unread;
                if (!unreadSr) {
                    unreadSr = document.createElement('span');
                    unreadSr.className = 'sr unread-sr';
                    unreadSr.textContent = ' unread';
                    nav.append(unreadSr);
                }
            } else {
                count?.remove();
                unreadSr?.remove();
            }
            if (data.latestAlert > Number(updates.dataset.alert)) {
                announce('New recall information is available. Tap to check your alerts.', '/?page=alerts');
            } else if (data.latestPurchase > Number(updates.dataset.purchase)) {
                announce('A packet was added. Tap to view your purchases.', '/?page=purchases');
            } else {
                updates.hidden = true;
            }
        } catch {
            announce('Could not check for updates right now. Check your connection and reload.', location.href);
        } finally {
            clearTimeout(timeout);
            pending = false;
        }
    };
    setInterval(checkUpdates, 15000);
    document.addEventListener('visibilitychange', checkUpdates);
    window.addEventListener('offline', () => announce('You appear to be offline. Reconnect to check for alerts.', location.href));
    window.addEventListener('online', checkUpdates);
    window.addEventListener('pageshow', event => { if (event.persisted) checkUpdates(); });
}

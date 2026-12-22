/*
 * Il pannello dei comandi: porta a una sezione scrivendone il nome.
 * Non esegue niente: ogni voce è un indirizzo, e la schermata chiede quello che chiede sempre.
 */

let RECENT_SIZE = 'data-wf-palette-recent';
let NONE = 'data-wf-palette-none';
let ONE = 'data-wf-palette-one';
let MANY = 'data-wf-palette-many';
let RECENT_LABEL = 'data-wf-palette-recent-label';
let PATH = 'data-wf-palette-path';
let SEARCH = 'data-wf-palette-search';

let COUNTER_MARK = '{number}';

let MEMORY = 'wf-palette-recent';

let wired = new WeakMap();

/** Il testo in minuscolo e senza accenti, per confrontarlo. */
function plain(text) {
    let lowered = String(text).toLowerCase();

    return typeof lowered.normalize === 'function'
        ? lowered.normalize('NFD').replace(/[̀-ͯ]/g, '')
        : lowered;
}

/** Le voci scelte per ultime, dalla memoria della scheda. */
function remembered() {
    let raw;

    try {
        raw = window.sessionStorage.getItem(MEMORY);
    } catch (refused) {
        return [];
    }

    return raw === null || raw === '' ? [] : raw.split('\n');
}

/** Mette una voce in cima alle recenti. */
function remember(path, size) {
    let kept = remembered();
    let position = kept.indexOf(path);

    if (position !== -1) {
        kept.splice(position, 1);
    }

    kept.unshift(path);

    try {
        window.sessionStorage.setItem(MEMORY, kept.slice(0, size).join('\n'));
    } catch (refused) {
        // Senza memoria si perde solo l'ordine delle recenti.
    }
}

/** Collega un pannello e restituisce il gesto che riporta il campo a vuoto. */
function wire(panel) {
    let field = panel.querySelector('.wf-palette__field');
    let list = panel.querySelector('.wf-palette__list');
    let count = panel.querySelector('.wf-palette__count');
    let empty = panel.querySelector('.wf-palette__empty');
    let size = Number(panel.getAttribute(RECENT_SIZE)) || 0;
    let recentLabel = panel.getAttribute(RECENT_LABEL) || '';
    let options = [];
    let shown = [];
    let active = -1;
    let found;
    let position;
    let item;
    let kind;

    if (field === null || list === null || count === null) {
        return null;
    }

    found = list.querySelectorAll('.wf-palette__option');

    for (position = 0; position < found.length; position++) {
        item = found[position];
        kind = item.querySelector('.wf-palette__kind');

        if (kind === null) {
            return null;
        }

        options.push({
            item: item,
            path: item.getAttribute(PATH) || '',
            search: item.getAttribute(SEARCH) || '',
            key: plain(item.textContent || ''),
            kind: kind,
            said: kind.textContent,
        });
    }

    if (options.length === 0) {
        return null;
    }

    /** Dice quante voci restano, anche a chi usa un lettore di schermo. */
    function announce(shownCount) {
        if (shownCount === 0) {
            count.textContent = panel.getAttribute(NONE) || '';
        } else if (shownCount === 1) {
            count.textContent = panel.getAttribute(ONE) || '';
        } else {
            count.textContent = (panel.getAttribute(MANY) || '').replace(COUNTER_MARK, String(shownCount));
        }
    }

    /** Mette in evidenza una voce. */
    function highlight(index) {
        let at;

        active = index;

        for (at = 0; at < options.length; at++) {
            options[at].item.setAttribute('aria-selected', at === index ? 'true' : 'false');
        }

        if (index === -1) {
            field.removeAttribute('aria-activedescendant');

            return;
        }

        field.setAttribute('aria-activedescendant', options[index].item.id);

        if (typeof options[index].item.scrollIntoView === 'function') {
            options[index].item.scrollIntoView({ block: 'nearest' });
        }
    }

    /** L'ordine senza niente di scritto: prima le recenti, poi le altre. */
    function order() {
        let recent = size > 0 ? remembered() : [];
        let lifted = [];
        let rest = [];
        let at;
        let where;

        for (at = 0; at < options.length; at++) {
            where = recent.indexOf(options[at].path);

            if (where === -1 || where >= size) {
                rest.push(at);
                options[at].kind.textContent = options[at].said;
            } else {
                lifted.push({ at: at, where: where });
                options[at].kind.textContent = recentLabel;
            }
        }

        lifted.sort(function (first, second) {
            return first.where - second.where;
        });

        for (at = 0; at < lifted.length; at++) {
            list.appendChild(options[lifted[at].at].item);
        }

        for (at = 0; at < rest.length; at++) {
            list.appendChild(options[rest[at]].item);
        }

        return lifted.map(function (entry) {
            return entry.at;
        }).concat(rest);
    }

    /** Tiene le voci che contengono quello che si è scritto. */
    function filter(query) {
        let needle = plain(query);
        let at;

        shown = [];

        if (needle === '') {
            shown = order();

            for (at = 0; at < options.length; at++) {
                options[at].item.hidden = false;
            }
        } else {
            for (at = 0; at < options.length; at++) {
                options[at].kind.textContent = options[at].said;

                if (options[at].key.indexOf(needle) === -1 && options[at].search === '') {
                    options[at].item.hidden = true;
                } else {
                    options[at].item.hidden = false;
                    shown.push(at);
                }
            }
        }

        if (empty !== null) {
            empty.hidden = shown.length !== 0;
        }

        announce(shown.length);
        highlight(shown.length === 0 ? -1 : shown[0]);
    }

    /** Sposta l'evidenza alla voce dopo o a quella prima. */
    function step(direction) {
        let current = shown.indexOf(active);
        let next;

        if (shown.length === 0) {
            return;
        }

        if (current === -1) {
            next = direction > 0 ? 0 : shown.length - 1;
        } else {
            next = (current + direction + shown.length) % shown.length;
        }

        highlight(shown[next]);
    }

    /** Va all'indirizzo della voce scelta. */
    function choose(index) {
        let path = options[index].path;
        let written = field.value.trim();

        if (path === '') {
            return;
        }

        if (options[index].search !== '') {
            panel.close();
            window.location.assign(written === '' ? path : path + '?' + encodeURIComponent(options[index].search) + '=' + encodeURIComponent(written));

            return;
        }

        if (size > 0) {
            remember(path, size);
        }

        panel.close();
        window.location.assign(path);
    }

    field.addEventListener('input', function () {
        filter(field.value);
    });

    field.addEventListener('keydown', function (event) {
        if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing || event.keyCode === 229) {
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                step(1);

                break;
            case 'ArrowUp':
                event.preventDefault();
                step(-1);

                break;
            case 'Home':
            case 'End':
                if (shown.length === 0) {
                    return;
                }

                event.preventDefault();
                highlight(event.key === 'Home' ? shown[0] : shown[shown.length - 1]);

                break;
            case 'Enter':
                event.preventDefault();

                if (active !== -1) {
                    choose(active);
                }

                break;
            default:
                break;
        }
    });

    list.addEventListener('click', function (event) {
        let at;

        for (at = 0; at < options.length; at++) {
            if (options[at].item === event.target || options[at].item.contains(event.target)) {
                choose(at);

                return;
            }
        }
    });

    return function () {
        field.value = '';
        filter('');
        field.focus();
    };
}

/** Apre il pannello, collegandolo la prima volta. */
export function open(panel) {
    let reset;

    if (!panel || typeof panel.showModal !== 'function' || panel.open) {
        return;
    }

    if (!wired.has(panel)) {
        reset = wire(panel);

        if (reset === null) {
            return;
        }

        wired.set(panel, reset);
    }

    panel.showModal();
    wired.get(panel)();
}

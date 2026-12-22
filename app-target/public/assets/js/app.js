/*
 * Il comportamento dell'interfaccia, in un file solo e senza librerie.
 * La pagina funziona anche senza script: qui si aggiunge, non si sostituisce.
 * Sintassi da browser vecchi: un errore di sintassi fermerebbe tutto il file.
 */
(function () {
    'use strict';

    var root = document.documentElement;

    /* Nomi condivisi con il server e con il foglio di stile: si cambiano insieme. */
    var EFFECTS = 'data-effects';

    var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    var EFFECTS_AUTO = 'auto';
    var EFFECTS_REDUCED = 'reduced';

    /* Soglie del dispositivo debole: i nuclei contano solo se il browser dichiara anche la memoria. */
    var WEAK_CORES = 4;

    var WEAK_MEMORY_GB = 2;

    var FIRST_PAINT = 'first-contentful-paint';

    /* Nomi del rilievo scritti dal server nel documento. */
    var BEACON_ACTION = 'data-wf-beacon';
    var BEACON_TOKEN = 'data-wf-beacon-token';
    var BEACON_TOKEN_FIELD = 'data-wf-beacon-token-field';
    var BEACON_PATH_FIELD = 'data-wf-beacon-path-field';
    var BEACON_MILLIS_FIELD = 'data-wf-beacon-millis-field';
    var BEACON_WIDTH_FIELD = 'data-wf-beacon-width-field';
    var BEACON_DEGRADATIONS_FIELD = 'data-wf-beacon-degradations-field';

    var BEACON_BASE = 'data-wf-beacon-base';

    /* Nomi della dichiarazione di rete assente, uguali a quelli del guscio. */
    var OFFLINE_ID = 'offline-notice';
    var OFFLINE_RECEIVED = 'data-wf-offline-received';
    var OFFLINE_FROZEN = 'data-wf-offline-frozen';
    var OFFLINE_BACK = 'data-wf-offline-back';
    var OFFLINE_CODE = 'data-wf-offline-code';
    var OFFLINE_TITLE = 'data-wf-offline-title';
    var OFFLINE_TEXT = 'data-wf-offline-text';

    var OFFLINE_SEEN = 'data-wf-offline-seen';

    /* Attesa prima di scrivere il testo, perché il lettore di schermo annunci la regione nuova. */
    var OFFLINE_SPEAK_MS = 250;

    var OFFLINE_SHELL = 'data-wf-offline-shell';

    var MOMENT = '{moment}';

    /* Uguali a Routes::SERVICE_WORKER e SecurityHeaders::WORKER_POLICY. */
    var WORKER = '/sw.js';
    var WORKER_POLICY = 'klyra-worker';

    var OFFLINE_BASE = 'data-wf-offline-base';
    var BASE_SHAPE = /^\/[A-Za-z0-9_-]{1,40}$/;

    var workerPolicy = null;

    var BEACON_MOMENT = 'wf.beacon';

    var DEGRADED_MARK = 'wf.degraded';
    var DEGRADATIONS_PENDING = 'wf.degradations';

    /* Misura della fluidità dello scorrimento. */
    var LATE_FRAME_MS = 25;

    var LATE_FRAME_SHARE = 0.1;

    var FLUIDITY_WINDOW_MS = 1000;

    var SCROLL_IDLE_MS = 100;

    /* Tetto all'attesa del tempo libero del browser. */
    var IDLE_CEILING_MS = 2000;

    /* Al più un rilievo al minuto per scheda. */
    var BEACON_INTERVAL = 60000;

    var SLOW_LINKS = ['slow-2g', '2g', '3g'];

    var FIRST_SHOW = 'pagereveal';

    /* I due nomi che il browser dà al ritorno indietro. */
    var BACKWARD = 'back_forward';
    var TRAVERSE = 'traverse';

    var NAVIGATION_ENTRY = 'navigation';

    /* Nomi della sessione stampati dal guscio. */
    var SESSION_MARK = 'data-wf-session';

    var SESSION_LEFT = 'data-wf-session-left';
    var SESSION_PROBE = 'data-wf-session-probe';
    var SESSION_EXPIRED = 'data-wf-session-expired';
    var SESSION_ELSEWHERE = 'data-wf-session-elsewhere';

    /* Di chi è la pagina, in una sigla che non dice chi è; accanto, la sigla di chi ha usato la scheda per ultimo. */
    var SESSION_HOLDER = 'data-wf-session-holder';
    var HOLDER_KEY = 'wf.holder';

    var NO_SESSION_MARK = 'data-wf-no-session';

    /* Canale fra le schede; senza, il deposito locale avvisa le altre a ogni scrittura. */
    var SESSION_CHANNEL = 'klyra-session';
    var SESSION_GONE = 'gone';
    var SESSION_GONE_KEY = 'wf.gone';

    var SESSION_LEFT_KEY = 'left';

    /* Nomi della condivisione e della copia, stampati dal guscio. */
    var SHARE_MARK = 'data-wf-share';
    var SHARE_TITLE = 'data-wf-share-title';
    var SHARE_COPIED = 'data-wf-share-copied';
    var SHARE_FAILED = 'data-wf-share-failed';
    var SHARE_FILE_FAILED = 'data-wf-share-file-failed';
    var SHARE_FILE_PREPARING = 'data-wf-share-file-preparing';
    var SHARE_FILE = 'data-wf-share-file';
    var SHARE_NAME = 'data-wf-share-name';

    var SHARE_STATUS_MS = 4000;

    var COPY_SOURCE = 'data-wf-copy';
    var COPY_DONE = 'data-wf-copy-done';
    var COPY_FAILED = 'data-wf-copy-failed';

    /* Nomi della tabella tenuta d'occhio e del modello della riga che la segnala. */
    var WATCHED = 'data-wf-watched';
    var ROW_NAME = 'data-wf-continuity';
    var FRESH_TEMPLATE = 'wf-fresh';
    var FRESH_ONE = 'data-wf-fresh-one';
    var FRESH_MANY = 'data-wf-fresh-many';
    var FRESH_CHANGED = 'data-wf-fresh-changed';
    var FRESH_NONE = 'data-wf-fresh-none';
    var FRESH_CHECKING = 'data-wf-fresh-checking';
    var FRESH_FAILED = 'data-wf-fresh-failed';

    var COUNT_MARK = '{count}';

    /* L'invito a installare: le scelte si ricordano sul dispositivo, non nel conto. */
    var INSTALL_TEMPLATE = 'wf-install';
    var INSTALL_OPENS = 'wf.install.opens';
    var INSTALL_USED = 'wf.install.used';
    var INSTALL_SETTLED = 'wf.install.settled';
    var INSTALL_COUNTED = 'wf.install.counted';

    /* L'invito non compare prima della terza apertura. */
    var INSTALL_OPENS_MIN = 3;

    var CHANGED_EVENT = 'wf-changed';
    var CHANGED = 'changed';
    var CHANGED_MARK = 'data-wf-changed';

    /* Una pagina in vista controlla da sola ogni cinque minuti. */
    var FRESH_EVERY_MS = 300000;

    var FRESH_NONE_MS = 4000;

    /* Una richiesta passiva non tiene viva la sessione. */
    var PASSIVE_HEADER = 'X-Klyra-Passive';

    var ABORTED = 'AbortError';

    /* Una pagina in vista chiede ogni cinque minuti se la sua sessione vale ancora. */
    var SESSION_EVERY_MS = 300000;

    var SESSION_RETRY_MS = 60000;

    var SESSION_MARGIN_MS = 1000;

    var MS_PER_SECOND = 1000;

    var SESSION_GONE_STATUS = 401;

    var SHOW = 'pageshow';

    /** Se la persona ha chiesto al sistema meno movimento. */
    function prefersLessMotion() {
        return typeof window.matchMedia === 'function'
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    /** Il margine in alto segue l'altezza vera della barra alta. */
    function clearance() {
        var bar = document.querySelector('.wf-shell .wf-topbar');
        var gap = null;
        var watcher;

        if (bar === null || typeof window.ResizeObserver !== 'function') {
            return;
        }

        /** Misura la barra alta e lascia sopra ogni titolo lo spazio per non finirci sotto. */
        function measure() {
            var top = parseFloat(getComputedStyle(bar).top) || 0;

            if (gap === null) {
                gap = parseFloat(getComputedStyle(root).getPropertyValue('--k-s-4')) || 0;
            }

            root.style.scrollPaddingBlockStart = Math.ceil(top + bar.getBoundingClientRect().height + gap) + 'px';
        }

        watcher = new window.ResizeObserver(measure);
        watcher.observe(bar);
    }

    /** Se il dispositivo è debole o su rete a consumo; un segnale che manca non vuol dire debole. */
    function weakDevice() {
        var cores = navigator.hardwareConcurrency;
        var memory = navigator.deviceMemory;
        var link = navigator.connection;

        if (typeof memory === 'number' && memory > 0) {
            if (memory <= WEAK_MEMORY_GB || (typeof cores === 'number' && cores > 0 && cores <= WEAK_CORES)) {
                return true;
            }
        }

        if (!link) {
            return false;
        }

        return link.saveData === true || SLOW_LINKS.indexOf(link.effectiveType) !== -1;
    }

    /** Scrive una preferenza visiva: che cosa significhi lo decide il foglio di stile. */
    function apply(field, value) {
        root.setAttribute('data-' + field, value);

        if (field === 'theme') {
            browserTheme(value);
        }
    }

    /** Tela e barra del browser seguono il tema in uso. */
    function browserTheme(theme) {
        var scheme = document.querySelector('meta[name="color-scheme"]');
        var bars = document.querySelectorAll('meta[name="theme-color"][data-wf-own]');
        var chosen = theme === 'light' || theme === 'dark';
        var own = {};
        var position;

        if (scheme) {
            scheme.setAttribute('content', chosen ? theme : 'light dark');
        }

        for (position = 0; position < bars.length; position++) {
            own[(bars[position].getAttribute('media') || '').indexOf('dark') === -1 ? 'light' : 'dark'] = bars[position].getAttribute('data-wf-own');
        }

        for (position = 0; position < bars.length; position++) {
            if (!chosen) {
                bars[position].setAttribute('content', bars[position].getAttribute('data-wf-own'));
            } else if (own[theme]) {
                bars[position].setAttribute('content', own[theme]);
            }
        }
    }

    /** La parte delle preferenze che decide il dispositivo; una scelta esplicita non si scavalca. */
    function adapt() {
        if (root.getAttribute(EFFECTS) !== EFFECTS_AUTO) {
            return;
        }

        if (prefersLessMotion() || weakDevice() || degradedBefore()) {
            root.setAttribute(EFFECTS, EFFECTS_REDUCED);
        }
    }

    /** Se la scheda ha già visto uno scorrimento che non reggeva. */
    function degradedBefore() {
        return recall(DEGRADED_MARK) === '1';
    }

    /** Legge dal deposito della scheda, oppure null se manca o rifiuta. */
    function recall(key) {
        try {
            return window.sessionStorage.getItem(key);
        } catch (unavailable) {
            return null;
        }
    }

    /** Bozze, file di prova e comandi recenti sono di chi li ha lasciati: quando entra un altro conto la scheda li dimentica. */
    function belongings() {
        var mark = document.querySelector('[' + SESSION_HOLDER + ']');
        var holder = mark === null ? null : mark.getAttribute(SESSION_HOLDER);

        if (holder === null || recall(HOLDER_KEY) === holder) {
            return;
        }

        try {
            window.sessionStorage.clear();
            window.sessionStorage.setItem(HOLDER_KEY, holder);
        } catch (unavailable) {
            // Senza deposito non c'è niente da dimenticare.
        }
    }

    /** Le preferenze visive cambiano la pagina mentre si sceglie; salva il pulsante. */
    function appearance() {
        var form = document.getElementById('appearance');

        if (!form) {
            return;
        }

        form.addEventListener('change', function (event) {
            var field = event.target;

            if (!field || field.type !== 'radio' || !field.name) {
                return;
            }

            apply(field.name, field.value);
        });
    }

    /** Il menu laterale e i salti del guscio portano il fuoco dove porta lo sguardo. */
    function navigation() {
        var panel = document.getElementById('navigation');
        var skips = document.querySelectorAll('.wf-skip');
        var index;

        /** Porta il fuoco dove porta il collegamento, così la tastiera riparte da lì. */
        function jump(event) {
            var target = document.getElementById(event.currentTarget.getAttribute('href').replace(/^#/, ''));

            if (!target || typeof target.focus !== 'function') {
                return;
            }

            if (!target.hasAttribute('tabindex')) {
                target.setAttribute('tabindex', '-1');
            }

            event.preventDefault();
            target.focus();
        }

        for (index = 0; index < skips.length; index++) {
            skips[index].addEventListener('click', jump);
        }

        if (!panel) {
            return;
        }

        panel.addEventListener('toggle', function (event) {
            var first = panel.querySelector('.wf-nav__link') || panel.querySelector('a');

            if (event.newState === 'open' && first) {
                first.focus();
            }
        });
    }

    /* I messaggi che spariscono restano più a lungo se sono lunghi, fino a un tetto. */
    var TOAST_MIN_MS = 5000;
    var TOAST_PER_CHARACTER_MS = 60;
    var TOAST_MAX_MS = 12000;

    var TOAST_VISIBLE_MAX = 3;

    var TOAST_QUEUED = 'data-wf-queued';

    /** Le finestre di dialogo nei browser che non conoscono l'attributo dei comandi. */
    function dialogs() {
        var openers = document.querySelectorAll('[data-wf-opens]');
        var index;

        if (openers.length === 0 || 'command' in HTMLButtonElement.prototype) {
            return;
        }

        /** Collega un pulsante alla finestra che apre. */
        function wire(button) {
            var target = document.getElementById(button.getAttribute('data-wf-opens'));

            if (!target || typeof target.showModal !== 'function') {
                return;
            }

            button.addEventListener('click', function () {
                target.showModal();
            });
        }

        for (index = 0; index < openers.length; index++) {
            wire(openers[index]);
        }
    }

    /** I messaggi di esito: i successi spariscono da soli, gli errori restano. */
    function toasts() {
        var found = document.querySelectorAll('.wf-toast');
        var list = [];
        var index;

        for (index = 0; index < found.length; index++) {
            list.push(found[index]);
        }

        if (list.length === 0) {
            return;
        }

        /** Mostra solo i primi avvisi: gli altri aspettano il loro turno. */
        function trim() {
            var shown = 0;
            var position;
            var queued;

            for (position = 0; position < list.length; position++) {
                queued = shown >= TOAST_VISIBLE_MAX;

                if (queued) {
                    list[position].setAttribute(TOAST_QUEUED, '');
                } else {
                    list[position].removeAttribute(TOAST_QUEUED);
                }

                list[position].hidden = queued;

                if (!queued) {
                    shown++;
                }
            }
        }

        /** Toglie un avviso e fa posto a quello che aspettava. */
        function drop(toast) {
            var position = list.indexOf(toast);

            if (position !== -1) {
                list.splice(position, 1);
            }

            toast.hidden = true;
            trim();
        }

        /** Quanto resta un avviso: più è lungo il testo, più tempo c'è per leggerlo, entro un tetto. */
        function life(toast) {
            var length = (toast.textContent || '').length;
            var proposed = TOAST_MIN_MS + length * TOAST_PER_CHARACTER_MS;

            return Math.min(proposed, TOAST_MAX_MS);
        }

        /** Fa sparire un avviso da solo, fermando il tempo mentre qualcuno lo guarda. */
        function transient(toast) {
            var remaining = life(toast);
            var startedAt = Date.now();
            var timer = window.setTimeout(function () {
                drop(toast);
            }, remaining);

            /** Ferma il tempo dell'avviso. */
            function hold() {
                if (timer === null) {
                    return;
                }

                window.clearTimeout(timer);
                timer = null;
                remaining -= Date.now() - startedAt;
            }

            /** Fa ripartire il tempo da dove si era fermato. */
            function resume() {
                if (timer !== null) {
                    return;
                }

                startedAt = Date.now();
                timer = window.setTimeout(function () {
                    drop(toast);
                }, Math.max(remaining, 0));
            }

            toast.addEventListener('mouseenter', hold);
            toast.addEventListener('focusin', hold);
            toast.addEventListener('mouseleave', resume);
            toast.addEventListener('focusout', resume);
        }

        /** Collega a un avviso il suo pulsante di chiusura e, se è passeggero, la sua durata. */
        function wire(toast) {
            var close = toast.querySelector('[data-wf-dismiss]');

            if (close) {
                close.addEventListener('click', function () {
                    var main = toast.closest('main');
                    var target = null;
                    var position;

                    drop(toast);

                    for (position = 0; position < list.length && target === null; position++) {
                        if (!list[position].hidden) {
                            target = list[position].querySelector('[data-wf-dismiss]');
                        }
                    }

                    if (target === null && main !== null) {
                        if (!main.hasAttribute('tabindex')) {
                            main.setAttribute('tabindex', '-1');
                        }

                        target = main;
                    }

                    if (target !== null) {
                        target.focus();
                    }
                });
            }

            if (toast.hasAttribute('data-wf-toast')) {
                transient(toast);
            }
        }

        trim();

        for (index = 0; index < list.length; index++) {
            wire(list[index]);
        }
    }

    var TAKE = 'data-wf-take';
    var TAKE_VALUE = 'data-wf-value';

    /** La versione scelta in un conflitto entra nel campo, così il modulo mostra ciò che invia. */
    function take(form, chosen) {
        var field;

        if (!chosen || !chosen.hasAttribute(TAKE) || !chosen.checked) {
            return;
        }

        field = form.querySelector('[name="' + chosen.getAttribute(TAKE) + '"]');

        if (field && field.value !== chosen.getAttribute(TAKE_VALUE)) {
            field.value = chosen.getAttribute(TAKE_VALUE);
        }
    }

    /** I moduli: un invio solo, bozza nella scheda e avviso prima di perdere ciò che si è scritto. */
    function forms() {
        var found = document.querySelectorAll('[data-wf-form]');
        var summary = document.querySelector('[' + SUMMARY + ']');
        var invalid = document.querySelector('[aria-invalid="true"]');
        var alerted = document.querySelector('[data-wf-alert]');
        var index;

        if (summary) {
            summary.focus();
        } else if (invalid && typeof invalid.focus === 'function') {
            invalid.focus();
        } else if (alerted) {
            alerted.focus();
        } else if (document.readyState === 'complete') {
            enter(window.location.hash);
        } else {
            window.addEventListener('load', function () {
                window.setTimeout(function () {
                    enter(window.location.hash);
                }, 0);
            });
        }

        /** Mette il cursore nel primo campo del modulo nominato dall'indirizzo. */
        function enter(hash) {
            var form = hash ? document.getElementById(hash.slice(1)) : null;
            var first;

            if (!form || !form.hasAttribute('data-wf-form')) {
                return;
            }

            first = form.querySelector('input:not([type="hidden"]), select, textarea');

            if (first && typeof first.focus === 'function') {
                first.focus();
            }
        }

        document.addEventListener('click', function (event) {
            var link = event.target;
            var target;

            while (link && link !== document && !(link.tagName === 'A' && link.hasAttribute('href'))) {
                link = link.parentNode;
            }

            if (!link || link === document || !link.closest || !link.closest('[' + SUMMARY + ']')) {
                return;
            }

            target = document.getElementById(link.getAttribute('href').replace(/^#/, ''));

            if (!target || typeof target.focus !== 'function') {
                return;
            }

            event.preventDefault();
            target.focus();

            if (typeof target.scrollIntoView === 'function') {
                target.scrollIntoView({ block: 'center' });
            }
        });

        document.addEventListener('change', function (event) {
            var changed = event.target;
            var box;
            var marked;
            var index;

            if (!changed || typeof changed.getAttribute !== 'function' || changed.getAttribute('aria-invalid') !== 'true') {
                return;
            }

            if (changed.getAttribute('role') === 'combobox') {
                return;
            }

            if (typeof changed.checkValidity === 'function' && !changed.checkValidity()) {
                return;
            }

            box = changed.closest ? changed.closest('.wf-choices') : null;
            marked = box === null ? [changed] : box.querySelectorAll('[aria-invalid="true"]');

            for (index = 0; index < marked.length; index++) {
                settled(marked[index]);
            }
        });

        /** Toglie l'errore da un campo appena la persona lo corregge. */
        function settled(field) {
            var words = (field.getAttribute('aria-describedby') || '').split(/\s+/);
            var kept = [];
            var row = field.closest ? field.closest('.wf-field') : null;
            var position;
            var message;

            field.removeAttribute('aria-invalid');

            for (position = 0; position < words.length; position++) {
                message = words[position] === '' ? null : document.getElementById(words[position]);

                if (message !== null && message.classList.contains('wf-field__error')) {
                    message.hidden = true;
                } else if (words[position] !== '') {
                    kept.push(words[position]);
                }
            }

            if (kept.length === 0) {
                field.removeAttribute('aria-describedby');
            } else {
                field.setAttribute('aria-describedby', kept.join(' '));
            }

            if (row !== null) {
                row.classList.remove('wf-field--invalid');
            }

            if (field.parentNode && field.parentNode.hasAttribute && field.parentNode.hasAttribute('data-errore')) {
                field.parentNode.removeAttribute('data-errore');
            }
        }

        var DRAFT = 'wf.draft.';

        /** Il nome sotto cui si conserva la bozza di un modulo; null se il modulo non ne tiene una. */
        function draftKey(form) {
            if (!form.hasAttribute('data-wf-guard') || !form.id) {
                return null;
            }

            return window.location.pathname + '#' + form.id;
        }

        /** I campi che entrano in una bozza: mai password, file e campi nascosti. */
        function draftFields(form) {
            var all = form.querySelectorAll('input[name], select[name], textarea[name]');
            var kept = [];
            var index;
            var type;

            for (index = 0; index < all.length; index++) {
                type = (all[index].getAttribute('type') || '').toLowerCase();

                if (type !== 'hidden' && type !== 'password' && type !== 'file' && type !== 'submit') {
                    kept.push(all[index]);
                }
            }

            return kept;
        }

        /** Se un campo ha ancora il valore con cui la pagina è arrivata. */
        function untouched(field) {
            var index;

            if (field.tagName === 'SELECT') {
                for (index = 0; index < field.options.length; index++) {
                    if (field.options[index].selected !== field.options[index].defaultSelected) {
                        return false;
                    }
                }

                return true;
            }

            if (field.type === 'checkbox' || field.type === 'radio') {
                return field.checked === field.defaultChecked;
            }

            return field.value === field.defaultValue;
        }

        /** Conserva nella scheda del browser quello che si è scritto finora. */
        function saveDraft(form, key) {
            var fields = draftFields(form);
            var values = {};
            var index;
            var field;

            for (index = 0; index < fields.length; index++) {
                field = fields[index];

                if (field.type === 'checkbox' || field.type === 'radio') {
                    if (field.checked) {
                        values[field.name] = field.value;
                    }
                } else {
                    values[field.name] = field.value;
                }
            }

            try {
                window.sessionStorage.setItem(DRAFT + key, JSON.stringify(values));
            } catch (unavailable) {
                // Senza deposito non c'è bozza.
            }
        }

        /** Rimette nei campi la bozza, ma solo in quelli che nessuno ha ancora toccato. */
        function restoreDraft(form, key) {
            var stored = recall(DRAFT + key);
            var values;
            var fields;
            var index;
            var field;

            if (!stored || form.querySelector('[aria-invalid="true"], [' + SUMMARY + ']')) {
                return;
            }

            try {
                values = JSON.parse(stored);
            } catch (corrupt) {
                return;
            }

            if (!values || typeof values !== 'object') {
                return;
            }

            fields = draftFields(form);

            for (index = 0; index < fields.length; index++) {
                field = fields[index];

                if (!Object.prototype.hasOwnProperty.call(values, field.name) || !untouched(field)) {
                    continue;
                }

                if (field.type === 'checkbox' || field.type === 'radio') {
                    field.checked = field.value === values[field.name];
                } else {
                    field.value = values[field.name];
                }
            }
        }

        /** Butta la bozza, quando il modulo è partito. */
        function forgetDraft(key) {
            try {
                window.sessionStorage.removeItem(DRAFT + key);
            } catch (unavailable) {
                // Niente da dimenticare.
            }
        }

        /** Collega un modulo: bozza, invio una volta sola, avviso se si esce senza salvare. */
        function wire(form) {
            var sent = null;
            var dirty = false;
            var wait = form.querySelector('[' + WAIT + ']');
            var key = draftKey(form);

            if (key) {
                restoreDraft(form, key);
            }

            form.addEventListener('input', function () {
                dirty = true;

                if (key) {
                    saveDraft(form, key);
                }
            });

            form.addEventListener('change', function (event) {
                dirty = true;
                take(form, event.target);

                if (key) {
                    saveDraft(form, key);
                }
            });

            form.addEventListener('submit', function (event) {
                var button = event.submitter && event.submitter.hasAttribute('data-wf-busy')
                    ? event.submitter
                    : form.querySelector('[data-wf-busy]');

                if (sent !== null && !sent.defaultPrevented) {
                    event.preventDefault();

                    return;
                }

                sent = event;
                dirty = false;

                if (key) {
                    forgetDraft(key);
                }

                if (button) {
                    button.setAttribute('aria-busy', 'true');
                    occupy(button, button.getAttribute('data-wf-busy'));
                }

                if (wait) {
                    var said = wait.querySelector('.wf-wait__text');
                    var words = said ? said.textContent : '';

                    if (said) {
                        said.textContent = '';
                    }

                    wait.hidden = false;

                    if (said) {
                        window.setTimeout(function () {
                            said.textContent = words;
                        }, WAIT_SPEAK_MS);
                    }
                }
            });

            if (!form.hasAttribute('data-wf-guard')) {
                return;
            }

            window.addEventListener('beforeunload', function (event) {
                if (!dirty) {
                    return;
                }

                event.preventDefault();
                event.returnValue = '';
            });
        }

        for (index = 0; index < found.length; index++) {
            wire(found[index]);
        }
    }


    var SUMMARY = 'data-wf-summary';

    var WAIT = 'data-wf-wait';

    var WAIT_SPEAK_MS = 250;

    /** Il segno che gira nel pulsante che ha inviato; con il movimento ridotto resta fermo. */
    function spinner() {
        return glyph('loader', 'k-ico k-spin');
    }

    /** Il pulsante occupato tiene la sua larghezza, così la fila non si sposta. */
    function occupy(button, word) {
        var nodes = Array.prototype.slice.call(button.childNodes);
        var spoken = document.createElement('span');
        var index;
        var node;
        var holder;

        for (index = 0; index < nodes.length; index++) {
            node = nodes[index];

            if (node.nodeType === 3) {
                holder = document.createElement('span');
                holder.setAttribute('aria-hidden', 'true');
                button.replaceChild(holder, node);
                holder.appendChild(node);
            } else if (node.nodeType === 1) {
                node.setAttribute('aria-hidden', 'true');
            }
        }

        spoken.className = 'sr-only';
        spoken.textContent = word;
        button.appendChild(spoken);
        button.insertBefore(spinner(), button.firstChild);
    }

    /** Un simbolo del foglio delle icone, nascosto a chi ascolta. */
    function glyph(name, className) {
        var sheet = document.querySelector('svg symbol');
        var space = sheet === null ? null : sheet.namespaceURI;
        var mark;
        var use;

        if (space === null) {
            mark = document.createElement('span');
            mark.className = className;
            mark.setAttribute('aria-hidden', 'true');

            return mark;
        }

        mark = document.createElementNS(space, 'svg');
        use = document.createElementNS(space, 'use');
        mark.setAttribute('class', className);
        mark.setAttribute('aria-hidden', 'true');
        mark.setAttribute('focusable', 'false');
        mark.setAttribute('stroke-width', '2');
        use.setAttribute('href', '#wf-icon-' + name);
        mark.appendChild(use);

        return mark;
    }

    /* Nomi del selettore con ricerca, stampati dal server. */
    var SEARCHABLE = 'data-wf-searchable';

    var WIDTH_PREFIX = 'wf-field__input--width-';
    var CHOICES_ID = 'wf-choices';
    var CHOICES_HELP = 'data-wf-choices-help';
    var CHOICES_NONE = 'data-wf-choices-none';
    var CHOICES_ONE = 'data-wf-choices-one';
    var CHOICES_MANY = 'data-wf-choices-many';

    var CHOICES_GAP = '--k-s-1';

    var COUNTER_MARK = '{number}';

    /** Il testo in minuscolo e senza accenti, per confrontarlo. */
    function plain(text) {
        var lowered = String(text).toLowerCase();

        return typeof lowered.normalize === 'function'
            ? lowered.normalize('NFD').replace(/[̀-ͯ]/g, '')
            : lowered;
    }

    /** I selettori lunghi diventano un campo con ricerca; l'originale resta e riceve ogni scelta. */
    function choices() {
        var words = document.getElementById(CHOICES_ID);
        var found = document.querySelectorAll('select[' + SEARCHABLE + ']');
        var index;

        if (!words) {
            return;
        }

        for (index = 0; index < found.length; index++) {
            enhance(found[index], words);
        }
    }

    /** Trasforma un elenco a tendina in un campo in cui si scrive per cercare. Senza script resta la tendina. */
    function enhance(select, words) {
        var id = select.id;
        var box = document.createElement('div');
        var input = document.createElement('input');
        var list = document.createElement('ul');
        var help = document.createElement('span');
        var status = document.createElement('span');
        var options = [];
        var shown = [];
        var active = -1;
        var open = false;
        var layered = typeof list.showPopover === 'function';
        var position;
        var option;
        var item;

        if (!id || select.parentNode === null) {
            return;
        }
        for (position = 0; position < select.options.length; position++) {
            option = select.options[position];

            if (option.value === '' && select.required) {
                continue;
            }

            options.push({ value: option.value, label: option.textContent, item: null, key: plain(option.textContent) });
        }

        /** Crea le righe dell'elenco dalle voci della tendina. */
        function fill() {
            var fragment = document.createDocumentFragment();
            var index;

            for (index = 0; index < options.length; index++) {
                item = document.createElement('li');
                item.className = 'wf-choices__option k-voce';
                item.id = id + '-option-' + index;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', 'false');
                item.setAttribute('data-wf-index', String(index));
                item.textContent = options[index].label;
                fragment.appendChild(item);
                options[index].item = item;
            }

            list.appendChild(fragment);
        }

        input.addEventListener('focus', fill, { once: true });

        select.id = id + '-value';
        select.hidden = true;

        input.type = 'text';
        input.className = 'wf-field__input wf-choices__input';

        for (position = 0; position < select.classList.length; position++) {
            if (select.classList[position].indexOf(WIDTH_PREFIX) === 0) {
                input.classList.add(select.classList[position]);
            }
        }

        input.id = id;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-haspopup', 'listbox');
        input.setAttribute('aria-controls', id + '-list');
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('autocapitalize', 'off');
        input.setAttribute('spellcheck', 'false');
        input.setAttribute(
            'aria-describedby',
            ((select.getAttribute('aria-describedby') || '') + ' ' + id + '-help').trim()
        );

        if (select.getAttribute('aria-invalid') === 'true') {
            input.setAttribute('aria-invalid', 'true');
        }

        if (select.required) {
            select.required = false;
            input.required = true;
        }

        input.disabled = select.disabled;

        list.className = 'wf-choices__list k-lista';
        list.id = id + '-list';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-labelledby', labelOf(id));
        list.hidden = true;

        if (layered) {
            list.setAttribute('popover', 'manual');
        }

        help.className = 'sr-only';
        help.id = id + '-help';
        help.textContent = words.getAttribute(CHOICES_HELP);

        status.className = 'sr-only';
        status.setAttribute('role', 'status');

        box.className = 'wf-choices';
        select.parentNode.insertBefore(box, select);
        box.appendChild(input);
        box.appendChild(glyph('chevron-down', 'k-ico wf-choices__mark'));
        box.appendChild(list);
        box.appendChild(help);
        box.appendChild(status);
        box.appendChild(select);

        /** L'identificativo dell'etichetta di un campo, creato se manca. */
        function labelOf(target) {
            var labels = document.querySelectorAll('label[for="' + target + '"]');

            if (!labels.length) {
                return '';
            }

            if (!labels[0].id) {
                labels[0].id = target + '-label';
            }

            return labels[0].id;
        }

        /** Scrive nel campo il nome della voce scelta nella tendina. */
        function reflect() {
            var chosen = select.value;
            var found = null;
            var position;

            for (position = 0; position < options.length; position++) {
                if (options[position].value === chosen) {
                    found = options[position];

                    break;
                }
            }

            input.value = found === null || found.value === '' ? '' : found.label;
        }

        /** Dice a chi usa un lettore di schermo quante voci restano. */
        function announce(count) {
            if (count === 0) {
                status.textContent = words.getAttribute(CHOICES_NONE);
            } else if (count === 1) {
                status.textContent = words.getAttribute(CHOICES_ONE);
            } else {
                status.textContent = words.getAttribute(CHOICES_MANY).replace(COUNTER_MARK, String(count));
            }
        }

        /** Tiene visibili solo le voci che contengono quello che si è scritto. */
        function filter(query) {
            var needle = plain(query);
            var position;

            shown = [];

            for (position = 0; position < options.length; position++) {
                option = options[position];

                if (needle === '' || option.key.indexOf(needle) !== -1) {
                    option.item.hidden = false;
                    shown.push(position);
                } else {
                    option.item.hidden = true;
                }
            }

            highlight(-1);
            announce(shown.length);
        }

        /** Mette in evidenza una voce, anche per il lettore di schermo. */
        function highlight(index) {
            var position;

            active = index;

            for (position = 0; position < options.length; position++) {
                options[position].item.setAttribute('aria-selected', position === index ? 'true' : 'false');
            }

            if (index === -1) {
                input.removeAttribute('aria-activedescendant');

                return;
            }

            input.setAttribute('aria-activedescendant', options[index].item.id);

            if (typeof options[index].item.scrollIntoView === 'function') {
                options[index].item.scrollIntoView({ block: 'nearest' });
            }
        }

        /** Mette l'elenco sotto il campo, o sopra se sotto non c'è posto. */
        function place() {
            var edge = input.getBoundingClientRect();
            var gap;
            var height;

            if (!layered || !open) {
                return;
            }

            gap = parseFloat(getComputedStyle(root).getPropertyValue(CHOICES_GAP)) || 0;
            list.style.insetInlineStart = edge.left + 'px';
            list.style.inlineSize = edge.width + 'px';
            list.style.insetBlockStart = 'auto';
            list.style.insetBlockEnd = 'auto';
            height = list.getBoundingClientRect().height;

            if (edge.bottom + gap + height <= window.innerHeight || edge.top < height) {
                list.style.insetBlockStart = (edge.bottom + gap) + 'px';
            } else {
                list.style.insetBlockEnd = (window.innerHeight - edge.top + gap) + 'px';
            }
        }

        /** Apre l'elenco. */
        function show() {
            if (open) {
                return;
            }

            open = true;
            list.hidden = false;

            if (layered) {
                list.showPopover();
            }

            input.setAttribute('aria-expanded', 'true');
            place();
        }

        /** Chiude l'elenco. */
        function hide() {
            if (!open) {
                return;
            }

            open = false;
            highlight(-1);

            if (layered) {
                list.hidePopover();
            }

            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
        }

        /** Sceglie una voce e avvisa il resto della pagina come farebbe la tendina. */
        function choose(index) {
            var event;

            select.value = options[index].value;
            reflect();
            hide();

            if (typeof Event === 'function') {
                event = new Event('change', { bubbles: true });
                select.dispatchEvent(event);
            }
        }

        /** Uscendo dal campo, sceglie la voce scritta per intero oppure rimette quella di prima. */
        function settle() {
            var needle = plain(input.value);
            var position;

            if (needle !== '') {
                for (position = 0; position < options.length; position++) {
                    if (options[position].key === needle && options[position].value !== '') {
                        choose(position);

                        return;
                    }
                }

                if (shown.length === 1 && options[shown[0]].value !== '') {
                    choose(shown[0]);

                    return;
                }
            } else if (select.value !== '') {
                select.value = '';
            }

            reflect();
            hide();
        }

        /** Sposta l'evidenza alla voce dopo o a quella prima. */
        function step(direction) {
            var current = shown.indexOf(active);
            var next;

            if (!shown.length) {
                return;
            }

            if (current === -1) {
                next = direction > 0 ? 0 : shown.length - 1;
            } else {
                next = (current + direction + shown.length) % shown.length;
            }

            highlight(shown[next]);
        }

        input.addEventListener('input', function () {
            filter(input.value);
            show();
        });

        input.addEventListener('click', function () {
            if (open) {
                return;
            }

            filter('');
            show();
        });

        input.addEventListener('keydown', function (event) {
            if (event.isComposing || event.keyCode === 229) {
                return;
            }

            switch (event.key) {
                case 'ArrowDown':
                    event.preventDefault();

                    if (!open) {
                        filter('');
                        show();
                    }

                    step(1);

                    break;
                case 'ArrowUp':
                    event.preventDefault();

                    if (!open) {
                        filter('');
                        show();
                    }

                    step(-1);

                    break;
                case 'Home':
                case 'End':
                    if (!open || !shown.length) {
                        return;
                    }

                    event.preventDefault();
                    highlight(event.key === 'Home' ? shown[0] : shown[shown.length - 1]);

                    break;
                case 'Enter':
                    if (!open) {
                        return;
                    }

                    event.preventDefault();

                    if (active !== -1) {
                        choose(active);
                    } else {
                        settle();
                    }

                    break;
                case 'Escape':
                    if (!open) {
                        return;
                    }

                    event.preventDefault();
                    reflect();
                    hide();

                    break;
                case 'Tab':
                    if (open) {
                        settle();
                    }

                    break;
                default:
                    break;
            }
        });

        input.addEventListener('blur', function () {
            if (open) {
                settle();
            }
        });

        list.addEventListener('mousedown', function (event) {
            var target = event.target;

            while (target && target !== list && !target.hasAttribute('data-wf-index')) {
                target = target.parentNode;
            }

            if (!target || target === list) {
                return;
            }

            event.preventDefault();
        });

        list.addEventListener('click', function (event) {
            var target = event.target;

            while (target && target !== list && !target.hasAttribute('data-wf-index')) {
                target = target.parentNode;
            }

            if (!target || target === list) {
                return;
            }

            choose(Number(target.getAttribute('data-wf-index')));
        });

        var following = false;

        /** Tiene l'elenco attaccato al campo mentre la pagina scorre. */
        function follow() {
            if (following || !layered || !open) {
                return;
            }

            if (typeof requestAnimationFrame !== 'function') {
                place();

                return;
            }

            following = true;
            requestAnimationFrame(function () {
                following = false;
                place();
            });
        }

        window.addEventListener('resize', follow);
        window.addEventListener('scroll', follow, { passive: true });

        reflect();
    }


    var COUNT_DURATION = 600;

    var THOUSANDS_GROUP = 3;

    var EASE_OUT_POWER = 3;

    var TWO_DIGITS_FROM = 10;

    var SECTIONS_SLACK_PX = 2;

    var SECTIONS_QUIET_MS = 200;

    /** Se gli effetti vanno ridotti, per scelta della persona o del sistema. */
    function reducedEffects() {
        return root.getAttribute(EFFECTS) === EFFECTS_REDUCED || prefersLessMotion();
    }

    /** Un intero scritto all'italiana, solo per i fotogrammi intermedi della salita. */
    function writeNumber(value, decimals) {
        var negative = value < 0;
        var digits = String(Math.abs(value));
        var whole;
        var fraction;
        var grouped = '';
        var index;

        while (digits.length < decimals + 1) {
            digits = '0' + digits;
        }

        whole = digits.slice(0, digits.length - decimals);
        fraction = digits.slice(digits.length - decimals);

        for (index = 0; index < whole.length; index++) {
            if (index > 0 && (whole.length - index) % THOUSANDS_GROUP === 0) {
                grouped += '.';
            }

            grouped += whole.charAt(index);
        }

        return (negative ? '-' : '') + grouped + (decimals > 0 ? ',' + fraction : '');
    }

    var WHEN = 'data-wf-when';
    var EQUALS = 'data-wf-equals';
    var AWAY = 'data-wf-away';
    var LIVE = 'data-wf-live';
    var MUTED = 'data-wf-muted';

    /** I campi che valgono solo per certe risposte si aprono e si chiudono con la risposta. */
    function conditionals() {
        var found = document.querySelectorAll('[' + WHEN + ']');
        var index;

        for (index = 0; index < found.length; index++) {
            depend(found[index]);
        }
    }

    /** Lega una parte del modulo a un altro campo: si vede solo con i valori che la riguardano. */
    function depend(box) {
        var form = box.closest ? box.closest('form') : null;
        var name = box.getAttribute(WHEN);
        var accepted = String(box.getAttribute(EQUALS) || '').split(' ');
        var source = form && name ? form.elements[name] : null;

        if (!source || typeof source.value !== 'string') {
            return;
        }

        /** Mostra o nasconde la parte, e spegne i suoi campi quando non servono. */
        function apply() {
            var applies = source.value === '' || accepted.indexOf(source.value) !== -1;
            var controls = box.querySelectorAll('input, select, textarea');
            var position;
            var control;

            for (position = 0; position < controls.length; position++) {
                control = controls[position];

                if (!applies && !control.disabled) {
                    control.setAttribute(MUTED, '');
                    control.disabled = true;
                } else if (applies && control.hasAttribute(MUTED)) {
                    control.removeAttribute(MUTED);
                    control.disabled = false;
                }
            }

            if (applies) {
                box.removeAttribute(AWAY);
            } else {
                box.setAttribute(AWAY, '');
            }
        }

        apply();
        source.addEventListener('change', apply);

        if (typeof requestAnimationFrame === 'function') {
            requestAnimationFrame(function () {
                box.setAttribute(LIVE, '');
            });

            return;
        }

        box.setAttribute(LIVE, '');
    }


    var BUCKET = 'data-wf-bucket';
    var BUCKET_CODES = 'data-wf-bucket-codes';

    /** Riscrive la riga che dice in quale parte della regola finisce un'uscita. */
    function bucketHints() {
        var found = document.querySelectorAll('[' + BUCKET + ']');
        var index;

        for (index = 0; index < found.length; index++) {
            bucketHint(found[index]);
        }
    }

    /** Lega la spiegazione di una spesa alla categoria scelta. */
    function bucketHint(line) {
        var form = line.closest ? line.closest('form') : null;
        var field = line.id ? document.getElementById(line.id.replace(/-bucket$/, '')) : null;
        var category = form ? form.elements[line.getAttribute(BUCKET)] : null;
        var codes = String(line.getAttribute(BUCKET_CODES) || '').split(' ');

        if (!field || !category || typeof category.value !== 'string') {
            return;
        }

        /** Scrive la spiegazione giusta per la scelta di adesso. */
        function apply() {
            var key = codes.indexOf(category.value) !== -1 ? 'savings' : field.value;
            var text = line.getAttribute(BUCKET + '-' + key) || line.getAttribute(BUCKET + '-unset');

            if (text && line.textContent !== text) {
                line.textContent = text;
            }
        }

        category.addEventListener('change', apply);
        field.addEventListener('change', apply);

        apply();
    }

    var FILE_LINK = 'data-wf-file';
    var FILE_TEXT = 'data-wf-file-text';

    var FILE_TYPE = 'text/csv;charset=utf-8';

    var DROP = 'data-wf-drop';

    var MAP_ID = 'shortcuts';
    var MAP_KEY = '?';

    var PALETTE_ID = 'palette';
    var PALETTE_KEY = '>';
    var PALETTE_COMMAND_KEY = 'k';
    var KEYS_OTHER = 'data-wf-keys-other';
    var PALETTE_MODULE = 'data-wf-palette';
    var PALETTE_OPEN = 'data-wf-palette-open';
    var SHEET = 'data-wf-sheet';
    var SHEET_EXPAND = 'data-wf-sheet-expand';
    var SHEET_SHRINK = 'data-wf-sheet-shrink';
    var SHEET_CLOSE = 'data-wf-sheet-close';
    var SHEET_SHIFT = '--wf-sheet-shift';
    var SHEET_FULL = 'data-piena';
    var SHEET_PART = '--wf-sheet-dismiss-part';
    var SHEET_SPEED = '--wf-sheet-dismiss-speed';

    var SHEET_PART_FALLBACK = 0.35;

    var SHEET_SPEED_FALLBACK = 0.5;

    var SHEET_SLOP = 4;

    var SHEET_RESISTANCE = 3;

    /** Il file che la pagina porta già dentro diventa un file da salvare. */
    function files() {
        var link = document.querySelector('[' + FILE_LINK + ']');
        var source = document.querySelector('[' + FILE_TEXT + ']');

        var maker = window.URL || window.webkitURL;

        if (!link || !source || typeof Blob !== 'function' || !maker || !maker.createObjectURL) {
            return;
        }

        link.href = maker.createObjectURL(new Blob([source.textContent], { type: FILE_TYPE }));
        link.hidden = false;
    }


    /** I numeri di sintesi salgono da zero al loro valore, tranne con il movimento ridotto. */
    function counters() {
        var values = document.querySelectorAll('[data-wf-count][data-wf-template]');
        var index;

        if (!values.length || reducedEffects() || typeof requestAnimationFrame !== 'function') {
            return;
        }

        /** Fa salire un numero da zero al suo valore, quando la persona accetta il movimento. */
        function climb(node) {
            var target = parseInt(node.getAttribute('data-wf-count'), 10);
            var decimals = parseInt(node.getAttribute('data-wf-decimals'), 10);
            var template = node.getAttribute('data-wf-template');
            var settled = node.textContent;
            var started = null;

            if (isNaN(target) || isNaN(decimals)) {
                return;
            }

            /** Disegna un passo della salita e chiede il successivo. */
            function frame(now) {
                var elapsed;
                var progress;
                var shown;

                if (started === null) {
                    started = now;
                }

                elapsed = now - started;

                if (elapsed >= COUNT_DURATION) {
                    node.textContent = settled;

                    return;
                }

                progress = elapsed / COUNT_DURATION;
                progress = 1 - Math.pow(1 - progress, EASE_OUT_POWER);
                shown = Math.round(target * progress);

                node.textContent = template.replace(COUNTER_MARK, writeNumber(shown, decimals));
                requestAnimationFrame(frame);
            }

            node.textContent = template.replace(COUNTER_MARK, writeNumber(0, decimals));
            requestAnimationFrame(frame);
        }

        for (index = 0; index < values.length; index++) {
            climb(values[index]);
        }
    }

    var COPIED_MS = 600;

    /** Segna per un momento l'elemento da cui si è copiato. */
    function copied() {
        var pending = null;

        document.addEventListener('copy', function () {
            var selection = window.getSelection();
            var node;
            var element;
            var again;

            if (!selection || selection.rangeCount === 0 || selection.isCollapsed) {
                return;
            }

            node = selection.getRangeAt(0).commonAncestorContainer;
            element = node.nodeType === 1 ? node : node.parentElement;

            while (element && element !== document.body) {
                if (window.getComputedStyle(element).userSelect === 'all') {
                    break;
                }

                element = element.parentElement;
            }

            if (!element || element === document.body) {
                return;
            }

            again = pending !== null && pending.element === element;

            if (pending) {
                clearTimeout(pending.timer);
                pending.element.removeAttribute('data-wf-copied');
            }

            if (again && typeof requestAnimationFrame === 'function') {
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        element.setAttribute('data-wf-copied', '');
                    });
                });
            } else {
                element.setAttribute('data-wf-copied', '');
            }

            pending = {
                element: element,
                timer: window.setTimeout(function () {
                    element.removeAttribute('data-wf-copied');
                    pending = null;
                }, COPIED_MS)
            };
        });
    }

    /** Il comando che copia un testo senza spazi; compare solo se il browser sa scrivere negli appunti. */
    function copying() {
        var buttons = document.querySelectorAll('[' + COPY_SOURCE + ']');
        var index;

        if (!buttons.length || !navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
            return;
        }

        /** Collega un pulsante che copia un testo. */
        function attach(button) {
            var source = document.getElementById(button.getAttribute(COPY_SOURCE));
            var status = button.parentElement ? button.parentElement.querySelector('[role="status"]') : null;
            var timer = null;

            if (!source || !status) {
                return;
            }

            /** Scrive l'esito accanto al pulsante, per qualche secondo o finché serve. */
            function say(words, lasting) {
                window.clearTimeout(timer);
                status.textContent = words;
                timer = lasting ? null : window.setTimeout(function () {
                    status.textContent = '';
                }, SHARE_STATUS_MS);
            }

            button.hidden = false;

            button.addEventListener('click', function () {
                navigator.clipboard.writeText(source.textContent.replace(/\s+/g, '')).then(function () {
                    source.setAttribute('data-wf-copied', '');
                    window.setTimeout(function () {
                        source.removeAttribute('data-wf-copied');
                    }, COPIED_MS);
                    say(button.getAttribute(COPY_DONE), false);
                }, function () {
                    say(button.getAttribute(COPY_FAILED), true);
                });
            });
        }

        for (index = 0; index < buttons.length; index++) {
            attach(buttons[index]);
        }
    }

    var VALUE = 'data-wf-value';
    var REWRITE_EVENT = 'wf-rewrite';
    var REWRITTEN = 'data-wf-rewritten';

    var REWRITTEN_HOLD_MS = 2000;

    var VALUE_NAME = /^[a-z][a-z0-9-]*$/;

    /** Il valore cambiato sul posto si accende per un momento, poi si spegne. */
    function rewriting() {
        var timers = {};

        document.addEventListener(REWRITE_EVENT, function (event) {
            var detail = event.detail || {};
            var name = typeof detail.name === 'string' ? detail.name : '';
            var cell;

            if (!VALUE_NAME.test(name) || typeof detail.text !== 'string') {
                return;
            }

            cell = document.querySelector('[' + VALUE + '="' + name + '"]');

            if (!cell) {
                return;
            }

            cell.textContent = detail.text;

            if (timers[name]) {
                clearTimeout(timers[name]);
                cell.removeAttribute(REWRITTEN);
            }

            cell.setAttribute(REWRITTEN, '');
            timers[name] = window.setTimeout(function () {
                cell.removeAttribute(REWRITTEN);
                timers[name] = null;
            }, REWRITTEN_HOLD_MS);
        });
    }

    /** L'indice di una pagina a sezioni segna la sezione che si sta leggendo. */
    function sectionsIndex() {
        var links = document.querySelectorAll('.wf-sections__link[href^="#"]');
        var sections = [];
        var held = null;
        var settled = true;
        var pending = false;
        var quiet = null;
        var index;
        var target;

        for (index = 0; index < links.length; index++) {
            target = document.getElementById(links[index].getAttribute('href').slice(1));

            if (target) {
                sections.push({ link: links[index], target: target });
            }
        }

        if (!sections.length) {
            return;
        }

        /** Segna nell'indice la sezione che si sta leggendo. */
        function show(chosen) {
            var position;

            for (position = 0; position < sections.length; position++) {
                if (sections[position] === chosen) {
                    sections[position].link.setAttribute('aria-current', 'true');
                } else {
                    sections[position].link.removeAttribute('aria-current');
                }
            }
        }

        /** Quale sezione si sta leggendo, da quanto si è scorso. */
        function reading() {
            var page = document.scrollingElement || root;
            var line = parseFloat(window.getComputedStyle(root).scrollPaddingTop) || 0;
            var chosen = null;
            var position;
            var margin;

            if (window.scrollY + window.innerHeight >= page.scrollHeight - SECTIONS_SLACK_PX) {
                return sections[sections.length - 1];
            }

            for (position = 0; position < sections.length; position++) {
                margin = parseFloat(window.getComputedStyle(sections[position].target).scrollMarginTop) || 0;

                if (sections[position].target.getBoundingClientRect().top <= line + margin + SECTIONS_SLACK_PX) {
                    chosen = sections[position];
                }
            }

            return chosen;
        }

        /** Aggiorna l'indice una volta per disegno, non a ogni evento. */
        function update() {
            pending = false;
            show(held || reading());
        }

        /** Lo scorrimento è finito: l'indice torna a seguire la lettura. */
        function settle() {
            settled = true;

            if (quiet !== null) {
                window.clearTimeout(quiet);
                quiet = null;
            }
        }

        /** Aspetta che lo scorrimento si fermi. */
        function wait() {
            if (quiet !== null) {
                window.clearTimeout(quiet);
            }

            quiet = window.setTimeout(settle, SECTIONS_QUIET_MS);
        }

        /** Tiene segnata la sezione scelta mentre la pagina ci scorre fino a lì. */
        function hold(chosen) {
            held = chosen;
            settled = false;
            show(chosen);
            wait();
        }

        sections.forEach(function (item) {
            item.link.addEventListener('click', function (event) {
                if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                    return;
                }

                hold(item);
            });

            if (window.location.hash === '#' + item.target.id) {
                hold(item);
            }
        });

        window.addEventListener('scroll', function () {
            if (!settled) {
                wait();
            } else if (held !== null) {
                held = null;
            }

            if (!pending) {
                pending = true;
                window.requestAnimationFrame(update);
            }
        }, { passive: true });

        update();
    }

    var PRESENT = 'data-k-js';

    var STARTING = 'data-wf-starting';

    var STARTING_FALLBACK_MS = 1500;

    var SEEN = 'data-visto';
    var OBSERVED = 'data-osserva';

    var WAITING = 'data-attende';

    var SEEN_RATIO = 0.15;

    /* Misure che vengono dai dati, scritte dal server in attributi. */
    var MEASURES = [
        ['data-k-flex', 'flex', function (value) { return value + ' 1 0%'; }],
        ['data-k-v', '--v', null],
        ['data-k-i', '--i', null],
        ['data-k-h', 'height', null],
        ['data-k-b', 'bottom', null],
        ['data-k-peso', '--peso', null],
        ['data-k-x', 'left', function (value) { return 'calc(' + value + ' - 6px)'; }],
        ['data-k-y', 'top', function (value) { return 'calc(' + value + ' - 6px)'; }]
    ];

    var POPUP_MARGIN = '--k-comparsa-margine';
    var POPUP_GAP = '--k-comparsa-distanza';

    var POPUP_SIDE = 'data-k-lato';

    var ARROW_INSET = 20;

    var THEME_FORM = 'data-k-tema';
    var THEME_PASSAGE = 'k-vt-tema';

    /** Copia le misure nelle proprietà dove il browser non sa leggere un attributo come numero. */
    function measures() {
        var index;
        var found;
        var position;
        var value;

        if (typeof CSS !== 'undefined' && typeof CSS.supports === 'function' && CSS.supports('width', 'attr(data-x type(<length>), 0px)')) {
            return;
        }

        for (index = 0; index < MEASURES.length; index++) {
            found = document.querySelectorAll('[' + MEASURES[index][0] + ']');

            for (position = 0; position < found.length; position++) {
                value = found[position].getAttribute(MEASURES[index][0]);
                found[position].style.setProperty(MEASURES[index][1], MEASURES[index][2] ? MEASURES[index][2](value) : value);
            }
        }
    }

    /** I riquadri entrano quando arrivano in vista. */
    function reveal() {
        var cards = document.querySelectorAll('[' + OBSERVED + ']');
        var watcher = null;
        var first;
        var index;

        if (!cards.length) {
            return;
        }

        if (typeof IntersectionObserver === 'function') {
            watcher = new IntersectionObserver(function (entries) {
                var position;

                for (position = 0; position < entries.length; position++) {
                    if (entries[position].isIntersecting) {
                        entries[position].target.setAttribute(SEEN, '');
                        watcher.unobserve(entries[position].target);
                    }
                }
            }, { threshold: SEEN_RATIO });
        }

        if (watcher === null) {
            for (index = 0; index < cards.length; index++) {
                cards[index].setAttribute(SEEN, '');
            }

            return;
        }

        first = new IntersectionObserver(function (entries) {
            var position;
            var entry;
            var bottom;

            for (position = 0; position < entries.length; position++) {
                entry = entries[position];
                bottom = entry.rootBounds ? entry.rootBounds.height : window.innerHeight;
                first.unobserve(entry.target);

                if (entry.boundingClientRect.top < bottom) {
                    entry.target.setAttribute(SEEN, '');
                } else {
                    entry.target.setAttribute(WAITING, '');
                    watcher.observe(entry.target);
                }
            }
        });

        for (index = 0; index < cards.length; index++) {
            first.observe(cards[index]);
        }
    }

    /** Le barre di un grafico si leggono anche passandoci sopra. */
    function chartBars() {
        var bars = document.querySelectorAll('input.k-barra-anno');
        var planes = document.querySelectorAll('.k-anno-barre');
        var index;

        /** Sceglie la barra su cui passa il fuoco. */
        function pick(event) {
            event.currentTarget.checked = true;
        }

        /** Sceglie una barra del grafico passandoci sopra con il mouse o con il dito. */
        function scrub(plane) {
            var picks = plane.querySelectorAll('input.k-barra-anno');

            /** Quale barra sta sotto il puntatore. */
            function at(event) {
                var box = plane.getBoundingClientRect();
                var slot = Math.floor((event.clientX - box.left) / box.width * picks.length);
                var chosen = picks[Math.max(0, Math.min(picks.length - 1, slot))];

                if (chosen && !chosen.checked) {
                    chosen.checked = true;
                }
            }

            plane.addEventListener('pointerdown', function (event) {
                if (event.pointerType !== 'mouse') {
                    at(event);
                }
            });

            plane.addEventListener('pointermove', function (event) {
                if (event.pointerType !== 'mouse' && event.buttons !== 0) {
                    at(event);
                }
            });
        }

        for (index = 0; index < bars.length; index++) {
            bars[index].addEventListener('mouseenter', pick);
        }

        for (index = 0; index < planes.length; index++) {
            if (planes[index].querySelector('input.k-barra-anno') !== null) {
                scrub(planes[index]);
            }
        }
    }

    /** L'interruttore degli importi scorre prima di inviare. */
    function privacySwitch() {
        var switches = document.querySelectorAll('form button[aria-pressed] .k-interr');
        var index;

        /** Collega il comando che nasconde gli importi: cambia aspetto subito, e l'invio parte un attimo dopo. */
        function wire(button) {
            var form = button.form;

            form.addEventListener('submit', function (event) {
                var pause = parseFloat(getComputedStyle(root).getPropertyValue('--k-dur-1')) || 0;

                if (reducedEffects() || pause <= 0) {
                    return;
                }

                event.preventDefault();
                button.setAttribute('aria-pressed', button.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
                window.setTimeout(function () {
                    form.submit();
                }, pause);
            });
        }

        for (index = 0; index < switches.length; index++) {
            wire(switches[index].parentNode);
        }
    }

    /** La scelta a segmenti si accende subito, mentre la pagina nuova arriva. */
    function segmentLinks() {
        var links = document.querySelectorAll('.k-seg a[href]');
        var index;

        /** Segna subito la voce scelta, senza aspettare la pagina nuova. */
        function choose(event) {
            var link = event.currentTarget;
            var current = link.parentNode.querySelector('a[aria-current="page"]');

            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }

            if (current && current !== link) {
                current.removeAttribute('aria-current');
            }

            link.setAttribute('aria-current', 'page');
        }

        for (index = 0; index < links.length; index++) {
            links[index].addEventListener('click', choose);
        }
    }

    /** Il pulsante visibile che ha aperto un riquadro. */
    function invoker(popup) {
        var named = document.querySelectorAll('[popovertarget="' + popup.id + '"]');
        var index;

        for (index = 0; index < named.length; index++) {
            if (named[index].getClientRects().length > 0) {
                return named[index];
            }
        }

        return named.length ? named[0] : null;
    }

    /** Le comparse si aprono accanto al loro comando, dentro lo schermo. */
    function anchored() {
        var popups = document.querySelectorAll('[popover].k-comparsa');
        var index;

        /** Mette un riquadro accanto al suo pulsante, sempre dentro lo schermo. */
        function place(popup) {
            var anchor = invoker(popup);
            var style = getComputedStyle(popup);
            var margin = parseFloat(style.getPropertyValue(POPUP_MARGIN)) || 12;
            var gap = parseFloat(style.getPropertyValue(POPUP_GAP)) || 8;
            var viewport = window.visualViewport;
            var width = viewport ? viewport.width : window.innerWidth;
            var height = viewport ? viewport.height : window.innerHeight;
            var side = popup.getAttribute(POPUP_SIDE);
            var box;
            var popupWidth = popup.offsetWidth;
            var popupHeight = popup.offsetHeight;
            var below;
            var above;
            var upward;
            var x;
            var y;

            if (anchor === null) {
                return;
            }

            box = anchor.getBoundingClientRect();
            below = height - box.bottom - gap - margin;
            above = box.top - gap - margin;
            upward = side === 'su' ? above >= popupHeight || above > below : !(below >= popupHeight) && above > below;
            x = side === 'sinistra' || side === 'su' ? box.left : box.right - popupWidth;
            x = Math.min(Math.max(x, margin), width - margin - popupWidth);
            y = upward ? box.top - gap - popupHeight : box.bottom + gap;
            y = Math.min(Math.max(y, margin), Math.max(margin, height - margin - popupHeight));
            popup.style.setProperty('--k-cx', x + 'px');
            popup.style.setProperty('--k-cy', y + 'px');
            popup.style.setProperty('--k-freccia-x', Math.min(Math.max(box.left + box.width / 2 - x, ARROW_INSET), popupWidth - ARROW_INSET) + 'px');
            popup.setAttribute('data-verso', upward ? 'su' : 'giu');
        }

        /** Rimette a posto un riquadro quando cambia lui o cambia la finestra. */
        function watch(popup) {
            var sizes = typeof window.ResizeObserver === 'function' ? new window.ResizeObserver(function () { place(popup); }) : null;

            /** Calcola di nuovo la posizione del riquadro. */
            function again() {
                place(popup);
            }

            popup.addEventListener('beforetoggle', function (event) {
                if (event.newState === 'open') {
                    window.requestAnimationFrame(again);
                }
            });

            popup.addEventListener('toggle', function (event) {
                if (event.newState === 'open') {
                    place(popup);

                    if (sizes) {
                        sizes.observe(popup);
                    }

                    window.addEventListener('resize', again);
                    window.addEventListener('scroll', again, true);

                    if (window.visualViewport) {
                        window.visualViewport.addEventListener('resize', again);
                    }

                    return;
                }

                if (sizes) {
                    sizes.disconnect();
                }

                window.removeEventListener('resize', again);
                window.removeEventListener('scroll', again, true);

                if (window.visualViewport) {
                    window.visualViewport.removeEventListener('resize', again);
                }
            });
        }

        for (index = 0; index < popups.length; index++) {
            watch(popups[index]);
        }
    }

    /** Il comando del tema cambia il tema subito e salva in secondo piano. */
    function themeToggle() {
        var form = document.querySelector('[' + THEME_FORM + ']');
        var buttons;
        var button;
        var labels = {};
        var index;
        var dark;

        if (form === null) {
            return;
        }

        buttons = form.querySelectorAll('.k-cambio-tema');

        if (buttons.length < 2) {
            return;
        }

        for (index = 0; index < buttons.length; index++) {
            labels[buttons[index].getAttribute('data-tema')] = {
                value: buttons[index].value,
                label: buttons[index].getAttribute('aria-label'),
                title: buttons[index].getAttribute('title')
            };
        }

        /** Il tema che si vede adesso: quello scelto, oppure quello del sistema. */
        function inUse() {
            var chosen = root.getAttribute('data-theme');

            if (chosen === 'light' || chosen === 'dark') {
                return chosen;
            }

            return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }

        /** Dice sul comando quale tema si accenderebbe premendolo. */
        function show(theme) {
            var words = labels[theme];

            if (!words) {
                return;
            }

            button.setAttribute('data-tema', theme);
            button.value = words.value;
            button.setAttribute('aria-label', words.label);
            button.setAttribute('title', words.title);
        }

        button = buttons[0];

        for (index = 1; index < buttons.length; index++) {
            buttons[index].hidden = true;
            buttons[index].disabled = true;
        }

        show(inUse());

        if (typeof window.matchMedia === 'function') {
            dark = window.matchMedia('(prefers-color-scheme: dark)');

            if (typeof dark.addEventListener === 'function') {
                dark.addEventListener('change', function () {
                    show(inUse());
                });
            }
        }

        form.addEventListener('submit', function (event) {
            var next = inUse() === 'dark' ? 'light' : 'dark';
            var body = new FormData(form);
            var passage;

            event.preventDefault();
            body.set(button.name, next);

            /** Cambia il tema della pagina, il comando e la barra del browser. */
            function applyTheme() {
                root.setAttribute('data-theme', next);
                show(next);
                browserTheme(next);
            }

            if (typeof document.startViewTransition === 'function' && !reducedEffects()) {
                root.classList.add(THEME_PASSAGE);
                passage = document.startViewTransition(applyTheme);

                if (passage && passage.finished) {
                    passage.finished.then(function () {
                        root.classList.remove(THEME_PASSAGE);
                    }, function () {
                        root.classList.remove(THEME_PASSAGE);
                    });
                }
            } else {
                applyTheme();
            }

            import(form.getAttribute(THEME_FORM)).then(function (module) {
                return module.ask({ method: 'POST', url: form.action, body: body, slot: THEME_FORM });
            }).then(null, function () {
                // Il salvataggio si riprova al prossimo invio.
            });
        });
    }

    /** Il ritorno indietro non si anima. */
    function backward() {
        var entries;

        if (window.navigation && window.navigation.activation) {
            return window.navigation.activation.navigationType === TRAVERSE;
        }

        if (!window.performance || typeof window.performance.getEntriesByType !== 'function') {
            return false;
        }

        entries = window.performance.getEntriesByType(NAVIGATION_ENTRY);

        return entries.length > 0 && entries[0].type === BACKWARD;
    }

    /** Salta l'animazione fra due pagine quando si torna indietro. */
    function transitions() {
        window.addEventListener(FIRST_SHOW, function (event) {
            if (event.viewTransition && backward()) {
                event.viewTransition.skipTransition();
            }
        });
    }

    /** Una pagina ripescata dalla memoria chiede prima se la sessione esiste ancora. */
    function restored() {
        window.addEventListener(SHOW, function (event) {
            if (event.persisted && document.querySelector('[' + SESSION_MARK + ']')) {
                window.location.reload();
            }
        });
    }

    /** Una scheda non resta aperta oltre la sua sessione, che finisca da sola o che la chiuda un altro dispositivo. */
    var SESSION_WARNING = 'data-wf-session-warning';
    var SESSION_STAY = 'data-wf-session-stay';
    var SESSION_REFRESH = 'data-wf-session-refresh';
    var SESSION_WARN_MS = 120000;

    /** Tiene d'occhio la sessione di questa pagina: avvisa prima che scada ed esce quando non vale più. */
    function watch() {
        var mark = document.querySelector('[' + SESSION_MARK + ']');
        var timer = null;
        var notice = null;
        var noticeTimer = null;
        var before = null;

        if (document.querySelector('[' + NO_SESSION_MARK + ']')) {
            announce(SESSION_GONE);

            return;
        }

        if (!mark) {
            return;
        }

        /** Lascia la pagina, senza che il tasto indietro possa riaprirla. */
        function leave(destination) {
            if (timer !== null) {
                window.clearTimeout(timer);
                timer = null;
            }

            if (noticeTimer !== null) {
                window.clearTimeout(noticeTimer);
                noticeTimer = null;
            }

            window.location.replace(destination);
        }

        /** Avvisa che la sessione sta per finire e offre di restare. */
        function warn() {
            var bar = document.querySelector('.wf-topbar');
            var text = document.createElement('p');
            var stay = document.createElement('button');

            noticeTimer = null;

            if (notice !== null || bar === null) {
                return;
            }

            notice = document.createElement('div');
            notice.className = 'wf-viewing';
            notice.setAttribute('role', 'alert');
            text.className = 'wf-viewing__body';
            text.textContent = mark.getAttribute(SESSION_WARNING) || '';
            stay.type = 'button';
            stay.className = 'wf-button wf-viewing__stop';
            stay.textContent = mark.getAttribute(SESSION_STAY) || '';
            stay.addEventListener('click', extend);
            notice.appendChild(text);
            notice.appendChild(stay);
            before = document.activeElement;
            bar.insertBefore(notice, bar.firstChild);
        }

        /** Toglie l'avviso e rimette il fuoco dov'era. */
        function quiet() {
            var main = document.getElementById('content');

            if (notice === null) {
                return;
            }

            if (notice.contains(document.activeElement)) {
                if (before !== null && before !== document.body && document.contains(before) && typeof before.focus === 'function') {
                    before.focus();
                } else if (main !== null) {
                    if (!main.hasAttribute('tabindex')) {
                        main.setAttribute('tabindex', '-1');
                    }

                    main.focus();
                }
            }

            notice.parentNode.removeChild(notice);
            notice = null;
            before = null;
        }

        /** Rinnova la sessione con una richiesta alla pagina iniziale. */
        function extend() {
            if (typeof window.fetch !== 'function') {
                return;
            }

            window.fetch(mark.getAttribute(SESSION_REFRESH), {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(again, again);
        }

        /** Chiede di nuovo quanto resta, dopo il rinnovo. */
        function again() {
            if (timer !== null) {
                window.clearTimeout(timer);
                timer = null;
            }

            check();
        }

        /** Dai secondi che restano decide quando avvisare e quando chiedere di nuovo: presto se la pagina è in vista, alla scadenza se è nascosta. */
        function arm(seconds) {
            var wait = Math.max(0, Number(seconds) || 0) * MS_PER_SECOND + SESSION_MARGIN_MS;

            if (timer !== null) {
                window.clearTimeout(timer);
            }

            if (noticeTimer !== null) {
                window.clearTimeout(noticeTimer);
            }

            if (wait > SESSION_WARN_MS) {
                quiet();
            }

            timer = window.setTimeout(check, document.visibilityState === 'visible' ? Math.min(wait, SESSION_EVERY_MS) : wait);
            noticeTimer = window.setTimeout(warn, Math.max(0, wait - SESSION_WARN_MS));
        }

        /** Chiede al server se la sessione vale ancora; senza risposta riprova, e l'avviso resta com'è. */
        function check() {
            timer = null;

            if (typeof window.fetch !== 'function') {
                leave(mark.getAttribute(SESSION_EXPIRED));

                return;
            }

            window.fetch(mark.getAttribute(SESSION_PROBE), {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(function (response) {
                if (response.status === SESSION_GONE_STATUS) {
                    leave(mark.getAttribute(SESSION_EXPIRED));

                    return null;
                }

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json();
            }).then(function (answer) {
                if (answer !== null) {
                    arm(answer[SESSION_LEFT_KEY]);
                }
            })['catch'](function () {
                timer = window.setTimeout(check, SESSION_RETRY_MS);
            });
        }

        listen(function (word) {
            if (word === SESSION_GONE) {
                leave(mark.getAttribute(SESSION_ELSEWHERE));
            }
        });

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible' && timer !== null) {
                window.clearTimeout(timer);
                check();
            }
        });

        arm(mark.getAttribute(SESSION_LEFT));
    }

    /** Condivide la pagina o un file con il sistema; altrimenti copia l'indirizzo. */
    function sharing() {
        var box = document.querySelector('[' + SHARE_MARK + ']');
        var canShare = typeof navigator.share === 'function';
        var canCopy = !!(navigator.clipboard && typeof navigator.clipboard.writeText === 'function');
        var timers = [];

        if (!box) {
            return;
        }

        /** Scrive l'esito della condivisione e lo toglie dopo qualche secondo. */
        function say(status, words) {
            var index;

            status.textContent = words;

            for (index = 0; index < timers.length; index++) {
                if (timers[index].status === status) {
                    window.clearTimeout(timers[index].timer);
                    timers.splice(index, 1);

                    break;
                }
            }

            if (words !== box.getAttribute(SHARE_COPIED)) {
                return;
            }

            timers.push({
                status: status,
                timer: window.setTimeout(function () {
                    status.textContent = '';
                }, SHARE_STATUS_MS)
            });
        }

        /** Copia l'indirizzo quando il sistema non sa condividere. */
        function copy(status, address) {
            navigator.clipboard.writeText(address).then(function () {
                say(status, box.getAttribute(SHARE_COPIED));
            }, function () {
                say(status, box.getAttribute(SHARE_FAILED));
            });
        }

        /** Collega il pulsante che condivide la pagina. */
        function page() {
            var button = box.querySelector('button');
            var status = box.querySelector('[role="status"]');

            if (!button || !status || (!canShare && !canCopy)) {
                return;
            }

            box.hidden = false;

            button.addEventListener('click', function () {
                var address = window.location.href;

                if (!canShare) {
                    copy(status, address);

                    return;
                }

                navigator.share({ title: box.getAttribute(SHARE_TITLE), url: address })['catch'](function (failure) {
                    if (failure && failure.name === ABORTED) {
                        return;
                    }

                    if (canCopy) {
                        copy(status, address);
                    } else {
                        say(status, box.getAttribute(SHARE_FAILED));
                    }
                });
            });
        }

        /** Il nome del file, letto dall'intestazione della risposta. */
        function nameIn(disposition, fallback) {
            var found = disposition ? /filename="([^"]+)"/.exec(disposition) : null;

            return found ? found[1] : fallback;
        }

        /** Collega i pulsanti che condividono un file, dove il sistema lo permette. */
        function files() {
            var buttons = document.querySelectorAll('[' + SHARE_FILE + ']');
            var index;

            if (!buttons.length || !canShare || typeof navigator.canShare !== 'function') {
                return;
            }

            if (typeof window.File !== 'function' || typeof window.fetch !== 'function') {
                return;
            }

            try {
                if (!navigator.canShare({ files: [new window.File([''], 'prova.csv', { type: 'text/csv' })] })) {
                    return;
                }
            } catch (unsupported) {
                return;
            }

            /** Prepara il file e lo passa al sistema, un invio per volta. */
            function wire(button) {
                var status = button.parentNode.querySelector('[role="status"]');
                var busy = false;

                button.hidden = false;

                button.addEventListener('click', function () {
                    if (busy) {
                        return;
                    }

                    busy = true;

                    button.setAttribute('aria-busy', 'true');

                    if (status) {
                        status.textContent = box.getAttribute(SHARE_FILE_PREPARING) || '';
                    }

                    window.fetch(button.getAttribute(SHARE_FILE), {
                        credentials: 'same-origin',
                        cache: 'no-store'
                    }).then(function (response) {
                        var type;
                        var name;

                        if (!response.ok) {
                            throw new Error(String(response.status));
                        }

                        type = response.headers.get('Content-Type') || '';
                        name = nameIn(response.headers.get('Content-Disposition'), button.getAttribute(SHARE_NAME));

                        return response.blob().then(function (blob) {
                            return new window.File([blob], name, { type: type.split(';')[0] });
                        });
                    }).then(function (file) {
                        button.removeAttribute('aria-busy');

                        if (status) {
                            status.textContent = '';
                        }

                        return navigator.share({ files: [file], title: file.name });
                    }).then(function () {
                        busy = false;
                    })['catch'](function (failure) {
                        busy = false;
                        button.removeAttribute('aria-busy');

                        if (status && status.textContent === box.getAttribute(SHARE_FILE_PREPARING)) {
                            status.textContent = '';
                        }

                        if (failure && failure.name === ABORTED) {
                            return;
                        }

                        if (status) {
                            say(status, box.getAttribute(SHARE_FILE_FAILED));
                        }
                    });
                });
            }

            for (index = 0; index < buttons.length; index++) {
                wire(buttons[index]);
            }
        }

        page();
        files();
    }

    /** Un elenco cambiato sul server non si riordina da solo: lo si dice sopra la tabella. */
    function freshness() {
        var tables = document.querySelectorAll('[' + WATCHED + ']');
        var template = document.getElementById(FRESH_TEMPLATE);
        var watched = [];
        var checking = false;
        var asking = false;
        var index;

        if (!tables.length || !template || !template.content || typeof window.fetch !== 'function') {
            return;
        }

        /** I nomi delle righe di una tabella, nell'ordine in cui si vedono. */
        function namesIn(table) {
            var cells = table.querySelectorAll('tbody [' + ROW_NAME + ']');
            var names = [];
            var position;

            for (position = 0; position < cells.length; position++) {
                names.push(cells[position].getAttribute(ROW_NAME));
            }

            return names;
        }

        /** I nomi delle righe di ogni tabella in una pagina appena scaricata. */
        function namesFrom(html) {
            var pieces = html.split(WATCHED);
            var lists = [];
            var position;
            var piece;
            var pattern;
            var found;
            var names;

            for (position = 1; position < pieces.length; position++) {
                piece = pieces[position];
                piece = piece.slice(0, piece.indexOf('</table>') === -1 ? piece.length : piece.indexOf('</table>'));
                pattern = new RegExp(ROW_NAME + '="([^"]*)"', 'g');
                names = [];

                while ((found = pattern.exec(piece)) !== null) {
                    names.push(found[1]);
                }

                lists.push(names);
            }

            return lists;
        }

        /** Quanti nomi del primo elenco mancano nel secondo. */
        function missing(from, into) {
            var count = 0;
            var position;

            for (position = 0; position < from.length; position++) {
                if (into.indexOf(from[position]) === -1) {
                    count++;
                }
            }

            return count;
        }

        /** Mette sotto una tabella la riga che dice se è cambiata altrove. */
        function attach(table) {
            var line = template.content.firstElementChild.cloneNode(true);
            var head;
            var entry = {
                table: table,
                line: line,
                text: line.querySelector('.wf-fresh__text'),
                show: line.querySelector('.wf-fresh__show'),
                check: line.querySelector('.wf-fresh__check'),
                names: namesIn(table),
                timer: null
            };

            head = table.closest ? table.closest('.k-scheda') : null;
            head = head === null ? null : head.querySelector('.k-scheda-testa');

            if (head !== null) {
                head.appendChild(line);
            } else {
                table.parentNode.insertBefore(line, table);
            }

            entry.show.addEventListener('click', function () {
                window.location.reload();
            });

            entry.check.addEventListener('click', function () {
                inspect(true);
            });

            return entry;
        }

        /** Scrive un messaggio sotto la tabella, per poco o finché serve. */
        function say(entry, words, lasting) {
            entry.text.textContent = words;

            if (entry.timer !== null) {
                window.clearTimeout(entry.timer);
                entry.timer = null;
            }

            if (!lasting) {
                entry.timer = window.setTimeout(function () {
                    entry.text.textContent = '';
                }, FRESH_NONE_MS);
            }
        }

        /** Confronta la tabella che si vede con quella del server e dice che cosa è cambiato. */
        function compare(entry, names, asked) {
            var added = missing(names, entry.names);
            var gone = missing(entry.names, names);
            var reordered = added === 0 && gone === 0 && names.join('\n') !== entry.names.join('\n');

            if (added === 0 && gone === 0 && !reordered) {
                if (asked) {
                    say(entry, template.getAttribute(FRESH_NONE), false);
                }

                return;
            }

            entry.show.hidden = false;

            if (document.activeElement === entry.check) {
                entry.show.focus();
            }

            entry.check.hidden = true;

            if (added === 1) {
                say(entry, template.getAttribute(FRESH_ONE), true);
            } else if (added > 1) {
                say(entry, template.getAttribute(FRESH_MANY).replace(COUNT_MARK, writeNumber(added, 0)), true);
            } else {
                say(entry, template.getAttribute(FRESH_CHANGED), true);
            }
        }

        /** Scarica di nuovo la pagina, senza rinnovare la sessione, e confronta le tabelle. */
        function inspect(asked) {
            var headers = { 'Accept': 'text/html' };

            asking = asking || asked;

            if (asked) {
                awaiting(template.getAttribute(FRESH_CHECKING), true);
            }

            if (checking) {
                return;
            }

            checking = true;
            headers[PASSIVE_HEADER] = '1';

            window.fetch(window.location.href, {
                headers: headers,
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(function (response) {
                if (!response.ok || response.redirected) {
                    throw new Error(String(response.status));
                }

                return response.text();
            }).then(function (html) {
                var lists = namesFrom(html);
                var position;

                if (asking) {
                    awaiting('', false);
                }

                for (position = 0; position < watched.length && position < lists.length; position++) {
                    compare(watched[position], lists[position], asking);
                }

                checking = false;
                asking = false;
            })['catch'](function () {
                if (asking) {
                    awaiting(template.getAttribute(FRESH_FAILED), false);
                }

                checking = false;
                asking = false;
            });
        }

        /** Dice sotto ogni tabella che il controllo è in corso, o che è finito. */
        function awaiting(words, busy) {
            var position;

            for (position = 0; position < watched.length; position++) {
                say(watched[position], words, busy);

                if (busy) {
                    watched[position].check.setAttribute('aria-busy', 'true');
                } else {
                    watched[position].check.removeAttribute('aria-busy');
                }
            }
        }

        for (index = 0; index < tables.length; index++) {
            watched.push(attach(tables[index]));
        }

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                inspect(false);
            }
        });

        document.addEventListener(CHANGED_EVENT, function () {
            inspect(false);
        });

        listen(function (word) {
            if (word === CHANGED) {
                inspect(false);
            }
        });

        window.setInterval(function () {
            if (document.visibilityState === 'visible') {
                inspect(false);
            }
        }, FRESH_EVERY_MS);
    }

    /** L'invito a installare il prodotto, mai alla prima apertura e mai sopra il contenuto. */
    function install() {
        var template = document.getElementById(INSTALL_TEMPLATE);
        var outcome = document.querySelector('[' + CHANGED_MARK + ']') !== null;
        var offer = null;
        var shown = false;

        if (!template || !template.content) {
            return;
        }

        if (outcome) {
            noteUsed();
        }

        count();

        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            offer = event;
            propose();
        });

        window.addEventListener('appinstalled', function () {
            offer = null;
            noteSettled();
        });

        /** Conta quante volte il prodotto è stato aperto su questo dispositivo, una per scheda. */
        function count() {
            var opens;

            if (recall(INSTALL_COUNTED) === '1') {
                return;
            }

            opens = Number(remembered(INSTALL_OPENS) || '0');
            noteOpens(String(opens >= INSTALL_OPENS_MIN ? opens : opens + 1));

            try {
                window.sessionStorage.setItem(INSTALL_COUNTED, '1');
            } catch (unavailable) {
                // Senza deposito ogni pagina conta come apertura.
            }
        }

        /** Se è il momento di proporre l'installazione: dopo qualche apertura, dopo un uso vero e una volta sola. */
        function due() {
            if (shown || offer === null || outcome) {
                return false;
            }

            if (remembered(INSTALL_SETTLED) === '1' || remembered(INSTALL_USED) !== '1') {
                return false;
            }

            if (Number(remembered(INSTALL_OPENS) || '0') < INSTALL_OPENS_MIN) {
                return false;
            }

            return !(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
        }

        /** Mostra l'invito a installare. */
        function propose() {
            var card;
            var bottom;
            var gap;

            if (!due()) {
                return;
            }

            shown = true;
            card = template.content.firstElementChild.cloneNode(true);
            card.querySelector('.wf-install__accept').addEventListener('click', function () {
                noteSettled();
                release();
                away(card);

                if (offer) {
                    offer.prompt();
                    offer = null;
                }
            });
            card.querySelector('.wf-install__refuse').addEventListener('click', function () {
                noteSettled();
                offer = null;
                release();
                away(card);
            });

            document.querySelector('.wf-shell').appendChild(card);

            bottom = parseFloat(getComputedStyle(card).bottom) || 0;
            gap = parseFloat(getComputedStyle(root).getPropertyValue('--wf-space-16')) || 0;
            root.style.scrollPaddingBlockEnd = Math.ceil(bottom + card.getBoundingClientRect().height + gap) + 'px';

            /** Restituisce lo spazio che l'invito occupava in fondo alla pagina. */
            function release() {
                root.style.scrollPaddingBlockEnd = '';
            }
        }

        /** Toglie l'invito e riporta il fuoco sul contenuto. */
        function away(card) {
            var main = document.getElementById('content');

            if (card.contains(document.activeElement) && main !== null) {
                if (!main.hasAttribute('tabindex')) {
                    main.setAttribute('tabindex', '-1');
                }

                main.focus({ preventScroll: true });
            }

            card.hidden = true;
        }
    }

    /** Legge dal deposito locale, oppure null se manca o rifiuta. */
    function remembered(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (unavailable) {
            return null;
        }
    }

    /** I segni che il dispositivo lascia sull'invito a installare. */
    function noteUsed() {
        try {
            window.localStorage.setItem(INSTALL_USED, '1');
        } catch (unavailable) {
            return;
        }
    }

    /** Ricorda che all'invito si è già risposto. */
    function noteSettled() {
        try {
            window.localStorage.setItem(INSTALL_SETTLED, '1');
        } catch (unavailable) {
            return;
        }
    }

    /** Ricorda quante aperture ci sono state. */
    function noteOpens(value) {
        try {
            window.localStorage.setItem(INSTALL_OPENS, value);
        } catch (unavailable) {
            return;
        }
    }

    /** La pagina arrivata da un invio avvisa le altre schede. */
    function changed() {
        var arrivals = window.performance && typeof window.performance.getEntriesByType === 'function' ? window.performance.getEntriesByType('navigation') : [];

        if (arrivals.length > 0 && arrivals[0].type !== 'navigate') {
            return;
        }

        if (document.querySelector('[' + CHANGED_MARK + ']')) {
            announce(CHANGED);
        }
    }

    var tabs = null;

    /** Il canale con cui le schede dello stesso browser si parlano, aperto alla prima richiesta. */
    function channel() {
        if (tabs === null && typeof window.BroadcastChannel === 'function') {
            tabs = new window.BroadcastChannel(SESSION_CHANNEL);
        }

        return tabs;
    }

    /** Dice una parola alle altre schede; senza canale usa il deposito locale. */
    function announce(word) {
        var shared = channel();

        if (shared !== null) {
            shared.postMessage(word);

            return;
        }

        try {
            window.localStorage.setItem(SESSION_GONE_KEY, word + ' ' + String(Date.now()));
        } catch (unavailable) {
            // Senza deposito non si avvisa nessuno.
        }
    }

    /** Ascolta quello che dicono le altre schede. */
    function listen(hear) {
        var shared = channel();

        if (shared !== null) {
            shared.addEventListener('message', function (event) {
                hear(event.data);
            });

            return;
        }

        window.addEventListener('storage', function (event) {
            if (event.key === SESSION_GONE_KEY && event.newValue) {
                hear(event.newValue.split(' ')[0]);
            }
        });
    }

    /** Il rilievo del primo contenuto: anonimo, al più uno al minuto per scheda. */

    var beaconDeclaration = null;

    /* Il lavoro che nessuno aspetta parte quando il browser è libero, con un tetto. */
    function whenIdle(work) {
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(work, { timeout: IDLE_CEILING_MS });

            return;
        }

        window.setTimeout(work, IDLE_CEILING_MS);
    }

    var BEACON_BLOCKING_FIELD = 'data-wf-beacon-blocking-field';

    var LONG_TASK_MS = 50;

    var blocked = null;

    /** Misura quanto ha impiegato la pagina a comparire e lo manda, senza dire di chi è. */
    function beacon() {
        var declaration = document.querySelector('[' + BEACON_ACTION + ']');

        if (!declaration || typeof window.fetch !== 'function' || !window.performance) {
            return;
        }

        if (typeof window.performance.getEntriesByName !== 'function') {
            return;
        }

        beaconDeclaration = declaration;
        watchLongTasks();

        window.addEventListener('load', function () {
            whenIdle(function () {
                send(declaration, true);
            });
        });
    }

    /** Somma il tempo dei compiti lunghi del thread principale. */
    function watchLongTasks() {
        var types = window.PerformanceObserver && window.PerformanceObserver.supportedEntryTypes;

        if (!types || types.indexOf('longtask') === -1) {
            return;
        }

        blocked = 0;

        try {
            new window.PerformanceObserver(function (list) {
                list.getEntries().forEach(function (entry) {
                    blocked += Math.max(0, entry.duration - LONG_TASK_MS);
                });
            }).observe({ type: 'longtask', buffered: true });
        } catch (unsupported) {
            blocked = null;
        }
    }

    /** Compone e manda il rilievo. */
    function send(declaration, withPaint) {
        var paint = withPaint ? window.performance.getEntriesByName(FIRST_PAINT) : [];
        var degradations = pendingDegradations();
        var body;

        if (!paint.length && degradations === 0) {
            return;
        }

        if (!beaconDue()) {
            return;
        }

        body = new FormData();
        body.append(declaration.getAttribute(BEACON_TOKEN_FIELD), declaration.querySelector('input[type="hidden"]').value);
        body.append(declaration.getAttribute(BEACON_PATH_FIELD), measuredPath(declaration));
        body.append(declaration.getAttribute(BEACON_WIDTH_FIELD), String(Math.round(window.innerWidth || 0)));

        if (paint.length) {
            body.append(declaration.getAttribute(BEACON_MILLIS_FIELD), String(Math.round(paint[0].startTime)));

            if (blocked !== null && declaration.getAttribute(BEACON_BLOCKING_FIELD)) {
                body.append(declaration.getAttribute(BEACON_BLOCKING_FIELD), String(Math.round(blocked)));
            }
        }

        if (degradations > 0) {
            body.append(declaration.getAttribute(BEACON_DEGRADATIONS_FIELD), String(degradations));

            try {
                window.sessionStorage.setItem(DEGRADATIONS_PENDING, '0');
            } catch (unavailable) {
                // Il rilievo parte lo stesso.
            }
        }

        window.fetch(declaration.getAttribute(BEACON_ACTION), {
            method: 'POST',
            body: body,
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        })['catch'](function () {
            return null;
        });
    }

    /** Se è il momento di un nuovo rilievo; senza deposito non se ne manda nessuno. */
    function beaconDue() {
        var now = Date.now();
        var last;

        try {
            last = window.sessionStorage.getItem(BEACON_MOMENT);

            if (last && now - Number(last) < BEACON_INTERVAL) {
                return false;
            }

            window.sessionStorage.setItem(BEACON_MOMENT, String(now));
        } catch (unavailable) {
            return false;
        }

        return true;
    }

    /** Quante volte questa scheda ha spento gli effetti senza averlo ancora detto. */
    function pendingDegradations() {
        var count = Number(recall(DEGRADATIONS_PENDING));

        return count > 0 ? Math.floor(count) : 0;
    }

    /** Se lo scorrimento non regge, gli effetti costosi si spengono per la scheda. */
    function fluidity() {
        var frames = 0;
        var late = 0;
        var elapsed = 0;
        var last = null;
        var scrolledAt = 0;
        var ticking = false;

        if (root.getAttribute(EFFECTS) !== EFFECTS_AUTO
            || typeof requestAnimationFrame !== 'function' || !window.performance) {
            return;
        }

        /** Azzera la misura dei fotogrammi. */
        function reset() {
            frames = 0;
            late = 0;
            elapsed = 0;
            last = null;
        }

        /** Conta i fotogrammi arrivati tardi durante uno scorrimento. */
        function tick(now) {
            var span = last === null ? 0 : now - last;

            if (last !== null) {
                frames++;
                elapsed += span;

                if (span > LATE_FRAME_MS) {
                    late++;
                }
            }

            last = now;

            if (elapsed >= FLUIDITY_WINDOW_MS) {
                if (late > frames * LATE_FRAME_SHARE) {
                    degrade();

                    return;
                }

                reset();
                last = now;
            }

            if (now - scrolledAt < SCROLL_IDLE_MS + span) {
                requestAnimationFrame(tick);

                return;
            }

            ticking = false;
            reset();
        }

        window.addEventListener('scroll', function () {
            scrolledAt = window.performance.now();

            if (!ticking) {
                ticking = true;
                reset();
                requestAnimationFrame(tick);
            }
        }, { passive: true });
    }

    /** Il percorso della pagina senza il segmento da cui è servita. */
    function measuredPath(declaration) {
        var base = declaration.getAttribute(BEACON_BASE) || '';
        var path = window.location.pathname;

        if (base !== '' && (path === base || path.indexOf(base + '/') === 0)) {
            path = path.slice(base.length) || '/';
        }

        return path;
    }

    /** Spegne gli effetti costosi su un dispositivo che non li regge, e lo ricorda. */
    function degrade() {
        root.setAttribute(EFFECTS, EFFECTS_REDUCED);

        try {
            window.sessionStorage.setItem(DEGRADED_MARK, '1');
            window.sessionStorage.setItem(DEGRADATIONS_PENDING, String(pendingDegradations() + 1));
        } catch (unavailable) {
            // Senza deposito vale solo per questa pagina.
        }

        if (beaconDeclaration) {
            send(beaconDeclaration, false);
        }
    }


    /* Nomi dell'attesa dichiarata dal server. */
    var COUNTDOWN = 'data-wf-countdown';
    var COUNTDOWN_TEXT = 'data-wf-countdown-text';
    var COUNTDOWN_OVER = 'data-wf-countdown-over';
    var COUNTDOWN_FORM = 'data-wf-countdown-form';

    var TIME = '{time}';
    var TIED_SPACE = '\u00A0';

    var COUNTDOWN_DIGITS = 'wf-countdown';
    var NOTICE = 'wf-notice';
    var NOTICE_CALM = 'wf-notice--info';

    /* Con il movimento ridotto la cifra cambia ogni minuto. */
    var COUNTDOWN_STEP_S = 1;
    var COUNTDOWN_CALM_STEP_S = 60;

    var MINUTE_S = 60;
    var HOUR_S = 3600;

    /** L'attesa dichiarata dal server scende sotto gli occhi; allo scadere il comando si riapre. */
    function countdowns() {
        var found = document.querySelectorAll('[' + COUNTDOWN + ']');
        var index;

        for (index = 0; index < found.length; index++) {
            run(found[index]);
        }

        /** Fa scorrere il conto alla rovescia di un avviso e tiene fermo il modulo finché non finisce. */
        function run(notice) {
            var seconds = Math.max(0, parseInt(notice.getAttribute(COUNTDOWN), 10) || 0);
            var deadline = Date.now() + seconds * MS_PER_SECOND;
            var parts = String(notice.getAttribute(COUNTDOWN_TEXT) || '').split(TIME);
            var visual = notice.querySelector('[aria-hidden="true"]');
            var form = findForm(notice.getAttribute(COUNTDOWN_FORM));
            var buttons = form ? form.querySelectorAll('button:not([type]), button[type="submit"], input[type="submit"]') : [];
            var digits = document.createElement('span');
            var timer = null;
            var done = false;
            var index;

            if (!visual) {
                return;
            }

            digits.className = COUNTDOWN_DIGITS;
            visual.textContent = '';
            visual.appendChild(document.createTextNode(parts[0].replace(/ $/, TIED_SPACE)));
            visual.appendChild(digits);
            visual.appendChild(document.createTextNode(parts.slice(1).join(TIME)));

            for (index = 0; index < buttons.length; index++) {
                buttons[index].disabled = true;
            }

            if (form) {
                form.addEventListener('submit', guard);
            }

            /** Ferma l'invio finché il tempo non è passato. */
            function guard(event) {
                event.preventDefault();
            }

            /** Scrive quanto manca e chiede il passo successivo. */
            function tick() {
                var left = Math.max(0, Math.ceil((deadline - Date.now()) / MS_PER_SECOND));
                var step = reducedEffects() ? COUNTDOWN_CALM_STEP_S : COUNTDOWN_STEP_S;
                var next = Math.max(0, left - step);

                timer = null;

                if (left === 0) {
                    finish();

                    return;
                }

                digits.textContent = writeTime(left);
                timer = window.setTimeout(tick, Math.max(0, deadline - Date.now() - next * MS_PER_SECOND));
            }

            /** Il tempo è passato: l'avviso si calma e i pulsanti si riaccendono. */
            function finish() {
                var index;

                done = true;
                notice.textContent = notice.getAttribute(COUNTDOWN_OVER) || '';

                if (notice.classList.contains(NOTICE)) {
                    notice.classList.add(NOTICE_CALM);
                }

                for (index = 0; index < buttons.length; index++) {
                    buttons[index].disabled = false;
                }

                if (form) {
                    form.removeEventListener('submit', guard);
                }
            }

            document.addEventListener('visibilitychange', function () {
                if (timer !== null) {
                    window.clearTimeout(timer);
                    timer = null;
                }

                if (document.visibilityState === 'visible' && !done) {
                    tick();
                }
            });

            tick();
        }

        /** Il modulo che invia a un certo indirizzo. */
        function findForm(action) {
            var forms = document.forms;
            var index;

            if (!action) {
                return null;
            }

            for (index = 0; index < forms.length; index++) {
                if (forms[index].getAttribute('action') === action) {
                    return forms[index];
                }
            }

            return null;
        }

        /** Scrive i secondi come ore, minuti e secondi. */
        function writeTime(seconds) {
            var hours = Math.floor(seconds / HOUR_S);
            var minutes = Math.floor((seconds % HOUR_S) / MINUTE_S);
            var rest = seconds % MINUTE_S;
            var written = minutes + ':' + (rest < TWO_DIGITS_FROM ? '0' : '') + rest;

            return hours > 0 ? hours + ':' + (minutes < TWO_DIGITS_FROM ? '0' : '') + written : written;
        }
    }


    /* Nomi della riga che dice a quando si riferiscono i numeri. */
    var MOMENT_MARK = 'data-wf-moment';
    var MOMENT_PHRASE = 'data-wf-moment-';
    var MOMENT_STATE = 'data-wf-moment-state';
    var MOMENT_STALE = 'stale';
    var MOMENT_CHANGED = 'changed';

    var MOMENT_OLD = 'data-vecchi';

    var NUMBER_MARK = '{number}';

    var ELAPSED_MOMENT_S = 90;

    /* Dopo un'ora la pagina dice che i numeri potrebbero essere cambiati. */
    var MOMENT_STALE_S = 3600;

    /** Tiene vera la riga che dice a quando si riferiscono i numeri. */
    function moments() {
        var found = document.querySelectorAll('[' + MOMENT_MARK + ']');
        var index;

        for (index = 0; index < found.length; index++) {
            keep(found[index]);
        }

        /** Tiene aggiornata la riga che dice da quanto tempo la pagina è ferma. */
        function keep(line) {
            var composed = new Date(line.getAttribute(MOMENT_MARK)).getTime();
            var age = line.querySelector('.wf-moment__age');
            var note = line.querySelector('.wf-moment__note');
            var reload = line.querySelector('.wf-moment__reload');
            var timer = null;
            var told = false;

            if (isNaN(composed) || !age || !note || !reload) {
                return;
            }

            reload.addEventListener('click', function () {
                window.location.reload();
            });

            /** Con quale frase dire quanto tempo è passato, e fra quanto cambierà. */
            function describe(seconds) {
                var minutes = Math.floor(seconds / MINUTE_S);
                var hours = Math.floor(seconds / HOUR_S);

                if (seconds < ELAPSED_MOMENT_S) {
                    return { phrase: 'moment', number: 0, next: ELAPSED_MOMENT_S - seconds };
                }

                if (seconds < HOUR_S) {
                    return {
                        phrase: minutes === 1 ? 'minute' : 'minutes',
                        number: minutes,
                        next: (minutes + 1) * MINUTE_S - seconds
                    };
                }

                return {
                    phrase: hours === 1 ? 'hour' : 'hours',
                    number: hours,
                    next: (hours + 1) * HOUR_S - seconds
                };
            }

            /** Dice una volta sola che la pagina è vecchia e offre di ricaricarla. */
            function tell(state) {
                if (told) {
                    return;
                }

                told = true;
                line.setAttribute(MOMENT_STATE, state);
                line.setAttribute(MOMENT_OLD, '');
                note.textContent = line.getAttribute(MOMENT_PHRASE + state) || '';
                reload.hidden = false;
            }

            /** Riscrive l'età della pagina e si dà appuntamento al prossimo cambio. */
            function tick() {
                var seconds = Math.max(0, Math.floor((Date.now() - composed) / MS_PER_SECOND));
                var shape = describe(seconds);

                timer = null;
                age.textContent = (line.getAttribute(MOMENT_PHRASE + shape.phrase) || '')
                    .replace(NUMBER_MARK, writeNumber(shape.number, 0));

                if (seconds >= MOMENT_STALE_S) {
                    tell(MOMENT_STALE);
                }

                timer = window.setTimeout(tick, shape.next * MS_PER_SECOND);
            }

            document.addEventListener('visibilitychange', function () {
                if (timer !== null) {
                    window.clearTimeout(timer);
                    timer = null;
                }

                if (document.visibilityState === 'visible') {
                    tick();
                }
            });

            listen(function (word) {
                if (word === CHANGED) {
                    tell(MOMENT_CHANGED);
                }
            });

            tick();
        }
    }


    /* Nomi della scelta di più righe, stampati dalla vista. */
    var CHOSEN_FORM = 'data-wf-chosen';
    var CHOSEN_VALUE = 'data-wf-chosen-value';
    var CHOSEN_CLEAR = 'data-wf-chosen-clear';
    var CHOSEN_ALL = 'data-wf-chosen-all';
    var CHOSEN_GLUE = 'data-wf-chosen-glue';
    var CHOOSE_BOX = 'data-wf-choose';
    var CHOOSE_ALL = 'data-wf-choose-all';

    var CHOSEN_ONE = 'data-wf-chosen-one';
    var CHOSEN_MANY = 'data-wf-chosen-many';
    var CHOSEN_SUBMIT_ONE = 'data-wf-chosen-submit-one';
    var CHOSEN_SUBMIT_MANY = 'data-wf-chosen-submit-many';

    var COUNT_MARK = '{count}';

    var CHOSEN_COUNT = 'wf-chosen__count';
    var CHOSEN_SUBMIT = 'wf-chosen__submit';
    var CHOOSE_COLUMN = 'wf-choose__column';
    var ROW_CHOSEN = 'wf-table__row--chosen';

    /** La scelta di più righe; il comando dice sempre il numero esatto. */
    function chosen() {
        var forms = document.querySelectorAll('[' + CHOSEN_FORM + ']');
        var index;

        for (index = 0; index < forms.length; index++) {
            selection(forms[index]);
        }
    }

    /** Collega le caselle di una tabella al comando che agisce sulle righe scelte. */
    function selection(form) {
        var table = form.previousElementSibling;
        var boxes = table === null ? [] : table.querySelectorAll('[' + CHOOSE_BOX + ']');
        var all = table === null ? null : table.querySelector('[' + CHOOSE_ALL + ']');
        var value = form.querySelector('[' + CHOSEN_VALUE + ']');
        var count = form.getElementsByClassName(CHOSEN_COUNT)[0];
        var submit = form.getElementsByClassName(CHOSEN_SUBMIT)[0];
        var clear = form.querySelector('[' + CHOSEN_CLEAR + ']');
        var every = form.querySelector('[' + CHOSEN_ALL + ']');
        var glue = form.getAttribute(CHOSEN_GLUE) || ',';
        var none = count === undefined ? '' : count.textContent;
        var one = form.getAttribute(CHOSEN_ONE) || '';
        var many = form.getAttribute(CHOSEN_MANY) || '';
        var submitNone = submit === undefined ? '' : submit.textContent;
        var submitOne = form.getAttribute(CHOSEN_SUBMIT_ONE) || '';
        var submitMany = form.getAttribute(CHOSEN_SUBMIT_MANY) || '';
        var last = -1;
        var position;

        if (boxes.length === 0 || value === null || count === undefined || submit === undefined) {
            return;
        }

        form.hidden = false;

        if (table !== null) {
            var cells = table.getElementsByClassName(CHOOSE_COLUMN);

            for (position = 0; position < cells.length; position++) {
                cells[position].hidden = false;
            }
        }

        /** Le righe scelte finora. */
        function chosenBoxes() {
            var picked = [];
            var step;

            for (step = 0; step < boxes.length; step++) {
                if (boxes[step].checked) {
                    picked.push(boxes[step].value);
                }
            }

            return picked;
        }

        /** Scrive quante righe sono scelte e accende o spegne il comando. */
        function say() {
            var picked = chosenBoxes();
            var step;

            value.value = picked.join(glue);
            count.textContent = picked.length === 0
                ? none
                : (picked.length === 1 ? one : many.replace(COUNT_MARK, String(picked.length)));
            submit.textContent = picked.length === 0
                ? submitNone
                : (picked.length === 1 ? submitOne : submitMany.replace(COUNT_MARK, String(picked.length)));
            submit.disabled = picked.length === 0;

            if (all !== null) {
                all.checked = picked.length === boxes.length && picked.length > 0;
                all.indeterminate = picked.length > 0 && picked.length < boxes.length;
            }

            for (step = 0; step < boxes.length; step++) {
                var row = boxes[step].closest('tr');

                if (row !== null) {
                    row.classList.toggle(ROW_CHOSEN, boxes[step].checked);
                }
            }
        }

        /** Con il tasto delle maiuscole estende la scelta a tutte le righe in mezzo. */
        function extend(to) {
            var from = last < 0 ? to : last;
            var start = Math.min(from, to);
            var end = Math.max(from, to);
            var step;

            for (step = start; step <= end; step++) {
                boxes[step].checked = boxes[to].checked;
            }
        }

        for (position = 0; position < boxes.length; position++) {
            (function (at) {
                boxes[at].addEventListener('click', function (event) {
                    if (event.shiftKey) {
                        extend(at);
                    }

                    last = at;
                    say();
                });
            })(position);
        }

        if (all !== null) {
            all.hidden = false;
            all.addEventListener('click', function () {
                var step;

                for (step = 0; step < boxes.length; step++) {
                    boxes[step].checked = all.checked;
                }

                last = -1;
                say();
            });
        }

        if (clear !== null) {
            clear.addEventListener('click', function () {
                var step;

                for (step = 0; step < boxes.length; step++) {
                    boxes[step].checked = false;
                }

                last = -1;
                say();
            });
        }

        if (every !== null) {
            every.addEventListener('click', function () {
                var step;

                for (step = 0; step < boxes.length; step++) {
                    boxes[step].checked = true;
                }

                last = -1;
                say();
            });
        }

        say();
    }


    /** Senza rete la pagina lo dice e i gesti si rifiutano dove sono stati tentati. */
    function offline() {
        var notice = document.getElementById(OFFLINE_ID);

        if (!notice) {
            return;
        }

        var text = notice.querySelector('.wf-offline__text');
        var moment = readMoment(notice.getAttribute(OFFLINE_RECEIVED));
        var turn = 0;

        /** Dice se manca la rete, e quando torna. */
        function declare() {
            var away = !navigator.onLine;
            var arriving = notice.hidden;
            var words;
            var mine;

            notice.hidden = !away && !notice.hasAttribute(OFFLINE_SEEN);

            if (away) {
                notice.setAttribute(OFFLINE_SEEN, '');
            }

            if (!text) {
                return;
            }

            words = away
                ? notice.getAttribute(OFFLINE_FROZEN).replace(MOMENT, moment)
                : notice.getAttribute(OFFLINE_BACK);

            turn++;

            if (arriving && !notice.hidden) {
                mine = turn;
                text.textContent = '';
                window.setTimeout(function () {
                    if (mine === turn) {
                        text.textContent = words;
                    }
                }, OFFLINE_SPEAK_MS);

                return;
            }

            text.textContent = words;
        }

        declare();
        window.addEventListener('online', declare);
        window.addEventListener('offline', declare);

        document.addEventListener('submit', function (event) {
            if (navigator.onLine) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            refuse(event.target, notice);
        }, true);

        register(notice);
    }

    /** L'istante di composizione scritto con le convenzioni del dispositivo. */
    function readMoment(written) {
        var moment = new Date(written);

        if (isNaN(moment.getTime())) {
            return written;
        }

        try {
            return moment.toLocaleString(document.documentElement.lang || undefined, {
                dateStyle: 'long',
                timeStyle: 'short'
            });
        } catch (unsupported) {
            return moment.toLocaleString();
        }
    }

    /** Accanto a un modulo inviato senza rete spiega che non è partito niente. */
    function refuse(form, notice) {
        if (!form || form.querySelector('.wf-offline-refusal')) {
            return;
        }

        var said = document.createElement('p');
        said.className = 'wf-offline-refusal';
        said.setAttribute('role', 'alert');

        var title = document.createElement('strong');
        title.className = 'wf-offline-refusal__title';
        title.textContent = notice.getAttribute(OFFLINE_TITLE);
        said.appendChild(title);
        said.appendChild(document.createTextNode(notice.getAttribute(OFFLINE_TEXT)));
        form.appendChild(said);
    }

    /** L'indirizzo del lavoratore di servizio, scritto qui e passato dalla politica dei tipi fidati. */
    function workerAddress(base) {
        var wanted = BASE_SHAPE.test(base || '') ? base + WORKER : WORKER;

        if (typeof window.trustedTypes === 'undefined' || !window.trustedTypes.createPolicy) {
            return wanted;
        }

        if (!workerPolicy) {
            workerPolicy = window.trustedTypes.createPolicy(WORKER_POLICY, {
                /** Ammette un indirizzo solo, quello del lavoratore di servizio. */
                createScriptURL: function (asked) {
                    if (asked !== wanted) {
                        throw new TypeError('indirizzo non ammesso per il lavoratore di servizio');
                    }

                    return asked;
                }
            });
        }

        return workerPolicy.createScriptURL(wanted);
    }

    /** L'elenco dei file del guscio; vuoto se manca o è rotto. */
    function readShell(written) {
        var read;

        if (!written) {
            return [];
        }

        try {
            read = JSON.parse(written);
        } catch (malformed) {
            return [];
        }

        return Object.prototype.toString.call(read) === '[object Array]' ? read : [];
    }

    /** Registra il lavoratore di servizio e gli passa le frasi del rifiuto. */
    function register(notice) {
        if (!('serviceWorker' in navigator)) {
            return;
        }

        var words = {
            kind: 'words',
            words: {
                code: notice.getAttribute(OFFLINE_CODE),
                title: notice.getAttribute(OFFLINE_TITLE),
                text: notice.getAttribute(OFFLINE_TEXT)
            }
        };

        var shell = {
            kind: 'shell',
            shell: readShell(notice.getAttribute(OFFLINE_SHELL))
        };

        var base = notice.getAttribute(OFFLINE_BASE);

        navigator.serviceWorker.register(workerAddress(base), {
            scope: BASE_SHAPE.test(base || '') ? base + '/' : '/'
        }).then(function () {
            return navigator.serviceWorker.ready;
        }).then(function () {
            if (navigator.serviceWorker.controller) {
                navigator.serviceWorker.controller.postMessage(words);
                navigator.serviceWorker.controller.postMessage(shell);
            }
        }).catch(function () {
            // La pagina funziona lo stesso.
        });
    }


    /** Gli elenchi a una porta per riga si percorrono con le frecce. */
    function lists() {
        var grids = document.querySelectorAll('.wf-table__grid');
        var index;

        for (index = 0; index < grids.length; index++) {
            rove(grids[index]);
        }

        /** Fa muovere fra le righe di una tabella con le frecce, con una fermata sola del tasto Tab. */
        function rove(grid) {
            var rows = grid.querySelectorAll('tbody tr');
            var doors = [];
            var position;
            var found;

            for (position = 0; position < rows.length; position++) {
                found = rows[position].querySelectorAll(FOCUSABLE);

                if (found.length > 1) {
                    return;
                }

                if (found.length === 1) {
                    doors.push(found[0]);
                }
            }

            if (doors.length < 2) {
                return;
            }

            for (position = 0; position < doors.length; position++) {
                doors[position].tabIndex = position === current() ? 0 : -1;
            }

            /** La riga da cui si parte: quella aperta, oppure la prima. */
            function current() {
                var at;

                for (at = 0; at < doors.length; at++) {
                    if (doors[at].getAttribute('aria-current') !== null) {
                        return at;
                    }
                }

                return 0;
            }

            /** Porta il fuoco alla riga dopo o a quella prima. */
            function move(from, step) {
                var to = from + step;

                if (to < 0 || to >= doors.length) {
                    return;
                }

                doors[from].tabIndex = -1;
                doors[to].tabIndex = 0;
                doors[to].focus();
            }

            /** In quale riga si trova il fuoco. */
            function at(node) {
                var position;

                for (position = 0; position < doors.length; position++) {
                    if (doors[position] === node || doors[position].contains(node)) {
                        return position;
                    }
                }

                return -1;
            }

            grid.addEventListener('keydown', function (event) {
                var from = at(event.target);
                var step = 0;

                if (from < 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
                    return;
                }

                if (event.key === 'ArrowDown') {
                    step = 1;
                } else if (event.key === 'ArrowUp') {
                    step = -1;
                } else if (event.key === 'Home') {
                    step = -from;
                } else if (event.key === 'End') {
                    step = doors.length - 1 - from;
                } else {
                    return;
                }

                event.preventDefault();

                if (step !== 0) {
                    move(from, step);
                }
            });

            grid.addEventListener('focusin', function (event) {
                var landed = at(event.target);
                var position;

                if (landed < 0) {
                    return;
                }

                for (position = 0; position < doors.length; position++) {
                    doors[position].tabIndex = position === landed ? 0 : -1;
                }
            });
        }
    }

    /** Le tabelle che scorrono ricevono il fuoco dalla tastiera. */
    function scrollers() {
        var boxes = document.querySelectorAll('.wf-table');
        var name;
        var index;

        /** Il nome di un riquadro che scorre: la sua didascalia o il titolo più vicino. */
        function nameOf(box) {
            var caption = box.querySelector('caption');
            var node = box.previousElementSibling;

            if (caption !== null) {
                return (caption.textContent || '').trim();
            }

            while (node !== null) {
                if (/^H[1-6]$/.test(node.tagName)) {
                    return (node.textContent || '').trim();
                }

                node = node.previousElementSibling;
            }

            return '';
        }

        for (index = 0; index < boxes.length; index++) {
            if (boxes[index].querySelector(FOCUSABLE) !== null || boxes[index].hasAttribute('tabindex')) {
                continue;
            }

            name = nameOf(boxes[index]);
            boxes[index].tabIndex = 0;

            if (name !== '') {
                boxes[index].setAttribute('role', 'region');
                boxes[index].setAttribute('aria-label', name);
            }
        }
    }


    /** Il file trascinato: entra solo nelle zone dichiarate, altrove si ferma. */
    function dropped() {
        var zone = document.querySelector('[' + DROP + ']');
        var input = zone === null ? null : zone.querySelector('input[type="file"]');
        var hint = zone === null ? null : zone.querySelector('.wf-drop__hint');
        var status = zone === null ? null : zone.querySelector('.wf-drop__status');
        var accepted = zone === null ? [] : zone.getAttribute(DROP).split(',');
        var ready = false;

        /** Se quello che si sta trascinando è un file. */
        function carriesFiles(event) {
            var types = event.dataTransfer === null ? null : event.dataTransfer.types;
            var index;

            if (!types) {
                return false;
            }

            for (index = 0; index < types.length; index++) {
                if (types[index] === 'Files') {
                    return true;
                }
            }

            return false;
        }

        /** Se il tipo del file trascinato è fra quelli ammessi; se il browser non lo dice si lascia passare. */
        function typeAllowed(type) {
            var index;
            var rule;

            if (!type) {
                return true;
            }

            for (index = 0; index < accepted.length; index++) {
                rule = accepted[index].trim();

                if (rule.charAt(0) !== '.' && rule === type) {
                    return true;
                }
            }

            return false;
        }

        /** Se il file lasciato è fra quelli ammessi, dal nome o dal tipo. */
        function fileAllowed(file) {
            var name = (file.name || '').toLowerCase();
            var index;
            var rule;

            for (index = 0; index < accepted.length; index++) {
                rule = accepted[index].trim();

                if (rule.charAt(0) === '.') {
                    if (name.slice(-rule.length) === rule) {
                        return true;
                    }
                } else if (rule === file.type) {
                    return true;
                }
            }

            return false;
        }

        /** Scrive nella zona che cosa sta succedendo. */
        function say(key) {
            status.textContent = key === null ? '' : zone.getAttribute('data-wf-drop-' + key);
        }

        /** Cambia l'aspetto della zona mentre il file ci passa sopra. */
        function dress(state) {
            zone.classList.toggle('wf-drop--over', state === 'over');
            zone.classList.toggle('wf-drop--refused', state === 'refused');
        }

        document.addEventListener('dragover', function (event) {
            if (!carriesFiles(event) || (zone !== null && ready && zone.contains(event.target))) {
                return;
            }

            event.preventDefault();
            event.dataTransfer.dropEffect = 'none';
        });

        document.addEventListener('drop', function (event) {
            if (!carriesFiles(event) || (zone !== null && ready && zone.contains(event.target))) {
                return;
            }

            event.preventDefault();
        });

        if (zone === null || input === null || status === null || typeof DataTransfer !== 'function') {
            return;
        }

        try {
            input.files = new DataTransfer().files;
        } catch (refused) {
            return;
        }

        ready = true;

        if (hint !== null) {
            hint.hidden = false;
        }

        zone.addEventListener('dragover', function (event) {
            var items = event.dataTransfer.items;
            var allowed = items.length === 0 || typeAllowed(items[0].type);

            if (!carriesFiles(event)) {
                return;
            }

            event.preventDefault();
            event.dataTransfer.dropEffect = allowed ? 'copy' : 'none';
            dress(allowed ? 'over' : 'refused');
            say(allowed ? 'ready' : 'refused');
        });

        zone.addEventListener('dragleave', function (event) {
            if (zone.contains(event.relatedTarget)) {
                return;
            }

            dress(null);
            say(null);
        });

        zone.addEventListener('drop', function (event) {
            var items = event.dataTransfer.items;
            var entry = items.length !== 0 && items[0].webkitGetAsEntry ? items[0].webkitGetAsEntry() : null;
            var files = event.dataTransfer.files;
            var box;

            if (!carriesFiles(event)) {
                return;
            }

            event.preventDefault();
            dress(null);

            if (entry !== null && entry.isDirectory) {
                say('folder');

                return;
            }

            if (files.length === 0) {
                say(null);

                return;
            }

            if (!fileAllowed(files[0])) {
                say('refused');

                return;
            }

            box = new DataTransfer();
            box.items.add(files[0]);
            input.files = box.files;

            input.dispatchEvent(new Event('change', { bubbles: true }));
            say(files.length > 1 ? 'many' : 'taken');
        });
    }


    var KEEP_FILE = 'data-wf-keep-file';
    var KEEP_READY = 'data-wf-keep-ready';
    var KEPT_KEY = 'wf-import-kept';

    /** Il file guardato in prova resta nel campo per l'invio che lo applica. */
    function kept() {
        var form = document.querySelector('[' + KEEP_FILE + ']');
        var input = form === null ? null : form.querySelector('input[type="file"]');
        var rule = form === null ? [] : form.getAttribute(KEEP_FILE).split('=');
        var zone = form === null ? null : form.querySelector('[' + DROP + ']');
        var status = zone === null ? null : zone.querySelector('.wf-drop__status');
        var read = null;
        var saved;
        var entry;
        var box;

        if (input === null || rule.length !== 2 || typeof DataTransfer !== 'function' || typeof FileReader !== 'function') {
            return;
        }

        try {
            saved = window.sessionStorage.getItem(KEPT_KEY);
            window.sessionStorage.removeItem(KEPT_KEY);
        } catch (unavailable) {
            return;
        }

        /** Se il modulo sta per provare il file invece di applicarlo. */
        function trial() {
            var chosen = form.querySelector('input[name="' + rule[0] + '"]:checked');

            return chosen !== null && chosen.value === rule[1];
        }

        input.addEventListener('change', function () {
            var file = input.files && input.files.length === 1 ? input.files[0] : null;
            var reader;

            read = null;

            if (file === null) {
                return;
            }

            reader = new FileReader();
            reader.onload = function () {
                var text = String(reader.result);

                if (typeof TextEncoder === 'function' && new TextEncoder().encode(text).length !== file.size) {
                    return;
                }

                if (input.files && input.files[0] === file) {
                    read = { name: file.name, type: file.type, text: text };
                }
            };
            reader.readAsText(file, 'UTF-8');
        });

        form.addEventListener('submit', function () {
            if (read === null || !trial()) {
                return;
            }

            try {
                window.sessionStorage.setItem(KEPT_KEY, JSON.stringify(read));
            } catch (full) {
                // Memoria piena: il file si sceglie di nuovo.
            }
        });

        if (saved === null || !form.hasAttribute(KEEP_READY) || !trial()) {
            return;
        }

        try {
            entry = JSON.parse(saved);
            box = new DataTransfer();
            box.items.add(new File([entry.text], entry.name, { type: entry.type }));
            input.files = box.files;
        } catch (refused) {
            return;
        }

        read = entry;

        if (status !== null) {
            status.textContent = zone.getAttribute('data-wf-drop-taken');
        }
    }

    var SHOW_PASSWORD = 'data-wf-show-password';

    /** Il comando che mostra la password scritta. */
    function passwordReveal() {
        var buttons = document.querySelectorAll('[' + SHOW_PASSWORD + ']:not([data-wf-password] [' + SHOW_PASSWORD + '])');
        var index;

        /** Collega il comando che mostra o nasconde una password. */
        function wire(button) {
            var input = document.getElementById(button.getAttribute('aria-controls') || '');

            if (!input) {
                return;
            }

            button.hidden = false;
            button.addEventListener('click', function () {
                var shown = button.getAttribute('aria-pressed') === 'true';

                button.setAttribute('aria-pressed', shown ? 'false' : 'true');
                input.type = shown ? 'password' : 'text';
            });
        }

        for (index = 0; index < buttons.length; index++) {
            wire(buttons[index]);
        }
    }

    var FILE_NAME = 'data-wf-file-name';

    /** Il campo del file ripete il nome del file scelto. */
    function fileNamed() {
        var fields = document.querySelectorAll('input[type="file"]');
        var index;

        /** Collega un campo per un file alla riga che ne dice il nome. */
        function wire(input) {
            var frame = input.parentNode;
            var said = frame === null ? null : frame.querySelector('[' + FILE_NAME + ']');
            var invite = said === null ? '' : said.textContent;

            if (said === null) {
                return;
            }

            /** Scrive il nome del file scelto, oppure l'invito a sceglierne uno. */
            function show() {
                said.textContent = input.files && input.files.length > 0 ? input.files[0].name : invite;
            }

            input.addEventListener('change', show);
            show();
        }

        for (index = 0; index < fields.length; index++) {
            wire(fields[index]);
        }
    }

    /** Le tabelle di testo dichiarano i loro ruoli, che restano anche quando cambiano forma. */
    function tableRoles() {
        var grids = document.querySelectorAll('.wf-table:not(.wf-table--numeric) > .wf-table__grid');
        var headers;
        var index;
        var position;

        /** Dà a più elementi lo stesso ruolo. */
        function mark(nodes, role) {
            var at;

            for (at = 0; at < nodes.length; at++) {
                nodes[at].setAttribute('role', role);
            }
        }

        /** Il ruolo di un'intestazione: di riga o di colonna. */
        function header(cell) {
            var scope = cell.getAttribute('scope');

            if (scope === 'row') {
                return 'rowheader';
            }

            if (scope === 'col' || cell.parentNode.parentNode.tagName === 'THEAD') {
                return 'columnheader';
            }

            return 'rowheader';
        }

        for (index = 0; index < grids.length; index++) {
            grids[index].setAttribute('role', 'table');
            mark(grids[index].querySelectorAll('thead, tbody, tfoot'), 'rowgroup');
            mark(grids[index].querySelectorAll('tr'), 'row');
            mark(grids[index].querySelectorAll('td'), 'cell');
            headers = grids[index].querySelectorAll('th');

            for (position = 0; position < headers.length; position++) {
                headers[position].setAttribute('role', header(headers[position]));
            }
        }
    }


    /** Il pannello dal basso: due altezze, una maniglia e il gesto che le percorre. */
    function sheets() {
        var handles = document.querySelectorAll('[' + SHEET + ']');
        var index;

        for (index = 0; index < handles.length; index++) {
            grip(handles[index]);
        }

        /** Legge una misura dai valori del foglio di stile, con un ripiego se manca. */
        function measure(name, fallback) {
            var read = parseFloat(getComputedStyle(root).getPropertyValue(name));

            return isNaN(read) ? fallback : read;
        }

        /** Fa trascinare un foglio che sale dal basso: su per ingrandirlo, giù per chiuderlo. */
        function grip(handle) {
            var sheet = handle.closest('dialog');
            var full = false;
            var grows = false;
            var from = 0;
            var when = 0;
            var last = 0;
            var lastWhen = 0;
            var pace = 0;
            var moved = false;

            if (sheet === null || typeof handle.setPointerCapture !== 'function') {
                return;
            }

            /** Sposta il foglio insieme al dito. */
            function shift(pixels) {
                sheet.style.setProperty(SHEET_SHIFT, pixels + 'px');
            }

            /** L'altezza del foglio adesso. */
            function height() {
                return sheet.getBoundingClientRect().height;
            }

            /** Se il contenuto di un riquadro è più alto del riquadro. */
            function overflows(box) {
                return box.scrollHeight > box.clientHeight + SHEET_SLOP;
            }

            /** Se vale la pena ingrandire il foglio, cioè se c'è altro da vedere. */
            function fits() {
                grows = overflows(sheet) || Array.prototype.some.call(sheet.children, overflows);

                if (!grows) {
                    handle.removeAttribute('aria-expanded');
                    handle.querySelector('span').textContent = handle.getAttribute(SHEET_CLOSE);
                }

                return grows;
            }

            /** Ferma il foglio in una delle sue due altezze. */
            function rest(state) {
                full = state;
                sheet.dataset.wfSheetAt = state ? 'full' : 'rest';

                if (state) {
                    sheet.setAttribute(SHEET_FULL, '');
                } else {
                    sheet.removeAttribute(SHEET_FULL);
                }

                if (!fits()) {
                    return;
                }

                handle.setAttribute('aria-expanded', state ? 'true' : 'false');
                handle.querySelector('span').textContent = handle.getAttribute(state ? SHEET_SHRINK : SHEET_EXPAND);
            }

            /** Riporta il foglio al suo posto con un'animazione. */
            function settle() {
                sheet.dataset.wfGesture = 'settling';
                shift(0);
            }

            sheet.addEventListener('transitionend', function () {
                if (sheet.dataset.wfGesture === 'settling') {
                    delete sheet.dataset.wfGesture;
                }
            });

            handle.addEventListener('pointerdown', function (event) {
                fits();
                from = event.clientY;
                when = event.timeStamp;
                last = from;
                lastWhen = when;
                moved = false;
                pace = 0;
                sheet.dataset.wfGesture = 'dragging';
                handle.setPointerCapture(event.pointerId);
            });

            handle.addEventListener('pointermove', function (event) {
                var delta;

                if (sheet.dataset.wfGesture !== 'dragging') {
                    return;
                }

                delta = event.clientY - from;

                pace = (event.clientY - last) / Math.max(1, event.timeStamp - lastWhen);
                last = event.clientY;
                lastWhen = event.timeStamp;

                if (Math.abs(delta) > SHEET_SLOP) {
                    moved = true;
                }

                if (delta < 0 && full) {
                    delta = delta / SHEET_RESISTANCE;
                }

                shift(delta);
            });

            var served = false;

            handle.addEventListener('pointerup', function (event) {
                var delta = event.clientY - from;

                if (sheet.dataset.wfGesture !== 'dragging') {
                    return;
                }

                served = true;
                window.setTimeout(function () {
                    served = false;
                }, 0);

                if (!moved) {
                    settle();

                    if (grows) {
                        rest(!full);
                    } else {
                        sheet.close();
                    }

                    return;
                }

                if (delta > 0 && (delta > height() * measure(SHEET_PART, SHEET_PART_FALLBACK) || pace > measure(SHEET_SPEED, SHEET_SPEED_FALLBACK))) {
                    settle();
                    sheet.close();

                    return;
                }

                settle();

                if (delta < 0 && grows) {
                    rest(true);
                } else if (delta > 0 && full) {
                    rest(false);
                }
            });

            handle.addEventListener('pointercancel', function () {
                if (sheet.dataset.wfGesture !== 'dragging') {
                    return;
                }

                settle();
            });

            handle.addEventListener('click', function () {
                if (served) {
                    served = false;

                    return;
                }

                if (fits()) {
                    rest(!full);
                } else {
                    sheet.close();
                }
            });

            sheet.addEventListener('close', function () {
                shift(0);
                rest(false);
            });

            sheet.addEventListener('toggle', function () {
                rest(false);
            });
        }
    }


    /** Le scorciatoie da tastiera, ferme quando si scrive in un campo. */
    function keys() {
        var map = document.getElementById(MAP_ID);
        var switches = document.querySelectorAll('[' + KEYS_SWITCH + ']');
        var holder;
        var index;

        /** Ricorda su questo dispositivo se le scorciatoie sono spente. */
        function remember(event) {
            keysOffHere = event.target.checked;

            try {
                if (keysOffHere) {
                    window.localStorage.setItem(KEYS_OFF, '1');
                } else {
                    window.localStorage.removeItem(KEYS_OFF);
                }
            } catch (unavailable) {
                // Senza deposito vale finché la pagina resta aperta.
            }
        }

        for (index = 0; index < switches.length; index++) {
            switches[index].checked = keysOff();
            switches[index].addEventListener('change', remember);
            holder = switches[index].closest('[' + KEYS_HOLDER + ']');

            if (holder !== null) {
                holder.hidden = false;
            }
        }

        if (map === null || typeof map.showModal !== 'function') {
            return;
        }

        document.addEventListener('keydown', function (event) {
            if (event.key !== MAP_KEY || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }

            if (keysOff() || writing(event.target) || writing(document.activeElement) || map.open) {
                return;
            }

            event.preventDefault();
            map.showModal();
        });
    }

    /* Le scorciatoie di un tasto solo si possono spegnere su questo dispositivo. */
    var KEYS_OFF = 'wf.keys.off';
    var KEYS_SWITCH = 'data-wf-keys-off';
    var KEYS_HOLDER = 'data-wf-keys';
    var keysOffHere = null;

    /** Se le scorciatoie di un tasto solo sono spente. */
    function keysOff() {
        if (keysOffHere !== null) {
            return keysOffHere;
        }

        return remembered(KEYS_OFF) === '1';
    }

    /** Se il fuoco sta dove si scrive. */
    function writing(node) {
        var tag;

        if (!node) {
            return false;
        }

        tag = node.tagName ? node.tagName.toLowerCase() : '';

        return tag === 'input' || tag === 'textarea' || tag === 'select' || node.isContentEditable === true;
    }

    /** Il pannello dei comandi: il modulo arriva alla prima apertura. */
    function palette() {
        var panel = document.getElementById(PALETTE_ID);
        var openers = document.querySelectorAll('[' + PALETTE_OPEN + ']');
        var source;
        var loading = null;
        var index;

        if (panel === null || typeof panel.showModal !== 'function') {
            return;
        }

        source = panel.getAttribute(PALETTE_MODULE);

        if (!source) {
            return;
        }

        /** Apre il pannello dei comandi, scaricandolo la prima volta. */
        function show() {
            if (loading === null) {
                loading = import(source);
            }

            loading.then(function (module) {
                module.open(panel);
            }, function () {
                loading = null;
            });
        }

        for (index = 0; index < openers.length; index++) {
            openers[index].hidden = false;
            openers[index].addEventListener('click', function (event) {
                event.preventDefault();
                show();
            });
        }

        document.addEventListener('keydown', function (event) {
            var withModifier = (event.metaKey || event.ctrlKey) && !event.altKey && !event.shiftKey
                && String(event.key).toLowerCase() === PALETTE_COMMAND_KEY;

            if (withModifier) {
                if (writing(event.target) || writing(document.activeElement) || panel.open) {
                    return;
                }

                event.preventDefault();
                show();

                return;
            }

            if (event.key !== PALETTE_KEY || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }

            if (keysOff() || writing(event.target) || writing(document.activeElement) || panel.open) {
                return;
            }

            event.preventDefault();
            show();
        });

        if (!applePlatform()) {
            for (index = 0; index < openers.length; index++) {
                keysLabel(openers[index]);
            }
        }
    }

    /** Se il computer è un Mac, che usa un altro tasto per le scorciatoie. */
    function applePlatform() {
        var data = window.navigator.userAgentData;
        var platform = data && typeof data.platform === 'string' ? data.platform : (window.navigator.platform || '');

        return /mac|iphone|ipad|ipod/i.test(platform);
    }

    /** Riaccende le transizioni dopo l'apertura della pagina. */
    function opening() {
        var open = false;

        /** Finisce l'apertura: da qui le transizioni si vedono. */
        function close() {
            if (!open) {
                open = true;
                root.removeAttribute(STARTING);
            }
        }

        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(close);
        });
        window.setTimeout(close, STARTING_FALLBACK_MS);
    }

    /** Scrive la scorciatoia con i tasti di questa macchina. */
    function keysLabel(opener) {
        var other = opener.getAttribute(KEYS_OTHER);
        var keys = opener.querySelector('kbd');

        if (other && keys) {
            keys.textContent = other;
        }
    }

    root.setAttribute(PRESENT, '');

    opening();
    belongings();

    adapt();
    appearance();
    themeToggle();
    measures();
    sectionsIndex();
    navigation();
    scrollers();
    tableRoles();
    dialogs();
    anchored();
    chartBars();
    privacySwitch();
    segmentLinks();
    keys();
    palette();
    sheets();
    toasts();
    forms();
    countdowns();
    choices();

    conditionals();
    bucketHints();
    counters();
    files();
    dropped();
    kept();
    fileNamed();
    passwordReveal();
    copied();
    copying();
    rewriting();
    reveal();
    transitions();
    restored();
    watch();
    sharing();
    freshness();
    moments();
    changed();
    beacon();
    chosen();
    install();
    fluidity();
    offline();
    clearance();
})();

/*
 * I moduli immediati di una schermata: il comando cambia parola prima della
 * risposta e torna indietro se il server rifiuta.
 */

import { ask } from './request.mjs';

let REWRITES = 'data-wf-live-value';
let REWRITE_EVENT = 'wf-rewrite';

/* La riga era cambiata altrove: la risposta porta lo stato attuale, non è un guasto. */
var ELSEWHERE = 409;

/** Solo per gesti piccoli e reversibili, mai per un importo. */
function immediate() {
    var forms = document.querySelectorAll('[data-wf-live]');
    var index;

    if (forms.length === 0 || typeof window.fetch !== 'function') {
        return;
    }

    /** La riga del modulo in cui si scrive l'esito. */
    function line(form) {
        return form.querySelector('.wf-form__live');
    }

    /** Scrive l'esito, se il modulo ha una riga per lui. */
    function say(form, message) {
        var target = line(form);

        if (target) {
            target.textContent = message;
        }
    }

    /** Le parole del pulsante: quella di adesso, l'altra, e le due da mostrare mentre si aspetta. */
    function wordsOf(button) {
        return {
            current: button.textContent,
            other: button.getAttribute('data-wf-flip'),
            busy: button.getAttribute('data-wf-busy') || '',
            otherBusy: button.getAttribute('data-wf-flip-busy') || ''
        };
    }

    /** Scrive la parola sul pulsante e toglie l'attesa. */
    function show(button, word) {
        button.textContent = word;
        button.removeAttribute('aria-busy');
    }

    /** Il movimento a cui il modulo appartiene. */
    function rowOf(form) {
        var field = form.querySelector('[name="movement"]');

        return field ? field.value : '';
    }

    /** Dà la revisione nuova a tutti i moduli dello stesso movimento. */
    function revise(form, version) {
        var row = rowOf(form);
        var index;
        var revision;

        for (index = 0; index < forms.length; index++) {
            if (rowOf(forms[index]) !== row) {
                continue;
            }

            revision = forms[index].querySelector('[name="version"]');

            if (revision) {
                revision.value = version;
            }
        }
    }

    /** Collega un modulo: cambia parola subito e torna indietro se il server rifiuta. */
    function wire(form) {
        var button = form.querySelector('[data-wf-flip]');
        var sending = false;
        var words;

        if (!button) {
            return;
        }

        words = wordsOf(button);

        /** Scambia le due parole del pulsante. */
        function toggled() {
            words = { current: words.other, other: words.current, busy: words.otherBusy, otherBusy: words.busy };
        }

        form.addEventListener('submit', function (event) {
            var action = form.getAttribute('action');

            if (typeof action !== 'string' || action === '') {
                return;
            }

            event.preventDefault();

            if (sending) {
                return;
            }

            sending = true;
            say(form, words.busy);
            button.textContent = words.other;
            button.setAttribute('aria-busy', 'true');

            ask({
                url: action,
                method: 'POST',
                body: new FormData(form),
                headers: { 'Accept': 'application/json' }
            }).then(function (response) {
                if (!response.ok && response.status !== ELSEWHERE) {
                    throw new Error(String(response.status));
                }

                return response.json();
            }).then(function (applied) {
                var state = form.querySelector('[name="state"]');
                var necessity = form.querySelector('[name="necessity"]');
                var operation = form.querySelector('[name="operation_id"]');
                var field = state || necessity;

                if (!field || applied.next !== field.value) {
                    toggled();
                }

                show(button, words.current);

                revise(form, applied.version);

                if (operation && typeof applied.operation === 'string') {
                    operation.value = applied.operation;
                }

                if (state) {
                    state.value = applied.next;
                }

                if (necessity) {
                    necessity.value = applied.next;
                }

                say(form, applied.done);
                sending = false;

                if (form.hasAttribute(REWRITES) && typeof applied.shown === 'string') {
                    document.dispatchEvent(new CustomEvent(REWRITE_EVENT, {
                        detail: { name: form.getAttribute(REWRITES), text: applied.shown }
                    }));
                }

                document.dispatchEvent(new CustomEvent('wf-changed'));
            })['catch'](function () {
                var target = line(form);

                show(button, words.current);
                say(form, target ? target.getAttribute('data-wf-failure') : '');
                sending = false;
            });
        });
    }

    for (index = 0; index < forms.length; index++) {
        wire(forms[index]);
    }
}

immediate();

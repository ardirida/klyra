/*
 * Il campo in cui si sceglie una password: regole che si spuntano mentre si scrive
 * e comando che la mostra. Decide comunque il server.
 */

let FIELD = 'data-wf-password';
let RULE = 'data-wf-rule';
let MINIMUM = 'data-wf-min';
let MET = 'data-wf-met';
let MET_TEXT = 'data-wf-met-text';
let UNMET_TEXT = 'data-wf-unmet-text';
let ANNOUNCE_MET = 'data-wf-announce-met';
let ANNOUNCE_UNMET = 'data-wf-announce-unmet';
let STATE = 'data-wf-rule-state';
let STATUS = 'data-wf-rules-status';
let SHOW = 'data-wf-show-password';

let STATE_SEPARATOR = ': ';

/* La seconda metà di una coppia surrogata UTF-16. */
let LOW_SURROGATE_FIRST = 0xDC00;

let LOW_SURROGATE_LAST = 0xDFFF;

/** La lunghezza in punti di codice, come la conta il server. */
function length(value) {
    let count = 0;
    let index;
    let unit;

    for (index = 0; index < value.length; index++) {
        unit = value.charCodeAt(index);

        if (unit >= LOW_SURROGATE_FIRST && unit <= LOW_SURROGATE_LAST) {
            continue;
        }

        count++;
    }

    return count;
}

/** Le regole si annunciano solo quando cambiano stato. */
function wire(field) {
    let input = field.querySelector('input');
    let reveal = field.querySelector('[' + SHOW + ']');
    let status = field.querySelector('[' + STATUS + ']');
    let rules = field.querySelectorAll('[' + RULE + ']');

    if (!input) {
        return;
    }

    /** Guarda quali regole la password rispetta e lo mostra mentre si scrive. */
    function judge(announce) {
        let value = input.value;
        let count = length(value);
        let rule;
        let minimum;
        let met;
        let was;
        let state;
        let position;

        for (position = 0; position < rules.length; position++) {
            rule = rules[position];
            minimum = Number(rule.getAttribute(MINIMUM));
            met = count >= minimum;
            was = rule.getAttribute(MET) === 'true';
            state = rule.querySelector('[' + STATE + ']');

            if (met === was && rule.hasAttribute(MET)) {
                continue;
            }

            rule.setAttribute(MET, met ? 'true' : 'false');

            if (state) {
                state.textContent = STATE_SEPARATOR
                    + rule.getAttribute(met ? MET_TEXT : UNMET_TEXT);
            }

            if (announce && status) {
                status.textContent = rule.getAttribute(met ? ANNOUNCE_MET : ANNOUNCE_UNMET);
            }
        }
    }

    input.addEventListener('input', function () {
        judge(true);
    });

    judge(false);

    if (!reveal) {
        return;
    }

    reveal.hidden = false;

    reveal.addEventListener('click', function () {
        let shown = reveal.getAttribute('aria-pressed') === 'true';

        reveal.setAttribute('aria-pressed', shown ? 'false' : 'true');
        input.type = shown ? 'password' : 'text';
    });
}

/** Collega ogni campo in cui si sceglie una password. */
function password() {
    let fields = document.querySelectorAll('[' + FIELD + ']');
    let index;

    for (index = 0; index < fields.length; index++) {
        wire(fields[index]);
    }
}

password();

/*
 * Il campo del codice a sei cifre: tiene solo le cifre, accetta l'incolla intero
 * e, con tutte le cifre, invia da solo dopo un attimo di quiete.
 */

let FIELD = 'data-wf-passcode';

let NOT_A_DIGIT = /[^0-9]/g;

/* Le cifre a larghezza piena delle tastiere giapponesi e cinesi. */
let WIDE_DIGIT = /[\uFF10-\uFF19]/g;
let WIDE_OFFSET = 0xFEE0;

let FULL = 'data-wf-full';

/* La quiete dopo l'ultima cifra, per correggere un errore di battitura. */
let SETTLE_MS = 300;

let COUNTDOWN = 'data-wf-countdown';
let MS_PER_SECOND = 1000;

/* Dopo questo tempo senza risposta lo stesso codice si può reinviare. */
let IN_FLIGHT_MS = 10000;

/** Un campo del codice: si pulisce il valore, non il tasto. */
function wire(input, blockedUntil) {
    let limit = Number(input.getAttribute('maxlength')) || 0;
    let holder = input.parentElement;
    let form = input.form;
    let timer = null;
    let tried = null;

    /** Tiene solo le cifre, anche quelle larghe di certe tastiere, fino alla lunghezza del codice. */
    function clean(value) {
        let digits = value.replace(WIDE_DIGIT, function (wide) {
            return String.fromCharCode(wide.charCodeAt(0) - WIDE_OFFSET);
        }).replace(NOT_A_DIGIT, '');

        return limit > 0 ? digits.slice(0, limit) : digits;
    }

    /** Mette il cursore dopo l'ultima cifra. */
    function toEnd() {
        let end = input.value.length;

        if (typeof input.setSelectionRange === 'function') {
            input.setSelectionRange(end, end);
        }
    }

    /** Ripulisce il campo a ogni tasto e guarda se il codice è completo. */
    function tidy(event) {
        let cleaned;

        if (event && event.isComposing) {
            return;
        }

        cleaned = clean(input.value);

        if (cleaned !== input.value) {
            input.value = cleaned;
            toEnd();
        }

        settle();
    }

    /** Segna il codice completo e lo manda dopo un attimo. */
    function settle() {
        let full = limit > 0 && input.value.length === limit;

        if (holder) {
            holder.scrollLeft = 0;
        }

        if (full) {
            input.setAttribute(FULL, '');
        } else {
            input.removeAttribute(FULL);
        }

        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }

        if (full && form) {
            timer = setTimeout(send, SETTLE_MS);
        }
    }

    /** Manda il codice da solo, ma mai due volte lo stesso. */
    function send() {
        let button = form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
        let missing;

        timer = null;

        if (input.value.length !== limit || input.value === tried || Date.now() < blockedUntil) {
            return;
        }

        if (button && button.disabled) {
            return;
        }

        if (!form.checkValidity()) {
            missing = Array.prototype.filter.call(form.elements, function (element) {
                return element !== input && element.willValidate && !element.validity.valid;
            })[0];

            if (missing && typeof missing.focus === 'function') {
                missing.focus();
            }

            return;
        }

        tried = input.value;

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(button || undefined);
        } else if (button) {
            button.click();
        }
    }

    /** Annulla l'invio automatico. */
    function stop() {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    input.addEventListener('input', tidy);
    input.addEventListener('compositionend', tidy);

    if (form) {
        form.addEventListener('submit', function () {
            stop();
            tried = input.value;
        });
    }

    if (window.navigation && typeof window.navigation.addEventListener === 'function') {
        window.navigation.addEventListener('navigate', stop);
    }

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            stop();
            tried = null;
        }
    });

    input.addEventListener('paste', function (event) {
        let clipboard = event.clipboardData;

        if (!clipboard) {
            return;
        }

        event.preventDefault();
        input.value = clean(String(clipboard.getData('text')));
        toEnd();
        settle();
    });

    input.addEventListener('focus', toEnd);

    input.addEventListener('mouseup', function () {
        setTimeout(toEnd, 0);
    });
}

/** Lo stesso codice non parte due volte mentre il primo è in viaggio. */
function once(form, input) {
    let sent = null;
    let sentAt = 0;
    let sentValue = null;

    form.addEventListener('submit', function (event) {
        if (sent !== null && !sent.defaultPrevented && input.value === sentValue && Date.now() - sentAt < IN_FLIGHT_MS) {
            event.preventDefault();

            return;
        }

        sent = event;
        sentAt = Date.now();
        sentValue = input.value;
    });

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            sent = null;
        }
    });
}

/** Collega ogni campo del codice, rispettando un eventuale blocco in corso. */
function passcode() {
    let fields = document.querySelectorAll('[' + FIELD + ']');
    let notices = document.querySelectorAll('[' + COUNTDOWN + ']');
    let blockedUntil = 0;
    let index;

    for (index = 0; index < notices.length; index++) {
        blockedUntil = Math.max(blockedUntil, Date.now() + (parseInt(notices[index].getAttribute(COUNTDOWN), 10) || 0) * MS_PER_SECOND);
    }

    for (index = 0; index < fields.length; index++) {
        wire(fields[index], blockedUntil);

        if (fields[index].form) {
            once(fields[index].form, fields[index]);
        }
    }
}

passcode();

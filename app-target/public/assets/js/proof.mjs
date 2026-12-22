/*
 * Il calcolo di prova del modulo pubblico, caricato solo dove c'è la sfida.
 */

let PROOF_FIELD = 'data-wf-proof';

let PROOF_WAIT = 'data-wf-proof-wait';

/* Tetto dei tentativi: oltre, il campo resta vuoto e vale l'attesa. */
let PROOF_CEILING = 40000000;

let CHALLENGE_PARTS = 4;

let BITS_PER_BYTE = 8;

/** Cerca il numero che apre abbastanza bit a zero; parte all'apertura della pagina. */
function proof() {
    let field = document.querySelector('[' + PROOF_FIELD + ']');
    let encoder;
    let form;
    let challenge;
    let parts;
    let bits;
    let nonce;
    let status;
    let submit;
    let pending = false;
    let done = false;

    if (!field) {
        return;
    }

    form = field.form;
    challenge = form ? form.querySelector('[name="' + field.getAttribute(PROOF_FIELD) + '"]') : null;

    if (!form || !challenge) {
        return;
    }

    parts = String(challenge.value).split('.');

    if (parts.length !== CHALLENGE_PARTS) {
        return;
    }

    bits = Number(parts[0]);
    nonce = parts[2];

    if (!(bits > 0)) {
        field.value = '0';

        return;
    }

    if (!window.crypto || !window.crypto.subtle || typeof Promise !== 'function'
        || typeof TextEncoder !== 'function') {
        return;
    }

    encoder = new TextEncoder();

    status = document.createElement('p');
    status.className = 'wf-field__hint k-aiuto';
    status.setAttribute('role', 'status');
    submit = form.querySelector('button[type="submit"]');

    if (submit) {
        submit.parentNode.insertBefore(status, submit);
    } else {
        form.appendChild(status);
    }

    /** Quanti bit a zero ci sono all'inizio di un risultato. */
    function zeroBits(bytes) {
        let count = 0;
        let index;
        let value;
        let bit;

        for (index = 0; index < bytes.length; index++) {
            value = bytes[index];

            if (value !== 0) {
                for (bit = BITS_PER_BYTE - 1; bit >= 0; bit--) {
                    if ((value >> bit) === 1) {
                        return count + (BITS_PER_BYTE - 1 - bit);
                    }
                }
            }

            count += BITS_PER_BYTE;
        }

        return count;
    }

    /** Scrive la soluzione nel modulo e lo manda, se qualcuno aveva già premuto il pulsante. */
    function finish(found) {
        if (found >= 0) {
            field.value = String(found);
        }

        done = true;
        status.textContent = '';

        if (!pending) {
            return;
        }

        pending = false;

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    }

    /** Prova un numero dopo l'altro finché il risultato ha abbastanza zeri. */
    function search(counter) {
        window.crypto.subtle.digest('SHA-256', encoder.encode(nonce + ':' + counter)).then(
            function (buffer) {
                if (zeroBits(new Uint8Array(buffer)) >= bits) {
                    finish(counter);

                    return;
                }

                if (counter >= PROOF_CEILING) {
                    finish(-1);

                    return;
                }

                search(counter + 1);
            },
            function () {
                finish(-1);
            }
        );
    }

    form.addEventListener('submit', function (event) {
        if (field.value !== '' || pending || done) {
            return;
        }

        event.preventDefault();
        pending = true;
        status.textContent = field.getAttribute(PROOF_WAIT) || '';
    });

    search(0);
}

proof();

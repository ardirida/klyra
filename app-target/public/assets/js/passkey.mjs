/*
 * Le chiavi del dispositivo, dalla parte del browser: chiede al dispositivo e
 * scrive la risposta nel modulo. Verifica tutto il server.
 */

let CEREMONY = 'data-wf-passkey';
let CREATE = 'create';

let RP = 'data-wf-passkey-rp';
let RP_NAME = 'data-wf-passkey-rp-name';
let TIMEOUT = 'data-wf-passkey-timeout';
let KNOWN = 'data-wf-passkey-known';
let HANDLE = 'data-wf-passkey-handle';
let USER = 'data-wf-passkey-user';
let DISPLAY = 'data-wf-passkey-display';
let ALGORITHMS = 'data-wf-passkey-algorithms';
let WORKING = 'data-wf-passkey-working';
let CHALLENGE_FIELD = 'data-wf-passkey-challenge';
let CLIENT_FIELD = 'data-wf-passkey-client';
let CREDENTIAL_FIELD = 'data-wf-passkey-credential';
let AUTHENTICATOR_FIELD = 'data-wf-passkey-authenticator';
let SIGNATURE_FIELD = 'data-wf-passkey-signature';
let ATTESTATION_FIELD = 'data-wf-passkey-attestation';
let TRANSPORTS_FIELD = 'data-wf-passkey-transports';

let UNSUPPORTED = 'data-wf-passkey-unsupported';
let STATUS = 'data-wf-passkey-status';

let BASE64_QUANTUM = 4;

let ISSUED_PARTS = 3;

/** Scrive dei byte come testo che può stare in un campo. */
function encode(buffer) {
    let bytes = new Uint8Array(buffer);
    let text = '';
    let index;

    for (index = 0; index < bytes.length; index++) {
        text += String.fromCharCode(bytes[index]);
    }

    return window.btoa(text).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/** Rilegge i byte da quel testo. */
function decode(text) {
    let padded = text.replace(/-/g, '+').replace(/_/g, '/');
    let binary;
    let bytes;
    let index;

    while (padded.length % BASE64_QUANTUM !== 0) {
        padded += '=';
    }

    binary = window.atob(padded);
    bytes = new Uint8Array(binary.length);

    for (index = 0; index < binary.length; index++) {
        bytes[index] = binary.charCodeAt(index);
    }

    return bytes.buffer;
}

/** Rilegge i byte scritti in esadecimale. */
function fromHex(hex) {
    let bytes = new Uint8Array(hex.length / 2);
    let index;

    for (index = 0; index < bytes.length; index++) {
        bytes[index] = parseInt(hex.substr(index * 2, 2), 16);
    }

    return bytes.buffer;
}

/** Il campo del modulo che un attributo nomina. */
function fieldOf(form, attribute) {
    let name = form.getAttribute(attribute);

    return name ? form.querySelector('[name="' + name + '"]') : null;
}

/** La sfida che il server ha messo nel modulo. */
function challengeOf(form) {
    let field = fieldOf(form, CHALLENGE_FIELD);
    let parts = field ? String(field.value).split('.') : [];

    return parts.length === ISSUED_PARTS ? fromHex(parts[1]) : null;
}

/** Le chiavi che il server conosce già. */
function knownOf(form) {
    let written = form.getAttribute(KNOWN);
    let list;
    let out = [];
    let index;
    let entry;

    if (!written) {
        return out;
    }

    try {
        list = JSON.parse(written);
    } catch (error) {
        return out;
    }

    for (index = 0; index < list.length; index++) {
        entry = { type: 'public-key', id: decode(String(list[index].id)) };

        if (list[index].transports) {
            entry.transports = String(list[index].transports).split(',');
        }

        out.push(entry);
    }

    return out;
}

/** Scrive nel modulo che cosa sta succedendo. */
function say(form, text) {
    let line = form.querySelector('[' + STATUS + ']');

    if (line) {
        line.textContent = text;
    }
}

/** Che cosa chiedere al dispositivo per creare una chiave. */
function creationOf(form) {
    let algorithms = String(form.getAttribute(ALGORITHMS) || '').split(',');
    let params = [];
    let index;

    for (index = 0; index < algorithms.length; index++) {
        if (algorithms[index] !== '') {
            params.push({ type: 'public-key', alg: Number(algorithms[index]) });
        }
    }

    return {
        publicKey: {
            challenge: challengeOf(form),
            rp: { id: form.getAttribute(RP), name: form.getAttribute(RP_NAME) || form.getAttribute(RP) },
            user: {
                id: decode(String(form.getAttribute(HANDLE))),
                name: form.getAttribute(USER),
                displayName: form.getAttribute(DISPLAY) || form.getAttribute(USER)
            },
            pubKeyCredParams: params,
            timeout: Number(form.getAttribute(TIMEOUT)) || undefined,
            excludeCredentials: knownOf(form),

            authenticatorSelection: { residentKey: 'required', userVerification: 'preferred' },
            attestation: 'none'
        }
    };
}

/** Che cosa chiedere al dispositivo per usarne una. */
function requestOf(form) {
    let known = knownOf(form);
    let options = {
        publicKey: {
            challenge: challengeOf(form),
            rpId: form.getAttribute(RP),
            timeout: Number(form.getAttribute(TIMEOUT)) || undefined,
            userVerification: 'preferred'
        }
    };

    if (known.length > 0) {
        options.publicKey.allowCredentials = known;
    }

    return options;
}

/** Mette nei campi del modulo la risposta del dispositivo. */
function fill(form, credential) {
    let response = credential.response;
    let attestation = fieldOf(form, ATTESTATION_FIELD);
    let transports = fieldOf(form, TRANSPORTS_FIELD);
    let client = fieldOf(form, CLIENT_FIELD);
    let identifier = fieldOf(form, CREDENTIAL_FIELD);
    let authenticator = fieldOf(form, AUTHENTICATOR_FIELD);
    let signature = fieldOf(form, SIGNATURE_FIELD);

    if (client) {
        client.value = encode(response.clientDataJSON);
    }

    if (attestation && response.attestationObject) {
        attestation.value = encode(response.attestationObject);
    }

    if (transports && typeof response.getTransports === 'function') {
        transports.value = response.getTransports().join(',');
    }

    if (identifier) {
        identifier.value = encode(credential.rawId);
    }

    if (authenticator && response.authenticatorData) {
        authenticator.value = encode(response.authenticatorData);
    }

    if (signature && response.signature) {
        signature.value = encode(response.signature);
    }
}

/** L'invio si ferma la prima volta e riparte da solo con la risposta del dispositivo. */
function attach(form) {
    let kind = form.getAttribute(CEREMONY);
    let asking = false;
    let done = false;

    form.removeAttribute('hidden');

    form.addEventListener('submit', function (event) {
        if (done) {
            return;
        }

        event.preventDefault();

        if (asking || !challengeOf(form)) {
            return;
        }

        asking = true;
        say(form, form.getAttribute(WORKING) || '');

        let asked = kind === CREATE
            ? navigator.credentials.create(creationOf(form))
            : navigator.credentials.get(requestOf(form));

        asked.then(function (credential) {
            if (!credential) {
                asking = false;
                say(form, '');

                return;
            }

            fill(form, credential);
            done = true;

            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        })['catch'](function () {
            asking = false;
            say(form, '');
        });
    });
}

/** Collega i moduli delle chiavi, oppure dice che questo browser non le conosce. */
function passkey() {
    let forms = document.querySelectorAll('[' + CEREMONY + ']');
    let notes = document.querySelectorAll('[' + UNSUPPORTED + ']');
    let index;

    if (!window.PublicKeyCredential || !navigator.credentials || typeof Promise !== 'function') {
        for (index = 0; index < notes.length; index++) {
            notes[index].setAttribute(UNSUPPORTED, 'shown');
        }

        return;
    }

    for (index = 0; index < notes.length; index++) {
        notes[index].setAttribute('hidden', '');
    }

    for (index = 0; index < forms.length; index++) {
        attach(forms[index]);
    }
}

passkey();

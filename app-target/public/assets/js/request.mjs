/*
 * Come il prodotto chiede qualcosa al server: una risposta superata non arriva mai
 * sullo schermo, chi scrive non chiama a ogni lettera, due richieste uguali ne fanno
 * una, una lettura caduta si ripete. Le scritture non si ripetono né si annullano.
 */

const READING_METHODS = ['GET', 'HEAD'];

/* Due ripetizioni al massimo, con attesa crescente. */
const RETRY_WAITS_MS = [400, 1200];

/* La pausa che separa lo scrivere dall'aver scritto. */
const TYPING_PAUSE_MS = 300;

const SERVER_ERROR_STATUS = 500;

const inFlight = new Map();

/** Se un metodo legge soltanto, e quindi si può ripetere senza danni. */
function reading(method) {
    return READING_METHODS.indexOf(method) >= 0;
}

/** Che cosa rende uguali due richieste. */
function signature(method, url, body) {
    return method + ' ' + url + ' ' + (body === undefined || body === null ? '' : String(body));
}

/** Chiede qualcosa al server; il rifiuto di una richiesta superata non è un errore. */
export function ask(options) {
    const method = (options.method || 'GET').toUpperCase();
    const url = options.url;
    const slot = options.slot || url;
    const mark = signature(method, url, options.body);

    if (!reading(method)) {
        return attempt(method, url, options, null);
    }

    const running = inFlight.get(slot);

    if (running) {
        if (running.mark === mark) {
            return running.promise;
        }

        running.controller.abort();
    }

    const controller = new AbortController();
    const promise = attempt(method, url, options, controller).then(
        (response) => {
            if (inFlight.get(slot) === entry) {
                inFlight.delete(slot);
            }

            return response;
        },
        (failure) => {
            if (inFlight.get(slot) === entry) {
                inFlight.delete(slot);
            }

            throw failure;
        },
    );
    const entry = { mark, controller, promise };

    inFlight.set(slot, entry);

    return promise;
}

/** Un tentativo e le sue ripetizioni: si ripete per la rete e per un guasto del server, non per un rifiuto. */
function attempt(method, url, options, controller) {
    const request = {
        method,
        credentials: 'same-origin',
        headers: options.headers || {},
    };

    if (options.body !== undefined && options.body !== null) {
        request.body = options.body;
    }

    if (controller) {
        request.signal = controller.signal;
    }

    let left = reading(method) ? RETRY_WAITS_MS.length : 0;

    /** Fa la richiesta, e la ripete se il server ha avuto un guasto passeggero. */
    const run = (index) => window.fetch(url, request).then(
        (response) => {
            if (response.status < SERVER_ERROR_STATUS || index >= left) {
                return response;
            }

            return wait(RETRY_WAITS_MS[index]).then(() => run(index + 1));
        },
        (failure) => {
            if (index >= left || (controller && controller.signal.aborted)) {
                throw failure;
            }

            return wait(RETRY_WAITS_MS[index]).then(() => run(index + 1));
        },
    );

    return run(0);
}

/** Aspetta un certo tempo. */
function wait(milliseconds) {
    return new Promise((done) => {
        window.setTimeout(done, milliseconds);
    });
}

/** Chiama quando chi scrive ha smesso; restituisce la funzione che toglie l'ascolto. */
export function afterTyping(field, work, pause) {
    const delay = pause === undefined ? TYPING_PAUSE_MS : pause;
    let timer = null;

    /** Aspetta che la persona smetta di scrivere prima di cominciare. */
    const listen = () => {
        if (timer !== null) {
            window.clearTimeout(timer);
        }

        timer = window.setTimeout(() => {
            timer = null;
            work(field.value);
        }, delay);
    };

    field.addEventListener('input', listen);

    return () => {
        if (timer !== null) {
            window.clearTimeout(timer);
            timer = null;
        }

        field.removeEventListener('input', listen);
    };
}

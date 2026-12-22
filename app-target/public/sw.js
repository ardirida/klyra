/*
 * Il lavoratore di servizio. Non conserva nessuna pagina, solo il guscio elencato
 * dalla pagina; senza rete risponde con un rifiuto nella forma degli errori del server.
 */
'use strict';

/* Cambiare il nome butta via il deposito vecchio. */
let STORE = 'klyra-1';

let WORDS = '/sw/parole';

let SHELL = '/sw/guscio';

/* Gli stessi campi di src/Core/Failure.php. */
let FIELD_STATUS = 'status';
let FIELD_CODE = 'error';
let FIELD_TITLE = 'title';
let FIELD_TEXT = 'text';
let FIELD_REFERENCE = 'reference';

let UNREACHABLE = 503;

self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (names) {
        return Promise.all(names.map(function (name) {
            return name === STORE ? Promise.resolve(false) : caches.delete(name);
        }));
    }).then(function () {
        return self.clients.claim();
    }));
});

self.addEventListener('message', function (event) {
    let said = event.data;

    if (!said) {
        return;
    }

    if (said.kind === 'words' && said.words) {
        event.waitUntil(remember(said.words));

        return;
    }

    if (said.kind === 'shell' && said.shell) {
        event.waitUntil(keep(said.shell));
    }
});

self.addEventListener('fetch', function (event) {
    let request = event.request;

    if (new URL(request.url).origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        return;
    }

    if (request.method === 'GET') {
        event.respondWith(caches.open(STORE).then(function (store) {
            return store.match(request).then(function (kept) {
                if (kept) {
                    return kept;
                }

                return fetch(request).then(function (answer) {
                    return listed(request.url).then(function (inList) {
                        if (inList && answer.ok) {
                            store.put(request, answer.clone());
                        }

                        return answer;
                    });
                }).catch(function () {
                    return refusal();
                });
            });
        }));

        return;
    }

    event.respondWith(fetch(request).catch(function () {
        return refusal();
    }));
});

/** Porta il deposito a contenere esattamente i file dell'elenco. */
function keep(urls) {
    let wanted = [];
    let position;

    for (position = 0; position < urls.length; position++) {
        if (typeof urls[position] === 'string' && urls[position] !== '') {
            wanted.push(new URL(urls[position], self.location.origin).href);
        }
    }

    return caches.open(STORE).then(function (store) {
        return store.put(SHELL, new Response(JSON.stringify(wanted), {
            headers: { 'Content-Type': 'application/json; charset=utf-8' }
        })).then(function () {
            return store.keys();
        }).then(function (requests) {
            let present = [];

            return Promise.all(requests.map(function (request) {
                let address = new URL(request.url).pathname;

                if (address === WORDS || address === SHELL) {
                    return Promise.resolve(false);
                }

                if (wanted.indexOf(request.url) === -1) {
                    return store.delete(request);
                }

                present.push(request.url);

                return Promise.resolve(false);
            })).then(function () {
                let missing = wanted.filter(function (url) {
                    return present.indexOf(url) === -1;
                });

                return missing.length === 0 ? null : store.addAll(missing).catch(function () {
                    return null;
                });
            });
        });
    });
}

/** Entra nel deposito solo un indirizzo che la pagina ha elencato. */
function listed(url) {
    return caches.open(STORE).then(function (store) {
        return store.match(SHELL);
    }).then(function (kept) {
        return kept ? kept.json() : [];
    }).then(function (wanted) {
        return wanted.indexOf(url) !== -1;
    }).catch(function () {
        return false;
    });
}

/** Conserva le parole della pagina senza rete, nella lingua della persona. */
function remember(words) {
    let body = JSON.stringify({
        code: String(words.code || ''),
        title: String(words.title || ''),
        text: String(words.text || '')
    });

    return caches.open(STORE).then(function (store) {
        return store.put(WORDS, new Response(body, {
            headers: { 'Content-Type': 'application/json; charset=utf-8' }
        }));
    });
}

/** Il rifiuto di una richiesta senza rete; senza frasi non risponde. */
function refusal() {
    return caches.open(STORE).then(function (store) {
        return store.match(WORDS);
    }).then(function (kept) {
        if (!kept) {
            return Promise.reject(new Error('nessuna parola con cui rifiutare'));
        }

        return kept.json();
    }).then(function (words) {
        let body = {};

        body[FIELD_STATUS] = UNREACHABLE;
        body[FIELD_CODE] = words.code;
        body[FIELD_TITLE] = words.title;
        body[FIELD_TEXT] = words.text;

        body[FIELD_REFERENCE] = null;

        return new Response(JSON.stringify(body), {
            status: UNREACHABLE,
            headers: { 'Content-Type': 'application/json; charset=utf-8' }
        });
    });
}

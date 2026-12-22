/*
 * Lo script della vetrina: toglie e non aggiunge. Senza di lui la pagina si legge per intero.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var page = document.querySelector('[data-v-pagina]');

    if (page === null) {
        return;
    }

    /* La stessa chiave che legge la riga in linea della testa. */
    var THEME_KEY = 'wf-theme';
    var THEME_SYSTEM = 'system';

    var BAR_GLASS_FROM = 8;

    var SECTION_BAND = '-45% 0px -50% 0px';
    var STEP_BAND = '-45% 0px -45% 0px';

    var REVEAL_THRESHOLD = 0.12;
    var REVEAL_MARGIN = '0px 0px -8% 0px';

    var COUNT_THRESHOLD = 0.6;
    var COUNT_EASING_POWER = 3;

    var WORDS_START = 0.85;
    var WORDS_SPAN = 0.35;

    var MS_PER_SECOND = 1000;

    /** Se la persona ha chiesto al sistema meno movimento. */
    function reducedMotion() {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    /** Fa un lavoro solo dopo che la pagina si è vista. */
    function afterPaint(action) {
        window.requestAnimationFrame(function () {
            window.setTimeout(action, 0);
        });
    }

    /** Fa la stessa cosa a ogni elemento trovato. */
    function each(selector, action, scope) {
        Array.prototype.forEach.call((scope || document).querySelectorAll(selector), action);
    }

    /* Un numero letto da un token del foglio, con un ripiego. */
    function token(name, fallback) {
        var raw = getComputedStyle(root).getPropertyValue(name).trim();
        var value = parseFloat(raw);

        if (isNaN(value)) {
            return fallback;
        }

        return /[0-9.]s$/.test(raw) && !/ms$/.test(raw) ? value * MS_PER_SECOND : value;
    }

    /* Prima del primo dipinto: da qui valgono le regole delle comparse. */
    root.setAttribute('data-v-js', '');
    each('[data-v-domande] details', function (question, index) {
        if (index > 0) {
            question.removeAttribute('open');
        }

        question.setAttribute('name', 'domande');
    });
    each('[data-v-tema], [data-v-menu-apre]', function (node) {
        node.removeAttribute('hidden');
    });

    /** Fa comparire i gruppi quando entrano nello schermo. */
    function reveals() {
        var groups = Array.prototype.slice.call(document.querySelectorAll('[data-v-osserva]'));
        var target = window.location.hash.length > 1 ? document.getElementById(window.location.hash.slice(1)) : null;

        groups = groups.filter(function (group) {
            if (target !== null && target.contains(group)) {
                group.setAttribute('data-visto', '');

                return false;
            }

            return true;
        });

        if (typeof window.IntersectionObserver !== 'function') {
            groups.forEach(function (group) {
                group.setAttribute('data-visto', '');
            });

            return;
        }

        var watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.setAttribute('data-visto', '');
                    watcher.unobserve(entry.target);
                }
            });
        }, { threshold: REVEAL_THRESHOLD, rootMargin: REVEAL_MARGIN });

        groups.forEach(function (group) {
            watcher.observe(group);
        });
    }

    /** Segna nel menu la sezione che si sta leggendo. */
    function currentSection() {
        if (typeof window.IntersectionObserver !== 'function') {
            return;
        }

        var sections = Array.prototype.slice.call(page.querySelectorAll('main > section[id], footer[id]'));
        var watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }

                var id = entry.target.id;

                page.setAttribute('data-tinta', id);
                each('.v-ancore a, .v-menu a', function (anchor) {
                    if (anchor.getAttribute('href') === '#' + id) {
                        anchor.setAttribute('aria-current', 'true');
                    } else {
                        anchor.removeAttribute('aria-current');
                    }
                });
            });
        }, { rootMargin: SECTION_BAND });

        sections.forEach(function (section) {
            watcher.observe(section);
        });
    }

    /** Dà alla barra il suo fondo quando la pagina comincia a scorrere. */
    function floatingBar() {
        var bar = document.querySelector('[data-v-barra]');

        if (bar === null) {
            return;
        }

        var scheduled = false;

        /** Aggiorna la barra e quanto si è letto, una volta per disegno. */
        function update() {
            scheduled = false;

            var y = window.scrollY;
            var most = document.documentElement.scrollHeight - window.innerHeight;
            var menuOpen = document.querySelector('[data-v-menu]:not([hidden])') !== null;

            bar.style.setProperty('--v-letto', String(most > 0 ? Math.min(1, y / most) : 0));
            bar.toggleAttribute('data-vetro', y > BAR_GLASS_FROM || menuOpen);
        }

        window.addEventListener('scroll', function () {
            if (!scheduled) {
                scheduled = true;
                window.requestAnimationFrame(update);
            }
        }, { passive: true });
        afterPaint(update);
    }

    /** Apre e chiude il menu del telefono, e porta il fuoco dove serve. */
    function phoneMenu() {
        var toggle = document.querySelector('[data-v-menu-apre]');
        var panel = document.querySelector('[data-v-menu]');
        var veil = document.querySelector('[data-v-menu-velo]');
        var bar = document.querySelector('[data-v-barra]');

        if (toggle === null || panel === null || veil === null) {
            return;
        }

        var closedMark = toggle.querySelector('[data-v-menu-chiuso]');
        var openMark = toggle.querySelector('[data-v-menu-aperto]');

        /** Apre o chiude il menu e, se serve, riporta il fuoco sul pulsante. */
        function set(open, returnFocus) {
            panel.hidden = !open;
            veil.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (closedMark !== null && openMark !== null) {
                closedMark.toggleAttribute('hidden', open);
                openMark.toggleAttribute('hidden', !open);
            }

            if (bar !== null) {
                bar.toggleAttribute('data-vetro', open || window.scrollY > BAR_GLASS_FROM);
            }

            if (open) {
                var first = panel.querySelector('a, button');

                if (first !== null) {
                    first.focus();
                }
            } else if (returnFocus) {
                toggle.focus();
            }
        }

        toggle.addEventListener('click', function () {
            set(panel.hidden, true);
        });
        veil.addEventListener('click', function () {
            set(false, true);
        });
        each('a', function (anchor) {
            anchor.addEventListener('click', function () {
                set(false, false);
            });
        }, panel);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !panel.hidden) {
                set(false, true);
            }
        });
    }

    /* Con il tema forzato le schermate scaricano solo la versione di quel tema. */
    var SHOT_MEDIA = 'data-v-media';
    var SCHEME_QUERY = /\(prefers-color-scheme:\s*(light|dark)\)/;

    /** Mostra le immagini del prodotto nel tema scelto. */
    function shots(choice) {
        each('picture > source[media]', function (source) {
            var original = source.getAttribute(SHOT_MEDIA) || source.getAttribute('media') || '';
            var scheme = SCHEME_QUERY.exec(original);

            if (scheme === null) {
                return;
            }

            source.setAttribute(SHOT_MEDIA, original);

            if (choice === THEME_SYSTEM) {
                source.setAttribute('media', original);
            } else {
                source.setAttribute('media', scheme[1] === choice ? original.replace(SCHEME_QUERY, '(min-width: 0px)') : 'not all');
            }
        });
    }

    /* Il comando del tema, a tre stati: dispositivo, chiaro, scuro. */
    function themeControl() {
        var options = Array.prototype.slice.call(document.querySelectorAll('[data-v-tema-scelta]'));

        if (options.length === 0) {
            return;
        }

        var metas = Array.prototype.slice.call(document.querySelectorAll('meta[name="theme-color"]'));
        var colors = {};

        metas.forEach(function (meta) {
            colors[(meta.getAttribute('media') || '').indexOf('dark') !== -1 ? 'dark' : 'light'] = meta.getAttribute('content');
        });

        /** Ricorda il tema scelto su questo dispositivo. */
        function remember(choice) {
            try {
                if (choice === THEME_SYSTEM) {
                    window.localStorage.removeItem(THEME_KEY);
                } else {
                    window.localStorage.setItem(THEME_KEY, choice);
                }
            } catch (error) {
                root.setAttribute('data-v-tema-solo-qui', '');
            }
        }

        /** Cambia il tema della pagina e segna la scelta. */
        function apply(choice) {
            if (choice === THEME_SYSTEM) {
                root.removeAttribute('data-theme');
            } else {
                root.setAttribute('data-theme', choice);
            }

            shots(choice);

            options.forEach(function (option) {
                option.setAttribute('aria-pressed', option.getAttribute('data-v-tema-scelta') === choice ? 'true' : 'false');
            });
            metas.forEach(function (meta) {
                var scheme = (meta.getAttribute('media') || '').indexOf('dark') !== -1 ? 'dark' : 'light';

                meta.setAttribute('content', colors[choice === THEME_SYSTEM ? scheme : choice] || colors[scheme]);
            });
        }

        apply(root.getAttribute('data-theme') || THEME_SYSTEM);
        options.forEach(function (option) {
            option.addEventListener('click', function () {
                var choice = option.getAttribute('data-v-tema-scelta');

                apply(choice);
                remember(choice);
            });
        });
    }

    /** Accende le parole della domanda una alla volta, scorrendo. */
    function questionWords() {
        var title = document.querySelector('[data-v-domanda]');

        if (title === null || reducedMotion()) {
            return;
        }

        var words = Array.prototype.slice.call(title.querySelectorAll('.v-parola'));

        if (words.length === 0) {
            return;
        }

        var scheduled = false;

        /** Quante parole vanno accese al punto in cui si è arrivati. */
        function light() {
            scheduled = false;

            var box = title.getBoundingClientRect();
            var height = window.innerHeight;
            var progress = (height * WORDS_START - box.top) / (box.height + height * WORDS_SPAN);
            var lit = Math.round(Math.max(0, Math.min(1, progress)) * words.length);

            words.forEach(function (word, index) {
                word.toggleAttribute('data-accesa', index < lit);
            });
        }

        window.addEventListener('scroll', function () {
            if (!scheduled) {
                scheduled = true;
                window.requestAnimationFrame(light);
            }
        }, { passive: true });

        afterPaint(light);
    }

    /** Mostra la schermata del passo che si sta leggendo. */
    function currentStep() {
        var mechanism = document.querySelector('[data-v-meccanismo]');

        if (mechanism === null || typeof window.IntersectionObserver !== 'function') {
            return;
        }

        var steps = Array.prototype.slice.call(mechanism.querySelectorAll('[data-passo]'));
        var screens = Array.prototype.slice.call(mechanism.querySelectorAll('[data-v-schermo]'));
        var watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }

                var current = entry.target.getAttribute('data-passo');

                steps.forEach(function (step) {
                    step.toggleAttribute('data-attivo', step.getAttribute('data-passo') === current);
                });
                screens.forEach(function (screen) {
                    screen.toggleAttribute('data-attivo', screen.getAttribute('data-v-schermo') === current);
                });
            });
        }, { rootMargin: STEP_BAND });

        steps.forEach(function (step) {
            watcher.observe(step);
        });
    }

    /* I numeri salgono da zero; il valore vero sta nel documento per chi ascolta. */
    function risingNumbers() {
        if (reducedMotion() || typeof window.IntersectionObserver !== 'function') {
            return;
        }

        var format = new Intl.NumberFormat(root.lang || undefined, { useGrouping: true });
        var duration = null;
        var targets = [];

        each('[data-v-cifra]', function (number) {
            var target = parseInt(number.textContent.replace(/[^0-9]/g, ''), 10);

            if (!isNaN(target) && target > 0) {
                number.textContent = format.format(0);
                targets.push([number, target]);
            }
        });

        /** Fa salire un numero fino al suo valore. */
        function rise(number, target) {
            var start = null;

            if (duration === null) {
                duration = token('--k-dur-count', 900);
            }

            /** Disegna un passo della salita e chiede il successivo. */
            function step(now) {
                if (start === null) {
                    start = now;
                }

                var progress = Math.min(1, (now - start) / duration);

                number.textContent = format.format(Math.round(target * (1 - Math.pow(1 - progress, COUNT_EASING_POWER))));

                if (progress < 1) {
                    window.requestAnimationFrame(step);
                }
            }

            window.requestAnimationFrame(step);
        }

        var watcher = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }

                watcher.unobserve(entry.target);
                targets.forEach(function (pair) {
                    if (pair[0] === entry.target) {
                        rise(pair[0], pair[1]);
                    }
                });
            });
        }, { threshold: COUNT_THRESHOLD });

        targets.forEach(function (pair) {
            watcher.observe(pair[0]);
        });
    }

    /** Fa avvicinare il pulsante principale al mouse, dove il mouse c'è. */
    function magnet() {
        var button = document.querySelector('[data-v-magnete]');

        if (button === null || !window.matchMedia('(pointer: fine)').matches || reducedMotion()) {
            return;
        }

        var strength = token('--v-magnete', 0.2);
        var reach = token('--v-magnete-raggio', 120);

        window.addEventListener('pointermove', function (event) {
            var box = button.getBoundingClientRect();
            var dx = event.clientX - (box.left + box.width / 2);
            var dy = event.clientY - (box.top + box.height / 2);
            var near = Math.sqrt(dx * dx + dy * dy) < reach + box.width / 2;

            button.style.setProperty('--v-mx', near ? dx * strength + 'px' : '0px');
            button.style.setProperty('--v-my', near ? dy * strength + 'px' : '0px');
        }, { passive: true });
    }

    reveals();
    currentSection();
    floatingBar();
    phoneMenu();
    themeControl();
    questionWords();
    currentStep();
    risingNumbers();
    magnet();

    /* Il cursore proprio non si chiede su un dispositivo a tocco né con i colori forzati. */
    if (window.matchMedia('(hover: hover) and (pointer: fine)').matches && !window.matchMedia('(forced-colors: active)').matches) {
        var cursor = document.createElement('script');

        cursor.src = '/assets/js/cursor.js';
        cursor.defer = true;
        document.body.appendChild(cursor);
    }
})();

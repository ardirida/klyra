/*
 * Il cursore proprio della vetrina, caricato solo con un puntatore fine.
 * Il cursore del sistema si nasconde da qui e torna a ogni strada d'uscita.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var page = document.querySelector('[data-v-pagina]') || document.body;

    var STATES = [
        ['sistema', 'input, textarea, select, [contenteditable=""], [contenteditable="true"]'],
        ['cta', '[data-v-cta]'],
        ['link', 'a[href], button, summary, [role="radio"]'],
        ['testo', 'p, h1, h2, h3, li, dd, dt'],
    ];

    var AWAY = -100;

    var REST = 0.1;

    /** Crea uno dei due pezzi del cursore, invisibile ai lettori di schermo. */
    function part(className) {
        var node = document.createElement('div');

        node.className = className;
        node.setAttribute('aria-hidden', 'true');
        page.appendChild(node);

        return node;
    }

    var ring = part('v-cursore-anello');
    var dot = part('v-cursore-punto');
    var lag = window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ? 1
        : parseFloat(getComputedStyle(root).getPropertyValue('--v-cursore-lag')) || 0.18;
    var pointerX = AWAY;
    var pointerY = AWAY;
    var ringX = AWAY;
    var ringY = AWAY;
    var running = false;
    var drawn = false;

    /** Mette un pezzo in un punto dello schermo. */
    function place(node, x, y) {
        node.style.setProperty('--x', x.toFixed(2) + 'px');
        node.style.setProperty('--y', y.toFixed(2) + 'px');
    }

    /** Muove il punto subito e l'anello un poco in ritardo. */
    function frame() {
        ringX += (pointerX - ringX) * lag;
        ringY += (pointerY - ringY) * lag;
        place(ring, ringX, ringY);
        place(dot, pointerX, pointerY);

        if (!drawn) {
            drawn = true;
            root.setAttribute('data-v-cursore', '');
        }

        running = Math.abs(pointerX - ringX) >= REST || Math.abs(pointerY - ringY) >= REST;

        if (running) {
            window.requestAnimationFrame(frame);
        }
    }

    /** Fa partire il disegno, se era fermo. */
    function start() {
        if (!running) {
            running = true;
            window.requestAnimationFrame(frame);
        }
    }

    /** Che forma prende il cursore sopra un elemento. */
    function stateOf(node) {
        if (node === null || typeof node.closest !== 'function') {
            return '';
        }

        for (var i = 0; i < STATES.length; i++) {
            if (node.closest(STATES[i][1]) !== null) {
                return STATES[i][0];
            }
        }

        return '';
    }

    /** Segue il mouse, e lascia stare il dito e la penna. */
    function onMove(event) {
        if (event.pointerType !== 'mouse') {
            return;
        }

        pointerX = event.clientX;
        pointerY = event.clientY;

        var state = stateOf(event.target);
        var hidden = state === 'sistema';

        ring.setAttribute('data-su', state);
        dot.setAttribute('data-su', state);
        ring.style.opacity = hidden ? '0' : '';
        dot.style.opacity = hidden ? '0' : '';
        start();
    }

    /** Nasconde il cursore quando il mouse esce dalla pagina. */
    function onLeave() {
        pointerX = AWAY;
        pointerY = AWAY;
        ringX = AWAY;
        ringY = AWAY;
        place(ring, AWAY, AWAY);
        place(dot, AWAY, AWAY);
        running = false;
    }

    /* Al primo tocco torna per sempre il cursore del sistema. */
    function onDown(event) {
        if (event.pointerType === 'mouse') {
            return;
        }

        running = false;
        root.removeAttribute('data-v-cursore');
        ring.remove();
        dot.remove();
        window.removeEventListener('pointermove', onMove);
        document.removeEventListener('pointerleave', onLeave);
        document.removeEventListener('pointerdown', onDown);
    }

    window.addEventListener('pointermove', onMove, { passive: true });
    document.addEventListener('pointerleave', onLeave, { passive: true });
    document.addEventListener('pointerdown', onDown, { passive: true });
})();

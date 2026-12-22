/*
 * I fogli completi, precaricati, diventano fogli a documento letto senza fermare il primo disegno.
 */
(function () {
    'use strict';

    var fogli = document.querySelectorAll('link[rel="preload"][data-lp-foglio]');

    for (var i = 0; i < fogli.length; i++) {
        fogli[i].rel = 'stylesheet';
    }
})();

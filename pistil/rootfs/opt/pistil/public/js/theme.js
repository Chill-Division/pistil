/**
 * Runs in <head>, before the page draws, so it never flashes the wrong
 * theme. A choice made with the sun and moon button is kept in this browser
 * (pistil-theme). With no choice yet, PISTIL follows the device's own light
 * or dark setting.
 */
(function () {
    'use strict';
    var theme = 'light';
    try {
        var saved = localStorage.getItem('pistil-theme');
        if (saved === 'light' || saved === 'dark') {
            theme = saved;
        } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            theme = 'dark';
        }
    } catch (e) {
        // Storage blocked (private browsing): the light theme it is
    }
    document.documentElement.setAttribute('data-theme', theme);
})();

/**
 * A tiny test harness for PISTIL's JavaScript, run in a real browser by
 * tests/run_js.sh (headless Chrome or Edge). No test framework to install.
 *
 * check(label, actual, expected) compares as JSON. Harness.finish() writes
 * the tally into the page, where the runner reads it.
 */
var Harness = (function () {
    'use strict';
    var lines = [];
    var failures = 0;
    var checks = 0;

    function check(label, actual, expected) {
        checks++;
        var a = JSON.stringify(actual);
        var e = JSON.stringify(expected);
        if (a === e) {
            lines.push('[PASS] ' + label);
        } else {
            failures++;
            lines.push('[FAIL] ' + label + '\n       expected ' + e + '\n       got      ' + a);
        }
    }

    function finish() {
        lines.push('');
        lines.push(checks + ' checks, ' + (failures === 0 ? 'ALL PASSED' : failures + ' FAILED'));
        var out = document.getElementById('out');
        out.textContent = lines.join('\n');
        document.body.setAttribute('data-result', failures === 0 ? 'pass' : 'fail');
    }

    window.onerror = function (message, source, line) {
        failures++;
        lines.push('[FAIL] the tests stopped: ' + message + ' (' + source + ':' + line + ')');
    };

    return { check: check, finish: finish };
})();
var check = Harness.check;

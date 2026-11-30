/**
 * The plan form's date row laid out with the real CSS (Pico and
 * css/pistil.css), shaped like views/plan.php's, in frames as wide as a
 * desktop and two phones so the phone styles apply. "Pick a room first"
 * sits beside the date, centred on its line, or on a phone under "On a
 * date", never pulled up into the date box by Pico's style for a small
 * straight after an input. The radio stays beside the date, centred on it.
 */
(function () {
    var css = ['vendor/pico.min.css', 'pistil.css'].map(function (file) {
        var request = new XMLHttpRequest();
        request.open('GET', '../../pistil/rootfs/opt/pistil/public/css/' + file, false);
        request.send();
        return request.responseText;
    }).join('\n');
    var row = '<fieldset class="start-choice"><label class="radio-row on-date-row"><input type="radio" name="start" value="date" checked>'
        + '<span class="plan-on-date">On a date <input type="date" disabled aria-label="Date"></span>'
        + '<small class="plan-pick-room">Pick a room first</small></label></fieldset>';

    function layOut(width) {
        var frame = document.createElement('iframe');
        frame.style.width = width + 'px';
        frame.style.height = '300px';
        frame.style.border = '0';
        document.body.appendChild(frame);
        var doc = frame.contentDocument;
        doc.open();
        doc.write('<!doctype html><html lang="en-NZ"><head><meta charset="utf-8"><style>' + css + '</style></head><body><main class="container">' + row + '</main></body></html>');
        doc.close();
        var rect = function (selector) { return doc.querySelector(selector).getBoundingClientRect(); };
        var got = {
            radio: rect('input[type="radio"]'), words: rect('.plan-on-date'), date: rect('input[type="date"]'),
            hint: rect('.plan-pick-room'), row: rect('label'), width: doc.documentElement.clientWidth,
        };
        document.body.removeChild(frame);
        return got;
    }
    var middle = function (r) { return (r.top + r.bottom) / 2; };

    var desktop = layOut(1000);
    check('On a desktop, "Pick a room first" sits beside the date', desktop.hint.left >= desktop.date.right, true);
    check('on the same line, within the height of the date box', desktop.hint.top >= desktop.date.top && desktop.hint.bottom <= desktop.date.bottom, true);
    check('and the radio is centred on the date', Math.abs(middle(desktop.radio) - middle(desktop.date)) < 1.5, true);

    var phone = layOut(390);
    check('On a phone the hint goes under the date, clear of it', phone.hint.top >= phone.date.bottom, true);
    check('lined up with "On a date"', Math.abs(phone.hint.left - phone.words.left) < 1.5, true);
    check('and the radio stays beside the date, centred on it', [phone.radio.right <= phone.words.left, Math.abs(middle(phone.radio) - middle(phone.date)) < 1.5], [true, true]);

    var small = layOut(320);
    check('On a small phone the radio still sits beside "On a date"', small.radio.right <= small.words.left && small.radio.top < small.words.bottom, true);
    check('nothing runs off the side', small.row.right <= small.width + 0.5, true);
    check('and the hint is still under the date', small.hint.top >= small.date.bottom, true);
})();

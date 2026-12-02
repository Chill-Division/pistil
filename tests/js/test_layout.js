/**
 * Parts of pages laid out with the real CSS (Pico and css/pistil.css),
 * shaped like the views', in frames as wide as a desktop and two phones so
 * the phone styles apply.
 *
 * - The plan form's date row (views/plan.php). "Pick a room first" sits
 *   beside the date, centred on its line, or on a phone under "On a date",
 *   never pulled up into the date box by Pico's style for a small straight
 *   after an input. The radio stays beside the date, centred on it.
 * - A grow's canopy table (views/grow.php). On a phone each cell is a row of
 *   label and value, and a cultivar's clones go on their own line under its
 *   plants, in line with the values, not squeezed off the side of the card.
 */
(function () {
    var css = ['vendor/pico.min.css', 'pistil.css'].map(function (file) {
        var request = new XMLHttpRequest();
        request.open('GET', '../../pistil/rootfs/opt/pistil/public/css/' + file, false);
        request.send();
        return request.responseText;
    }).join('\n');

    /** Lay out some markup in a frame $width wide, and measure what $measure picks. */
    function layOut(markup, width, measure) {
        var frame = document.createElement('iframe');
        frame.style.width = width + 'px';
        frame.style.height = '400px';
        frame.style.border = '0';
        document.body.appendChild(frame);
        var doc = frame.contentDocument;
        doc.open();
        doc.write('<!doctype html><html lang="en-NZ"><head><meta charset="utf-8"><style>' + css + '</style></head><body><main class="container">' + markup + '</main></body></html>');
        doc.close();
        var got = measure(function (selector) { return doc.querySelector(selector).getBoundingClientRect(); }, doc);
        document.body.removeChild(frame);
        return got;
    }
    var middle = function (r) { return (r.top + r.bottom) / 2; };

    // --- The plan form's date row ---
    var dateRow = '<fieldset class="start-choice"><label class="radio-row on-date-row"><input type="radio" name="start" value="date" checked>'
        + '<span class="plan-on-date">On a date <input type="date" disabled aria-label="Date"></span>'
        + '<small class="plan-pick-room">Pick a room first</small></label></fieldset>';
    var dateParts = function (rect, doc) {
        return {
            radio: rect('input[type="radio"]'), words: rect('.plan-on-date'), date: rect('input[type="date"]'),
            hint: rect('.plan-pick-room'), row: rect('label'), width: doc.documentElement.clientWidth,
        };
    };

    var desktop = layOut(dateRow, 1000, dateParts);
    check('On a desktop, "Pick a room first" sits beside the date', desktop.hint.left >= desktop.date.right, true);
    check('on the same line, within the height of the date box', desktop.hint.top >= desktop.date.top && desktop.hint.bottom <= desktop.date.bottom, true);
    check('and the radio is centred on the date', Math.abs(middle(desktop.radio) - middle(desktop.date)) < 1.5, true);

    var phone = layOut(dateRow, 390, dateParts);
    check('On a phone the hint goes under the date, clear of it', phone.hint.top >= phone.date.bottom, true);
    check('lined up with "On a date"', Math.abs(phone.hint.left - phone.words.left) < 1.5, true);
    check('and the radio stays beside the date, centred on it', [phone.radio.right <= phone.words.left, Math.abs(middle(phone.radio) - middle(phone.date)) < 1.5], [true, true]);

    var small = layOut(dateRow, 320, dateParts);
    check('On a small phone the radio still sits beside "On a date"', small.radio.right <= small.words.left && small.radio.top < small.words.bottom, true);
    check('nothing runs off the side', small.row.right <= small.width + 0.5, true);
    check('and the hint is still under the date', small.hint.top >= small.date.bottom, true);

    // --- A grow's canopy table ---
    var canopy = '<div class="table-wrap table-plain"><table class="stack-on-phone">'
        + '<thead><tr><th>Cultivar</th><th>Canopy</th><th>Plants</th><th>Harvest</th></tr></thead><tbody><tr>'
        + '<td class="cell-name">Cultivar A</td><td data-label="Canopy" class="cell-nowrap">10 m²</td>'
        + '<td data-label="Plants" class="cell-plants"><span class="no-wrap">50 <small class="quiet">at 5 per m²</small></span><br>'
        + '<small class="quiet no-wrap plant-clones">60 clones, 20% extra</small></td>'
        + '<td data-label="Harvest" class="cell-nowrap">Thu 10 Dec</td></tr></tbody></table></div>';
    var canopyParts = function (rect, doc) {
        var clones = doc.querySelector('.plant-clones');
        // Where its words start, after the padding that lines them up
        var wordsLeft = rect('.plant-clones').left + parseFloat(doc.defaultView.getComputedStyle(clones).paddingLeft);
        return { plants: rect('.cell-plants > span'), clones: rect('.plant-clones'), clonesWords: wordsLeft, card: rect('.table-wrap') };
    };
    var onPhone = layOut(canopy, 390, canopyParts);
    check('On a phone a cultivar\'s clones go under its plants', onPhone.clones.top >= onPhone.plants.bottom - 0.5, true);
    check('lined up with its plants', Math.abs(onPhone.clonesWords - onPhone.plants.left) < 1.5, true);
    check('and all of it fits on the card', onPhone.clones.right <= onPhone.card.right + 0.5, true);
    var onDesktop = layOut(canopy, 1000, canopyParts);
    check('On a desktop the clones are under the plants too', [onDesktop.clones.top >= onDesktop.plants.bottom - 0.5, Math.abs(onDesktop.clonesWords - onDesktop.plants.left) < 1.5], [true, true]);
})();

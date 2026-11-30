/**
 * The plan form's "Into the room" (Pistil.setUpPlan in js/pistil.js),
 * tried on a form shaped like views/plan.php's: the date waits for a room
 * and starts at its first free day, Straight after comes and goes with the
 * room's grows, and a date when the room is taken says so.
 */
(function () {
    var gr1 = [
        { code: 'GR1 #1', start: '2026-09-10', end: '2026-12-24', cultivars: 'Cultivar A (261117-CA)', many: false },
        { code: 'GR1 #2', start: '2027-03-01', end: '2027-07-01', cultivars: 'Cultivar B (270215-CB) and Cultivar C (270213-CC)', many: true },
    ];

    function planForm() {
        var box = document.createElement('div');
        box.hidden = true;
        box.innerHTML = '<form data-plan-form data-today="2026-12-01">'
            + '<select name="room_id" data-plan-room><option value="">Pick a room</option>'
            + '<option value="1">GR1 (19 m²)</option><option value="2">GR2 (8 m²)</option></select>'
            + '<input type="number" name="vege_days" data-plan-vege>'
            + '<fieldset>'
            + '<label data-plan-after hidden><input type="radio" name="start" value="after"><span data-plan-after-text></span></label>'
            + '<label data-plan-same-day hidden><input type="checkbox" name="same_day" value="1"><span data-plan-same-day-text></span></label>'
            + '<label><input type="radio" name="start" value="date" checked data-plan-on-date>'
            + '<span>On a date <input type="date" name="start_date" value="" data-plan-date><small data-plan-pick-room hidden>Pick a room first</small></span></label>'
            + '<p data-plan-busy hidden></p>'
            + '</fieldset>'
            + '<div data-plan-row><select data-plan-cultivar><option value="">None</option>'
            + '<option value="7" data-per-m2="9" data-extra-clones="20" data-vege="14" data-flower="63">Cultivar A</option></select>'
            + '<input data-plan-m2><input data-plan-per-m2><output data-plan-plants></output></div>'
            + '<div data-plan-split hidden></div><p data-plan-total></p>'
            + '</form>';
        document.body.appendChild(box);
        var form = box.querySelector('form');
        var rooms = form.querySelector('[data-plan-room]').options;
        var set = function (option, values) {
            Object.keys(values).forEach(function (name) { option.setAttribute('data-' + name, values[name]); });
        };
        set(rooms[1], {
            name: 'GR1', canopy: '19', 'reset-days': '3', 'next-free': '2027-07-02', busy: JSON.stringify(gr1),
            after: 'Straight after GR1 #2, the day after its room reset finishes (Fri 2 Jul 2027). It moves if GR1 #2 does.',
            'same-day': 'Transplant on the last day of the reset (Thu 1 Jul 2027) instead. Only if the reset and transplanting both fit in that day.',
        });
        set(rooms[2], { name: 'GR2', canopy: '8', 'reset-days': '3', 'next-free': '2026-12-01', busy: '[]', after: '', 'same-day': '' });
        Pistil.setUpPlan(form);
        var field = function (selector) { return form.querySelector(selector); };
        return {
            room: field('[data-plan-room]'),
            vege: field('[data-plan-vege]'),
            after: field('[data-plan-after]'),
            afterRadio: field('[data-plan-after] input'),
            afterText: field('[data-plan-after-text]'),
            sameDay: field('[data-plan-same-day]'),
            onDate: field('[data-plan-on-date]'),
            date: field('[data-plan-date]'),
            pickRoom: field('[data-plan-pick-room]'),
            busy: field('[data-plan-busy]'),
            cultivar: field('[data-plan-cultivar]'),
            m2: field('[data-plan-m2]'),
            plants: field('[data-plan-plants]'),
        };
    }

    // As a person would: set it, then the events a browser sends
    function choose(el, value, eventName) {
        el.value = value;
        el.dispatchEvent(new Event(eventName || 'change', { bubbles: true }));
    }

    var f = planForm();
    check('With no room picked, the date waits for one', [f.date.disabled, f.pickRoom.hidden, f.after.hidden, f.sameDay.hidden], [true, false, true, true]);

    choose(f.room, '1');
    check('Picking a room with grows offers Straight after its last one, picked',
        [f.after.hidden, f.afterRadio.checked, f.afterText.textContent.indexOf('Straight after GR1 #2'), f.sameDay.hidden], [false, true, 0, false]);
    check('and the date is ready at the first day the room is free', [f.date.disabled, f.date.value, f.pickRoom.hidden], [false, '2027-07-02', true]);
    check('Straight after never clashes, so there is nothing to warn of', f.busy.hidden, true);

    choose(f.date, '2026-12-01', 'input');
    check('Picking a date goes in on that date', [f.onDate.checked, f.afterRadio.checked], [true, false]);
    check('A date while GR1 #1 is in names what is in the way, before any cultivars are picked',
        [f.busy.hidden, f.busy.textContent],
        [false, "Cultivar A (261117-CA) is in GR1 until the room reset on Thu 24 Dec, so this grow can't go in on Tue 1 Dec. The first day it can go in is Fri 25 Dec."]);

    choose(f.cultivar, '7');
    choose(f.m2, '10', 'input');
    check('Plants and their clones are two lines', Array.prototype.map.call(f.plants.children, function (s) { return s.textContent; }), ['90 plants', '108 clones']);
    choose(f.date, '2026-12-25', 'input');
    check('With a cultivar, a grow that would run into GR1 #2 says so (14 days vege, 63 flower, 3 reset)',
        f.busy.textContent, 'This grow would still be in GR1 on Mon 1 Mar 2027, when Cultivar B (270215-CB) and Cultivar C (270213-CC) go in. The first day it can go in is Fri 2 Jul 2027.');
    choose(f.vege, '0', 'input');
    check('With no vege its reset finishes the day GR1 #2 goes in, which fits', f.busy.hidden, true);
    choose(f.vege, '', 'input');

    choose(f.room, '2');
    check('A room with nothing in it has no Straight after', [f.after.hidden, f.sameDay.hidden, f.onDate.checked], [true, true, true]);
    check('and a date the person picked stays', f.date.value, '2026-12-25');
    check('GR2 is free then', f.busy.hidden, true);
    choose(f.room, '1');
    check('Back in GR1, On a date stays picked as the person chose it, and the warning is back',
        [f.onDate.checked, f.afterRadio.checked, f.date.value, f.busy.hidden], [true, false, '2026-12-25', false]);

    var g = planForm();
    choose(g.room, '2');
    check('A date nobody picked follows the room: GR2 is free today', [g.date.value, g.onDate.checked], ['2026-12-01', true]);
    choose(g.room, '1');
    check('and GR1 from the day after its last reset, Straight after picked', [g.date.value, g.afterRadio.checked], ['2027-07-02', true]);
    g.onDate.checked = true;
    g.onDate.dispatchEvent(new Event('change', { bubbles: true }));
    choose(g.room, '');
    check('Unpicking the room makes the date wait again', [g.date.disabled, g.pickRoom.hidden, g.after.hidden], [true, false, true]);
})();

/**
 * Dates in js/pistil.js, which must match src/Dates.php, and a room holding
 * one grow at a time, which must match Planner::sharing, firstFit and clash
 * (tests/php/test_planner.php checks the server with the same cases and
 * the same words).
 */

// --- Dates, the way the server writes them ---
check('A real date', [Pistil.isDate('2026-12-24'), Pistil.isDate('2028-02-29')], [true, true]);
check('Not dates', [Pistil.isDate('2026-02-29'), Pistil.isDate('2026-13-01'), Pistil.isDate('24/12/2026'), Pistil.isDate('')], [false, false, false, false]);
check('A day on, into the new year', Pistil.addDays('2026-12-31', 1), '2027-01-01');
check('A day on, over the end of daylight saving', Pistil.addDays('2026-04-04', 2), '2026-04-06');
check('Days back', Pistil.addDays('2026-03-01', -1), '2026-02-28');
check('Days between', [Pistil.diff('2026-12-01', '2027-04-06'), Pistil.diff('2027-04-06', '2026-12-01')], [126, -126]);
check('Short dates, with the year when it is not this one', [Pistil.shortDate('2026-12-24', '2026-12-01'), Pistil.shortDate('2027-07-02', '2026-12-01')], ['Thu 24 Dec', 'Fri 2 Jul 2027']);

// --- A room holds one grow at a time, from transplant to room reset ---
var gr1 = [
    { code: 'GR1 #1', start: '2026-09-10', end: '2026-12-24', cultivars: 'Cultivar A (261117-CA)', many: false },
    { code: 'GR1 #2', start: '2027-03-01', end: '2027-07-01', cultivars: 'Cultivar B (270215-CB) and Cultivar C (270213-CC)', many: true },
];
check('Going in while GR1 #1 is still in', Pistil.sharing(gr1, '2026-12-01', '2027-04-06').code, 'GR1 #1');
check('Going in on the day its reset finishes is fine', Pistil.sharing(gr1, '2026-12-24', '2027-02-28'), null);
check('and so is finishing the reset on the day the next goes in', Pistil.sharing(gr1, '2026-12-25', '2027-03-01'), null);
check('Still in when GR1 #2 goes in', Pistil.sharing(gr1, '2026-12-25', '2027-04-30').code, 'GR1 #2');
check('An empty room is free', Pistil.sharing([], '2026-12-01', '2027-04-06'), null);
check('A short grow fits between the two', Pistil.firstFit(gr1, '2026-12-01', 60), '2026-12-25');
check('A long one has to wait for GR1 #2', Pistil.firstFit(gr1, '2026-12-01', 126), '2027-07-02');
check('A free date is its own first fit', Pistil.firstFit(gr1, '2027-08-01', 126), '2027-08-01');
check('What it says when the room is taken',
    Pistil.clash(gr1, 'GR1', '2026-12-01', '2027-04-06', '2026-12-01'),
    "Cultivar A (261117-CA) is in GR1 until the room reset on Thu 24 Dec, so this grow can't go in on Tue 1 Dec. The first day it can go in is Fri 2 Jul 2027, after Cultivar B (270215-CB) and Cultivar C (270213-CC).");
check('What it says when the grow would run into the next one',
    Pistil.clash(gr1, 'GR1', '2026-12-25', '2027-04-30', '2026-12-01'),
    'This grow would still be in GR1 on Mon 1 Mar 2027, when Cultivar B (270215-CB) and Cultivar C (270213-CC) go in. The first day it can go in is Fri 2 Jul 2027.');
check('Nothing to say when it fits', Pistil.clash(gr1, 'GR1', '2026-12-25', '2027-03-01', '2026-12-01'), null);

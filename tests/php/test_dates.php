<?php

/**
 * Date maths and the ways dates are written (src/Dates.php). Checkpoint
 * dates are whole days, so daylight saving must never add or lose one.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Dates;

// --- Reading dates ---------------------------------------------------------
check('A real date', Dates::isDate('2026-11-30'), true);
check('29 February in a leap year', Dates::isDate('2028-02-29'), true);
check('29 February in another year', Dates::isDate('2027-02-29'), false);
check('Day 31 of a 30-day month', Dates::isDate('2026-11-31'), false);
check('Slashes are not a date', Dates::isDate('30/11/2026'), false);
check('Blank is not a date', Dates::isDate(''), false);
check('Time on the end is not a date', Dates::isDate('2026-11-30 09:00'), false);
checkThrows('Maths on a non-date throws', static fn () => Dates::addDays('soon', 1), InvalidArgumentException::class);

// --- Adding and counting days ----------------------------------------------
check('Add 63 days (9 weeks) to a flip', Dates::addDays('2026-12-11', 63), '2027-02-12');
check('Take 14 days off for clones', Dates::addDays('2026-12-01', -14), '2026-11-17');
check('Add nothing', Dates::addDays('2026-12-01', 0), '2026-12-01');
check('Across the end of February in a leap year', Dates::addDays('2028-02-28', 1), '2028-02-29');
check('Days between two dates', Dates::diff('2026-12-11', '2027-02-12'), 63);
check('Days back are negative', Dates::diff('2026-12-01', '2026-11-17'), -14);
check('Same day is 0', Dates::diff('2026-12-01', '2026-12-01'), 0);

// NZ daylight saving starts 27 Sep 2026 and ends 4 Apr 2027. Neither may
// make a day vanish or appear twice.
check('Across the start of daylight saving', Dates::addDays('2026-09-26', 2), '2026-09-28');
check('Across the end of daylight saving', Dates::addDays('2027-04-03', 2), '2027-04-05');
check('Counting across daylight saving', Dates::diff('2027-03-01', '2027-05-01'), 61);
foreach (['America/New_York', 'Europe/London', 'Pacific/Auckland', 'Australia/Lord_Howe'] as $zone) {
    date_default_timezone_set($zone);
    check("A year of days is 365 in $zone", Dates::diff('2026-06-01', '2027-06-01'), 365);
}
date_default_timezone_set('Pacific/Auckland');

// --- Writing dates ---------------------------------------------------------
check('Short date', Dates::short('2026-11-30'), 'Mon 30 Nov');
check('Long date (tables)', Dates::long('2026-11-30'), '30 Nov 2026');
check('Full date (headings)', Dates::full('2026-11-30'), 'Monday 30 November');
check('Short date in this year', Dates::shortWithYear('2026-12-25', '2026-11-30'), 'Fri 25 Dec');
check('Short date in another year has the year', Dates::shortWithYear('2027-02-12', '2026-11-30'), 'Fri 12 Feb 2027');

check('Due today', Dates::relative('2026-11-30', '2026-11-30'), 'Today');
check('Due tomorrow', Dates::relative('2026-12-01', '2026-11-30'), 'Tomorrow');
check('Due in 3 days', Dates::relative('2026-12-03', '2026-11-30'), 'In 3 days');
check('Due yesterday', Dates::relative('2026-11-29', '2026-11-30'), 'Yesterday');
check('Due 5 days ago', Dates::relative('2026-11-25', '2026-11-30'), '5 days ago');
check('One day', Dates::days(1), '1 day');
check('Two days', Dates::days(2), '2 days');
check('No days', Dates::days(0), '0 days');

finish();

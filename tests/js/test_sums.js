/**
 * The plan form's sums in js/pistil.js must match the server's
 * (Cultivars::plants, Input::number), and photos must shrink to the right
 * size (js/photos.js).
 */

// Reading numbers the way the server does (a comma works as the point)
check('A whole number', Pistil.number('10'), 10);
check('A decimal', Pistil.number('10.5'), 10.5);
check('A comma as the decimal point', Pistil.number('10,5'), 10.5);
check('Spaces around it', Pistil.number(' 7 '), 7);
check('Empty is nothing', Pistil.number(''), null);
check('Words are nothing', Pistil.number('lots'), null);
check('Exponents are nothing (the server refuses them too)', Pistil.number('1e3'), null);

// Plants: canopy times plants per m², rounded down
check('6 m² at 9 per m²', Pistil.plants(6, 9), 54);
check('2.5 m² at 9 per m² rounds down', Pistil.plants(2.5, 9), 22);
check('0.3 x 10 still counts 3', Pistil.plants(0.3, 10), 3);
check('12.5 m² at 4.5 per m²', Pistil.plants(12.5, 4.5), 56);
check('No canopy, no plants', Pistil.plants(0, 9), 0);
check('Nothing typed, no plants', Pistil.plants(null, 9), 0);

check('Numbers without trailing zeros', [Pistil.formatNumber(10), Pistil.formatNumber(10.5), Pistil.formatNumber(2.25)], ['10', '10.5', '2.25']);
check('One plant, two plants', [Pistil.plural(1, 'plant', 'plants'), Pistil.plural(54, 'plant', 'plants')], ['1 plant', '54 plants']);
check('Weeks of flower', [Pistil.weeks(63), Pistil.weeks(60), Pistil.weeks(7)], ['63 days is 9 weeks', '60 days is 8.6 weeks', '7 days is 1 week']);

// Photos shrink to 1920 on the long side, and never grow
check('A 12 MP landscape photo', Pistil.fit(4032, 3024, 1920), { width: 1920, height: 1440 });
check('A 12 MP portrait photo', Pistil.fit(3024, 4032, 1920), { width: 1440, height: 1920 });
check('A small photo stays its size', Pistil.fit(800, 600, 1920), { width: 800, height: 600 });
check('A thumbnail', Pistil.fit(4032, 3024, 480), { width: 480, height: 360 });
check('A very thin photo keeps at least a pixel', Pistil.fit(4000, 1, 480), { width: 480, height: 1 });

// --- Photos that don't fit through a proxy ---
check('Photos are drawn 1920 pixels on the long side first, at 0.9, as GRACe Portal does', Pistil.photoSteps[0], [1920, 0.9]);
check('then lose quality in 0.05s before pixels', Pistil.photoSteps.slice(0, 5).map(function (s) { return s[1]; }), [0.9, 0.85, 0.8, 0.75, 0.7]);
check('and never go under 800 pixels', Math.min.apply(null, Pistil.photoSteps.map(function (s) { return s[0]; })), 800);
check('A photo too big for a proxy says so', Pistil.uploadTrouble(413, 'Request Entity Too Large'),
    'The photo was too big for something between your phone and PISTIL, which answered 413 (Request Entity Too Large). If Home Assistant sits behind a proxy, raise its upload limit.');
check('Any other answer is named too', Pistil.uploadTrouble(502, 'Bad Gateway'), "The photo didn't reach PISTIL. Something on the way answered 502 (Bad Gateway). Try again.");
check('even without its words', Pistil.uploadTrouble(500, ''), "The photo didn't reach PISTIL. Something on the way answered 500. Try again.");

// --- The same sums as the server (Planner::shares, Cultivars::clones) ---
check('Shares go in tenths and never add up to more than the room', [Pistil.shares(19, 3), Pistil.shares(9.25, 2), Pistil.shares(0, 2)], [[6.4, 6.3, 6.3], [4.6, 4.6], [0, 0]]);
check('One cultivar left empty fills the whole room', Pistil.shares(12, 1), [12]);
check('90 plants and 20% more is 108 clones', Pistil.clones(90, 20), 108);
check('A part clone rounds up', Pistil.clones(32, 20), 39);
check('With no extra it is just the plants', Pistil.clones(54, 0), 54);

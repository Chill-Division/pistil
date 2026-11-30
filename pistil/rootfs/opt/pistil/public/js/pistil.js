/**
 * pistil.js: what every page shares.
 *
 * - The light and dark switch (js/theme.js applies the saved theme first)
 * - Toast messages, and a confirm pop-up for forms with data-confirm
 * - Forms are sent once, and only once Home Assistant's ingress session is
 *   alive (a phone that slept for 15 minutes otherwise gets "401:
 *   Unauthorized" and loses the form)
 * - The plan form's live plant counts and canopy bar, and its start date
 *   following the room picked
 * - The room form's entity filter, Copy buttons, and the big photo view
 *
 * Everything works without it, just less smoothly. The pure sums sit on
 * window.Pistil so tests/js can check them, and so does the plan form's
 * set-up (Pistil.setUpPlan), which tests/js tries on a form of its own.
 *
 * Every address is relative ('?p=health'), because Home Assistant shows
 * PISTIL under a deep ingress path.
 */
(function () {
    'use strict';

    var Pistil = window.Pistil = window.Pistil || {};

    // --- Sums (tested in tests/js) ---------------------------------------------

    /** A number from a form field, with a comma allowed as the decimal point. */
    Pistil.number = function (text) {
        var value = String(text === undefined || text === null ? '' : text).trim().replace(',', '.');
        if (!/^-?(\d+(\.\d*)?|\.\d+)$/.test(value)) {
            return null;
        }
        return parseFloat(value);
    };

    /** Plants for some canopy, rounded down (the same sum as Cultivars::plants). */
    Pistil.plants = function (m2, perM2) {
        if (m2 === null || perM2 === null || m2 <= 0 || perM2 <= 0) {
            return 0;
        }
        return Math.floor(m2 * perM2 + 1e-9);
    };

    /** "10" for 10, "10.5" for 10.5 */
    Pistil.formatNumber = function (value) {
        return String(Math.round(value * 100) / 100);
    };

    /**
     * The clones to take for some plants, with a percentage more for any
     * that don't make it, rounded up (the same sum as Cultivars::clones).
     */
    Pistil.clones = function (plants, extraPct) {
        return Math.floor((plants * (100 + extraPct) + 99) / 100);
    };

    /**
     * Split what's left of a room evenly, in tenths of a square metre, never
     * more than there is (the same sum as Planner::shares). 19 between 3 is
     * 6.4, 6.3 and 6.3.
     */
    Pistil.shares = function (left, count) {
        var tenths = Math.max(0, Math.floor(left * 10 + 1e-6));
        var each = Math.floor(tenths / count);
        var over = tenths % count;
        var shares = [];
        for (var n = 0; n < count; n++) {
            shares.push((each + (n < over ? 1 : 0)) / 10);
        }
        return shares;
    };

    /** "1 plant", "54 plants" */
    Pistil.plural = function (count, one, many) {
        return count + ' ' + (count === 1 ? one : many);
    };

    /** "63 days is 9 weeks", "60 days is 8.6 weeks" */
    Pistil.weeks = function (days) {
        var weeks = Math.round(days / 7 * 10) / 10;
        return days + ' days is ' + weeks + (weeks === 1 ? ' week' : ' weeks');
    };

    // --- Dates as src/Dates.php does them: Y-m-d, counted in UTC, where daylight
    // saving can't lose or add a day ----------------------------------------------

    var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    function utc(date) {
        return new Date(date + 'T00:00:00Z');
    }

    /** Is it a real date written as Y-m-d? */
    Pistil.isDate = function (value) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value))) {
            return false;
        }
        var day = utc(value);
        return !isNaN(day.getTime()) && day.toISOString().slice(0, 10) === value;
    };

    /** A date moved by some days, back when negative (Dates::addDays). */
    Pistil.addDays = function (date, days) {
        var day = utc(date);
        day.setUTCDate(day.getUTCDate() + days);
        return day.toISOString().slice(0, 10);
    };

    /** Days from one date to another, more than 0 when the second is later (Dates::diff). */
    Pistil.diff = function (from, to) {
        return Math.round((utc(to).getTime() - utc(from).getTime()) / 86400000);
    };

    /** "Mon 30 Nov", with the year when it isn't today's (Dates::shortWithYear). */
    Pistil.shortDate = function (date, today) {
        var day = utc(date);
        var text = DAYS[day.getUTCDay()] + ' ' + day.getUTCDate() + ' ' + MONTHS[day.getUTCMonth()];
        return date.slice(0, 4) === String(today).slice(0, 4) ? text : text + ' ' + date.slice(0, 4);
    };

    // --- A room holds one grow at a time, from transplant to room reset. The same
    // as Planner::sharing, firstFit and clash, which refuse what this warns of. ---

    /** The grow that one from a transplant to a room reset would share the room with, or null. */
    Pistil.sharing = function (busy, from, to) {
        for (var i = 0; i < busy.length; i++) {
            if (from < busy[i].end && busy[i].start < to) {
                return busy[i];
            }
        }
        return null;
    };

    /** The first day from a date that a grow some days long has the room to itself. */
    Pistil.firstFit = function (busy, from, days) {
        var tries = [from];
        busy.forEach(function (span) {
            var next = Pistil.addDays(span.end, 1);
            tries.push(next > from ? next : from);
        });
        tries.sort();
        for (var i = 0; i < tries.length; i++) {
            if (Pistil.sharing(busy, tries[i], Pistil.addDays(tries[i], Math.max(1, days))) === null) {
                return tries[i];
            }
        }
        return from;
    };

    /**
     * Why a grow can't go in then, naming the cultivars in the way, and the
     * first day it can (after what, when that's a later grow), or null when
     * the room's free. Each grow's cultivars come from the server.
     */
    Pistil.clash = function (busy, roomName, from, to, today) {
        var span = Pistil.sharing(busy, from, to);
        if (span === null) {
            return null;
        }
        var fitDay = Pistil.firstFit(busy, from, Pistil.diff(from, to));
        var follows = '';
        busy.forEach(function (before) {
            if (Pistil.addDays(before.end, 1) === fitDay) {
                follows = before.code === span.code ? '' : ', after ' + before.cultivars;
            }
        });
        var fit = ' The first day it can go in is ' + Pistil.shortDate(fitDay, today) + follows + '.';
        if (span.start <= from) {
            return span.cultivars + (span.many ? ' are' : ' is') + ' in ' + roomName + ' until the room reset on '
                + Pistil.shortDate(span.end, today) + ", so this grow can't go in on " + Pistil.shortDate(from, today) + '.' + fit;
        }
        return 'This grow would still be in ' + roomName + ' on ' + Pistil.shortDate(span.start, today)
            + ', when ' + span.cultivars + (span.many ? ' go' : ' goes') + ' in.' + fit;
    };

    // --- Toasts ------------------------------------------------------------------

    function showToast(message, type, duration) {
        var container = document.getElementById('toastContainer');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toastContainer';
            document.body.appendChild(container);
        }
        var toast = document.createElement('div');
        toast.className = 'toast toast--' + (type || 'info');
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.textContent = message;
        container.appendChild(toast);
        requestAnimationFrame(function () { toast.classList.add('toast--visible'); });
        setTimeout(function () {
            toast.classList.remove('toast--visible');
            setTimeout(function () { toast.remove(); }, 400);
        }, duration || 4500);
        return toast;
    }
    Pistil.toast = showToast;

    // --- Home Assistant's ingress session -----------------------------------------

    function sleep(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    /**
     * Wait until Home Assistant lets requests through to PISTIL again. Its
     * ingress session lapses after 15 minutes with the page asleep, and HA
     * renews it within about a minute of waking. Until then every request
     * gets a 401, so a form sent then would be lost.
     */
    Pistil.whenConnected = async function () {
        var told = null;
        for (var i = 0; i < 40; i++) {
            try {
                var response = await fetch('?p=health', { cache: 'no-store', credentials: 'same-origin' });
                if (response.ok) {
                    if (told) {
                        told.remove();
                    }
                    return true;
                }
            } catch (e) {
                // Offline for a moment: try again
            }
            if (!told) {
                told = showToast('Reconnecting to Home Assistant, one moment.', 'info', 120000);
            }
            await sleep(2000);
        }
        if (told) {
            told.remove();
        }
        showToast("Couldn't reach Home Assistant. Check the connection and try again.", 'error');
        return false;
    };

    // --- Confirm pop-up --------------------------------------------------------------

    function confirmAction(title, message, confirmLabel) {
        if (typeof HTMLDialogElement !== 'function') {
            return Promise.resolve(window.confirm(title + '\n\n' + message));
        }
        return new Promise(function (resolve) {
            var dialog = document.getElementById('confirmDialog');
            if (!dialog) {
                dialog = document.createElement('dialog');
                dialog.id = 'confirmDialog';
                dialog.className = 'p-modal';
                dialog.setAttribute('aria-labelledby', 'confirmTitle');
                dialog.innerHTML = '<article><h3 id="confirmTitle"></h3><p id="confirmMessage"></p>'
                    + '<footer><button type="button" class="btn-outline" data-cancel>Keep it</button>'
                    + '<button type="button" class="btn-danger" data-ok></button></footer></article>';
                document.body.appendChild(dialog);
            }
            dialog.querySelector('#confirmTitle').textContent = title;
            dialog.querySelector('#confirmMessage').textContent = message;
            var ok = dialog.querySelector('[data-ok]');
            var cancel = dialog.querySelector('[data-cancel]');
            ok.textContent = confirmLabel;
            var finish = function (answer) {
                ok.removeEventListener('click', onOk);
                cancel.removeEventListener('click', onCancel);
                dialog.removeEventListener('cancel', onCancel);
                if (dialog.open) {
                    dialog.close();
                }
                resolve(answer);
            };
            var onOk = function () { finish(true); };
            var onCancel = function (event) {
                if (event) {
                    event.preventDefault();
                }
                finish(false);
            };
            ok.addEventListener('click', onOk);
            cancel.addEventListener('click', onCancel);
            dialog.addEventListener('cancel', onCancel);
            dialog.showModal();
            cancel.focus();
        });
    }

    // --- Sending forms ----------------------------------------------------------------

    /** Send a form for real, keeping which button was pressed (name="go" and so on). */
    function sendForm(form, submitter) {
        form.dataset.ready = '1';
        if (submitter && submitter.name) {
            var keep = document.createElement('input');
            keep.type = 'hidden';
            keep.name = submitter.name;
            keep.value = submitter.value;
            form.appendChild(keep);
        }
        HTMLFormElement.prototype.submit.call(form);
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post' || form.dataset.ready) {
            return;
        }
        event.preventDefault();
        if (form.dataset.busy) {
            return; // already on its way: a second tap does nothing
        }
        var submitter = event.submitter || null;
        var go = async function () {
            if (form.dataset.confirm) {
                var yes = await confirmAction(form.dataset.confirmTitle || 'Are you sure?', form.dataset.confirm, form.dataset.confirmButton || 'OK');
                if (!yes) {
                    return;
                }
            }
            form.dataset.busy = '1';
            form.querySelectorAll('button').forEach(function (button) { button.setAttribute('aria-busy', 'true'); });
            if (await Pistil.whenConnected()) {
                sendForm(form, submitter);
            } else {
                delete form.dataset.busy;
                form.querySelectorAll('button').forEach(function (button) { button.removeAttribute('aria-busy'); });
            }
        };
        go();
    });

    // Back and forward can bring a page back from the cache as it was left:
    // with the menu open, or a form still marked as sending
    window.addEventListener('pageshow', function () {
        var toggle = document.getElementById('nav-toggle');
        if (toggle) {
            toggle.checked = false;
        }
        document.querySelectorAll('form[data-busy], form[data-ready]').forEach(function (form) {
            delete form.dataset.busy;
            delete form.dataset.ready;
        });
        document.querySelectorAll('button[aria-busy]').forEach(function (button) { button.removeAttribute('aria-busy'); });
    });

    // --- The plan form ----------------------------------------------------------------

    /**
     * The plan form's "Into the room", following the room picked. The date
     * waits for a room and then starts at its first free day, a room with a
     * grow to follow goes Straight after it, and a date when the room's
     * taken says so. What the person chose (a date, or On a date over
     * Straight after) stays when they pick another room. Gives back the
     * check, which the form's update calls with its vege and flower days.
     */
    function setUpStart(form, room) {
        var after = form.querySelector('[data-plan-after]');
        var sameDay = form.querySelector('[data-plan-same-day]');
        var onDate = form.querySelector('[data-plan-on-date]');
        var date = form.querySelector('[data-plan-date]');
        var pickRoom = form.querySelector('[data-plan-pick-room]');
        var note = form.querySelector('[data-plan-busy]');
        var today = form.getAttribute('data-today') || '';
        if (!room || !after || !sameDay || !onDate || !date) {
            return function () {};
        }
        var afterRadio = after.querySelector('input');
        var picked = function () {
            return room.value !== '' ? room.selectedOptions[0] : null;
        };
        var option = picked();
        var dateChosen = option !== null && date.value !== '' && date.value !== option.getAttribute('data-next-free');
        var startChosen = after.hidden ? null : (onDate.checked ? 'date' : 'after');

        var show = function (roomChanged) {
            option = picked();
            var afterText = option ? option.getAttribute('data-after') || '' : '';
            date.disabled = option === null;
            if (pickRoom) {
                pickRoom.hidden = option !== null;
            }
            after.hidden = afterText === '';
            sameDay.hidden = afterText === '';
            if (afterText !== '') {
                after.querySelector('[data-plan-after-text]').textContent = afterText;
                sameDay.querySelector('[data-plan-same-day-text]').textContent = option.getAttribute('data-same-day') || '';
            }
            if (!roomChanged) {
                return;
            }
            if (option !== null && !dateChosen) {
                date.value = option.getAttribute('data-next-free') || '';
            }
            if (afterText === '' || startChosen === 'date') {
                onDate.checked = true;
            } else {
                afterRadio.checked = true;
            }
        };
        room.addEventListener('change', function () { show(true); });
        afterRadio.addEventListener('change', function () { startChosen = 'after'; });
        onDate.addEventListener('change', function () { startChosen = 'date'; });
        // Picking a date means going in on it
        var choseDate = function () {
            dateChosen = true;
            startChosen = 'date';
            onDate.checked = true;
        };
        date.addEventListener('input', choseDate);
        date.addEventListener('change', choseDate);
        show(false);

        return function (vegeDays, flowerDays) {
            if (!note) {
                return;
            }
            var message = null;
            if (option !== null && onDate.checked && Pistil.isDate(date.value)) {
                var busy = [];
                try {
                    busy = JSON.parse(option.getAttribute('data-busy') || '[]');
                } catch (e) {
                    busy = [];
                }
                // Transplant to room reset, or just the day it goes in until a cultivar's picked
                var days = flowerDays === null ? 1 : vegeDays + flowerDays + (parseInt(option.getAttribute('data-reset-days'), 10) || 0);
                message = Pistil.clash(busy, option.getAttribute('data-name') || '', date.value, Pistil.addDays(date.value, days), today);
            }
            note.textContent = message || '';
            note.hidden = message === null;
        };
    }

    function setUpPlan(form) {
        var room = form.querySelector('[data-plan-room]');
        var vege = form.querySelector('[data-plan-vege]');
        var split = form.querySelector('[data-plan-split]');
        var total = form.querySelector('[data-plan-total]');
        var rows = Array.prototype.slice.call(form.querySelectorAll('[data-plan-row]'));
        var checkStart = setUpStart(form, room);

        var update = function () {
            var option = room && room.selectedOptions[0];
            var canopy = option ? Pistil.number(option.getAttribute('data-canopy')) : null;
            var used = 0;
            var plants = 0;
            var clones = 0;
            var longestVege = null;
            var longestFlower = null;
            var parts = [];
            // Cultivars with no m² share what the others leave of the room
            // (Planner::draft does the same), shown in their empty boxes
            var given = 0;
            var fillers = [];
            rows.forEach(function (row) {
                var m2Field = row.querySelector('[data-plan-m2]');
                if (!row.querySelector('[data-plan-cultivar]').value) {
                    m2Field.placeholder = '';
                } else if (m2Field.value.trim() === '') {
                    fillers.push(row);
                } else {
                    given += Pistil.number(m2Field.value) || 0;
                }
            });
            var shares = fillers.length > 0 && canopy !== null ? Pistil.shares(canopy - given, fillers.length) : [];
            fillers.forEach(function (row, n) {
                row.querySelector('[data-plan-m2]').placeholder = shares.length > 0 ? Pistil.formatNumber(shares[n]) : '';
            });
            rows.forEach(function (row) {
                var select = row.querySelector('[data-plan-cultivar]');
                var m2Field = row.querySelector('[data-plan-m2]');
                var perField = row.querySelector('[data-plan-per-m2]');
                var out = row.querySelector('[data-plan-plants]');
                var picked = select.selectedOptions[0];
                if (!select.value) {
                    out.textContent = '';
                    perField.placeholder = '';
                    return;
                }
                perField.placeholder = picked.getAttribute('data-per-m2');
                var vegeDays = parseInt(picked.getAttribute('data-vege'), 10);
                longestVege = longestVege === null ? vegeDays : Math.max(longestVege, vegeDays);
                var flowerDays = parseInt(picked.getAttribute('data-flower'), 10) || 0;
                longestFlower = longestFlower === null ? flowerDays : Math.max(longestFlower, flowerDays);
                var fill = fillers.indexOf(row);
                var m2 = fill === -1 ? Pistil.number(m2Field.value) : (shares.length > 0 ? shares[fill] : null);
                var per = Pistil.number(perField.value === '' ? perField.placeholder : perField.value);
                var count = Pistil.plants(m2, per);
                var cloneCount = Pistil.clones(count, parseInt(picked.getAttribute('data-extra-clones'), 10) || 0);
                // Plants over clones (side by side on tablets and phones)
                out.textContent = '';
                if (m2) {
                    [Pistil.plural(count, 'plant', 'plants'), Pistil.plural(cloneCount, 'clone', 'clones')].forEach(function (text) {
                        var line = document.createElement('span');
                        line.textContent = text;
                        out.appendChild(line);
                    });
                }
                if (m2 && m2 > 0) {
                    used += m2;
                    plants += count;
                    clones += cloneCount;
                    parts.push({ name: picked.textContent, m2: m2, plants: count });
                }
            });
            if (vege) {
                vege.placeholder = longestVege === null ? 'From the cultivars' : 'From the cultivars (' + longestVege + ')';
            }
            // Vege as typed (when it's a whole number), or the longest of the cultivars
            var vegeTyped = vege ? vege.value.trim() : '';
            checkStart(/^\d+$/.test(vegeTyped) ? parseInt(vegeTyped, 10) : (longestVege || 0), longestFlower);
            if (!split) {
                return;
            }
            split.innerHTML = '';
            split.hidden = parts.length === 0;
            // A slice under about a sixth of the bar is too thin for words
            var whole = Math.max(canopy || 0, used);
            var narrow = function (m2) { return whole > 0 && m2 / whole < 0.16; };
            parts.forEach(function (part, i) {
                var seg = document.createElement('div');
                seg.className = 'split-seg seg-' + (i % 4) + (narrow(part.m2) ? ' is-narrow' : '');
                seg.title = part.name + ' ' + Pistil.formatNumber(part.m2) + ' m² with ' + Pistil.plural(part.plants, 'plant', 'plants');
                seg.style.flexGrow = String(part.m2);
                var name = document.createElement('strong');
                name.textContent = part.name;
                var detail = document.createElement('span');
                detail.textContent = Pistil.formatNumber(part.m2) + ' m² · ' + Pistil.plural(part.plants, 'plant', 'plants');
                seg.appendChild(name);
                seg.appendChild(detail);
                split.appendChild(seg);
            });
            if (canopy !== null && canopy - used > 0.0001 && parts.length > 0) {
                var spare = document.createElement('div');
                spare.className = 'split-seg seg-spare' + (narrow(canopy - used) ? ' is-narrow' : '');
                spare.style.flexGrow = String(canopy - used);
                spare.title = Pistil.formatNumber(canopy - used) + ' m² spare';
                var spareText = document.createElement('span');
                spareText.textContent = spare.title;
                spare.appendChild(spareText);
                split.appendChild(spare);
            }
            if (total) {
                var over = canopy !== null && used > canopy + 0.0001;
                total.textContent = parts.length === 0 ? '' : Pistil.plural(plants, 'plant', 'plants') + ' on ' + Pistil.formatNumber(used) + (canopy !== null ? ' of ' + Pistil.formatNumber(canopy) : '') + ' m², from ' + Pistil.plural(clones, 'clone', 'clones') + (over ? '. That is more canopy than the room has.' : '.');
                total.classList.toggle('is-late', over);
            }
        };
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    }

    Pistil.setUpPlan = setUpPlan;

    // --- The big photo view -------------------------------------------------------------

    function setUpLightbox() {
        if (typeof HTMLDialogElement !== 'function') {
            return;
        }
        var dialog = null;
        var links = [];
        var index = 0;
        var show = function (i) {
            index = (i + links.length) % links.length;
            var link = links[index];
            dialog.querySelector('img').src = link.getAttribute('href');
            dialog.querySelector('img').alt = link.querySelector('img') ? link.querySelector('img').alt : '';
            dialog.querySelector('[data-caption]').textContent = link.getAttribute('data-caption') || '';
            dialog.querySelectorAll('[data-prev], [data-next]').forEach(function (b) { b.hidden = links.length < 2; });
        };
        document.addEventListener('click', function (event) {
            var link = event.target.closest ? event.target.closest('a[data-lightbox]') : null;
            if (!link || event.metaKey || event.ctrlKey) {
                return;
            }
            event.preventDefault();
            if (!dialog) {
                dialog = document.createElement('dialog');
                dialog.className = 'lightbox';
                dialog.innerHTML = '<article><img alt=""><footer><button type="button" data-prev aria-label="Previous photo">&lsaquo;</button>'
                    + '<span data-caption></span><button type="button" data-next aria-label="Next photo">&rsaquo;</button>'
                    + '<button type="button" data-close>Close</button></footer></article>';
                document.body.appendChild(dialog);
                dialog.querySelector('[data-close]').addEventListener('click', function () { dialog.close(); });
                dialog.querySelector('[data-prev]').addEventListener('click', function () { show(index - 1); });
                dialog.querySelector('[data-next]').addEventListener('click', function () { show(index + 1); });
                dialog.addEventListener('click', function (e) {
                    if (e.target === dialog) {
                        dialog.close();
                    }
                });
                dialog.addEventListener('keydown', function (e) {
                    if (e.key === 'ArrowLeft') {
                        show(index - 1);
                    } else if (e.key === 'ArrowRight') {
                        show(index + 1);
                    }
                });
                var startX = null;
                dialog.addEventListener('touchstart', function (e) { startX = e.touches[0].clientX; }, { passive: true });
                dialog.addEventListener('touchend', function (e) {
                    if (startX === null) {
                        return;
                    }
                    var moved = e.changedTouches[0].clientX - startX;
                    if (Math.abs(moved) > 50) {
                        show(index + (moved < 0 ? 1 : -1));
                    }
                    startX = null;
                });
            }
            links = Array.prototype.slice.call(document.querySelectorAll('a[data-lightbox]'));
            show(links.indexOf(link));
            dialog.showModal();
        });
    }

    // --- Start ---------------------------------------------------------------------------

    document.addEventListener('DOMContentLoaded', function () {
        var themeButton = document.getElementById('theme-toggle');
        if (themeButton) {
            themeButton.addEventListener('click', function () {
                var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                document.documentElement.setAttribute('data-theme', next);
                try {
                    localStorage.setItem('pistil-theme', next);
                } catch (e) {
                    // Private browsing: it still switches for this page
                }
            });
        }

        document.querySelectorAll('[data-back]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                if (window.history.length > 1) {
                    event.preventDefault();
                    window.history.back();
                }
            });
        });

        document.querySelectorAll('[data-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                var text = document.getElementById(button.getAttribute('data-copy')).textContent;
                var done = function () { showToast('Copied. Paste it into a Manual card.'); };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done);
                    return;
                }
                // Plain http:// pages have no clipboard API: copy the old way
                var area = document.createElement('textarea');
                area.value = text;
                document.body.appendChild(area);
                area.select();
                try {
                    document.execCommand('copy');
                    done();
                } catch (e) {
                    showToast('Select the text and copy it.', 'error');
                }
                area.remove();
            });
        });

        document.querySelectorAll('[data-filter-for]').forEach(function (box) {
            var list = document.getElementById(box.getAttribute('data-filter-for'));
            box.addEventListener('input', function () {
                var words = box.value.toLowerCase().split(/\s+/).filter(Boolean);
                list.querySelectorAll('.entity-option').forEach(function (option) {
                    var text = option.textContent.toLowerCase();
                    var checked = option.querySelector('input').checked;
                    option.hidden = !checked && !words.every(function (w) { return text.indexOf(w) !== -1; });
                });
            });
        });

        document.querySelectorAll('[data-plan-form]').forEach(setUpPlan);

        // What's new after an update (src/WhatsNew.php): open it, fold long
        // notes behind Show more, and however it's closed (Got it, Escape,
        // tapping outside), it counts as seen for everyone here
        var whatsNew = document.querySelector('[data-whats-new]');
        if (whatsNew && typeof whatsNew.showModal === 'function') {
            var notes = whatsNew.querySelector('[data-whats-new-notes]');
            var more = whatsNew.querySelector('[data-whats-new-more]');
            whatsNew.addEventListener('close', function () {
                var body = new FormData();
                var meta = document.querySelector('meta[name="pistil-token"]');
                body.append('_token', meta ? meta.content : '');
                body.append('version', whatsNew.getAttribute('data-version'));
                fetch('?p=whats-new-seen', {
                    method: 'POST',
                    body: body,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Pistil-Fetch': '1' },
                }).catch(function () { /* not saved: it shows again next time */ });
                whatsNew.remove();
            });
            whatsNew.querySelector('[data-whats-new-close]').addEventListener('click', function () { whatsNew.close(); });
            whatsNew.addEventListener('click', function (event) {
                if (event.target === whatsNew) {
                    whatsNew.close(); // tapped outside
                }
            });
            more.addEventListener('click', function () {
                notes.classList.remove('is-folded');
                notes.classList.add('is-open');
                more.hidden = true;
            });
            whatsNew.showModal();
            if (notes.scrollHeight > notes.clientHeight + 8) {
                notes.classList.add('is-folded');
                more.hidden = false;
            }
        }

        // The dashboard card's looks (Settings): show only the chosen one's card
        var looks = document.querySelectorAll('[data-card-look]');
        var showLook = function () {
            var chosen = document.querySelector('[data-card-look]:checked');
            document.querySelectorAll('[data-card-block]').forEach(function (block) {
                block.hidden = chosen !== null && block.getAttribute('data-card-block') !== chosen.value;
            });
        };
        looks.forEach(function (radio) { radio.addEventListener('change', showLook); });
        if (looks.length > 0) {
            showLook();
        }

        document.querySelectorAll('[data-weeks]').forEach(function (field) {
            var out = field.parentElement.querySelector('[data-weeks-out]');
            var update = function () {
                var days = parseInt(field.value, 10);
                if (out && days > 0) {
                    out.textContent = 'From the flip to harvest. ' + Pistil.weeks(days) + '.';
                }
            };
            field.addEventListener('input', update);
            update();
        });

        setUpLightbox();
    });
})();

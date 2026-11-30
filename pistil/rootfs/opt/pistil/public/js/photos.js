/**
 * photos.js: adding photos from any Add photo button.
 *
 * The phone does the work, so a Raspberry Pi doesn't have to:
 * 1. Read when the photo was taken from its EXIF data
 * 2. Draw it 1920 pixels on the long side (and a 480 pixel thumbnail),
 *    the right way up, as JPEG. Drawing it drops everything else the file
 *    carried, location included. The two go in one upload, which has to
 *    stay under 1 MB, as many proxies in front of Home Assistant turn away
 *    anything bigger (nginx's own limit). So, as GRACe Portal does, the
 *    quality steps down from 0.9 in 0.05s, then the pixels by about a fifth
 *    at a time (never under 800), until it fits.
 * 3. Send both to PISTIL, waiting for Home Assistant if its ingress session
 *    lapsed while the phone slept. If something on the way turns the photo
 *    away, say what answered, and tell PISTIL's log.
 *
 * Under 1 MB is quick over the facility Wi-Fi, and keeps backups small. The
 * pure parts sit on window.Pistil for tests/js.
 */
(function () {
    'use strict';

    var Pistil = window.Pistil = window.Pistil || {};

    var FULL = 1920;
    var THUMB = 480;
    /**
     * The most one upload carries, photo and thumbnail together: 1 MB (as
     * nginx counts it, 1024 x 1024 bytes) less room for the form's other
     * fields and the upload's own wrapping.
     */
    var MAX_UPLOAD = 1024 * 1024 - 24 * 1024;
    /** What to try, in order, until the photo fits: [long side, JPEG quality]. */
    Pistil.photoSteps = [
        [FULL, 0.9], [FULL, 0.85], [FULL, 0.8], [FULL, 0.75], [FULL, 0.7],
        [1536, 0.75], [1228, 0.75], [983, 0.7], [800, 0.7], [800, 0.55],
    ];

    /** What to tell someone when the photo didn't reach PISTIL, from the answer that came back instead. */
    Pistil.uploadTrouble = function (status, statusText) {
        var answered = String(status) + (statusText ? ' (' + statusText + ')' : '');
        if (status === 413) {
            return 'The photo was too big for something between your phone and PISTIL, which answered ' + answered + '. If Home Assistant sits behind a proxy, raise its upload limit.';
        }
        return "The photo didn't reach PISTIL. Something on the way answered " + answered + '. Try again.';
    };

    /** The size to draw a photo at: its own, or shrunk to fit $max on the long side. */
    Pistil.fit = function (width, height, max) {
        if (width <= max && height <= max) {
            return { width: width, height: height };
        }
        var scale = max / Math.max(width, height);
        return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
    };

    /**
     * When a JPEG says it was taken (EXIF DateTimeOriginal, or DateTime), as
     * '2026-12-19T14:32:05' in the camera's own time. Null if it doesn't say.
     *
     * @param {ArrayBuffer} buffer the start of the file (the EXIF block sits near the start)
     */
    Pistil.exifDate = function (buffer) {
        try {
            var view = new DataView(buffer);
            if (view.getUint16(0) !== 0xFFD8) {
                return null;
            }
            var offset = 2;
            while (offset + 4 <= view.byteLength) {
                var marker = view.getUint16(offset);
                if ((marker & 0xFF00) !== 0xFF00 || marker === 0xFFDA) {
                    return null; // not a marker, or the picture itself has started
                }
                var size = view.getUint16(offset + 2);
                if (marker === 0xFFE1 && view.getUint32(offset + 4) === 0x45786966) { // "Exif"
                    return readTiff(view, offset + 10);
                }
                offset += 2 + size;
            }
        } catch (e) {
            // Cut short or damaged: no date
        }
        return null;
    };

    function readTiff(view, start) {
        var little = view.getUint16(start) === 0x4949;
        var u16 = function (at) { return view.getUint16(start + at, little); };
        var u32 = function (at) { return view.getUint32(start + at, little); };
        if (u16(2) !== 42) {
            return null;
        }
        var text = function (entry) {
            var count = u32(entry + 4);
            var at = count > 4 ? u32(entry + 8) : entry + 8;
            var out = '';
            for (var i = 0; i < count - 1; i++) {
                out += String.fromCharCode(view.getUint8(start + at + i));
            }
            return out;
        };
        var entries = function (ifd, wanted) {
            var found = {};
            var count = u16(ifd);
            for (var i = 0; i < count; i++) {
                var entry = ifd + 2 + i * 12;
                var tag = u16(entry);
                if (wanted.indexOf(tag) !== -1) {
                    found[tag] = entry;
                }
            }
            return found;
        };
        var ifd0 = entries(u32(4), [0x8769, 0x0132]);
        var date = null;
        if (ifd0[0x8769] !== undefined) {
            var exif = entries(u32(ifd0[0x8769] + 8), [0x9003]);
            if (exif[0x9003] !== undefined) {
                date = text(exif[0x9003]);
            }
        }
        if (date === null && ifd0[0x0132] !== undefined) {
            date = text(ifd0[0x0132]);
        }
        var m = date && /^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/.exec(date);
        if (!m || m[1] === '0000') {
            return null;
        }
        return m[1] + '-' + m[2] + '-' + m[3] + 'T' + m[4] + ':' + m[5] + ':' + m[6];
    }

    function sleep(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    /** Draw an image into a JPEG no bigger than $max on its long side. */
    function shrink(image, max, quality) {
        var size = Pistil.fit(image.naturalWidth, image.naturalHeight, max);
        var canvas = document.createElement('canvas');
        canvas.width = size.width;
        canvas.height = size.height;
        var context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(image, 0, 0, size.width, size.height);
        return new Promise(function (resolve, reject) {
            canvas.toBlob(function (blob) {
                if (blob) {
                    resolve(blob);
                } else {
                    reject(new Error('shrink'));
                }
            }, 'image/jpeg', quality);
        });
    }

    /** Load a photo the right way up (browsers turn it by its EXIF orientation). */
    function load(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var image = new Image();
            image.onload = function () { resolve({ image: image, done: function () { URL.revokeObjectURL(url); } }); };
            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error("PISTIL can't read that photo. Take it with the camera, or save it as a JPEG first."));
            };
            image.src = url;
        });
    }

    function token() {
        var field = document.querySelector('input[name="_token"]');
        var meta = document.querySelector('meta[name="pistil-token"]');
        return meta ? meta.content : (field ? field.value : '');
    }

    /** The photo as a JPEG that fits in $room bytes: full size first, then less quality, then fewer pixels. */
    async function fitted(image, room) {
        var blob = null;
        for (var i = 0; i < Pistil.photoSteps.length; i++) {
            blob = await shrink(image, Pistil.photoSteps[i][0], Pistil.photoSteps[i][1]);
            if (blob.size <= room) {
                break;
            }
        }
        return blob;
    }

    /** Tell PISTIL's log a photo was turned away before it got there. Small, so it gets through. */
    function report(status, statusText, bytes, started) {
        var body = new FormData();
        body.append('_token', token());
        body.append('status', String(status));
        body.append('status_text', statusText || '');
        body.append('bytes', String(bytes));
        body.append('seconds', String(Math.round((Date.now() - started) / 1000)));
        fetch('?p=photo-upload-failed', {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Pistil-Fetch': '1' },
        }).catch(function () { /* the log just misses it */ });
    }

    /** Send one photo. Waits and tries again while Home Assistant's session renews. */
    async function send(body, bytes) {
        for (var attempt = 0; attempt < 25; attempt++) {
            var response;
            var started = Date.now();
            try {
                response = await fetch('?p=photo-upload', {
                    method: 'POST',
                    body: body,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Pistil-Fetch': '1' },
                });
            } catch (e) {
                await sleep(3000);
                continue;
            }
            if (response.status === 401) {
                await sleep(3000);
                continue;
            }
            var data = null;
            try {
                data = await response.json();
            } catch (e) {
                data = null;
            }
            if (data) {
                return data;
            }
            // Not PISTIL's answer: a proxy, or Home Assistant, turned it away
            report(response.status, response.statusText, bytes, started);
            return { ok: false, error: Pistil.uploadTrouble(response.status, response.statusText) };
        }
        return { ok: false, error: "Couldn't reach Home Assistant. Check the connection and try again." };
    }

    async function upload(file, input) {
        var head = await file.slice(0, 256 * 1024).arrayBuffer();
        var loaded = await load(file);
        try {
            var thumb = await shrink(loaded.image, THUMB, 0.8);
            var full = await fitted(loaded.image, MAX_UPLOAD - thumb.size);
        } finally {
            loaded.done();
        }
        var body = new FormData();
        body.append('_token', token());
        body.append('grow_id', input.getAttribute('data-grow'));
        body.append('grow_cultivar_id', input.getAttribute('data-cultivar') || '');
        body.append('taken_at', Pistil.exifDate(head) || '');
        body.append('photo', full, 'photo.jpg');
        body.append('thumb', thumb, 'thumb.jpg');
        return send(body, full.size + thumb.size);
    }

    /** Put a new photo at the front of the grow's strip, if this page shows one. */
    function show(growId, result) {
        var grid = document.querySelector('[data-photo-grid="' + growId + '"]');
        document.querySelectorAll('[data-photo-empty]').forEach(function (empty) { empty.remove(); });
        if (!grid || grid.hasAttribute('data-photo-days')) {
            return;
        }
        var link = document.createElement('a');
        link.className = 'photo-thumb';
        link.href = result.full;
        link.setAttribute('data-lightbox', '');
        link.setAttribute('data-caption', 'Just added');
        var img = document.createElement('img');
        img.src = result.thumb;
        img.alt = 'Photo just added';
        link.appendChild(img);
        grid.insertBefore(link, grid.firstChild);
    }

    // The button is a label, which keys don't press: Enter and Space open the picker
    document.addEventListener('keydown', function (event) {
        var button = event.target.closest ? event.target.closest('.photo-button') : null;
        if (button && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            button.querySelector('input[data-photo-upload]').click();
        }
    });

    document.addEventListener('change', async function (event) {
        var input = event.target;
        if (!input.matches || !input.matches('input[data-photo-upload]') || !input.files || input.files.length === 0) {
            return;
        }
        var files = Array.prototype.slice.call(input.files);
        var button = input.closest('.photo-button');
        if (button) {
            button.classList.add('is-busy');
        }
        var note = Pistil.toast(files.length === 1 ? 'Adding the photo.' : 'Adding ' + files.length + ' photos.', 'info', 600000);
        var added = 0;
        var lastMessage = '';
        for (var i = 0; i < files.length; i++) {
            try {
                var result = await upload(files[i], input);
                if (result.ok) {
                    added++;
                    lastMessage = result.message;
                    show(input.getAttribute('data-grow'), result);
                } else {
                    Pistil.toast(result.error, 'error', 8000);
                }
            } catch (e) {
                Pistil.toast(e.message || "PISTIL can't read that photo.", 'error', 8000);
            }
        }
        note.remove();
        if (button) {
            button.classList.remove('is-busy');
        }
        input.value = '';
        if (added > 0) {
            Pistil.toast(added === 1 ? lastMessage : added + ' photos added.');
            if (document.querySelector('[data-photo-days]')) {
                setTimeout(function () { window.location.reload(); }, 800);
            }
        }
    });
})();

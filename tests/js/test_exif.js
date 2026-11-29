/**
 * Reading when a photo was taken from its EXIF data (js/photos.js), with
 * made-up JPEG headers in both byte orders, the fallback date, and files
 * that are cut short, damaged or not JPEGs at all.
 */

/**
 * The start of a JPEG with an EXIF block. $original goes in the EXIF
 * sub-IFD (DateTimeOriginal), $plain in IFD0 (DateTime). Either can be null.
 */
function jpegWithExif(little, original, plain, withJfif) {
    var ascii = function (text) {
        var bytes = [];
        for (var i = 0; i < text.length; i++) {
            bytes.push(text.charCodeAt(i));
        }
        bytes.push(0);
        return bytes;
    };
    var ifd0Count = (plain ? 1 : 0) + (original ? 1 : 0);
    var ifd0 = 8;
    var exifIfd = ifd0 + 2 + ifd0Count * 12 + 4;
    var data = exifIfd + (original ? 2 + 12 + 4 : 0);
    var tiff = new DataView(new ArrayBuffer(data + 40));
    var u16 = function (at, v) { tiff.setUint16(at, v, little); };
    var u32 = function (at, v) { tiff.setUint32(at, v, little); };
    tiff.setUint16(0, little ? 0x4949 : 0x4D4D);
    u16(2, 42);
    u32(4, ifd0);
    u16(ifd0, ifd0Count);
    var entry = ifd0 + 2;
    var cursor = data;
    var writeAscii = function (at, tag, text) {
        var bytes = ascii(text);
        u16(at, tag);
        u16(at + 2, 2); // ASCII
        u32(at + 4, bytes.length);
        u32(at + 8, cursor);
        for (var i = 0; i < bytes.length; i++) {
            tiff.setUint8(cursor + i, bytes[i]);
        }
        cursor += bytes.length;
    };
    if (plain) {
        writeAscii(entry, 0x0132, plain);
        entry += 12;
    }
    if (original) {
        u16(entry, 0x8769); // pointer to the EXIF sub-IFD
        u16(entry + 2, 4);
        u32(entry + 4, 1);
        u32(entry + 8, exifIfd);
        u16(exifIfd, 1);
        writeAscii(exifIfd + 2, 0x9003, original);
    }
    var tiffBytes = new Uint8Array(tiff.buffer, 0, cursor);
    var out = [0xFF, 0xD8];
    if (withJfif) {
        out = out.concat([0xFF, 0xE0, 0x00, 0x10, 0x4A, 0x46, 0x49, 0x46, 0x00, 0x01, 0x01, 0x00, 0x00, 0x01, 0x00, 0x01, 0x00, 0x00]);
    }
    var length = 2 + 6 + tiffBytes.length;
    out = out.concat([0xFF, 0xE1, length >> 8, length & 0xFF, 0x45, 0x78, 0x69, 0x66, 0x00, 0x00]);
    out = out.concat(Array.prototype.slice.call(tiffBytes));
    out = out.concat([0xFF, 0xDA, 0x00, 0x08, 1, 2, 3, 4, 5, 6]);
    return new Uint8Array(out).buffer;
}

check('DateTimeOriginal, big-endian (Motorola) like many Android phones',
    Pistil.exifDate(jpegWithExif(false, '2026:12:19 14:32:05', '2026:12:20 08:00:00')), '2026-12-19T14:32:05');
check('DateTimeOriginal, little-endian (Intel) like iPhones',
    Pistil.exifDate(jpegWithExif(true, '2026:12:19 14:32:05', null)), '2026-12-19T14:32:05');
check('After a JFIF block',
    Pistil.exifDate(jpegWithExif(true, '2026:11:30 06:05:00', null, true)), '2026-11-30T06:05:00');
check('Only the plain DateTime (an edited photo)',
    Pistil.exifDate(jpegWithExif(false, null, '2026:10:01 12:00:00')), '2026-10-01T12:00:00');
check("A camera that never set its clock", Pistil.exifDate(jpegWithExif(true, '0000:00:00 00:00:00', null)), null);
check('No EXIF at all', Pistil.exifDate(new Uint8Array([0xFF, 0xD8, 0xFF, 0xDA, 0, 8, 1, 2, 3, 4, 5, 6]).buffer), null);
check('A PNG', Pistil.exifDate(new Uint8Array([0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A]).buffer), null);
var whole = new Uint8Array(jpegWithExif(false, '2026:12:19 14:32:05', null));
check('A file cut off half way through its EXIF', Pistil.exifDate(whole.slice(0, 40).buffer), null);
check('An empty file', Pistil.exifDate(new ArrayBuffer(0)), null);

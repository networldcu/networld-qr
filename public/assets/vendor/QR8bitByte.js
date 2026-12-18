// Modified for NETWORLD QR 0.3.0: encode JavaScript strings as UTF-8 bytes.
// Original QRCode algorithm Copyright (c) 2009 Kazuhiko Arase, MIT license.
var QRMode = require('./QRMode');
function QR8bitByte(data) {
    this.mode = QRMode.MODE_8BIT_BYTE;
    this.data = data;
    if (typeof TextEncoder !== 'undefined') {
        this.bytes = Array.from(new TextEncoder().encode(data));
    } else {
        var encoded = unescape(encodeURIComponent(data));
        this.bytes = [];
        for (var i = 0; i < encoded.length; i++) this.bytes.push(encoded.charCodeAt(i));
    }
}
QR8bitByte.prototype = {
    getLength: function() { return this.bytes.length; },
    write: function(buffer) {
        for (var i = 0; i < this.bytes.length; i++) buffer.put(this.bytes[i], 8);
    }
};
module.exports = QR8bitByte;

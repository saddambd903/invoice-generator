/* Draw a QR code (SVG) into every element with data-qr="<url>". Uses js/vendor/qrcode.js (MIT, Kazuhiko Arase). */
(function () {
    if (typeof qrcode !== 'function') return;
    document.querySelectorAll('[data-qr]').forEach(function (el) {
        var qr = qrcode(0, 'M'); // type 0 = smallest size that fits; M = ~15% error correction
        qr.addData(el.dataset.qr);
        qr.make();
        el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
    });
})();

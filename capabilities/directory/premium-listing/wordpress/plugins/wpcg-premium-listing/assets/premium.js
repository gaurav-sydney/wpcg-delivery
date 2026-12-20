/* WPCG premium listing page: QR code for the page's own address (drawn in the browser, nothing sent anywhere)
   and the section menu's active marker. */
(function () {
	'use strict';

	function drawQr(box) {
		if (typeof window.qrcode !== 'function') {
			return;
		}
		var qr = window.qrcode(0, 'M');
		qr.addData(box.getAttribute('data-qr'));
		qr.make();
		var count = qr.getModuleCount();
		var quiet = 4;
		var scale = 8;
		var size = (count + quiet * 2) * scale;
		var canvas = document.createElement('canvas');
		canvas.width = size;
		canvas.height = size;
		var ctx = canvas.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, size, size);
		ctx.fillStyle = '#111111';
		for (var r = 0; r < count; r++) {
			for (var c = 0; c < count; c++) {
				if (qr.isDark(r, c)) {
					ctx.fillRect((c + quiet) * scale, (r + quiet) * scale, scale, scale);
				}
			}
		}
		box.appendChild(canvas);
		var dl = box.parentNode.querySelector('.wpcg-pl-qr__dl');
		if (dl) {
			dl.href = canvas.toDataURL('image/png');
		}
	}

	function markSections() {
		var links = document.querySelectorAll('.wpcg-pl-toc a');
		if (!('IntersectionObserver' in window) || !links.length) {
			return;
		}
		var byId = {};
		links.forEach(function (a) { byId[a.getAttribute('href').slice(1)] = a; });
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (e) {
				if (e.isIntersecting && byId[e.target.id]) {
					links.forEach(function (a) { a.classList.remove('is-active'); });
					byId[e.target.id].classList.add('is-active');
				}
			});
		}, { rootMargin: '-30% 0px -60% 0px' });
		Object.keys(byId).forEach(function (id) {
			var el = document.getElementById(id);
			if (el) { io.observe(el); }
		});
	}

	document.querySelectorAll('.wpcg-pl-qr__code[data-qr]').forEach(drawQr);
	markSections();
}());

/*!
 * RivianTrackr Passkeys — QR code for two-step setup.
 * Bundles qrcode-generator, MIT License, Copyright (c) 2009 Kazuhiko Arase.
 */
import qrcode from 'qrcode-generator';

window.rtpkQr = function (text, label) {
	var qr = qrcode(0, 'M');
	qr.addData(text);
	qr.make();
	return qr.createSvgTag({ cellSize: 4, scalable: true, title: label || '' });
};

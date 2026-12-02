(function (root) {
    'use strict';

    // Dit is uitsluitend formaatcontrole. De server valideert handtekening, rechten en statusvolgorde.
    const isPayload = value => typeof value === 'string' && /^SP1:[0-9A-HJKMNP-TV-Z]{16}:[a-f0-9]{64}$/.test(value.trim());

    function createDecoder(canvas, nativeDetector, jsqr) {
        const available = Boolean(nativeDetector || typeof jsqr === 'function');

        async function decode(source, maxSide = 960) {
            const width = source.videoWidth || source.naturalWidth || source.width;
            const height = source.videoHeight || source.naturalHeight || source.height;
            if (!width || !height) return null;

            let seen = null;
            if (nativeDetector) {
                try {
                    const results = await nativeDetector.detect(source);
                    const values = results.map(item => item.rawValue).filter(value => typeof value === 'string');
                    const valid = values.find(isPayload);
                    if (valid) return valid.trim();
                    seen = values[0] || null;
                } catch { /* Native detectie kan op sommige apparaten ontbreken of mislukken. */ }
            }
            if (typeof jsqr === 'function') {
                const ratio = Math.min(1, maxSide / Math.max(width, height));
                canvas.width = Math.max(1, Math.round(width * ratio));
                canvas.height = Math.max(1, Math.round(height * ratio));
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                if (!ctx) return seen;
                ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
                const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const result = jsqr(pixels.data, pixels.width, pixels.height, { inversionAttempts: 'attemptBoth' });
                if (result && typeof result.data === 'string') return result.data.trim();
            }
            return seen;
        }

        return { available, decode };
    }

    function installScanner(doc, env) {
        const byId = id => doc.getElementById(id);
        const start = byId('camera-start');
        const stop = byId('camera-stop');
        const video = byId('scan-video');
        const code = byId('scan-code');
        const method = byId('scan-method');
        const operation = byId('scan-operation');
        const details = byId('scan-details');
        const message = byId('camera-message');
        const placeholder = byId('camera-placeholder');
        const photo = byId('camera-photo');
        const file = byId('camera-file');
        const photoButton = byId('camera-photo-button');
        const fileButton = byId('camera-file-button');
        if (![start, stop, video, code, method, operation, details, message, placeholder, photo, file, photoButton, fileButton].every(Boolean)) return;

        let nativeDetector = null;
        if (typeof env.BarcodeDetector === 'function') {
            try { nativeDetector = new env.BarcodeDetector({ formats: ['qr_code'] }); } catch { /* De lokale jsQR-decoder is de terugvaloptie. */ }
        }
        const decoder = createDecoder(doc.createElement('canvas'), nativeDetector, env.jsQR);
        let stream = null;
        let timer = null;
        let generation = 0;

        const tell = text => { message.textContent = text; };
        const exceptions = ['niet_thuis', 'afgeleverd_buren', 'naar_verzamelpunt', 'beschadigd', 'niet_leverbaar', 'retour_aangemeld', 'retour_distributie', 'retour_ontvangen'];
        const updateDetails = () => { details.required = exceptions.includes(operation.value); };
        operation.addEventListener('change', updateDetails);
        updateDetails();
        code.addEventListener('input', () => { method.value = code.value.trim().startsWith('SP1:') ? 'qr' : 'handmatig'; });

        function stopCamera() {
            generation++;
            if (timer !== null) env.clearTimeout(timer);
            timer = null;
            stream?.getTracks().forEach(track => track.stop());
            stream = null;
            video.srcObject = null;
            video.hidden = true;
            placeholder.hidden = false;
            stop.hidden = true;
            start.disabled = false;
            return generation;
        }

        function registerReading(value) {
            if (!isPayload(value)) return false;
            code.value = value.trim();
            method.value = 'qr';
            stopCamera();
            tell('QR-code gelezen! Kies het controlepunt en druk op Scan verwerken.');
            operation.focus();
            return true;
        }

        function checkDecoder() {
            if (decoder.available) return true;
            tell('De lokale QR-decoder is nog niet geïnstalleerd en deze browser heeft geen ingebouwde QR-herkenning. Rond de herstelupdate af of gebruik de Track & Trace-code.');
            return false;
        }

        if (!decoder.available) checkDecoder();

        start.addEventListener('click', async () => {
            if (!checkDecoder()) return;
            if (!env.isSecureContext || !env.navigator?.mediaDevices?.getUserMedia) {
                tell('Live camera is op deze verbinding niet beschikbaar. Gebruik op je telefoon Maak een QR-foto, of open de site via HTTPS. Op deze computer kan localhost in een geschikte browser werken.');
                return;
            }
            const ticket = stopCamera();
            start.disabled = true;
            stop.hidden = false;
            tell('Wachten op cameratoegang. Geef zelf toestemming in de browser.');
            try {
                let opened;
                try {
                    opened = await env.navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
                } catch (error) {
                    // Alleen bij een camera die de gewenste afmetingen niet ondersteunt een eenvoudigere instelling proberen.
                    if (error.name !== 'OverconstrainedError') throw error;
                    if (ticket !== generation) return;
                    opened = await env.navigator.mediaDevices.getUserMedia({ video: true, audio: false });
                }
                if (ticket !== generation) { opened.getTracks().forEach(track => track.stop()); return; }
                stream = opened;
                video.srcObject = stream;
                video.hidden = false;
                placeholder.hidden = true;
                await video.play();
                if (ticket !== generation) return;
                tell('Houd de volledige QR-code scherp binnen het camerabeeld.');

                async function scanFrame() {
                    if (ticket !== generation) return;
                    try {
                        const result = await decoder.decode(video, 960);
                        if (ticket !== generation) return;
                        if (registerReading(result)) return;
                        if (result) tell('Dit is geen SpeedyPackage-QR-code. Houd het juiste verzendlabel voor de camera.');
                    } catch { /* Een tijdelijk onleesbaar beeld veroorzaakt geen statuswijziging. */ }
                    if (ticket === generation) timer = env.setTimeout(scanFrame, 260);
                }
                scanFrame();
            } catch (error) {
                if (ticket !== generation) return;
                stopCamera();
                const messages = {
                    NotAllowedError: 'Cameratoegang is geweigerd of geblokkeerd. Open de site zo nodig in een gewone browser zoals Chrome, Edge of Safari en geef daar zelf toestemming. Of kies een QR-foto.',
                    NotFoundError: 'Er is geen geschikte camera gevonden. Kies een QR-afbeelding of gebruik de Track & Trace-code.',
                    NotReadableError: 'De camera is bezet of kan niet worden geopend. Sluit een eventuele andere camera-app of kies een QR-foto.',
                    SecurityError: 'Deze browseromgeving staat live cameratoegang niet toe. Gebruik een normale browser of de fotoknop.',
                };
                tell(messages[error.name] || 'De camera kon niet starten. Gebruik een QR-foto of controleer de cameratoestemming.');
            }
        });

        stop.addEventListener('click', () => { stopCamera(); tell('Camera gestopt. Je kunt opnieuw scannen of een foto kiezen.'); });
        photoButton.addEventListener('click', () => { if (checkDecoder()) photo.click(); });
        fileButton.addEventListener('click', () => { if (checkDecoder()) file.click(); });

        async function readPhoto(event) {
            const picked = event.target.files?.[0];
            event.target.value = '';
            if (!picked || !checkDecoder()) return;
            if (picked.size > 20 * 1024 * 1024 || (picked.type && !picked.type.startsWith('image/'))) {
                tell('Kies een afbeelding (maximaal 20 MB).'); return;
            }
            const ticket = stopCamera();
            tell('QR-foto wordt lokaal gelezen…');
            const url = env.URL.createObjectURL(picked);
            try {
                const image = new env.Image();
                await new Promise((resolve, reject) => { image.onload = resolve; image.onerror = reject; image.src = url; });
                if (ticket !== generation) return;
                let result = await decoder.decode(image, 1500);
                if (!isPayload(result)) result = await decoder.decode(image, 2400) || result;
                if (ticket !== generation) return;
                if (!registerReading(result)) tell(result ? 'Op de foto staat geen geldige SpeedyPackage-QR-code. Kies het juiste label.' : 'Geen QR-code gevonden. Maak een scherpe foto van het volledige label met voldoende licht.');
            } catch {
                if (ticket === generation) tell('De foto kon niet worden gelezen. Probeer een JPG- of PNG-afbeelding.');
            } finally { env.URL.revokeObjectURL(url); }
        }
        photo.addEventListener('change', readPhoto);
        file.addEventListener('change', readPhoto);
        env.addEventListener('pagehide', stopCamera);
        doc.addEventListener('visibilitychange', () => { if (doc.hidden && stream) stopCamera(); });
    }

    root.SpeedyPackageQr = { isPayload, createDecoder, installScanner };
    if (root.document) root.document.addEventListener('DOMContentLoaded', () => installScanner(root.document, root));
})(globalThis);

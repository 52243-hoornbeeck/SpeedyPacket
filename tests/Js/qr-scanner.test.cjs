const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const zlib = require('node:zlib');

const base = path.resolve(__dirname, '../..');
const sandbox = vm.createContext({ Uint8ClampedArray });
vm.runInContext(fs.readFileSync(path.join(base, 'public/js/qr-scanner.js'), 'utf8'), sandbox);
const api = sandbox.SpeedyPackageQr;
const payload = 'SP1:0123456789ABCDEF:' + 'a'.repeat(64);

function fakeCanvas() {
    const canvas = {
        width: 0, height: 0,
        getContext() {
            return {
                drawImage() {},
                getImageData: () => ({ data: new Uint8ClampedArray(4), width: canvas.width, height: canvas.height }),
            };
        },
    };
    return canvas;
}

function testDocument() {
    const ids = ['camera-start', 'camera-stop', 'scan-video', 'scan-code', 'scan-method', 'scan-select', 'camera-message', 'camera-placeholder', 'camera-photo', 'camera-file', 'camera-photo-button', 'camera-file-button'];
    const items = Object.fromEntries(ids.map(id => [id, {
        listeners: {}, value: '', hidden: false, disabled: false, clicks: 0,
        addEventListener(name, handler) { this.listeners[name] = handler; },
        click() { this.clicks++; }, focus() { this.focused = true; },
    }]));
    Object.assign(items['scan-video'], { videoWidth: 640, videoHeight: 480, play: async () => {} });
    return { items, document: { getElementById: id => items[id], createElement: fakeCanvas, addEventListener() {} } };
}

async function run() {
    assert.equal(api.isPayload(payload), true);
    assert.equal(api.isPayload('https://example.test/anything'), false);
    assert.equal(api.isPayload('SP1:invalid'), false);

    const native = api.createDecoder(fakeCanvas(), { detect: async () => [{ rawValue: payload }] }, () => { throw new Error('Niet nodig'); });
    assert.equal(await native.decode({ videoWidth: 640, videoHeight: 480 }), payload);

    const localCanvas = fakeCanvas();
    const fallback = api.createDecoder(localCanvas, { detect: async () => { throw new Error('Native niet ondersteund'); } }, (data, width, height, options) => {
        assert.equal(width, 960);
        assert.equal(height, 480);
        assert.equal(options.inversionAttempts, 'attemptBoth');
        return { data: payload };
    });
    assert.equal(await fallback.decode({ videoWidth: 2000, videoHeight: 1000 }), payload);
    assert.equal(await fallback.decode({ videoWidth: 0, videoHeight: 0 }), null);

    const insecure = testDocument();
    const environment = { isSecureContext: false, jsQR: () => ({ data: payload }), navigator: { mediaDevices: { getUserMedia() { throw new Error('Geen toestemming vragen via HTTP'); } } }, setTimeout, clearTimeout, addEventListener() {} };
    api.installScanner(insecure.document, environment);
    await insecure.items['camera-start'].listeners.click();
    assert.match(insecure.items['camera-message'].textContent, /Live camera/);
    insecure.items['camera-photo-button'].listeners.click();
    assert.equal(insecure.items['camera-photo'].clicks, 1);

    const denied = testDocument();
    api.installScanner(denied.document, { ...environment, isSecureContext: true, navigator: { mediaDevices: { getUserMedia: async () => { const error = new Error('Test'); error.name = 'NotAllowedError'; throw error; } } } });
    await denied.items['camera-start'].listeners.click();
    assert.match(denied.items['camera-message'].textContent, /Cameratoegang is geweigerd/);
    assert.equal(denied.items['camera-start'].disabled, false);

    const camera = testDocument();
    let stopped = 0;
    api.installScanner(camera.document, { ...environment, isSecureContext: true, navigator: { mediaDevices: { getUserMedia: async () => ({ getTracks: () => [{ stop: () => stopped++ }] }) } } });
    await camera.items['camera-start'].listeners.click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(camera.items['scan-code'].value, payload);
    assert.equal(camera.items['scan-method'].value, 'qr');
    assert.equal(camera.items['scan-select'].focused, true);
    assert.equal(stopped, 1);

    const image = testDocument();
    let revoked = false;
    class ExampleImage {
        constructor() { this.naturalWidth = 1200; this.naturalHeight = 800; }
        set src(_) { queueMicrotask(() => this.onload()); }
    }
    api.installScanner(image.document, { ...environment, Image: ExampleImage, URL: { createObjectURL: () => 'blob:test', revokeObjectURL: () => { revoked = true; } } });
    image.items['camera-file'].files = [{ type: 'image/png', size: 100 }];
    await image.items['camera-file'].listeners.change({ target: image.items['camera-file'] });
    assert.equal(image.items['scan-code'].value, payload);
    assert.equal(image.items['scan-method'].value, 'qr');
    assert.equal(revoked, true);

    console.log('QR-scannerlogica: native, lokale fallback, camera-toestemming, foto en vrijgeven camera geslaagd.');

    const arg = process.argv.indexOf('--library');
    const library = arg >= 0 ? process.argv[arg + 1] : path.join(base, 'public/js/vendor/jsQR-1.4.0.js');
    if (!fs.existsSync(library)) {
        if (arg >= 0) throw new Error('De gedownloade QR-bibliotheek ontbreekt.');
        console.log('Werkelijke jsQR-beeldtest volgt zodra de vastgezette bibliotheek is geïnstalleerd.');
        return;
    }
    const librarySandbox = vm.createContext({ module: { exports: {} }, exports: {}, Uint8ClampedArray });
    vm.runInContext(fs.readFileSync(library, 'utf8'), librarySandbox);
    const actual = typeof librarySandbox.module.exports === 'function' ? librarySandbox.module.exports : (librarySandbox.module.exports.default || librarySandbox.jsQR);
    assert.equal(typeof actual, 'function');
    const fixture = JSON.parse(fs.readFileSync(path.join(__dirname, 'qr-fixture.json'), 'utf8'));
    const rgba = new Uint8ClampedArray(zlib.inflateSync(Buffer.from(fixture.rgba, 'base64')));
    const result = actual(rgba, fixture.width, fixture.height, { inversionAttempts: 'attemptBoth' });
    assert.equal(result?.data, fixture.payload);
    console.log('Werkelijke jsQR-beeldtest: een met BaconQrCode gegenereerde SpeedyPackage-testcode is gedecodeerd.');
}

run().catch(error => { console.error(error.message); process.exitCode = 1; });

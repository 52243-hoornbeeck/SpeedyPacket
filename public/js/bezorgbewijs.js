(function () {
    'use strict';
    const form = document.getElementById('scan-form');
    const panel = document.getElementById('delivery-proof');
    const operation = document.getElementById('scan-operation');
    const details = document.getElementById('scan-details');
    if (!form || !operation || !details) return;
    const exceptions = ['niet_thuis','afgeleverd_buren','naar_verzamelpunt','beschadigd','niet_leverbaar','retour_aangemeld','retour_distributie','retour_ontvangen'];
    if (!panel) {
        // Ook zonder bezorgbewijs moet de toelichting bij een afwijking
        // verplicht worden zodra de gebruiker die handeling kiest.
        const updateDetails = () => { details.required = exceptions.includes(operation.value); };
        operation.addEventListener('change', updateDetails);
        updateDetails();
        return;
    }
    const locationKind = document.getElementById('delivery-location-kind');
    const locationWrap = document.getElementById('delivery-location-choice');
    const locationNote = document.getElementById('delivery-location-note');
    const canvas = document.getElementById('signature-canvas');
    const output = document.getElementById('signature-data');
    const note = document.getElementById('signature-message');
    const clearButton = document.getElementById('signature-clear');
    const context = canvas.getContext('2d');
    const requiresSignature = panel.dataset.signatureRequired === 'yes';
    const currentStatus = panel.dataset.currentStatus;
    let drawing = false;
    let drawn = false;
    let activePointer = null;

    function clearSignature() {
        if (context) {
            context.clearRect(0, 0, canvas.width, canvas.height);
        }
        drawing = false;
        drawn = false;
        activePointer = null;
        output.value = '';
        note.textContent = 'Laat de ontvanger hier tekenen. Wis om opnieuw te beginnen.';
    }

    function point(event) {
        const bounds = canvas.getBoundingClientRect();
        return [(event.clientX - bounds.left) * canvas.width / bounds.width,
            (event.clientY - bounds.top) * canvas.height / bounds.height];
    }

    canvas.addEventListener('pointerdown', event => {
        if (!context || panel.hidden || drawing) return;
        event.preventDefault();
        canvas.setPointerCapture(event.pointerId);
        activePointer = event.pointerId;
        drawing = true;
        context.lineWidth = 3.5;
        context.strokeStyle = '#172d40';
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.beginPath();
        context.moveTo(...point(event));
    });
    canvas.addEventListener('pointermove', event => {
        if (!drawing || event.pointerId !== activePointer) return;
        event.preventDefault();
        context.lineTo(...point(event));
        context.stroke();
        drawn = true;
    });
    function finish(event) {
        if (event.pointerId !== activePointer) return;
        drawing = false;
        activePointer = null;
        if (drawn) {
            output.value = canvas.toDataURL('image/png');
            note.textContent = 'Handtekening klaar om veilig op te slaan.';
        }
    }
    canvas.addEventListener('pointerup', finish);
    canvas.addEventListener('pointercancel', finish);
    clearButton.addEventListener('click', clearSignature);

    function update() {
        const delivery = ['afgeleverd', 'afgeleverd_buren'].includes(operation.value);
        const forced = operation.value === 'afgeleverd_buren' || (operation.value === 'afgeleverd' && currentStatus === 'naar_verzamelpunt');
        panel.hidden = !delivery;
        locationWrap.hidden = forced;
        locationKind.disabled = !delivery || forced;
        locationNote.textContent = operation.value === 'afgeleverd_buren'
            ? 'Afleverlocatie: bij de buren. Vul het adres of de afgesproken locatie in.'
            : (forced ? 'Afleverlocatie: verzamelpunt.' : '');
        locationNote.hidden = !delivery || !forced;
        details.required = exceptions.includes(operation.value) || (delivery && !forced && locationKind.value === 'andere_locatie');
        if (!delivery) clearSignature();
    }
    operation.addEventListener('change', update);
    locationKind.addEventListener('change', update);
    form.addEventListener('submit', event => {
        if (panel.hidden) {
            output.value = '';
            return;
        }
        if (requiresSignature && !drawn) {
            event.preventDefault();
            note.textContent = 'Dit pakket vereist een handtekening. Laat de ontvanger tekenen.';
            canvas.focus();
            return;
        }
        output.value = drawn ? canvas.toDataURL('image/png') : '';
    });
    clearSignature();
    update();
})();

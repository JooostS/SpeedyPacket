// De camera als scanner: elk veld met data-camera-scan krijgt een knop "Scan met de camera".
// Het veld krijgt de gescande code; bij data-camera-scan="submit" wordt het formulier daarna meteen verstuurd.
// Dezelfde velden werken nog steeds met een scanner die de code typt. De scanbibliotheek (qr-scanner) wordt pas
// geladen als iemand de camera opent, zodat gewone pagina's er niet zwaarder van worden.
const inputs = document.querySelectorAll('input[data-camera-scan]');

if (inputs.length) {
    let scanner = null;
    let target = null;

    const dialog = document.createElement('dialog');
    dialog.className = 'm-auto w-[min(92vw,32rem)] rounded-3xl bg-bark p-5 text-white backdrop:bg-black/70';
    dialog.setAttribute('aria-labelledby', 'camera-title');
    dialog.innerHTML = `
        <h2 id="camera-title" class="text-xl font-bold">Scan de QR-code</h2>
        <p data-status role="status" class="mt-1 text-white/80"></p>
        <video playsinline muted class="mt-4 aspect-square w-full rounded-2xl bg-black object-cover"></video>
        <button type="button" data-close class="mt-4 w-full rounded-xl border-2 border-white/60 px-6 py-3 font-bold hover:bg-white/10">Sluiten</button>
    `;
    document.body.append(dialog);

    const status = dialog.querySelector('[data-status]');
    const video = dialog.querySelector('video');

    const stop = () => {
        scanner?.stop();
        scanner?.destroy();
        scanner = null;
    };

    // Esc en de knop sluiten allebei de dialoog; de camera moet daarna altijd uit
    dialog.addEventListener('close', stop);
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());

    const explain = (error) => {
        if (!window.isSecureContext) {
            return 'De camera werkt alleen via een beveiligde verbinding (https). Typ de code of gebruik een scanner.';
        }

        if (error?.name === 'NotAllowedError') {
            return 'De browser mag de camera niet gebruiken. Geef toestemming voor de camera in de instellingen van de browser.';
        }

        return 'Er is geen camera beschikbaar. Typ de code of gebruik een scanner.';
    };

    const found = (code) => {
        navigator.vibrate?.(100);
        target.value = code.trim();
        dialog.close();

        if (target.dataset.cameraScan === 'submit') {
            target.form.requestSubmit();
        } else {
            target.focus();
        }
    };

    const open = async (input) => {
        target = input;
        status.textContent = 'Camera starten…';
        dialog.showModal();

        try {
            if (!window.isSecureContext) {
                throw new Error('insecure');
            }

            const { default: QrScanner } = await import('qr-scanner');

            if (!(await QrScanner.hasCamera())) {
                throw new Error('no camera');
            }

            scanner = new QrScanner(video, (result) => found(result.data), {
                preferredCamera: 'environment',
                highlightScanRegion: true,
                highlightCodeOutline: true,
                returnDetailedScanResult: true,
            });

            await scanner.start();
            status.textContent = 'Houd de QR-code voor de camera.';
        } catch (error) {
            status.textContent = explain(error);
        }
    };

    inputs.forEach((input) => {
        const button = document.createElement('button');

        button.type = 'button';
        button.textContent = 'Scan met de camera';
        button.className = 'mt-3 w-full rounded-xl bg-warm-orange px-6 py-3 font-bold text-rust-brown hover:bg-autumn-gold';
        button.addEventListener('click', () => open(input));
        input.after(button);
    });
}

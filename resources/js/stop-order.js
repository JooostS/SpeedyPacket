// Sleep de bezorgstops in de gewenste volgorde (S-17). Pointer events werken met muis en met touch.
// De volgorde van de <li>'s is ook de volgorde van de verborgen velden, dus het formulier hoeft niets te berekenen.
const list = document.querySelector('[data-stop-list]');

if (list) {
    let dragged = null;

    const renumber = () => list.querySelectorAll('[data-number]').forEach((badge, index) => {
        badge.textContent = index + 1;
    });

    list.addEventListener('pointerdown', (event) => {
        const handle = event.target.closest('[data-handle]');

        if (!handle) {
            return;
        }

        dragged = handle.closest('li');
        dragged.classList.add('border-burnt-orange', 'shadow-lg');
        handle.setPointerCapture(event.pointerId);
    });

    list.addEventListener('pointermove', (event) => {
        if (!dragged) {
            return;
        }

        const over = document.elementFromPoint(event.clientX, event.clientY)?.closest('li');

        if (over && over !== dragged && over.parentElement === list) {
            // Sleep je naar beneden dan komt het item na het doel, naar boven ervoor
            const movingDown = dragged.compareDocumentPosition(over) & Node.DOCUMENT_POSITION_FOLLOWING;

            movingDown ? over.after(dragged) : over.before(dragged);
            renumber();
        }
    });

    const drop = () => {
        dragged?.classList.remove('border-burnt-orange', 'shadow-lg');
        dragged = null;
    };

    list.addEventListener('pointerup', drop);
    list.addEventListener('pointercancel', drop);
}

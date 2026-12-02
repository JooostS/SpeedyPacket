// Pakket aanmelden: blokken toevoegen en de prijs uit de prijstabel tonen terwijl de verzender typt.
const form = document.querySelector('[data-package-form]');

if (form) {
    const priceClasses = JSON.parse(form.dataset.priceClasses);
    const blocks = form.querySelector('[data-blocks]');
    const template = form.querySelector('[data-block-template]');
    const euro = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' });

    const showPrice = (block) => {
        const value = (name) => block.querySelector(`[name$="[${name}]"]`).value;
        const grams = Math.round(parseFloat(value('weight_kg').replace(',', '.')) * 1000);
        const largest = Math.max(...['length_cm', 'width_cm', 'height_cm'].map((name) => parseInt(value(name), 10)));
        const price = block.querySelector('[name$="[price]"]');

        if (!(grams > 0) || !(largest > 0)) {
            price.value = '';
            return;
        }

        // de klassen komen goedkoopste eerst uit de server, dus de eerste die past is de prijs
        const match = priceClasses.find((c) => grams <= c.max_weight_g && largest <= c.max_dimension_cm);
        price.value = match ? `${euro.format(Number(match.price))} excl. btw` : 'Past niet in de prijstabel';
    };

    form.addEventListener('input', (event) => {
        const block = event.target.closest('[data-block]');
        if (block) {
            showPrice(block);
        }
    });

    // het volgende blok krijgt een index die nog niet bestaat, ook als er na een fout blokken ontbreken
    let next = Math.max(-1, ...[...blocks.querySelectorAll('[name$="[recipient_name]"]')].map((input) => parseInt(input.name.match(/\d+/)[0], 10))) + 1;

    form.querySelector('[data-add-block]').addEventListener('click', () => {
        const number = blocks.querySelectorAll('[data-block]').length + 1;
        blocks.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', next++).replaceAll('__NUMBER__', number));
    });

    blocks.querySelectorAll('[data-block]').forEach(showPrice);
}

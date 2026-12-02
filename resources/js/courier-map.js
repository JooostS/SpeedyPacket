// De kaart van de koerier: de stops van vandaag op OpenStreetMap, genummerd in de volgorde van de ronde.
// De stops komen als JSON uit de pagina (data-stops). Alles wat uit de database komt, zetten we met textContent
// in de popup en nooit als HTML.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const element = document.querySelector('[data-courier-map]');

if (element) {
    const stops = JSON.parse(element.dataset.stops);

    // Nederland als begin; zodra er stops zijn zoomt de kaart erop in
    const map = L.map(element).setView([52.15, 5.3], 8);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>-bijdragers',
    }).addTo(map);

    const popup = (stop) => {
        const box = document.createElement('div');
        const line = (text, className) => {
            const p = document.createElement('p');

            p.textContent = text;
            p.className = className;
            box.append(p);
        };
        const link = (text, href, external) => {
            const a = document.createElement('a');

            a.textContent = text;
            a.href = href;
            a.className = 'mr-4 font-bold underline';

            if (external) {
                a.target = '_blank';
                a.rel = 'noopener';
            }

            box.lastChild.append(a);
        };

        line(`${stop.number}. ${stop.address}`, 'font-bold');
        line(`${stop.postcode} ${stop.city}`, '');
        line(stop.name, '');
        line('', 'mt-2');
        link('Open stop', stop.url, false);
        link('Navigeer', `https://www.google.com/maps/dir/?api=1&destination=${stop.lat},${stop.lng}&travelmode=driving`, true);

        return box;
    };

    const markers = {};
    const bounds = [];

    stops.forEach((stop) => {
        const done = stop.done;
        const number = Number(stop.number);
        const icon = L.divIcon({
            className: '',
            html: `<span class="flex size-9 items-center justify-center rounded-full border-2 border-white text-lg font-bold shadow-md ${done ? 'bg-mustard text-rust-brown' : 'bg-burnt-orange text-white'}">${done ? '✓' : number}</span>`,
            iconSize: [36, 36],
            iconAnchor: [18, 18],
        });

        markers[stop.id] = L.marker([stop.lat, stop.lng], { icon, title: `${number}. ${stop.address}` })
            .bindPopup(() => popup(stop))
            .addTo(map);
        bounds.push([stop.lat, stop.lng]);
    });

    if (bounds.length) {
        map.fitBounds(bounds, { padding: [48, 48], maxZoom: 16 });
    }

    // #stop-12 in de link opent direct de popup van die stop (vanuit het adresdetail)
    const wanted = window.location.hash.match(/^#stop-(\d+)$/);

    if (wanted && markers[wanted[1]]) {
        map.setView(markers[wanted[1]].getLatLng(), 17);
        markers[wanted[1]].openPopup();
    }

    // De eigen positie van de koerier als blauwe stip; zonder toestemming of https gebeurt er niets
    let here = null;

    map.on('locationfound', (event) => {
        here ??= L.circleMarker(event.latlng, { radius: 9, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1 }).addTo(map);
        here.setLatLng(event.latlng);
    });
    map.locate({ watch: true, enableHighAccuracy: true });
}

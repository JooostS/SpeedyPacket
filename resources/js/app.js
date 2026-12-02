import './package-form';
import './stop-order';
import './courier-location';
import './qr-camera';

// Leaflet is groot, dus de kaart wordt alleen geladen op de pagina die hem nodig heeft
if (document.querySelector('[data-courier-map]')) {
    import('./courier-map');
}

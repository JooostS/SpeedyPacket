// Geeft de positie van de koerier door zolang de ronde loopt (UC-33). De server bepaalt of de ronde nog loopt (BR-11).
// Zonder toestemming of gps werkt de ronde gewoon door; de ontvanger ziet dan alleen geen kaart.
const url = document.body.dataset.shareLocation;
const INTERVAL_MS = 30_000;

if (url && 'geolocation' in navigator) {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    let lastSent = 0;

    navigator.geolocation.watchPosition(({ coords }) => {
        if (Date.now() - lastSent < INTERVAL_MS) {
            return;
        }

        lastSent = Date.now();

        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ latitude: coords.latitude, longitude: coords.longitude }),
        });
    }, () => {}, { enableHighAccuracy: true });
}

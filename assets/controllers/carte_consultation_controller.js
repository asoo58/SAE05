import { Controller } from '@hotwired/stimulus';

/**
 * Contrôleur Stimulus de la carte de consultation seule (/carte-livraison/carte).
 * Affiche le point de départ (Jardin) et les dépôts géolocalisés avec filtrage visuel
 * entre dépôts accessibles (vert/violet) et dépôts réservés (grisés).
 */
export default class extends Controller {
    static values = {
        depots: Array,
        depart: Object,
        urlCreation: String,
    };

    static targets = ['carte', 'ligneDepot'];

    connect() {
        this.carte = L.map(this.carteTarget).setView(
            [this.departValue.lat, this.departValue.lng],
            10
        );

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap',
            maxZoom: 18,
        }).addTo(this.carte);

        this.marqueursParId = new Map();

        const marqueurDepart = L.marker(
            [this.departValue.lat, this.departValue.lng],
            { icon: this.creerIconePin('D', '#1b4d20') }
        ).addTo(this.carte);

        marqueurDepart.bindPopup(
            `<strong>${this.departValue.nom}</strong><br>${this.departValue.adresse}`
        );

        this.depotsValue.forEach((depot) => {
            const accessible = depot.categorie_type !== 'reserve';
            const couleur = accessible ? this.couleurParCategorie(depot.categorie_type) : '#9aa39b';

            const marqueur = L.marker([depot.lat, depot.lng], {
                icon: this.creerIconePin(accessible ? '●' : '×', couleur),
            }).addTo(this.carte);

            const libelleAccessibilite = accessible ? 'Accessible' : 'Non accessible';
            const boutonCreation = accessible
                ? `<br><a class="carte-consultation-bouton" style="display:inline-block;margin-top:8px;padding:5px 10px;font-size:0.8rem;" href="${this.urlCreationValue}?depot=${depot.id}" data-turbo="false">Créer une tournée avec ce dépôt</a>`
                : '<br><em>Non sélectionnable pour une tournée.</em>';

            marqueur.bindPopup(`
                <strong>${depot.nom}</strong><br>
                ${depot.adresse}<br>
                ${depot.categorie_libelle} · ${libelleAccessibilite}<br>
                Capacité : ${depot.capacite_max} paniers max
                ${boutonCreation}
            `);

            this.marqueursParId.set(depot.id, marqueur);
        });
    }

    disconnect() {
        if (this.carte) {
            this.carte.remove();
            this.carte = null;
        }
    }

    centrerSurDepot(evenement) {
        const idDepot = parseInt(evenement.currentTarget.dataset.idDepot, 10);
        const marqueur = this.marqueursParId.get(idDepot);
        if (!marqueur) {
            return;
        }
        this.carte.setView(marqueur.getLatLng(), 13);
        marqueur.openPopup();
    }

    creerIconePin(texte, couleurFond) {
        const svg = `
            <svg width="32" height="42" viewBox="0 0 32 42" xmlns="http://www.w3.org/2000/svg">
                <path d="M16 0C7.16 0 0 7.16 0 16c0 12 16 26 16 26s16-14 16-26C32 7.16 24.84 0 16 0z"
                      fill="${couleurFond}" stroke="#ffffff" stroke-width="2"/>
                <text x="16" y="20" text-anchor="middle" fill="#ffffff"
                      font-size="14" font-weight="700" font-family="system-ui, sans-serif">${texte}</text>
            </svg>
        `;

        return L.divIcon({
            className: '',
            html: svg,
            iconSize: [32, 42],
            iconAnchor: [16, 42],
            popupAnchor: [0, -38],
        });
    }

    couleurParCategorie(typeCategorie) {
        if (typeCategorie === 'pro') {
            return '#8e44ad';
        }
        return '#2e7d32';
    }
}

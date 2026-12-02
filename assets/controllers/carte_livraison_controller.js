import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = {
        depots: Array,
        vehicules: Array,
        depart: Object,
        urlCalcul: String,
        urlOptimiser: String,
    };

    static targets = [
        'vuePlanification',
        'vueVisualisation',
        'inputNom',
        'inputCode',
        'inputCouleur',
        'selectJourPrep',
        'selectJourLivraison',
        'selectVehicule',
        'texteCapacitePlanif',
        'barreCapacitePlanif',
        'badgeNbSelectionnes',
        'boutonCreer',
        'banniereSucces',
        'texteBanniere',
        'visuBadgeCode',
        'visuTitre',
        'visuJour',
        'visuCompteurArrets',
        'visuStatutOrdre',
        'visuTotalPaniers',
        'listeArretsVisu',
        'carte',
        'visuDistance',
        'visuDuree',
        'visuCharge',
        'formFeuilleDeRoute',
        'inputTourneeJson',
    ];

    connect() {
        this.arrets = [];
        this.horaires = {};
        this.carte = null;
        this.marqueurs = [];
        this.coucheContour = null;
        this.coucheItineraire = null;
        this.indexEnDeplacement = null;

        this.mettreAJourCapacitePlanif();
    }

    disconnect() {
        if (this.carte) {
            this.carte.remove();
            this.carte = null;
        }
    }

    basculerDepot(evenement) {
        const checkbox = evenement.currentTarget;
        const ligne = checkbox.closest('tr');
        if (ligne) {
            ligne.classList.toggle('ligne-selectionnee', checkbox.checked);
        }
        this.mettreAJourCapacitePlanif();
    }

    obtenirCapaciteVehicule() {
        const option = this.selectVehiculeTarget.selectedOptions[0];
        const capaciteBrute = option ? option.dataset.capacite : '40';
        return parseInt(capaciteBrute || '40', 10);
    }

    lireSelectionDepuisTableau() {
        const coches = this.element.querySelectorAll('.checkbox-pdd:checked');
        const resultat = [];

        coches.forEach((checkbox) => {
            const idDepot = parseInt(checkbox.dataset.idDepot, 10);
            const depot = this.depotsValue.find((d) => d.id === idDepot);
            const inputPanier = this.element.querySelector(`[data-input-paniers="${idDepot}"]`);
            const nbPaniers = inputPanier ? Math.max(1, parseInt(inputPanier.value, 10) || 1) : 1;

            if (depot) {
                resultat.push({
                    ...depot,
                    nb_paniers: nbPaniers,
                });
            }
        });

        return resultat;
    }

    mettreAJourCapacitePlanif() {
        const selection = this.lireSelectionDepuisTableau();
        const capaciteMax = this.obtenirCapaciteVehicule();
        const totalPaniers = selection.reduce((somme, item) => somme + item.nb_paniers, 0);
        const pourcentage = capaciteMax > 0 ? Math.round((totalPaniers / capaciteMax) * 100) : 0;
        const capaciteDepassee = capaciteMax > 0 && totalPaniers > capaciteMax;
        const depotDepasse = selection.find((item) => item.nb_paniers > item.capacite_max);

        this.badgeNbSelectionnesTarget.textContent = `${selection.length} sélectionné(s)`;

        if (capaciteDepassee) {
            this.texteCapacitePlanifTarget.textContent = `Capacité dépassée : ${totalPaniers} / ${capaciteMax} paniers (${pourcentage}%)`;
        } else if (depotDepasse) {
            this.texteCapacitePlanifTarget.textContent = `Capacité du dépôt dépassée : ${depotDepasse.nom} (${depotDepasse.nb_paniers} / ${depotDepasse.capacite_max} paniers)`;
        } else {
            this.texteCapacitePlanifTarget.textContent = `${totalPaniers} / ${capaciteMax} paniers (${pourcentage}%)`;
        }

        this.barreCapacitePlanifTarget.style.width = `${Math.min(100, pourcentage)}%`;

        if (capaciteDepassee || depotDepasse) {
            this.barreCapacitePlanifTarget.style.backgroundColor = '#c62828';
        } else if (pourcentage >= 85) {
            this.barreCapacitePlanifTarget.style.backgroundColor = '#ed6c02';
        } else {
            this.barreCapacitePlanifTarget.style.backgroundColor = '#2e7d32';
        }

        this.boutonCreerTarget.disabled =
            selection.length === 0 || capaciteDepassee || Boolean(depotDepasse);
    }

    async creerEtTracer() {
        const selection = this.lireSelectionDepuisTableau();
        const capaciteMax = this.obtenirCapaciteVehicule();
        const totalPaniers = selection.reduce((somme, item) => somme + item.nb_paniers, 0);
        const capaciteDepassee = capaciteMax > 0 && totalPaniers > capaciteMax;
        const depotDepasse = selection.some((item) => item.nb_paniers > item.capacite_max);

        if (selection.length === 0 || capaciteDepassee || depotDepasse) {
            this.mettreAJourCapacitePlanif();
            return;
        }

        // Conserve l'ordre personnalisé si on revient de la carte sans tout changer
        this.arrets = selection;
        this.horaires = {};

        // Bascule vers la vue 2
        this.vuePlanificationTarget.classList.add('est-cache');
        this.vueVisualisationTarget.classList.remove('est-cache');
        this.banniereSuccesTarget.classList.remove('est-cache');

        // Mise à jour de l'en-tête avec la couleur choisie
        const nom = this.inputNomTarget.value.trim() || 'Nouvelle tournée';
        const code = this.inputCodeTarget.value.trim() || 'T-01';
        const couleur = this.inputCouleurTarget.value || '#86ef7d';
        const jour = this.selectJourLivraisonTarget.value;

        this.visuTitreTarget.textContent = nom;
        this.visuBadgeCodeTarget.textContent = code;
        this.visuBadgeCodeTarget.style.backgroundColor = couleur;
        this.visuJourTarget.textContent = `Livraison : ${jour}`;
        this.visuStatutOrdreTarget.textContent = 'Ordre manuel (glisser pour modifier)';

        // Initialise Leaflet maintenant que le conteneur est visible
        this.initialiserCarteSiBesoin();
        this.carte.invalidateSize();

        this.afficherListeArrets();
        await this.recalculerItineraire(true);
    }

    retourPlanification() {
        this.vueVisualisationTarget.classList.add('est-cache');
        this.vuePlanificationTarget.classList.remove('est-cache');
    }

    fermerBanniere() {
        this.banniereSuccesTarget.classList.add('est-cache');
    }

    initialiserCarteSiBesoin() {
        if (this.carte) {
            return;
        }

        this.carte = L.map(this.carteTarget).setView([this.departValue.lat, this.departValue.lng], 10);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap | OSRM',
            maxZoom: 18,
        }).addTo(this.carte);
    }

    creerIconePin(texte, couleurFond) {
        const svg = `
            <svg width="32" height="42" viewBox="0 0 32 42" xmlns="http://www.w3.org/2000/svg">
                <path d="M16 0C7.16 0 0 7.16 0 16c0 12 16 26 16 26s16-14 16-26C32 7.16 24.84 0 16 0z"
                      fill="${couleurFond}" stroke="#ffffff" stroke-width="2"/>
                <text x="16" y="20" text-anchor="middle" fill="#ffffff"
                      font-size="13" font-weight="700" font-family="system-ui, sans-serif">${texte}</text>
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
        if (typeCategorie === 'reserve') {
            return '#e67e22';
        }
        if (typeCategorie === 'pro') {
            return '#8e44ad';
        }
        return '#2e7d32';
    }

    afficherListeArrets() {
        const totalPaniers = this.arrets.reduce((somme, a) => somme + a.nb_paniers, 0);
        const capaciteMax = this.obtenirCapaciteVehicule();
        const pourcentage = capaciteMax > 0 ? Math.round((totalPaniers / capaciteMax) * 100) : 0;

        this.visuCompteurArretsTarget.textContent = String(this.arrets.length + 1);
        this.visuTotalPaniersTarget.textContent = String(totalPaniers);
        this.visuChargeTarget.textContent = `${totalPaniers} / ${capaciteMax} paniers (${pourcentage}%)`;

        this.listeArretsVisuTarget.innerHTML = '';

        this.arrets.forEach((arret, index) => {
            const carte = document.createElement('div');
            carte.className = 'carte-arret-visu arret-draggable';
            carte.draggable = true;

            const heure = this.horaires[arret.id] || '--:--';
            const numeroAffiche = index + 1;

            carte.innerHTML = `
                <div class="col-ordre">
                    <span class="pastille-num" style="background: ${this.couleurParCategorie(arret.categorie_type)};">${numeroAffiche}</span>
                    <span class="heure-sous-pastille">${heure}</span>
                </div>
                <div class="arret-corps">
                    <div class="arret-titre">${arret.nom}</div>
                    <div class="arret-adresse">${arret.adresse}</div>
                    <div class="arret-badges">
                        <span class="badge-neutre">${arret.nb_paniers} paniers</span>
                        <span class="badge-neutre">Capacité : ${arret.capacite_max} max</span>
                        <span class="badge-cat badge-${arret.categorie_type}">${arret.categorie_libelle}</span>
                    </div>
                </div>
                <div class="arret-actions-droite">
                    <button type="button" class="btn-mini" title="Monter" data-action-ordre="monter" data-index="${index}">↑</button>
                    <button type="button" class="btn-mini" title="Descendre" data-action-ordre="descendre" data-index="${index}">↓</button>
                    <button type="button" class="btn-mini" title="Centrer sur la carte" data-action-ordre="centrer" data-index="${index}">◎</button>
                </div>
            `;

            // Boutons ↑ / ↓ / ◎
            carte.querySelectorAll('[data-action-ordre]').forEach((bouton) => {
                bouton.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const action = bouton.dataset.actionOrdre;
                    const idx = parseInt(bouton.dataset.index, 10);

                    if (action === 'centrer') {
                        this.carte.setView([arret.lat, arret.lng], 13);
                        return;
                    }
                    if (action === 'monter' && idx > 0) {
                        this.deplacerArret(idx, idx - 1);
                    } else if (action === 'descendre' && idx < this.arrets.length - 1) {
                        this.deplacerArret(idx, idx + 1);
                    }
                });
            });

            // Glisser-déposer (Drag & Drop)
            carte.addEventListener('dragstart', () => {
                this.indexEnDeplacement = index;
                carte.classList.add('en-deplacement');
            });
            carte.addEventListener('dragend', () => {
                carte.classList.remove('en-deplacement');
                this.listeArretsVisuTarget.querySelectorAll('.survol-depot')
                    .forEach((el) => el.classList.remove('survol-depot'));
            });
            carte.addEventListener('dragover', (e) => {
                e.preventDefault();
                carte.classList.add('survol-depot');
            });
            carte.addEventListener('dragleave', () => {
                carte.classList.remove('survol-depot');
            });
            carte.addEventListener('drop', (e) => {
                e.preventDefault();
                carte.classList.remove('survol-depot');
                if (this.indexEnDeplacement !== null && this.indexEnDeplacement !== index) {
                    this.deplacerArret(this.indexEnDeplacement, index);
                }
                this.indexEnDeplacement = null;
            });

            this.listeArretsVisuTarget.appendChild(carte);
        });

        this.mettreAJourMarqueurs();
    }

    async deplacerArret(ancienIndex, nouvelIndex) {
        const [element] = this.arrets.splice(ancienIndex, 1);
        this.arrets.splice(nouvelIndex, 0, element);

        this.visuStatutOrdreTarget.textContent = 'Ordre modifié manuellement';
        this.afficherListeArrets();
        await this.recalculerItineraire(false);
    }

    centrerSurDepart() {
        if (this.carte) {
            this.carte.setView([this.departValue.lat, this.departValue.lng], 13);
        }
    }

    mettreAJourMarqueurs() {
        if (!this.carte) {
            return;
        }

        this.marqueurs.forEach((m) => m.remove());
        this.marqueurs = [];

        // Marqueur Départ (Jardin)
        const marqueurDepart = L.marker(
                [this.departValue.lat, this.departValue.lng], { icon: this.creerIconePin('D', '#1b4d20') }
            )
            .addTo(this.carte)
            .bindPopup(`<strong>${this.departValue.nom}</strong><br>${this.departValue.adresse}`);
        this.marqueurs.push(marqueurDepart);

        // Marqueurs numérotés des dépôts
        this.arrets.forEach((arret, index) => {
            const couleurPin = this.couleurParCategorie(arret.categorie_type);
            const marqueur = L.marker(
                    [arret.lat, arret.lng], { icon: this.creerIconePin(String(index + 1), couleurPin) }
                )
                .addTo(this.carte)
                .bindPopup(`
                    <strong>${index + 1}. ${arret.nom}</strong><br>
                    ${arret.adresse}<br>
                    ${arret.nb_paniers} paniers (${arret.categorie_libelle})
                `);
            this.marqueurs.push(marqueur);
        });
    }

    async recalculerItineraire(afficherMessageCreation) {
        try {
            const reponse = await fetch(this.urlCalculValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    depart: this.departValue,
                    ids_depots: this.arrets.map((a) => a.id),
                    boucle_fermee: true,
                }),
            });

            const donnees = await reponse.json();
            if (!reponse.ok) {
                throw new Error(donnees.erreur || 'Erreur OSRM');
            }

            this.horaires = donnees.horaires || {};
            this.dessinerTrace(donnees.geojson);
            this.afficherListeArrets();

            const dist = Number(donnees.distance_km || 0).toFixed(1).replace('.', ',');
            const totalMin = donnees.duree_totale_minutes || 0;
            const heures = Math.floor(totalMin / 60);
            const mins = totalMin % 60;

            this.visuDistanceTarget.textContent = `${dist} km`;
            this.visuDureeTarget.textContent = heures > 0 ?
                `${heures} h ${String(mins).padStart(2, '0')} min` :
                `${mins} min`;

            if (afficherMessageCreation) {
                const nom = this.inputNomTarget.value.trim() || 'Tournée';
                this.texteBanniereTarget.textContent = `La tournée "${nom}" a été calculée (${this.arrets.length + 1} arrêts, ${dist} km).`;
            }
        } catch (erreur) {
            console.error(erreur);
            this.visuStatutOrdreTarget.textContent = 'Erreur calcul OSRM';
        }
    }

    dessinerTrace(geojson) {
        if (this.coucheContour) {
            this.coucheContour.remove();
            this.coucheContour = null;
        }
        if (this.coucheItineraire) {
            this.coucheItineraire.remove();
            this.coucheItineraire = null;
        }

        if (!geojson || !Array.isArray(geojson.coordinates) || geojson.coordinates.length < 2) {
            return;
        }

        this.carte.invalidateSize();
        const couleurTrace = this.inputCouleurTarget.value || '#86ef7d';

        // Fin contour foncé pour garder le tracé lisible même avec une couleur pastel
        this.coucheContour = L.geoJSON(geojson, {
            style: { color: '#1b4d20', weight: 7, opacity: 0.45 },
        }).addTo(this.carte);

        this.coucheItineraire = L.geoJSON(geojson, {
            style: { color: couleurTrace, weight: 5, opacity: 0.95 },
        }).addTo(this.carte);

        const limites = this.coucheItineraire.getBounds();
        if (limites.isValid()) {
            this.carte.fitBounds(limites, { padding: [45, 45] });
        }
    }

    async optimiserParcours() {
        if (this.arrets.length < 2) {
            return;
        }

        this.visuStatutOrdreTarget.textContent = 'Optimisation 2-opt...';

        try {
            const reponse = await fetch(this.urlOptimiserValue, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    depart: this.departValue,
                    ids_depots: this.arrets.map((a) => a.id),
                }),
            });

            const donnees = await reponse.json();
            if (!reponse.ok || !Array.isArray(donnees.ids_depots)) {
                throw new Error(donnees.erreur || 'Erreur optimisation');
            }

            // Réordonne la liste selon le résultat 2-opt
            const parId = new Map(this.arrets.map((a) => [a.id, a]));
            this.arrets = donnees.ids_depots
                .map((id) => parId.get(id))
                .filter((item) => item !== undefined);

            this.visuStatutOrdreTarget.textContent = 'Ordre optimisé (2-opt)';
            this.afficherListeArrets();
            await this.recalculerItineraire(false);
        } catch (erreur) {
            console.error(erreur);
            this.visuStatutOrdreTarget.textContent = 'Erreur optimisation';
        }
    }

    ouvrirFeuilleDeRoute() {
        const optionVehicule = this.selectVehiculeTarget.selectedOptions[0];
        const chargeUtile = {
            nom: this.inputNomTarget.value.trim() || 'Tournée',
            code: this.inputCodeTarget.value.trim() || 'T-01',
            couleur: this.inputCouleurTarget.value || '#86ef7d',
            jour_preparation: this.selectJourPrepTarget.value,
            jour_livraison: this.selectJourLivraisonTarget.value,
            vehicule_nom: optionVehicule ? optionVehicule.textContent.trim() : 'Non affecté',
            arrets: this.arrets.map((arret, index) => ({
                ordre: index + 1,
                id: arret.id,
                nb_paniers: arret.nb_paniers,
                heure: this.horaires[arret.id] || '--:--',
            })),
        };

        this.inputTourneeJsonTarget.value = JSON.stringify(chargeUtile);
        this.formFeuilleDeRouteTarget.submit();
    }
}
<?php

namespace App\Controller;

use App\Entity\Depot;
use App\Entity\EtapeTournee;
use App\Entity\Structure;
use App\Entity\Tournee;
use App\Repository\AbonnementRepository;
use App\Repository\DepotRepository;
use App\Repository\SaisonRepository;
use App\Repository\StructureRepository;
use App\Repository\TourneeRepository;
use App\Repository\VehiculeRepository;
use App\Service\FeuilleDeRouteService;
use App\Service\OsrmService;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Gère le module logistique : consultation de la carte des dépôts, planification
 * des tournées, calcul d'itinéraire OSRM, optimisation 2-opt et feuille de route PDF.
 */
#[Route('/carte-livraison')]
final class CarteLivraisonController extends AbstractController
{
    private const DEPART_PAR_DEFAUT = [
        'nom' => 'Jardin de Thaon (Retrait sur place)',
        'adresse' => 'Chemin du Pré Serpent, 88150 Thaon-les-Vosges',
        'lat' => 48.2508,
        'lng' => 6.4203,
    ];

    /** Durée forfaitaire de déchargement ajoutée à chaque point de dépôt (en minutes). */
    private const MINUTES_DECHARGEMENT_PAR_ARRET = 15;

    /**
     * Affiche la carte de consultation seule des points de dépôt géolocalisés.
     */
    #[Route('/carte', name: 'app_carte_livraison_carte', methods: ['GET'])]
    public function carte(DepotRepository $depotRepository): Response
    {
        $depots = $depotRepository->findBy([], ['nom' => 'ASC']);

        return $this->render('carte_livraison/carte.html.twig', [
            'depots' => $this->formaterDepots($depots),
            'depart' => self::DEPART_PAR_DEFAUT,
        ]);
    }

    /**
     * Enregistre (création ou mise à jour idempotente) une tournée et ses étapes ordonnées.
     */
    #[Route('/enregistrer', name: 'app_carte_livraison_enregistrer', methods: ['POST'])]
    public function enregistrer(
        Request $request,
        EntityManagerInterface $entityManager,
        TourneeRepository $tourneeRepository,
        StructureRepository $structureRepository,
        SaisonRepository $saisonRepository,
        DepotRepository $depotRepository,
        VehiculeRepository $vehiculeRepository
    ): JsonResponse {
        $donnees = json_decode($request->getContent(), true) ?? [];
        $arrets = $donnees['arrets'] ?? [];

        if (empty($arrets)) {
            return $this->json(['erreur' => 'Aucun arrêt à enregistrer.'], Response::HTTP_BAD_REQUEST);
        }

        $structure = $structureRepository->findOneBy([]);
        if ($structure === null) {
            return $this->json(['erreur' => 'Aucune structure configurée.'], Response::HTTP_BAD_REQUEST);
        }

        $saison = $saisonRepository->findOneBy([], ['date_debut' => 'DESC']);

        // Chargement avec jointures (findOneWithStops) pour éviter les requêtes N+1 lors d'une mise à jour.
        $idTournee = (int) ($donnees['id'] ?? 0);
        $tournee = $idTournee > 0 ? $tourneeRepository->findOneWithStops($idTournee) : null;
        if ($tournee === null) {
            $tournee = new Tournee();
            $tournee->setStructure($structure);
        }

        $codeDemande = trim((string) ($donnees['code'] ?? 'T-01')) ?: 'T-01';

        $tournee->setNom(trim((string) ($donnees['nom'] ?? 'Tournée')) ?: 'Tournée');
        $tournee->setCodeTournee($this->codeTourneeUnique($codeDemande, $structure, $tournee, $tourneeRepository));
        $tournee->setCouleur($this->couleurValide($donnees['couleur'] ?? null));
        $tournee->setJourPreparation($donnees['jour_preparation'] ?? null);
        $tournee->setJourLivraison($donnees['jour_livraison'] ?? null);
        $tournee->setSaison($saison);

        if (!empty($donnees['vehicule_id'])) {
            $tournee->setVehicule($vehiculeRepository->find((int) $donnees['vehicule_id']));
        }

        // Indexation des étapes existantes par dépôt pour réutiliser ou supprimer proprement les arrêts.
        $etapesExistantes = [];
        foreach ($tournee->getEtapeTournees() as $ancienneEtape) {
            $idDepotExistant = $ancienneEtape->getDepot()?->getId();
            if ($idDepotExistant !== null) {
                $etapesExistantes[$idDepotExistant] = $ancienneEtape;
            }
        }

        $idsDepots = array_map(static fn (array $arret): int => (int) ($arret['id'] ?? 0), $arrets);
        $depotsParId = $this->chargerDepotsParId($idsDepots, $depotRepository);

        $etapesConservees = [];
        foreach ($arrets as $index => $arret) {
            $depot = $depotsParId[(int) ($arret['id'] ?? 0)] ?? null;
            if ($depot === null) {
                continue;
            }

            $idDepot = $depot->getId();
            $etape = $etapesExistantes[$idDepot] ?? new EtapeTournee();
            $etape->setTournee($tournee);
            $etape->setDepot($depot);
            $etape->setOrdrePassage((int) ($arret['ordre'] ?? $index + 1));

            $heure = $arret['heure'] ?? null;
            $etape->setHeureEstimee(
                is_string($heure) && preg_match('/^\d{2}:\d{2}$/', $heure) === 1
                    ? new \DateTime($heure)
                    : null
            );

            $entityManager->persist($etape);
            $etapesConservees[$idDepot] = true;
        }

        foreach ($etapesExistantes as $idDepot => $ancienneEtape) {
            if (!isset($etapesConservees[$idDepot])) {
                $entityManager->remove($ancienneEtape);
            }
        }

        $entityManager->persist($tournee);
        $entityManager->flush();

        return $this->json([
            'id' => $tournee->getId(),
            'code' => $tournee->getCodeTournee(),
            'url' => $this->generateUrl('app_carte_livraison') . '#tournees',
        ]);
    }

    /**
     * Affiche l'interface principale de planification des tournées et la liste des tournées existantes.
     */
    #[Route('', name: 'app_carte_livraison', methods: ['GET'])]
    public function index(
        Request $request,
        AbonnementRepository $abonnementRepository,
        DepotRepository $depotRepository,
        VehiculeRepository $vehiculeRepository,
        TourneeRepository $tourneeRepository
    ): Response {
        $depots = $depotRepository->findBy([], ['nom' => 'ASC']);
        $vehicules = $vehiculeRepository->findAll();
        $depotPreselectionne = (int) $request->query->get('depot', 0);
        $abonnementsActifsParDepot = $abonnementRepository->compterActifsParDepot(new \DateTimeImmutable('today'));

        $listeVehicules = [];
        foreach ($vehicules as $vehicule) {
            $listeVehicules[] = [
                'id' => $vehicule->getId(),
                'nom' => $vehicule->getNomModel(),
                'immatriculation' => $vehicule->getImmatriculation(),
                'capacite' => (int) ($vehicule->getCapacitePanier() ?? 40),
                'actif' => $vehicule->isActif(),
            ];
        }

        return $this->render('carte_livraison/index.html.twig', [
            'depots' => $this->formaterDepots($depots, $abonnementsActifsParDepot),
            'vehicules' => $listeVehicules,
            'depart' => self::DEPART_PAR_DEFAUT,
            'depot_preselectionne' => $depotPreselectionne,
            'tournees' => $this->construireListeTournees($tourneeRepository),
        ]);
    }

    /**
     * Calcule l'itinéraire routier via OSRM et estime les horaires de passage à chaque dépôt
     * (départ fixé à 08h00 + temps de trajet + 15 min de déchargement par arrêt).
     */
    #[Route('/calculer-itineraire', name: 'app_carte_livraison_calculer', methods: ['POST'])]
    public function calculerItineraire(
        Request $request,
        DepotRepository $depotRepository,
        OsrmService $osrmService
    ): JsonResponse {
        $donnees = json_decode($request->getContent(), true) ?? [];
        $idsDepots = $donnees['ids_depots'] ?? [];
        $boucleFermee = (bool) ($donnees['boucle_fermee'] ?? true);

        $depart = [
            'lat' => (float) ($donnees['depart']['lat'] ?? self::DEPART_PAR_DEFAUT['lat']),
            'lng' => (float) ($donnees['depart']['lng'] ?? self::DEPART_PAR_DEFAUT['lng']),
        ];

        if (empty($idsDepots)) {
            return $this->json([
                'distance_km' => 0,
                'duree_route_minutes' => 0,
                'duree_dechargement_minutes' => 0,
                'duree_totale_minutes' => 0,
                'geojson' => null,
                'horaires' => [],
            ]);
        }

        $depotsParId = $this->chargerDepotsParId($idsDepots, $depotRepository);
        $points = [$depart];
        $arretsValides = [];

        foreach ($idsDepots as $idDepot) {
            $depot = $depotsParId[(int) $idDepot] ?? null;
            if ($depot === null || $depot->getLatitude() === null || $depot->getLongitude() === null) {
                continue;
            }

            $points[] = [
                'lat' => (float) $depot->getLatitude(),
                'lng' => (float) $depot->getLongitude(),
            ];
            $arretsValides[] = $depot->getId();
        }

        if ($boucleFermee && count($points) > 1) {
            $points[] = $depart;
        }

        try {
            $resultat = $osrmService->calculerItineraire($points);
        } catch (\Throwable $erreur) {
            return $this->json([
                'erreur' => 'Erreur OSRM : ' . $erreur->getMessage(),
            ], Response::HTTP_BAD_GATEWAY);
        }

        // Calcul cumulé des heures d'arrivée en intégrant le déchargement à chaque dépôt.
        $horaires = [];
        $heureCourante = new \DateTime('08:00');
        $dureeDechargementTotale = count($arretsValides) * self::MINUTES_DECHARGEMENT_PAR_ARRET;

        foreach ($arretsValides as $index => $idDepot) {
            $minutesTrajet = $resultat['etapes'][$index]['duree_minutes'] ?? 0;
            $heureCourante->modify(sprintf('+%d minutes', $minutesTrajet));
            $horaires[$idDepot] = $heureCourante->format('H:i');
            $heureCourante->modify(sprintf('+%d minutes', self::MINUTES_DECHARGEMENT_PAR_ARRET));
        }

        return $this->json([
            'distance_km' => $resultat['distance_km'],
            'duree_route_minutes' => $resultat['duree_minutes'],
            'duree_dechargement_minutes' => $dureeDechargementTotale,
            'duree_totale_minutes' => $resultat['duree_minutes'] + $dureeDechargementTotale,
            'geojson' => $resultat['geojson'],
            'horaires' => $horaires,
        ]);
    }

    /**
     * Optimise l'ordre de visite des dépôts (problème du voyageur de commerce en boucle) :
     * 1. Récupération de la matrice des distances routières en un seul appel OSRM (/table).
     * 2. Construction d'une solution initiale gloutonne (plus proche voisin).
     * 3. Amélioration locale 2-opt par inversion de segments pour supprimer les croisements.
     */
    #[Route('/optimiser', name: 'app_carte_livraison_optimiser', methods: ['POST'])]
    public function optimiserOrdre(
        Request $request,
        DepotRepository $depotRepository,
        OsrmService $osrmService
    ): JsonResponse {
        $donnees = json_decode($request->getContent(), true) ?? [];
        $idsDepots = array_values(array_unique(array_filter(
            array_map('intval', $donnees['ids_depots'] ?? []),
            static fn (int $id): bool => $id > 0
        )));

        if (count($idsDepots) < 2) {
            return $this->json(['ids_depots' => $idsDepots]);
        }

        $depart = [
            'lat' => (float) ($donnees['depart']['lat'] ?? self::DEPART_PAR_DEFAUT['lat']),
            'lng' => (float) ($donnees['depart']['lng'] ?? self::DEPART_PAR_DEFAUT['lng']),
        ];

        $depotsParId = $this->chargerDepotsParId($idsDepots, $depotRepository);
        $points = [$depart];
        $depotsValides = [];

        foreach ($idsDepots as $idDepot) {
            $depot = $depotsParId[$idDepot] ?? null;
            if ($depot === null || $depot->getLatitude() === null || $depot->getLongitude() === null) {
                continue;
            }

            $points[] = [
                'lat' => (float) $depot->getLatitude(),
                'lng' => (float) $depot->getLongitude(),
            ];
            $depotsValides[] = $depot->getId();
        }

        if (count($depotsValides) < 2) {
            return $this->json(['ids_depots' => $depotsValides]);
        }

        try {
            $matrice = $osrmService->calculerMatrice($points);
            $distances = $matrice['distances'];
        } catch (\Throwable $erreur) {
            return $this->json(['erreur' => $erreur->getMessage()], Response::HTTP_BAD_GATEWAY);
        }

        $routeInitiale = $this->construireOrdreGlouton(count($depotsValides), $distances);
        $routeOptimisee = $this->ameliorerParDeuxOpt($routeInitiale, $distances);

        // Conversion des indices de la matrice (1..N) vers les identifiants réels des dépôts.
        $idsOptimises = [];
        foreach (array_slice($routeOptimisee, 1) as $indicePoint) {
            $idsOptimises[] = $depotsValides[$indicePoint - 1];
        }

        return $this->json(['ids_depots' => $idsOptimises]);
    }

    /**
     * Affiche l'aperçu HTML de la feuille de route (et mémorise la tournée en session lors du POST).
     */
    #[Route('/feuille-de-route', name: 'app_carte_livraison_feuille_de_route', methods: ['POST', 'GET'])]
    public function feuilleDeRoute(
        Request $request,
        DepotRepository $depotRepository,
        FeuilleDeRouteService $feuilleDeRouteService
    ): Response {
        $session = $request->getSession();
        if ($request->isMethod('POST')) {
            $chargeUtile = json_decode((string) $request->request->get('tournee_json', '{}'), true);
            if (!empty($chargeUtile)) {
                $session->set('derniere_tournee_fdr', $chargeUtile);
            }
        }

        $donneesPreparees = $this->construireDonneesFeuilleDeRoute(
            $session->get('derniere_tournee_fdr'),
            $depotRepository,
            $feuilleDeRouteService
        );

        if ($donneesPreparees === null) {
            return $this->redirectToRoute('app_carte_livraison');
        }

        return $this->render('carte_livraison/feuille_de_route.html.twig', $donneesPreparees);
    }

    /**
     * Génère et force le téléchargement de la feuille de route au format PDF A4 paysage via Dompdf.
     */
    #[Route('/feuille-de-route/telecharger', name: 'app_carte_livraison_feuille_de_route_telecharger', methods: ['GET'])]
    public function telechargerFeuilleDeRoute(
        Request $request,
        DepotRepository $depotRepository,
        FeuilleDeRouteService $feuilleDeRouteService
    ): Response {
        $donneesPreparees = $this->construireDonneesFeuilleDeRoute(
            $request->getSession()->get('derniere_tournee_fdr'),
            $depotRepository,
            $feuilleDeRouteService
        );

        if ($donneesPreparees === null) {
            return $this->redirectToRoute('app_carte_livraison');
        }

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $html = $this->renderView('carte_livraison/feuille_de_route_pdf.html.twig', $donneesPreparees);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $nomFichier = 'feuille-de-route-' . date('Y-m-d') . '.pdf';
        $response = new Response($dompdf->output());
        $disposition = $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $nomFichier
        );

        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', $disposition);

        return $response;
    }

    /**
     * Formate la liste des dépôts géolocalisés pour les vues carte et planification.
     *
     * @param Depot[]            $depots
     * @param array<int,int>|null $abonnementsActifsParDepot Fourni uniquement sur la vue planification
     */
    private function formaterDepots(array $depots, ?array $abonnementsActifsParDepot = null): array
    {
        $listeDepots = [];

        foreach ($depots as $depot) {
            if ($depot->getLatitude() === null || $depot->getLongitude() === null) {
                continue;
            }

            [$typeCategorie, $libelleCategorie] = $this->determinerCategorieDepot($depot);
            $capaciteMax = (int) ($depot->getCapaciteMaxPaniers() ?? 20);

            $entree = [
                'id' => $depot->getId(),
                'nom' => $depot->getNom(),
                'adresse' => $this->formaterAdresseDepot($depot),
                'ville' => $depot->getVille(),
                'lat' => (float) $depot->getLatitude(),
                'lng' => (float) $depot->getLongitude(),
                'capacite_max' => $capaciteMax,
                'categorie_type' => $typeCategorie,
                'categorie_libelle' => $libelleCategorie,
                'referent_nom' => $depot->getReferentNom() ?? 'Non renseigné',
                'referent_tel' => $depot->getReferentTel() ?? 'Non renseigné',
            ];

            if ($abonnementsActifsParDepot !== null) {
                $abonnementsActifs = $abonnementsActifsParDepot[$depot->getId()] ?? 0;
                $entree['abonnements_actifs'] = $abonnementsActifs;
                $entree['places_disponibles'] = max(0, $capaciteMax - $abonnementsActifs);
            }

            $listeDepots[] = $entree;
        }

        return $listeDepots;
    }

    /**
     * Détermine le type technique et le libellé d'affichage d'un dépôt :
     * 1 = Ouvert, 2 = Réservé (ou texte/mot de passe renseigné), 3 = Pro.
     *
     * @return array{0: string, 1: string}
     */
    private function determinerCategorieDepot(Depot $depot): array
    {
        $codeCategorie = (int) ($depot->getCategorie() ?? 1);

        if ($codeCategorie === 3) {
            return ['pro', 'Pro'];
        }

        if (
            $codeCategorie === 2
            || !empty($depot->getTexteReserve())
            || !empty($depot->getMotDePasseDepot())
        ) {
            return ['reserve', 'Réservé'];
        }

        return ['ouvert', 'Ouvert'];
    }

    private function formaterAdresseDepot(Depot $depot): string
    {
        return trim(sprintf('%s, %s %s', $depot->getAdresse(), $depot->getCodePostal(), $depot->getVille()));
    }

    /**
     * Charge en une seule requête SQL les dépôts correspondant aux IDs demandés, indexés par ID.
     *
     * @param array<int|string> $idsBruts
     * @return array<int, Depot>
     */
    private function chargerDepotsParId(array $idsBruts, DepotRepository $depotRepository): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $idsBruts),
            static fn (int $id): bool => $id > 0
        )));

        if (empty($ids)) {
            return [];
        }

        $depotsParId = [];
        foreach ($depotRepository->findBy(['id' => $ids]) as $depot) {
            $depotsParId[$depot->getId()] = $depot;
        }

        return $depotsParId;
    }

    /**
     * Prépare les tournées enregistrées et leurs arrêts triés par ordre de passage.
     */
    private function construireListeTournees(TourneeRepository $tourneeRepository): array
    {
        $resultat = [];

        foreach ($tourneeRepository->findAllWithStops() as $tournee) {
            $arrets = [];
            foreach ($tournee->getEtapeTournees() as $etape) {
                $depot = $etape->getDepot();
                if ($depot === null || $depot->getLatitude() === null || $depot->getLongitude() === null) {
                    continue;
                }

                $arrets[] = [
                    'id' => $depot->getId(),
                    'nom' => $depot->getNom(),
                    'lat' => (float) $depot->getLatitude(),
                    'lng' => (float) $depot->getLongitude(),
                    'ordre' => (int) $etape->getOrdrePassage(),
                    'heure' => $etape->getHeureEstimee()?->format('H:i'),
                ];
            }

            usort($arrets, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

            $resultat[] = [
                'id' => $tournee->getId(),
                'nom' => $tournee->getNom() ?? $tournee->getCodeTournee(),
                'code' => $tournee->getCodeTournee(),
                'couleur' => $tournee->getCouleur() ?? '#2e7d32',
                'jour_livraison' => $tournee->getJourLivraison(),
                'arrets' => $arrets,
            ];
        }

        return $resultat;
    }

    /**
     * Génère un code de tournée unique pour la structure en une seule requête SQL
     * (ajoute automatiquement un suffixe -2, -3... si le code existe déjà).
     */
    private function codeTourneeUnique(
        string $code,
        Structure $structure,
        Tournee $tournee,
        TourneeRepository $tourneeRepository
    ): string {
        $base = preg_replace('/[^A-Za-z0-9\-_]/', '-', strtoupper($code)) ?: 'T-01';
        $base = substr($base, 0, 16);

        $codesExistants = array_flip(
            $tourneeRepository->findCodesStartingWith($base, $structure, $tournee->getId())
        );

        if (!isset($codesExistants[$base])) {
            return $base;
        }

        $suffixe = 2;
        while (isset($codesExistants[$base . '-' . $suffixe])) {
            $suffixe++;
        }

        return $base . '-' . $suffixe;
    }

    private function couleurValide(mixed $couleur): string
    {
        return is_string($couleur) && preg_match('/^#[0-9a-fA-F]{6}$/', $couleur) === 1
            ? $couleur
            : '#2e7d32';
    }

    /**
     * Heuristique gloutonne du plus proche voisin depuis le point de départ (indice 0 = Jardin).
     *
     * @param array<int, array<int, float|int|null>> $distances Matrice des distances OSRM
     * @return int[] Ordre des indices (commence par 0)
     */
    private function construireOrdreGlouton(int $nbDepots, array $distances): array
    {
        $nonVisites = range(1, $nbDepots);
        $route = [0];
        $courant = 0;

        while (!empty($nonVisites)) {
            $meilleurCandidat = null;
            $meilleureDistance = INF;

            foreach ($nonVisites as $candidat) {
                $dist = $this->distanceMatrice($distances, $courant, $candidat);
                if ($dist < $meilleureDistance) {
                    $meilleureDistance = $dist;
                    $meilleurCandidat = $candidat;
                }
            }

            $meilleurCandidat ??= reset($nonVisites);
            $courant = $meilleurCandidat;
            $route[] = $courant;
            unset($nonVisites[array_search($courant, $nonVisites, true)]);
        }

        return $route;
    }

    /**
     * Amélioration locale 2-opt : teste l'inversion de chaque sous-segment (i..j)
     * et retient la meilleure boucle jusqu'à convergence (décroisement de l'itinéraire).
     *
     * @param int[]                                  $route
     * @param array<int, array<int, float|int|null>> $distances
     * @return int[]
     */
    private function ameliorerParDeuxOpt(array $route, array $distances): array
    {
        $coutActuel = $this->coutBoucle($route, $distances);
        $nbNoeuds = count($route);

        for ($iteration = 0; $iteration < 1000; $iteration++) {
            $meilleureRoute = null;
            $meilleurCout = $coutActuel;

            for ($i = 1; $i < $nbNoeuds - 1; $i++) {
                for ($j = $i + 1; $j < $nbNoeuds; $j++) {
                    $candidate = $route;
                    array_splice($candidate, $i, $j - $i + 1, array_reverse(array_slice($route, $i, $j - $i + 1)));
                    $coutCandidate = $this->coutBoucle($candidate, $distances);

                    if ($coutCandidate + 0.01 < $meilleurCout) {
                        $meilleureRoute = $candidate;
                        $meilleurCout = $coutCandidate;
                    }
                }
            }

            if ($meilleureRoute === null) {
                break;
            }

            $route = $meilleureRoute;
            $coutActuel = $meilleurCout;
        }

        return $route;
    }

    /**
     * Calcule la distance totale d'une tournée en boucle fermée (retour au point 0).
     */
    private function coutBoucle(array $ordre, array $distances): float
    {
        $cout = 0.0;
        $dernier = count($ordre) - 1;

        for ($index = 0; $index < $dernier; $index++) {
            $cout += $this->distanceMatrice($distances, $ordre[$index], $ordre[$index + 1]);
        }

        return $cout + $this->distanceMatrice($distances, $ordre[$dernier], 0);
    }

    private function distanceMatrice(array $distances, int $departIndex, int $arriveeIndex): float
    {
        $valeur = $distances[$departIndex][$arriveeIndex] ?? null;

        return is_numeric($valeur) && is_finite((float) $valeur) ? (float) $valeur : INF;
    }

    /**
     * Enrichit les données de tournée stockées en session avec les informations des dépôts en base,
     * puis les met en forme via FeuilleDeRouteService (utilisé pour l'aperçu HTML et l'export PDF).
     */
    private function construireDonneesFeuilleDeRoute(
        mixed $donneesTournee,
        DepotRepository $depotRepository,
        FeuilleDeRouteService $feuilleDeRouteService
    ): ?array {
        if (!is_array($donneesTournee) || empty($donneesTournee['arrets'])) {
            return null;
        }

        $idsDepots = array_map(
            static fn (array $arret): int => (int) ($arret['id'] ?? 0),
            $donneesTournee['arrets']
        );
        $depotsParId = $this->chargerDepotsParId($idsDepots, $depotRepository);

        $etapes = [];
        foreach ($donneesTournee['arrets'] as $arret) {
            $depot = $depotsParId[(int) ($arret['id'] ?? 0)] ?? null;
            if ($depot === null) {
                continue;
            }

            $nbPaniers = max(1, (int) ($arret['nb_paniers'] ?? 1));

            $etapes[] = [
                'depot' => [
                    'id' => $depot->getId(),
                    'nom' => $depot->getNom(),
                    'adresse' => $this->formaterAdresseDepot($depot),
                    'referent_nom' => $depot->getReferentNom(),
                    'referent_tel' => $depot->getReferentTel(),
                ],
                'heure_estimee' => $arret['heure'] ?? '--:--',
                'livraisons' => [
                    [
                        'client_nom' => 'Destinataires à préciser au dépôt',
                        'client_tel' => null,
                        'type_produit' => 'Paniers à remettre',
                        'quantite' => $nbPaniers,
                    ],
                ],
            ];
        }

        return $feuilleDeRouteService->preparerDonnees([
            [
                'id' => 0,
                'nom' => sprintf('%s (%s)', $donneesTournee['nom'] ?? 'Tournée', $donneesTournee['code'] ?? 'T-01'),
                'date_livraison' => $donneesTournee['jour_livraison'] ?? date('d/m/Y'),
                'vehicule' => $donneesTournee['vehicule_nom'] ?? 'Non affecté',
                'chauffeur' => 'À affecter',
                'depart' => $donneesTournee['depart'] ?? [],
                'est_livree' => false,
                'etapes' => $etapes,
            ],
        ]);
    }
}

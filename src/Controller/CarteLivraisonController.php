<?php

namespace App\Controller;

use App\Entity\EtapeTournee;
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
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/carte-livraison')]
final class CarteLivraisonController extends AbstractController
{
    private const DEPART_PAR_DEFAUT = [
        'nom' => 'Jardin de Thaon (Retrait sur place)',
        'adresse' => 'Chemin du Pré Serpent, 88150 Thaon-les-Vosges',
        'lat' => 48.2508,
        'lng' => 6.4203,
    ];

    private const MINUTES_DECHARGEMENT_PAR_ARRET = 15;

    #[Route('/carte', name: 'app_carte_livraison_carte', methods: ['GET'])]
    public function carte(
        DepotRepository $depotRepository,
        TourneeRepository $tourneeRepository
    ): Response {
        $depots = $depotRepository->findBy([], ['nom' => 'ASC']);

        $listeDepots = [];
        foreach ($depots as $depot) {
            if ($depot->getLatitude() === null || $depot->getLongitude() === null) {
                continue;
            }

            $codeCategorie = (int) ($depot->getCategorie() ?? 1);
            $typeCategorie = 'ouvert';
            $libelleCategorie = 'Ouvert';

            if ($codeCategorie === 3) {
                $typeCategorie = 'pro';
                $libelleCategorie = 'Pro';
            } elseif (
                $codeCategorie === 2
                || !empty($depot->getTexteReserve())
                || !empty($depot->getMotDePasseDepot())
            ) {
                $typeCategorie = 'reserve';
                $libelleCategorie = 'Réservé';
            }

            $listeDepots[] = [
                'id' => $depot->getId(),
                'nom' => $depot->getNom(),
                'adresse' => trim(sprintf('%s, %s %s', $depot->getAdresse(), $depot->getCodePostal(), $depot->getVille())),
                'ville' => $depot->getVille(),
                'lat' => (float) $depot->getLatitude(),
                'lng' => (float) $depot->getLongitude(),
                'capacite_max' => (int) ($depot->getCapaciteMaxPaniers() ?? 20),
                'categorie_type' => $typeCategorie,
                'categorie_libelle' => $libelleCategorie,
                'referent_nom' => $depot->getReferentNom() ?? 'Non renseigné',
                'referent_tel' => $depot->getReferentTel() ?? 'Non renseigné',
            ];
        }

        return $this->render('carte_livraison/carte.html.twig', [
            'depots' => $listeDepots,
            'depart' => self::DEPART_PAR_DEFAUT,
            'tournees' => $this->construireListeTournees($tourneeRepository),
        ]);
    }

    /**
     * Prépare les tournées enregistrées pour l'affichage sur la carte.
     * Chaque tournée contient ses arrêts ordonnés avec leurs coordonnées.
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

            usort($arrets, static fn (array $a, array $b) => $a['ordre'] <=> $b['ordre']);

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

        $tournee = null;
        $idTournee = (int) ($donnees['id'] ?? 0);
        if ($idTournee > 0) {
            $tournee = $tourneeRepository->find($idTournee);
        }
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

        // On remplace les étapes existantes pour que l'enregistrement reste idempotent.
        $etapesExistantes = [];
        foreach ($tournee->getEtapeTournees() as $ancienneEtape) {
            $idDepotExistant = $ancienneEtape->getDepot()?->getId();
            if ($idDepotExistant !== null) {
                $etapesExistantes[$idDepotExistant] = $ancienneEtape;
            }
        }

        $idsDepots = array_values(array_unique(array_filter(
            array_map(static fn (array $arret): int => (int) ($arret['id'] ?? 0), $arrets),
            static fn (int $id): bool => $id > 0
        )));
        $depotsParId = [];
        foreach ($depotRepository->findBy(['id' => $idsDepots]) as $depot) {
            $depotsParId[$depot->getId()] = $depot;
        }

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

    private function codeTourneeUnique(
        string $code,
        \App\Entity\Structure $structure,
        Tournee $tournee,
        TourneeRepository $tourneeRepository
    ): string {
        $base = preg_replace('/[^A-Za-z0-9\-_]/', '-', strtoupper($code)) ?: 'T-01';
        $base = substr($base, 0, 16);

        $candidat = $base;
        $suffixe = 2;

        while (true) {
            $existante = $tourneeRepository->findOneBy([
                'code_tournee' => $candidat,
                'structure' => $structure,
            ]);

            if ($existante === null || $existante->getId() === $tournee->getId()) {
                return $candidat;
            }

            $candidat = $base . '-' . $suffixe;
            $suffixe++;
        }
    }

    private function couleurValide(mixed $couleur): string
    {
        return is_string($couleur) && preg_match('/^#[0-9a-fA-F]{6}$/', $couleur) === 1
            ? $couleur
            : '#2e7d32';
    }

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

        $listeDepots = [];
        foreach ($depots as $depot) {
            if ($depot->getLatitude() === null || $depot->getLongitude() === null) {
                continue;
            }

            // Détermination de la catégorie : 1 = Ouvert, 2 = Réservé, 3 = Pro
            $codeCategorie = (int) ($depot->getCategorie() ?? 1);
            $typeCategorie = 'ouvert';
            $libelleCategorie = 'Ouvert';

            if ($codeCategorie === 3) {
                $typeCategorie = 'pro';
                $libelleCategorie = 'Pro';
            } elseif (
                $codeCategorie === 2
                || !empty($depot->getTexteReserve())
                || !empty($depot->getMotDePasseDepot())
            ) {
                $typeCategorie = 'reserve';
                $libelleCategorie = 'Réservé';
            }

            $capaciteMax = (int) ($depot->getCapaciteMaxPaniers() ?? 20);
            $abonnementsActifs = $abonnementsActifsParDepot[$depot->getId()] ?? 0;

            $listeDepots[] = [
                'id' => $depot->getId(),
                'nom' => $depot->getNom(),
                'adresse' => trim(sprintf('%s, %s %s', $depot->getAdresse(), $depot->getCodePostal(), $depot->getVille())),
                'ville' => $depot->getVille(),
                'lat' => (float) $depot->getLatitude(),
                'lng' => (float) $depot->getLongitude(),
                'capacite_max' => $capaciteMax,
                'abonnements_actifs' => $abonnementsActifs,
                'places_disponibles' => max(0, $capaciteMax - $abonnementsActifs),
                'categorie_type' => $typeCategorie,
                'categorie_libelle' => $libelleCategorie,
                'referent_nom' => $depot->getReferentNom() ?? 'Non renseigné',
                'referent_tel' => $depot->getReferentTel() ?? 'Non renseigné',
            ];
        }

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
            'depots' => $listeDepots,
            'vehicules' => $listeVehicules,
            'depart' => self::DEPART_PAR_DEFAUT,
            'depot_preselectionne' => $depotPreselectionne,
            'tournees' => $this->construireListeTournees($tourneeRepository),
        ]);
    }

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

        $depotsParId = [];
        foreach ($depotRepository->findBy(['id' => array_map('intval', $idsDepots)]) as $depot) {
            $depotsParId[$depot->getId()] = $depot;
        }

        $points = [$depart];
        $arretsValides = [];

        foreach ($idsDepots as $idDepot) {
            $depot = $depotsParId[(int) $idDepot] ?? null;
            if ($depot && $depot->getLatitude() !== null && $depot->getLongitude() !== null) {
                $points[] = [
                    'lat' => (float) $depot->getLatitude(),
                    'lng' => (float) $depot->getLongitude(),
                ];
                $arretsValides[] = $depot->getId();
            }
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

        $depotsParId = [];
        foreach ($depotRepository->findBy(['id' => $idsDepots]) as $depot) {
            $depotsParId[$depot->getId()] = $depot;
        }

        $points = [$depart];
        $depotsValides = [];

        foreach ($idsDepots as $idDepot) {
            $depot = $depotsParId[$idDepot] ?? null;
            if ($depot && $depot->getLatitude() !== null && $depot->getLongitude() !== null) {
                $points[] = [
                    'lat' => (float) $depot->getLatitude(),
                    'lng' => (float) $depot->getLongitude(),
                ];
                $depotsValides[] = $depot->getId();
            }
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

        // 1. Ordre initial glouton (plus proche voisin depuis le dépôt 0 = Jardin)
        $nonVisites = range(1, count($depotsValides));
        $route = [0];
        $courant = 0;

        $distance = static function (int $departIndex, int $arriveeIndex) use ($distances): float {
            $valeur = $distances[$departIndex][$arriveeIndex] ?? null;

            return is_numeric($valeur) && is_finite((float) $valeur) ? (float) $valeur : INF;
        };

        $coutRoute = static function (array $ordre) use ($distance): float {
            $cout = 0.0;
            $dernier = count($ordre) - 1;
            for ($index = 0; $index < $dernier; $index++) {
                $cout += $distance($ordre[$index], $ordre[$index + 1]);
            }

            return $cout + $distance($ordre[$dernier], 0);
        };

        while (!empty($nonVisites)) {
            $meilleurCandidat = null;
            $meilleureDistance = INF;

            foreach ($nonVisites as $candidat) {
                $dist = $distance($courant, $candidat);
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

        // 2. Amélioration locale 2-opt (décroisement de la boucle)
        $coutActuel = $coutRoute($route);
        for ($iteration = 0; $iteration < 1000; $iteration++) {
            $meilleureRoute = null;
            $meilleurCout = $coutActuel;
            $nbNoeuds = count($route);

            for ($i = 1; $i < $nbNoeuds - 1; $i++) {
                for ($j = $i + 1; $j < $nbNoeuds; $j++) {
                    $candidate = $route;
                    array_splice($candidate, $i, $j - $i + 1, array_reverse(array_slice($route, $i, $j - $i + 1)));
                    $coutCandidate = $coutRoute($candidate);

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

        // Conversion des indices matrice vers les vrais IDs de dépôts
        $idsOptimises = [];
        foreach (array_slice($route, 1) as $indicePoint) {
            $idsOptimises[] = $depotsValides[$indicePoint - 1];
        }

        return $this->json(['ids_depots' => $idsOptimises]);
    }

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

        $donneesTournee = $session->get('derniere_tournee_fdr');
        if (empty($donneesTournee) || empty($donneesTournee['arrets'])) {
            return $this->redirectToRoute('app_carte_livraison');
        }

        $idsDepots = array_values(array_unique(array_filter(
            array_map(static fn (array $arret): int => (int) ($arret['id'] ?? 0), $donneesTournee['arrets']),
            static fn (int $id): bool => $id > 0
        )));
        $depotsParId = [];
        foreach ($depotRepository->findBy(['id' => $idsDepots]) as $depot) {
            $depotsParId[$depot->getId()] = $depot;
        }

        $etapes = [];
        foreach ($donneesTournee['arrets'] as $arret) {
            $depot = $depotsParId[(int) ($arret['id'] ?? 0)] ?? null;
            if (!$depot) {
                continue;
            }

            $nbPaniers = max(1, (int) ($arret['nb_paniers'] ?? 1));

            $livraisons = [];
            $livraisons[] = [
                'client_nom' => 'Destinataires à préciser au dépôt',
                'client_tel' => null,
                'type_produit' => 'Paniers à remettre',
                'quantite' => $nbPaniers,
            ];

            $etapes[] = [
                'depot' => [
                    'nom' => $depot->getNom(),
                    'adresse' => trim(sprintf('%s, %s %s', $depot->getAdresse(), $depot->getCodePostal(), $depot->getVille())),
                    'referent_nom' => $depot->getReferentNom(),
                    'referent_tel' => $depot->getReferentTel(),
                ],
                'heure_estimee' => $arret['heure'] ?? '--:--',
                'livraisons' => $livraisons,
            ];
        }

        $donneesPreparees = $feuilleDeRouteService->preparerDonnees([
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

        return $this->render('carte_livraison/feuille_de_route.html.twig', $donneesPreparees);
    }
}

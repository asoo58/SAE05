<?php

namespace App\Controller;

use App\Repository\DepotRepository;
use App\Repository\VehiculeRepository;
use App\Service\FeuilleDeRouteService;
use App\Service\OsrmService;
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

    #[Route('', name: 'app_carte_livraison', methods: ['GET'])]
    public function index(
        DepotRepository $depotRepository,
        VehiculeRepository $vehiculeRepository
    ): Response {
        $depots = $depotRepository->findBy([], ['nom' => 'ASC']);
        $vehicules = $vehiculeRepository->findAll();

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

        $points = [$depart];
        $arretsValides = [];

        foreach ($idsDepots as $idDepot) {
            $depot = $depotRepository->find((int) $idDepot);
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
        $idsDepots = array_values(array_map('intval', $donnees['ids_depots'] ?? []));

        if (count($idsDepots) < 2) {
            return $this->json(['ids_depots' => $idsDepots]);
        }

        $depart = [
            'lat' => (float) ($donnees['depart']['lat'] ?? self::DEPART_PAR_DEFAUT['lat']),
            'lng' => (float) ($donnees['depart']['lng'] ?? self::DEPART_PAR_DEFAUT['lng']),
        ];

        $points = [$depart];
        $depotsValides = [];

        foreach ($idsDepots as $idDepot) {
            $depot = $depotRepository->find($idDepot);
            if ($depot && $depot->getLatitude() !== null && $depot->getLongitude() !== null) {
                $points[] = [
                    'lat' => (float) $depot->getLatitude(),
                    'lng' => (float) $depot->getLongitude(),
                ];
                $depotsValides[] = $depot->getId();
            }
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

        while (!empty($nonVisites)) {
            $meilleurIndex = null;
            $meilleureDistance = PHP_FLOAT_MAX;

            foreach ($nonVisites as $cle => $candidat) {
                $dist = $distances[$courant][$candidat] ?? PHP_FLOAT_MAX;
                if ($dist < $meilleureDistance) {
                    $meilleureDistance = $dist;
                    $meilleurIndex = $cle;
                }
            }

            $courant = $nonVisites[$meilleurIndex];
            $route[] = $courant;
            unset($nonVisites[$meilleurIndex]);
        }

        // 2. Amélioration locale 2-opt (décroisement de la boucle)
        $nbNoeuds = count($route);
        $ameliore = true;

        while ($ameliore) {
            $ameliore = false;
            for ($i = 1; $i < $nbNoeuds - 1; $i++) {
                for ($j = $i + 1; $j < $nbNoeuds; $j++) {
                    $a = $route[$i - 1];
                    $b = $route[$i];
                    $c = $route[$j];
                    $d = ($j + 1 < $nbNoeuds) ? $route[$j + 1] : 0;

                    $actuel = ($distances[$a][$b] ?? 0) + ($distances[$c][$d] ?? 0);
                    $inverse = ($distances[$a][$c] ?? 0) + ($distances[$b][$d] ?? 0);

                    if ($inverse + 0.01 < $actuel) {
                        $segment = array_reverse(array_slice($route, $i, $j - $i + 1));
                        array_splice($route, $i, $j - $i + 1, $segment);
                        $ameliore = true;
                    }
                }
            }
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
        $tri = $request->query->get('tri', 'client');

        // On mémorise la dernière tournée en session pour permettre le changement de tri en GET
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

        $etapes = [];
        foreach ($donneesTournee['arrets'] as $arret) {
            $depot = $depotRepository->find((int) $arret['id']);
            if (!$depot) {
                continue;
            }

            $nbPaniers = max(1, (int) ($arret['nb_paniers'] ?? 1));

            // Lignes prêtes à être reliées aux vrais PanierLivraison / Adherent en base
            $livraisons = [];
            for ($k = 1; $k <= $nbPaniers; $k++) {
                $livraisons[] = [
                    'client_nom' => sprintf('Adhérent #%02d (%s)', $k, $depot->getVille()),
                    'client_tel' => '06 -- -- -- --',
                    'type_produit' => ($k % 3 === 0) ? 'Grand panier légumes bio' : 'Panier légumes bio',
                    'quantite' => 1,
                ];
            }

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
                'est_livree' => false,
                'etapes' => $etapes,
            ],
        ], $tri);

        return $this->render('carte_livraison/feuille_de_route.html.twig', $donneesPreparees);
    }
}
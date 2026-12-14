<?php

namespace App\Service;

class FeuilleDeRouteService
{
    /**
     * Prépare les données de la feuille de route (tri, synthèses par dépôt et totaux de tournée).
     *
     * @param array  $tourneesBrutes Liste des tournées avec leurs étapes ordonnées et leurs livraisons
     * @param string $tri            'client' ou 'produit'
     */
    public function preparerDonnees(array $tourneesBrutes): array
    {
        $tourneesPreparees = [];

        foreach ($tourneesBrutes as $tournee) {
            $typesProduits = [];
            $totauxTournee = [];
            $totalGeneralTournee = 0;
            $etapesPreparees = [];

            foreach ($tournee['etapes'] ?? [] as $index => $etape) {
                $livraisons = $etape['livraisons'] ?? [];

                usort($livraisons, static fn (array $a, array $b): int =>
                    strcasecmp($a['client_nom'] ?? '', $b['client_nom'] ?? '')
                    ?: strcasecmp($a['type_produit'] ?? '', $b['type_produit'] ?? '')
                );

                // Synthèse des quantités par type de produit pour ce point de dépôt
                $syntheseDepot = [];
                $totalDepot = 0;

                foreach ($livraisons as $ligne) {
                    $type = $ligne['type_produit'] ?? 'Panier';
                    $quantite = (int) ($ligne['quantite'] ?? 1);

                    $typesProduits[$type] = true;
                    $syntheseDepot[$type] = ($syntheseDepot[$type] ?? 0) + $quantite;
                    $totauxTournee[$type] = ($totauxTournee[$type] ?? 0) + $quantite;

                    $totalDepot += $quantite;
                    $totalGeneralTournee += $quantite;
                }

                ksort($syntheseDepot);

                $etapesPreparees[] = [
                    'ordre' => $index + 1,
                    'depot' => $etape['depot'] ?? [],
                    'heure_estimee' => $etape['heure_estimee'] ?? '--:--',
                    'livraisons' => $livraisons,
                    'synthese_produits' => $syntheseDepot,
                    'total_produits' => $totalDepot,
                ];
            }

            $listeTypesProduits = array_keys($typesProduits);
            sort($listeTypesProduits);
            ksort($totauxTournee);

            $tourneesPreparees[] = [
                'id' => $tournee['id'] ?? 0,
                'nom' => $tournee['nom'] ?? 'Tournée',
                'date_livraison' => $tournee['date_livraison'] ?? date('d/m/Y'),
                'vehicule' => $tournee['vehicule'] ?? 'Non affecté',
                'chauffeur' => $tournee['chauffeur'] ?? 'Non affecté',
                'depart' => $tournee['depart'] ?? [],
                'est_livree' => (bool) ($tournee['est_livree'] ?? false),
                'types_produits' => $listeTypesProduits,
                'etapes' => $etapesPreparees,
                'totaux_produits' => $totauxTournee,
                'total_general' => $totalGeneralTournee,
            ];
        }

        return ['tournees' => $tourneesPreparees];
    }
}

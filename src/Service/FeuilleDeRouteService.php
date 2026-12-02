<?php

namespace App\Service;

class FeuilleDeRouteService
{
    public const COLONNES_PRODUITS = ['simp', 'fami', 'f1', 'f2', 'f3', 'f4', 'oeu'];

    /**
     * Prépare les données de la feuille de route (1 page récapitulative par tournée).
     *
     * @param array  $tourneesBrutes Liste des tournées avec leurs étapes ordonnées et leurs livraisons
     * @param string $tri            'client' ou 'produit'
     */
    public function preparerDonnees(array $tourneesBrutes, string $tri = 'client'): array
    {
        $triValide = in_array($tri, ['client', 'produit'], true) ? $tri : 'client';
        $tourneesPreparees = [];

        foreach ($tourneesBrutes as $tournee) {
            $totauxColonnes = array_fill_keys(self::COLONNES_PRODUITS, 0);
            $totalGeneralTournee = 0;
            $etapesPreparees = [];

            foreach ($tournee['etapes'] ?? [] as $index => $etape) {
                $livraisons = $etape['livraisons'] ?? [];
                $colonnesDepot = array_fill_keys(self::COLONNES_PRODUITS, 0);
                $totalDepot = 0;

                foreach ($livraisons as $ligne) {
                    $code = $this->resoudreCodeColonne((string) ($ligne['type_produit'] ?? ''));
                    $quantite = (int) ($ligne['quantite'] ?? 1);

                    $colonnesDepot[$code] += $quantite;
                    $totauxColonnes[$code] += $quantite;
                    $totalDepot += $quantite;
                    $totalGeneralTournee += $quantite;
                }

                $etapesPreparees[] = [
                    'ordre' => $index + 1,
                    'depot' => $etape['depot'] ?? [],
                    'heure_estimee' => $etape['heure_estimee'] ?? '--:--',
                    'colonnes' => $colonnesDepot,
                    'total_produits' => $totalDepot,
                ];
            }

            $tourneesPreparees[] = [
                'id' => $tournee['id'] ?? 0,
                'nom' => $tournee['nom'] ?? 'Tournée',
                'date_livraison' => $tournee['date_livraison'] ?? date('d/m/Y'),
                'vehicule' => $tournee['vehicule'] ?? 'Non affecté',
                'chauffeur' => $tournee['chauffeur'] ?? 'Non affecté',
                'est_livree' => (bool) ($tournee['est_livree'] ?? false),
                'colonnes_produits' => self::COLONNES_PRODUITS,
                'etapes' => $etapesPreparees,
                'totaux_colonnes' => $totauxColonnes,
                'total_general' => $totalGeneralTournee,
            ];
        }

        return [
            'tri' => $triValide,
            'tournees' => $tourneesPreparees,
        ];
    }

    private function resoudreCodeColonne(string $libelleProduit): string
    {
        $nom = mb_strtolower($libelleProduit, 'UTF-8');

        return match (true) {
            str_contains($nom, 'famil') || str_contains($nom, 'grand') => 'fami',
            str_contains($nom, 'œuf') || str_contains($nom, 'oeuf') => 'oeu',
            str_contains($nom, 'fruit') && (str_contains($nom, '4') || str_contains($nom, 'entreprise')) => 'f4',
            str_contains($nom, 'fruit') && str_contains($nom, '3') => 'f3',
            str_contains($nom, 'fruit') && str_contains($nom, '2') => 'f2',
            str_contains($nom, 'fruit') => 'f1',
            default => 'simp',
        };
    }
}
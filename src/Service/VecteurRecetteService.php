<?php

namespace App\Service;

use App\Entity\Recette;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class VecteurRecetteService
{
    public const DIMENSION = 768;

    private const MOTS_VIDES = [
        'les', 'des', 'une', 'pour', 'avec', 'dans', 'par', 'sur', 'aux', 'est',
        'son', 'ses', 'leur', 'mais', 'plus', 'tout', 'tous', 'bien', 'très',
        'faire', 'mettre', 'ajouter', 'puis', 'environ', 'minutes', 'min',
    ];

    /**
     * Regroupements sémantiques culinaires et saisonniers pour rapprocher
     * des recettes qui n'utilisent pas exactement les mêmes mots.
     */
    private const FAMILLES_SEMANTIQUES = [
        'soupe' => ['soupe', 'veloute', 'potage', 'bouillon', 'creme', 'mouline', 'mixe', 'chaud'],
        'courge' => ['potimarron', 'courge', 'butternut', 'citrouille', 'potiron', 'automne', 'hiver'],
        'racine' => ['carotte', 'panais', 'navet', 'celeri', 'betterave', 'topinambour', 'rutabaga', 'hiver'],
        'feuille' => ['blette', 'epinard', 'chou', 'poireau', 'salade', 'mache', 'endive'],
        'gratin' => ['gratin', 'four', 'roti', 'tarte', 'quiche', 'cake', 'clafoutis'],
        'mijote' => ['mijote', 'potee', 'ragout', 'poelee', 'fondue', 'braise', 'reconfortant'],
        'frais' => ['salade', 'frais', 'ete', 'printemps', 'cru', 'vinaigrette', 'tomate', 'courgette', 'concombre'],
        'sucre' => ['fruit', 'pomme', 'poire', 'compote', 'crumble', 'gateau', 'tarte', 'dessert', 'fraise'],
        'oeuf' => ['oeuf', 'omelette', 'quiche', 'flan', 'frittata', 'brouille'],
        'rapide' => ['rapide', 'express', 'facile', 'simple', 'vite'],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly HttpClientInterface $httpClient,
        private readonly ?string $embeddingApiUrl = null,
    ) {
    }

    /**
     * Génère un vecteur de 768 flottants au format PostgreSQL pgvector : "[0.0123,-0.0456,...]".
     */
    public function genererVecteurSql(string $texte): string
    {
        $vecteur = $this->appelerApiExterneSiConfiguree($texte) ?? $this->genererVecteurLocal($texte);

        return '[' . implode(',', array_map(
            static fn (float $v): string => sprintf('%.6f', $v),
            $vecteur
        )) . ']';
    }

    /**
     * Met à jour tsv_recherche (pondéré A/B/C/D) et embedding (VECTOR 768) directement en SQL.
     * Ne modifie pas titre/description/instructions pour ne pas re-déclencher trg_recette_tsv.
     */
    public function indexerRecette(Recette $recette): void
    {
        if ($recette->getId() === null) {
            return;
        }

        $nomsIngredients = [];
        foreach ($recette->getIngredients() as $ligne) {
            $nom = $ligne->getIngredient()?->getNom();
            if ($nom) {
                $nomsIngredients[] = $nom;
            }
        }

        $nomsProduits = [];
        foreach ($recette->getProduits() as $produit) {
            if ($produit->getNom()) {
                $nomsProduits[] = $produit->getNom();
            }
        }

        $libelleSaison = trim(implode(' ', array_filter([
            $this->libelleSaison($recette->getSaisonCulturale()),
            $recette->getSaison()?->getLibelle(),
        ])));

        $texteIngredientsEtPaniers = implode(' ', array_merge($nomsIngredients, $nomsProduits, [$libelleSaison]));

        // Texte riche pondéré pour l'embedding vectoriel
        $texteComplet = implode(' ', [
            $recette->getTitre() ?? '',
            $recette->getTitre() ?? '',
            $texteIngredientsEtPaniers,
            $texteIngredientsEtPaniers,
            $recette->getDescription() ?? '',
            $recette->getInstructions() ?? '',
        ]);

        $vecteurSql = $this->genererVecteurSql($texteComplet);

        $this->connection->executeStatement(
            "UPDATE recette
             SET tsv_recherche =
                     setweight(to_tsvector('french', coalesce(:titre, '')), 'A') ||
                     setweight(to_tsvector('french', coalesce(:meta, '')), 'B') ||
                     setweight(to_tsvector('french', coalesce(:description, '')), 'C') ||
                     setweight(to_tsvector('french', coalesce(:instructions, '')), 'D'),
                 embedding = CAST(:vecteur AS vector)
             WHERE id = :id",
            [
                'titre' => $recette->getTitre() ?? '',
                'meta' => $texteIngredientsEtPaniers,
                'description' => $recette->getDescription() ?? '',
                'instructions' => $recette->getInstructions() ?? '',
                'vecteur' => $vecteurSql,
                'id' => $recette->getId(),
            ]
        );
    }

    public function libelleSaison(string $code): string
    {
        return match ($code) {
            'printemps' => 'Printemps',
            'ete' => 'Été',
            'automne' => 'Automne',
            'hiver' => 'Hiver',
            default => 'Toutes saisons',
        };
    }

    public function saisonActuelle(): string
    {
        $mois = (int) date('n');

        return match (true) {
            $mois >= 3 && $mois <= 5 => 'printemps',
            $mois >= 6 && $mois <= 8 => 'ete',
            $mois >= 9 && $mois <= 11 => 'automne',
            default => 'hiver',
        };
    }

    /**
     * @return float[]|null
     */
    private function appelerApiExterneSiConfiguree(string $texte): ?array
    {
        $url = $this->embeddingApiUrl ?: ($_ENV['EMBEDDING_API_URL'] ?? null);
        if (!$url) {
            return null;
        }

        try {
            $reponse = $this->httpClient->request('POST', $url, [
                'json' => [
                    'model' => $_ENV['EMBEDDING_MODEL'] ?? 'nomic-embed-text',
                    'prompt' => mb_substr($texte, 0, 2000),
                ],
                'timeout' => 4,
            ]);

            $donnees = $reponse->toArray(false);
            $vecteur = $donnees['embedding'] ?? null;

            if (is_array($vecteur) && count($vecteur) === self::DIMENSION) {
                return array_map('floatval', $vecteur);
            }
        } catch (\Throwable) {
            // Repli transparent vers la vectorisation locale
        }

        return null;
    }

    /**
     * Projection sémantique locale en 768 dimensions (mots normalisés + trigrammes + familles culinaires),
     * normalisée L2 pour un calcul cosinus exact via pgvector (<=>).
     *
     * @return float[]
     */
    private function genererVecteurLocal(string $texte): array
    {
        $vecteur = array_fill(0, self::DIMENSION, 0.0);
        $normalise = $this->normaliserTexte($texte);
        $mots = preg_split('/\s+/', $normalise, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($mots as $mot) {
            if (strlen($mot) < 3 || in_array($mot, self::MOTS_VIDES, true)) {
                continue;
            }

            // Racine simple (supprime les pluriels / terminaisons fréquentes)
            $racine = $this->simplifierMot($mot);
            $this->ajouterComposante($vecteur, 'mot:' . $racine, 2.2);

            // Trigrammes de caractères pour tolérer les fautes d'orthographe
            $len = strlen($racine);
            for ($i = 0; $i <= $len - 3; $i++) {
                $trigramme = substr($racine, $i, 3);
                $this->ajouterComposante($vecteur, 'tri:' . $trigramme, 0.6);
            }

            // Expansion vers les familles sémantiques culinaires
            foreach (self::FAMILLES_SEMANTIQUES as $famille => $termes) {
                foreach ($termes as $terme) {
                    if (str_starts_with($racine, substr($terme, 0, min(5, strlen($terme))))) {
                        $this->ajouterComposante($vecteur, 'concept:' . $famille, 2.8);
                        break;
                    }
                }
            }
        }

        // Normalisation L2
        $normeCarree = 0.0;
        foreach ($vecteur as $v) {
            $normeCarree += $v * $v;
        }
        $norme = sqrt($normeCarree);

        if ($norme > 0.0) {
            for ($i = 0; $i < self::DIMENSION; $i++) {
                $vecteur[$i] /= $norme;
            }
        } else {
            // Vecteur unitaire neutre si texte vide (évite division par 0 dans pgvector)
            $vecteur[0] = 1.0;
        }

        return $vecteur;
    }

    /**
     * @param float[] $vecteur
     */
    private function ajouterComposante(array &$vecteur, string $cle, float $poids): void
    {
        $hash1 = crc32($cle);
        $hash2 = crc32('s:' . $cle);
        $index = abs($hash1) % self::DIMENSION;
        $signe = ($hash2 & 1) === 0 ? 1.0 : -1.0;
        $vecteur[$index] += $signe * $poids;
    }

    private function normaliserTexte(string $texte): string
    {
        $texte = mb_strtolower($texte, 'UTF-8');
        $remplacements = [
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae',
        ];
        $texte = strtr($texte, $remplacements);

        return (string) preg_replace('/[^a-z0-9]+/', ' ', $texte);
    }

    private function simplifierMot(string $mot): string
    {
        if (strlen($mot) > 4 && (str_ends_with($mot, 's') || str_ends_with($mot, 'x'))) {
            $mot = substr($mot, 0, -1);
        }
        if (strlen($mot) > 5 && str_ends_with($mot, 'e')) {
            $mot = substr($mot, 0, -1);
        }

        return $mot;
    }
}
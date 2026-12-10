<?php

namespace App\Repository;

use App\Entity\Recette;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Recette>
 */
class RecetteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Recette::class);
    }

    /**
     * Recherche rapide dans la base nationale commune (TSVECTOR + pg_trgm + pgvector).
     *
     * @return array<int, array{recette: Recette, score_texte: float, score_vecteur: float, score_global: float}>
     */
    public function rechercherHybride(
        string $terme = '',
        ?string $vecteurRequete = null,
        ?int $idProduit = null,
        ?string $saisonCulturale = null,
        ?int $idSaison = null,
        string $mode = 'hybride',
        ?int $idStructure = null,
        bool $uniquementNational = true,
        int $limite = 24
    ): array {
        $conn = $this->getEntityManager()->getConnection();
        $terme = trim($terme);
        $params = ['limite' => $limite];
        $conditions = [];

        // Consigne réseau : le front-office de tous les Jardins pioche dans la base nationale commune
        if ($uniquementNational) {
            $conditions[] = 'r.partage_national = TRUE';
        }

        if ($idStructure !== null && $idStructure > 0) {
            $conditions[] = 'r.id_structure_origine = :idStructure';
            $params['idStructure'] = $idStructure;
        }

        if ($idProduit !== null && $idProduit > 0) {
            $conditions[] = 'EXISTS (SELECT 1 FROM recette_produit rp WHERE rp.id_recette = r.id AND rp.id_produit = :idProduit)';
            $params['idProduit'] = $idProduit;
        }

        if ($saisonCulturale !== null && $saisonCulturale !== '' && $saisonCulturale !== 'toutes') {
            $conditions[] = "(r.saison_culturale = :saisonCulturale OR r.saison_culturale = 'toutes')";
            $params['saisonCulturale'] = $saisonCulturale;
        }

        if ($idSaison !== null && $idSaison > 0) {
            $conditions[] = 'r.id_saison = :idSaison';
            $params['idSaison'] = $idSaison;
        }

        if ($terme !== '' && $vecteurRequete !== null) {
            $params['terme'] = $terme;
            $params['vecteur'] = $vecteurRequete;

            $exprTexte = "GREATEST(COALESCE(ts_rank_cd(r.tsv_recherche, websearch_to_tsquery('french', :terme)), 0), similarity(r.titre, :terme))";
            $exprVecteur = 'CASE WHEN r.embedding IS NOT NULL THEN GREATEST(0, 1 - (r.embedding <=> CAST(:vecteur AS vector))) ELSE 0 END';

            if ($mode === 'vectoriel') {
                // Tri direct sur <=> ASC pour exploiter l'index HNSW pgvector
                $conditions[] = 'r.embedding IS NOT NULL';
                $where = 'WHERE ' . implode(' AND ', $conditions);
                $sql = "
                    SELECT r.id,
                           0.0 AS score_texte,
                           GREATEST(0, 1 - (r.embedding <=> CAST(:vecteur AS vector))) AS score_vecteur,
                           GREATEST(0, 1 - (r.embedding <=> CAST(:vecteur AS vector))) AS score_global
                    FROM recette r
                    {$where}
                    ORDER BY r.embedding <=> CAST(:vecteur AS vector) ASC
                    LIMIT :limite
                ";
            } elseif ($mode === 'textuel') {
                $conditions[] = "(r.tsv_recherche @@ websearch_to_tsquery('french', :terme) OR similarity(r.titre, :terme) >= 0.25)";
                $where = 'WHERE ' . implode(' AND ', $conditions);
                $sql = "
                    SELECT r.id,
                           {$exprTexte} AS score_texte,
                           0.0 AS score_vecteur,
                           {$exprTexte} AS score_global
                    FROM recette r
                    {$where}
                    ORDER BY score_global DESC, r.titre ASC
                    LIMIT :limite
                ";
            } else {
                $conditions[] = "(r.tsv_recherche @@ websearch_to_tsquery('french', :terme) OR similarity(r.titre, :terme) >= 0.25 OR (r.embedding IS NOT NULL AND (r.embedding <=> CAST(:vecteur AS vector)) <= 0.85))";
                $where = 'WHERE ' . implode(' AND ', $conditions);
                $sql = "
                    SELECT r.id,
                           {$exprTexte} AS score_texte,
                           {$exprVecteur} AS score_vecteur,
                           (({$exprTexte}) * 0.55 + ({$exprVecteur}) * 0.45) AS score_global
                    FROM recette r
                    {$where}
                    ORDER BY score_global DESC, r.titre ASC
                    LIMIT :limite
                ";
            }
        } else {
            $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
            $sql = "
                SELECT r.id, 0.0 AS score_texte, 0.0 AS score_vecteur, 0.0 AS score_global
                FROM recette r
                {$where}
                ORDER BY r.titre ASC
                LIMIT :limite
            ";
        }

        $lignes = $conn->fetchAllAssociative($sql, $params);
        if (empty($lignes)) {
            return [];
        }

        // Hydratation légère : pas de join sur ingredients pour éviter le produit cartésien sur la liste
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $lignes);
        $recettes = $this->createQueryBuilder('r')
            ->leftJoin('r.structureOrigine', 'so')->addSelect('so')
            ->leftJoin('r.produits', 'p')->addSelect('p')
            ->andWhere('r.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $parId = [];
        foreach ($recettes as $recette) {
            $parId[$recette->getId()] = $recette;
        }

        $resultats = [];
        foreach ($lignes as $ligne) {
            $id = (int) $ligne['id'];
            if (isset($parId[$id])) {
                $resultats[] = [
                    'recette' => $parId[$id],
                    'score_texte' => (float) $ligne['score_texte'],
                    'score_vecteur' => (float) $ligne['score_vecteur'],
                    'score_global' => (float) $ligne['score_global'],
                ];
            }
        }

        return $resultats;
    }

    /**
     * Retourne les recettes similaires de la base nationale via l'index HNSW pgvector.
     *
     * @return array<int, array{recette: Recette, similarite: float}>
     */
    public function trouverSimilaires(Recette $recette, int $limite = 4): array
    {
        if ($recette->getId() === null) {
            return [];
        }

        $conn = $this->getEntityManager()->getConnection();
        $lignes = $conn->fetchAllAssociative(
            'SELECT r.id,
                    GREATEST(0, 1 - (r.embedding <=> cible.embedding)) AS similarite
             FROM recette r
             CROSS JOIN (SELECT embedding FROM recette WHERE id = :id) cible
             WHERE r.id <> :id
               AND r.partage_national = TRUE
               AND r.embedding IS NOT NULL
               AND cible.embedding IS NOT NULL
             ORDER BY r.embedding <=> cible.embedding ASC
             LIMIT :limite',
            [
                'id' => $recette->getId(),
                'limite' => $limite,
            ]
        );

        if (empty($lignes)) {
            return [];
        }

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $lignes);
        $entites = $this->findBy(['id' => $ids]);
        $parId = [];
        foreach ($entites as $entite) {
            $parId[$entite->getId()] = $entite;
        }

        $resultats = [];
        foreach ($lignes as $ligne) {
            $id = (int) $ligne['id'];
            if (isset($parId[$id])) {
                $resultats[] = [
                    'recette' => $parId[$id],
                    'similarite' => round(((float) $ligne['similarite']) * 100),
                ];
            }
        }

        return $resultats;
    }
}
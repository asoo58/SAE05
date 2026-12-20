<?php

namespace App\Repository;

use App\Entity\Abonnement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Requêtes personnalisées sur les abonnements adhérents.
 *
 * @extends ServiceEntityRepository<Abonnement>
 */
class AbonnementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Abonnement::class);
    }

    /**
     * Compte en une seule requête SQL agrégée (GROUP BY) le nombre d'abonnements actifs
     * à une date donnée pour chaque point de dépôt.
     *
     * @return array<int, int> Map [id_depot => nombre_abonnements_actifs]
     */
    public function compterActifsParDepot(\DateTimeInterface $date): array
    {
        $lignes = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.depot) AS depot_id')
            ->addSelect('COUNT(a.id) AS abonnements_actifs')
            ->andWhere('a.depot IS NOT NULL')
            ->andWhere('a.statut = :statut')
            ->andWhere('a.date_debut <= :date')
            ->andWhere('a.date_fin >= :date')
            ->setParameter('statut', 'actif')
            ->setParameter('date', $date->format('Y-m-d'))
            ->groupBy('depot_id')
            ->getQuery()
            ->getArrayResult();

        $comptesParDepot = [];
        foreach ($lignes as $ligne) {
            $comptesParDepot[(int) $ligne['depot_id']] = (int) $ligne['abonnements_actifs'];
        }

        return $comptesParDepot;
    }
}

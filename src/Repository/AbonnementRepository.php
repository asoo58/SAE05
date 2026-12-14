<?php

namespace App\Repository;

use App\Entity\Abonnement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Abonnement>
 */
class AbonnementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Abonnement::class);
    }

    /** @return array<int, int> Nombre d'abonnements actifs par identifiant de dépôt. */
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

//    /**
//     * @return Abonnement[] Returns an array of Abonnement objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('a')
//            ->andWhere('a.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('a.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Abonnement
//    {
//        return $this->createQueryBuilder('a')
//            ->andWhere('a.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}

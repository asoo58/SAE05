<?php

namespace App\Repository;

use App\Entity\Tournee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tournee>
 */
class TourneeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tournee::class);
    }

    /** @return Tournee[] */
    public function findAllWithStops(): array
    {
        return $this->createQueryBuilder('t')
            ->leftJoin('t.etapeTournees', 'e')->addSelect('e')
            ->leftJoin('e.depot', 'd')->addSelect('d')
            ->orderBy('t.nom', 'ASC')
            ->addOrderBy('e.ordrePassage', 'ASC')
            ->getQuery()
            ->getResult();
    }

//    /**
//     * @return Tournee[] Returns an array of Tournee objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('t')
//            ->andWhere('t.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('t.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Tournee
//    {
//        return $this->createQueryBuilder('t')
//            ->andWhere('t.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}

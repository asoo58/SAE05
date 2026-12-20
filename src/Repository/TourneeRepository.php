<?php

namespace App\Repository;

use App\Entity\Structure;
use App\Entity\Tournee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Requêtes optimisées sur les tournées de livraison (jointures préchargées pour éviter les N+1).
 *
 * @extends ServiceEntityRepository<Tournee>
 */
class TourneeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tournee::class);
    }

    /**
     * Charge toutes les tournées avec leurs étapes et dépôts associés en une seule requête SQL.
     *
     * @return Tournee[]
     */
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

    /**
     * Charge une tournée précise avec ses étapes et dépôts associés en une seule requête SQL.
     */
    public function findOneWithStops(int $id): ?Tournee
    {
        return $this->createQueryBuilder('t')
            ->leftJoin('t.etapeTournees', 'e')->addSelect('e')
            ->leftJoin('e.depot', 'd')->addSelect('d')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Retourne en une seule requête scalaire tous les codes de tournée d'une structure
     * correspondant au préfixe donné (évite une boucle de SELECT pour garantir l'unicité).
     *
     * @return string[]
     */
    public function findCodesStartingWith(string $prefixe, Structure $structure, ?int $excludeTourneeId = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->select('t.code_tournee')
            ->where('t.structure = :structure')
            ->andWhere('t.code_tournee = :exact OR t.code_tournee LIKE :like')
            ->setParameter('structure', $structure)
            ->setParameter('exact', $prefixe)
            ->setParameter('like', $prefixe . '-%');

        if ($excludeTourneeId !== null) {
            $qb->andWhere('t.id != :excludeId')
                ->setParameter('excludeId', $excludeTourneeId);
        }

        return array_column($qb->getQuery()->getScalarResult(), 'code_tournee');
    }
}

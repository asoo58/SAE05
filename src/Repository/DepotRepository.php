<?php

namespace App\Repository;

use App\Entity\Depot;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Requêtes optimisées sur les points de dépôt.
 *
 * @extends ServiceEntityRepository<Depot>
 */
class DepotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Depot::class);
    }

    /**
     * Retourne les dépôts géolocalisés triés par nom en hydratation tableau légère
     * (évite d'instancier des entités Doctrine complètes et des proxies sur la carte).
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllGeolocalisesTries(): array
    {
        return $this->createQueryBuilder('d')
            ->select(
                'd.id',
                'd.nom',
                'd.categorie',
                'd.texte_reserve',
                'd.mot_de_passe_depot',
                'd.latitude',
                'd.longitude',
                'd.adresse',
                'd.code_postal',
                'd.ville',
                'd.capacite_max_paniers',
                'd.referent_nom',
                'd.referent_tel'
            )
            ->where('d.latitude IS NOT NULL')
            ->andWhere('d.longitude IS NOT NULL')
            ->orderBy('d.nom', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }
}

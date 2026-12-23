<?php

namespace App\Repository;

use App\Entity\Vehicule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Requêtes optimisées sur les véhicules de livraison.
 *
 * @extends ServiceEntityRepository<Vehicule>
 */
class VehiculeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vehicule::class);
    }

    /**
     * Retourne uniquement les champs utiles à la planification en hydratation tableau légère.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllPourPlanification(): array
    {
        return $this->createQueryBuilder('v')
            ->select('v.id', 'v.nom_modele', 'v.immatriculation', 'v.capacite_panier', 'v.actif')
            ->orderBy('v.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }
}

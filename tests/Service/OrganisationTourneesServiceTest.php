<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\LivraisonTournee;
use App\Entity\Tournee;
use App\Service\Exception\OrganisationConcurrenteException;
use App\Service\ItineraireTourneesService;
use App\Service\OrganisationTourneesService;
use App\Service\ServiceVolumeLivraison;
use App\Tests\Support\TourneesDatabaseTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OrganisationTourneesServiceTest extends WebTestCase
{
    use TourneesDatabaseTrait;

    public function testChauffeurDisplayNameUsesNumeroPermisFromMainEntity(): void
    {
        $this->createTourneesClient();
        $donnees = $this->seedOrganisation();

        $service = $this->getService(OrganisationTourneesService::class);

        self::assertSame(
            sprintf('Chauffeur #%d — %s', $donnees['chauffeur']->getId(), $donnees['permis']),
            $service->nomChauffeur($donnees['chauffeur'])
        );
    }

    public function testPrevisualiserCalculatesPlanWithoutChangingDatabase(): void
    {
        $this->createTourneesClient();
        $donnees = $this->seedOrganisation();

        $apercu = $this->getService(OrganisationTourneesService::class)->previsualiser($donnees['structure']);

        self::assertSame(5, $apercu['paniers_total']);
        self::assertSame(1, $apercu['vehicules_total']);
        self::assertSame($donnees['immatriculation'], $apercu['vehicules'][0]['immatriculation']);
        self::assertSame(0, $this->em()->getRepository(Tournee::class)->count([]));
        $assignes = $this->em()->createQuery(
            'SELECT COUNT(p.id) FROM App\Entity\PanierLivraison p WHERE p.livraisonTournee IS NOT NULL'
        )->getSingleScalarResult();
        self::assertSame(0, (int) $assignes);
    }

    public function testObsoletePlanThrowsConcurrentOrganisationException(): void
    {
        $this->createTourneesClient();
        $donnees = $this->seedOrganisation();
        $date = new \DateTimeImmutable('2026-12-20');
        $planAttendu = [(string) $donnees['depot1']->getId() => 50];
        $affectations = [(string) $donnees['vehicule']->getId() => (string) $donnees['chauffeur']->getId()];

        try {
            $this->getService(OrganisationTourneesService::class)->organiserAvecAffectations(
                $donnees['structure'],
                $date,
                $affectations,
                $planAttendu
            );
            self::fail('Une OrganisationConcurrenteException était attendue.');
        } catch (OrganisationConcurrenteException $exception) {
            self::assertStringContainsString('Recalculez le plan avant de créer les tournées.', $exception->getMessage());
        }

        self::assertSame(0, $this->em()->getRepository(Tournee::class)->count([]));
        self::assertSame(0, $this->em()->getRepository(LivraisonTournee::class)->count([]));
    }

    public function testOrganisationAssignsPaniersThroughMainRelation(): void
    {
        $this->createTourneesClient();
        $donnees = $this->seedOrganisation();

        $resultat = $this->getService(OrganisationTourneesService::class)->organiserAvecAffectations(
            $donnees['structure'],
            new \DateTimeImmutable('2026-12-21'),
            [(string) $donnees['vehicule']->getId() => (string) $donnees['chauffeur']->getId()]
        );

        self::assertCount(1, $resultat['tournees']);
        self::assertSame(5, $resultat['tournees'][0]['charge']);
        self::assertSame(1, $this->em()->getRepository(Tournee::class)->count([]));
        self::assertSame(1, $this->em()->getRepository(LivraisonTournee::class)->count([]));

        $assignes = $this->em()->createQuery(
            'SELECT COUNT(p.id) FROM App\Entity\PanierLivraison p WHERE p.livraisonTournee IS NOT NULL'
        )->getSingleScalarResult();
        self::assertSame(5, (int) $assignes);
    }

    public function testItineraireServiceReordersAndRefusesInvalidBoundary(): void
    {
        $this->createTourneesClient();
        $donnees = $this->seedItineraire();

        $service = $this->getService(ItineraireTourneesService::class);

        self::assertTrue($service->deplacer($donnees['tourneeA'], $donnees['depot1'], 'bas'));
        self::assertSame(
            [$donnees['depot2']->getId(), $donnees['depot1']->getId()],
            $this->ordreDesDepots($donnees['tourneeA'])
        );

        self::assertFalse($service->deplacer($donnees['tourneeA'], $donnees['depot1'], 'bas'));
        self::assertTrue($service->deplacer($donnees['tourneeA'], $donnees['depot1'], 'haut'));
        self::assertSame(
            [$donnees['depot1']->getId(), $donnees['depot2']->getId()],
            $this->ordreDesDepots($donnees['tourneeA'])
        );
    }

    public function testVolumeServiceRefusesCapacityOverflow(): void
    {
        $this->createTourneesClient();
        $donnees = $this->seedOrganisation();

        $service = $this->getService(ServiceVolumeLivraison::class);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Le dépôt Dépôt test A a 21 paniers à livrer, au-delà de sa capacité de 10.');

        $service->planifier([
            ['depot' => $donnees['depot1'], 'nombre' => 21],
        ], [$donnees['vehicule']]);
    }

    /**
     * @template T of object
     * @param class-string<T> $serviceId
     * @return T
     */
    private function getService(string $serviceId): object
    {
        $service = static::getContainer()->get($serviceId);
        self::assertInstanceOf($serviceId, $service);

        return $service;
    }

    /**
     * @return list<int>
     */
    private function ordreDesDepots(Tournee $tournee): array
    {
        $etapes = $this->em()->getRepository(\App\Entity\EtapeTournee::class)->findBy(
            ['tournee' => $tournee],
            ['ordrePassage' => 'ASC']
        );

        return array_values(array_map(
            static fn (\App\Entity\EtapeTournee $etape): int => (int) $etape->getDepot()?->getId(),
            $etapes
        ));
    }
}

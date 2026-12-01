<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\LivraisonTournee;
use App\Entity\PanierLivraison;
use App\Entity\Tournee;
use App\Tests\Support\TourneesDatabaseTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class TourneesControllerTest extends WebTestCase
{
    use TourneesDatabaseTrait;

    public function testOrganisationPageIsPublicAndHasNoLoginButton(): void
    {
        $client = $this->createTourneesClient();

        $client->request('GET', '/tournees');

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Organiser les tournées de livraison', $html);
        self::assertStringNotContainsString('btn-modern', $html);
        self::assertStringNotContainsString('Connexion</span>', $html);
    }

    public function testListPageIgnoresInvalidFiltersInsteadOfShowingAnError(): void
    {
        $client = $this->createTourneesClient();

        $client->request('GET', '/tournees/liste?structure=pas-un-id&date=2026-13-99');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'Aucune tournée organisée',
            (string) $client->getResponse()->getContent()
        );
    }

    public function testPlanRejectsInvalidJson(): void
    {
        $client = $this->createTourneesClient();

        $client->request(
            'POST',
            '/tournees/plan',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            '{pas du json'
        );

        self::assertResponseStatusCodeSame(400);
        self::assertSame(
            'Le corps de la requête doit être un JSON valide.',
            $this->responseJson($client)['message']
        );
    }

    public function testPlanRejectsInvalidStructureId(): void
    {
        $client = $this->createTourneesClient();

        $this->postJson($client, '/tournees/plan', [
            'structure_id' => 'pas-un-id',
            'date_livraison' => '2026-12-15',
        ]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(
            'L’identifiant de la structure est invalide.',
            $this->responseJson($client)['message']
        );
    }

    public function testPlanRejectsMissingOrInvalidDate(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedOrganisation();
        $structureId = $donnees['structure']->getId();

        $this->postJson($client, '/tournees/plan', ['structure_id' => $structureId]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(
            'Le champ date_livraison (format YYYY-MM-DD) est requis.',
            $this->responseJson($client)['message']
        );

        $this->postJson($client, '/tournees/plan', [
            'structure_id' => $structureId,
            'date_livraison' => '15/12/2026',
        ]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('La date de livraison est invalide.', $this->responseJson($client)['message']);
    }

    public function testPlanReturnsComputedPlanWithoutWritingAnything(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedOrganisation();

        $this->postJson($client, '/tournees/plan', [
            'structure_id' => $donnees['structure']->getId(),
            'date_livraison' => '2026-12-15',
        ]);

        self::assertResponseIsSuccessful();
        $json = $this->responseJson($client);

        self::assertSame('2026-12-15', $json['date_livraison']);
        self::assertSame(5, $json['paniers_total']);
        self::assertSame(1, $json['vehicules_total']);
        self::assertCount(1, $json['vehicules']);
        self::assertSame($donnees['immatriculation'], $json['vehicules'][0]['immatriculation']);
        self::assertSame(5, $json['vehicules'][0]['charge']);

        $quantites = [];
        foreach ($json['paniers_par_depot'] as $ligne) {
            $quantites[(int) $ligne['depot_id']] = $ligne['paniers'];
        }
        self::assertSame(3, $quantites[$donnees['depot1']->getId()]);
        self::assertSame(2, $quantites[$donnees['depot2']->getId()]);

        $assignes = $this->em()->createQuery(
            'SELECT COUNT(p.id) FROM App\Entity\PanierLivraison p WHERE p.livraisonTournee IS NOT NULL'
        )->getSingleScalarResult();
        self::assertSame(0, (int) $assignes);
    }

    public function testCreationRejectsObsoletePlanWith409(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedOrganisation();

        $this->postJson($client, '/tournees/creer', [
            'structure_id' => $donnees['structure']->getId(),
            'date_livraison' => '2026-12-16',
            'chauffeurs_par_vehicule' => [
                (string) $donnees['vehicule']->getId() => $donnees['chauffeur']->getId(),
            ],
            'plan_attendu' => [
                (string) $donnees['depot1']->getId() => 99,
            ],
        ]);

        self::assertResponseStatusCodeSame(409);
        $json = $this->responseJson($client);
        self::assertSame('plan_obsolete', $json['code']);
        self::assertStringContainsString('Recalculez le plan avant de créer les tournées.', $json['message']);
        self::assertSame(0, $this->em()->getRepository(Tournee::class)->count([]));
        self::assertSame(0, $this->em()->getRepository(LivraisonTournee::class)->count([]));
    }

    public function testCreationStoresTourneeAndAssignsPaniers(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedOrganisation();
        $date = '2026-12-17';
        $structureId = $donnees['structure']->getId();

        // Reproduit le parcours du navigateur : calcul du plan puis création.
        $this->postJson($client, '/tournees/plan', [
            'structure_id' => $structureId,
            'date_livraison' => $date,
        ]);
        self::assertResponseIsSuccessful();
        $apercu = $this->responseJson($client);

        $planAttendu = [];
        foreach ($apercu['paniers_par_depot'] as $ligne) {
            $planAttendu[(string) $ligne['depot_id']] = $ligne['paniers'];
        }

        $this->postJson($client, '/tournees/creer', [
            'structure_id' => $structureId,
            'date_livraison' => $date,
            'chauffeurs_par_vehicule' => [
                (string) $apercu['vehicules'][0]['vehicule_id'] => $donnees['chauffeur']->getId(),
            ],
            'plan_attendu' => $planAttendu,
        ]);

        self::assertResponseStatusCodeSame(201);
        $json = $this->responseJson($client);
        self::assertSame('Les tournées ont été créées et les paniers affectés.', $json['message']);
        self::assertSame(1, $json['nombre_tournees']);
        self::assertStringContainsString($donnees['permis'], $json['tournees'][0]['chauffeur_nom']);

        self::assertSame(1, $this->em()->getRepository(Tournee::class)->count([]));
        self::assertSame(1, $this->em()->getRepository(LivraisonTournee::class)->count([]));
        self::assertSame(5, $this->em()->getRepository(PanierLivraison::class)->count([
            'livraisonTournee' => $this->em()->getRepository(LivraisonTournee::class)->findAll()[0],
        ]));

        $client->request('GET', '/tournees/liste?structure=' . $structureId . '&date=' . $date);
        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString($donnees['immatriculation'], $html);
        self::assertStringContainsString($donnees['permis'], $html);
    }

    public function testTargetedPreviewReturnsReadableValidationMessages(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedOrganisation();
        $structureId = $donnees['structure']->getId();
        $date = '2026-12-18';

        $this->postJson($client, '/tournees/plan-cible', [
            'structure_id' => $structureId,
            'date_livraison' => $date,
            'lignes' => [],
        ]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('Ajoute au moins un dépôt à la demande.', $this->responseJson($client)['message']);

        $this->postJson($client, '/tournees/plan-cible', [
            'structure_id' => $structureId,
            'date_livraison' => $date,
            'lignes' => [
                ['depot_id' => $donnees['depot1']->getId(), 'quantite' => 99],
            ],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            'Il ne reste que 3 paniers disponibles pour Dépôt test A (99 demandés).',
            $this->responseJson($client)['message']
        );
    }

    public function testTargetedCreationSuccessAssignsOnlyRequestedPaniers(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedOrganisation();
        $structureId = $donnees['structure']->getId();
        $date = '2026-12-19';
        $lignes = [
            ['depot_id' => $donnees['depot1']->getId(), 'quantite' => 2],
        ];

        $this->postJson($client, '/tournees/plan-cible', [
            'structure_id' => $structureId,
            'date_livraison' => $date,
            'lignes' => $lignes,
        ]);
        self::assertResponseIsSuccessful();
        $apercu = $this->responseJson($client);
        self::assertSame($donnees['depot1']->getId(), (int) $apercu['lignes'][0]['depot_id']);
        self::assertSame(2, $apercu['paniers_total']);

        $this->postJson($client, '/tournees/creer-cible', [
            'structure_id' => $structureId,
            'date_livraison' => $date,
            'lignes' => $lignes,
            'chauffeurs_par_vehicule' => [
                (string) $apercu['vehicules'][0]['vehicule_id'] => $donnees['chauffeur']->getId(),
            ],
            'plan_attendu' => $apercu['plan_attendu'],
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(
            'La demande ciblée a été créée et les paniers affectés.',
            $this->responseJson($client)['message']
        );

        $assignes = $this->em()->createQuery(
            'SELECT COUNT(p.id) FROM App\Entity\PanierLivraison p WHERE p.livraisonTournee IS NOT NULL'
        )->getSingleScalarResult();
        $libres = $this->em()->createQuery(
            'SELECT COUNT(p.id) FROM App\Entity\PanierLivraison p WHERE p.livraisonTournee IS NULL'
        )->getSingleScalarResult();

        self::assertSame(2, (int) $assignes);
        self::assertSame(3, (int) $libres);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\EtapeTournee;
use App\Entity\Tournee;
use App\Tests\Support\TourneesDatabaseTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ItineraireTourneesControllerTest extends WebTestCase
{
    use TourneesDatabaseTrait;

    public function testItineraryPageIsPublicAndShowsEmptyState(): void
    {
        $client = $this->createTourneesClient();

        $client->request('GET', '/tournees/itineraire');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'Aucune tournée à afficher',
            (string) $client->getResponse()->getContent()
        );
    }

    public function testInvalidModificationShowsWarningAndKeepsExistingCode(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedItineraire();
        $codeInitial = $donnees['tourneeA']->getCodeTournee();

        $this->postModification($client, $donnees['tourneeA']->getId(), $donnees['structure']->getId(), [
            'code_tournee' => str_repeat('A', 21),
            'nom' => 'Nom inchangé',
            'jour_preparation' => 'Lundi',
            'jour_livraison' => 'Mardi',
            'couleur' => '#2E7D32',
        ]);

        $this->assertFlashAfterRedirect(
            $client,
            'L’identifiant de tournée est obligatoire (20 caractères maximum).'
        );

        $tournee = $this->em()->getRepository(Tournee::class)->find($donnees['tourneeA']->getId());
        self::assertNotNull($tournee);
        self::assertSame($codeInitial, $tournee->getCodeTournee());
    }

    public function testInvalidColorShowsWarning(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedItineraire();

        $this->postModification($client, $donnees['tourneeA']->getId(), $donnees['structure']->getId(), [
            'code_tournee' => 'CODE-A',
            'nom' => 'Nom',
            'jour_preparation' => '',
            'jour_livraison' => '',
            'couleur' => 'vert',
        ]);

        $this->assertFlashAfterRedirect($client, 'La couleur doit être au format #RRGGBB.');
    }

    public function testValidModificationShowsSuccessAndUpdatesTournee(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedItineraire();

        $this->postModification($client, $donnees['tourneeA']->getId(), $donnees['structure']->getId(), [
            'code_tournee' => 'CODE-MAJ-1',
            'nom' => 'Nom mis à jour',
            'jour_preparation' => 'Mercredi',
            'jour_livraison' => 'Jeudi',
            'couleur' => '#ABCDEF',
        ]);

        $this->assertFlashAfterRedirect($client, 'La tournée CODE-MAJ-1 a été mise à jour.');

        $tournee = $this->em()->getRepository(Tournee::class)->find($donnees['tourneeA']->getId());
        self::assertNotNull($tournee);
        self::assertSame('CODE-MAJ-1', $tournee->getCodeTournee());
        self::assertSame('Nom mis à jour', $tournee->getNom());
        self::assertSame('Mercredi', $tournee->getJourPreparation());
        self::assertSame('Jeudi', $tournee->getJourLivraison());
        self::assertSame('#ABCDEF', $tournee->getCouleur());
    }

    public function testMovingLastStepShowsWarningAndKeepsOrder(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedItineraire();

        $client->request('POST', '/tournees/itineraire/' . $donnees['tourneeA']->getId() . '/deplacer', [
            'structure' => $donnees['structure']->getId(),
            'depot' => $donnees['depot2']->getId(),
            'direction' => 'bas',
        ]);

        $this->assertFlashAfterRedirect(
            $client,
            'Ce dépôt ne peut pas être déplacé dans cette direction.'
        );
        self::assertSame(
            [$donnees['depot1']->getId(), $donnees['depot2']->getId()],
            $this->ordreDesDepots($donnees['tourneeA'])
        );
    }

    public function testMovingFirstStepShowsSuccessAndReorders(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedItineraire();

        $client->request('POST', '/tournees/itineraire/' . $donnees['tourneeA']->getId() . '/deplacer', [
            'structure' => $donnees['structure']->getId(),
            'depot' => $donnees['depot1']->getId(),
            'direction' => 'bas',
        ]);

        $this->assertFlashAfterRedirect($client, '« Dépôt test A » a été déplacé dans la tournée ');
        self::assertSame(
            [$donnees['depot2']->getId(), $donnees['depot1']->getId()],
            $this->ordreDesDepots($donnees['tourneeA'])
        );
    }

    public function testAddRemoveAndTransferShowExpectedMessages(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedItineraire();
        $structureId = $donnees['structure']->getId();
        $tourneeAId = $donnees['tourneeA']->getId();
        $tourneeBId = $donnees['tourneeB']->getId();

        $client->request('POST', '/tournees/itineraire/' . $tourneeBId . '/ajouter', [
            'structure' => $structureId,
            'depot' => $donnees['depot1']->getId(),
        ]);
        $this->assertFlashAfterRedirect($client, '« Dépôt test A » a été ajouté à la tournée ');
        self::assertContains($donnees['depot1']->getId(), $this->ordreDesDepots($donnees['tourneeB']));

        $client->request('POST', '/tournees/itineraire/' . $tourneeBId . '/retirer', [
            'structure' => $structureId,
            'depot' => $donnees['depot1']->getId(),
        ]);
        $this->assertFlashAfterRedirect($client, '« Dépôt test A » a été retiré de la tournée ');
        self::assertNotContains($donnees['depot1']->getId(), $this->ordreDesDepots($donnees['tourneeB']));

        $client->request('POST', '/tournees/itineraire/' . $tourneeAId . '/transferer', [
            'structure' => $structureId,
            'depot' => $donnees['depot2']->getId(),
            'cible' => $tourneeBId,
        ]);
        $this->assertFlashAfterRedirect($client, '« Dépôt test B » a été déplacé de la tournée ');
        self::assertSame([$donnees['depot1']->getId()], $this->ordreDesDepots($donnees['tourneeA']));
        self::assertSame([$donnees['depot2']->getId()], $this->ordreDesDepots($donnees['tourneeB']));
    }

    public function testTransferToSameTourneeShowsWarning(): void
    {
        $client = $this->createTourneesClient();
        $donnees = $this->seedItineraire();

        $client->request('POST', '/tournees/itineraire/' . $donnees['tourneeA']->getId() . '/transferer', [
            'structure' => $donnees['structure']->getId(),
            'depot' => $donnees['depot2']->getId(),
            'cible' => $donnees['tourneeA']->getId(),
        ]);

        $this->assertFlashAfterRedirect($client, 'Choisis une autre tournée que la tournée actuelle.');
        self::assertSame(
            [$donnees['depot1']->getId(), $donnees['depot2']->getId()],
            $this->ordreDesDepots($donnees['tourneeA'])
        );
    }

    public function testManipulatingUnknownTourneeReturns404(): void
    {
        $client = $this->createTourneesClient();

        $client->request('POST', '/tournees/itineraire/99999999/modifier', [
            'code_tournee' => 'INEXISTANT',
            'nom' => 'Test',
            'couleur' => '#2E7D32',
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return list<int>
     */
    private function ordreDesDepots(Tournee $tournee): array
    {
        $etapes = $this->em()->getRepository(EtapeTournee::class)->findBy(
            ['tournee' => $tournee],
            ['ordrePassage' => 'ASC']
        );

        return array_values(array_map(
            static fn (EtapeTournee $etape): int => (int) $etape->getDepot()?->getId(),
            $etapes
        ));
    }

    /**
     * @param array<string, string> $formData
     */
    private function postModification(
        \Symfony\Bundle\FrameworkBundle\KernelBrowser $client,
        int $tourneeId,
        int $structureId,
        array $formData
    ): void {
        $client->request(
            'POST',
            '/tournees/itineraire/' . $tourneeId . '/modifier',
            ['structure' => $structureId] + $formData
        );
    }
}

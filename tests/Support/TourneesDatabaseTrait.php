<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Chauffeur;
use App\Entity\Depot;
use App\Entity\EtapeTournee;
use App\Entity\PanierLivraison;
use App\Entity\Structure;
use App\Entity\Tournee;
use App\Entity\Vehicule;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fournit une base isolée pour les tests des tournées.
 *
 * Chaque test travaille dans une transaction annulée ensuite : les créations
 * réelles du service sont donc bien exercées, sans modifier les données de la
 * base de test d'un test à l'autre.
 */
trait TourneesDatabaseTrait
{
    private ?EntityManagerInterface $entityManagerForTest = null;

    protected function createTourneesClient(): KernelBrowser
    {
        $client = static::createClient();

        // Les tests font plusieurs requêtes (POST puis GET de redirection).
        // Sans cela, Symfony rebooterait le noyau entre les requêtes et la
        // transaction d'isolement serait perdue.
        $client->disableReboot();

        $this->entityManagerForTest = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManagerForTest->getConnection()->beginTransaction();

        return $client;
    }

    protected function tearDown(): void
    {
        if ($this->entityManagerForTest?->getConnection()->isTransactionActive()) {
            $this->entityManagerForTest->getConnection()->rollBack();
        }

        $this->entityManagerForTest = null;

        parent::tearDown();
    }

    protected function em(): EntityManagerInterface
    {
        if ($this->entityManagerForTest === null) {
            throw new \LogicException('Appelle d’abord createTourneesClient().');
        }

        return $this->entityManagerForTest;
    }

    /**
     * @return array{
     *     structure: Structure,
     *     depot1: Depot,
     *     depot2: Depot,
     *     vehicule: Vehicule,
     *     chauffeur: Chauffeur,
     *     immatriculation: string,
     *     permis: string
     * }
     */
    protected function seedOrganisation(): array
    {
        $suffix = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $immatriculation = 'TEST-' . $suffix;
        $permis = 'PERMIS-' . $suffix;

        $structure = (new Structure())
            ->setNomCommercial('Structure test ' . $suffix)
            ->setRaisonSocial('Structure test ' . $suffix)
            ->setSiegeSocialAdresse('1 rue du Test')
            ->setPointDepartLat('48.8566000')
            ->setPointDepartLng('2.3522000');
        $this->em()->persist($structure);

        $depot1 = $this->creerDepot($structure, 'Dépôt test A', 10, '48.8570000', '2.3530000');
        $depot2 = $this->creerDepot($structure, 'Dépôt test B', 10, '48.8580000', '2.3540000');

        $vehicule = (new Vehicule())
            ->setImmatriculation($immatriculation)
            ->setNomModel('Utilitaire test')
            ->setCapacitePanier(20)
            ->setActif(true)
            ->setStructure($structure);
        $structure->getVehicules()->add($vehicule);
        $this->em()->persist($vehicule);

        $chauffeur = (new Chauffeur())->setNumeroPermis($permis);
        $this->em()->persist($chauffeur);

        for ($i = 0; $i < 3; ++$i) {
            $this->creerPanier($depot1);
        }
        for ($i = 0; $i < 2; ++$i) {
            $this->creerPanier($depot2);
        }

        $this->em()->flush();

        return [
            'structure' => $structure,
            'depot1' => $depot1,
            'depot2' => $depot2,
            'vehicule' => $vehicule,
            'chauffeur' => $chauffeur,
            'immatriculation' => $immatriculation,
            'permis' => $permis,
        ];
    }

    /**
     * @return array{structure: Structure, depot1: Depot, depot2: Depot, tourneeA: Tournee, tourneeB: Tournee}
     */
    protected function seedItineraire(): array
    {
        $donnees = $this->seedOrganisation();
        $structure = $donnees['structure'];

        $suffix = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

        $tourneeA = (new Tournee())
            ->setCodeTournee('ITA' . $suffix)
            ->setNom('Tournée itinéraire A')
            ->setJourPreparation('Lundi')
            ->setJourLivraison('Mardi')
            ->setCouleur('#2E7D32')
            ->setStructure($structure);
        $tourneeB = (new Tournee())
            ->setCodeTournee('ITB' . $suffix)
            ->setNom('Tournée itinéraire B')
            ->setJourPreparation('Mercredi')
            ->setJourLivraison('Jeudi')
            ->setCouleur('#1976D2')
            ->setStructure($structure);

        $this->em()->persist($tourneeA);
        $this->em()->persist($tourneeB);

        $etape1 = (new EtapeTournee())
            ->setTournee($tourneeA)
            ->setDepot($donnees['depot1'])
            ->setOrdrePassage(1);
        $etape2 = (new EtapeTournee())
            ->setTournee($tourneeA)
            ->setDepot($donnees['depot2'])
            ->setOrdrePassage(2);

        $this->em()->persist($etape1);
        $this->em()->persist($etape2);
        $tourneeA->addEtapeTournee($etape1);
        $tourneeA->addEtapeTournee($etape2);

        $this->em()->flush();

        return [
            'structure' => $structure,
            'depot1' => $donnees['depot1'],
            'depot2' => $donnees['depot2'],
            'tourneeA' => $tourneeA,
            'tourneeB' => $tourneeB,
        ];
    }

    protected function postJson(KernelBrowser $client, string $uri, array $payload): void
    {
        $client->request(
            'POST',
            $uri,
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR)
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function responseJson(KernelBrowser $client): array
    {
        $data = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($data);

        return $data;
    }

    protected function assertFlashAfterRedirect(KernelBrowser $client, string $expectedMessage): void
    {
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($expectedMessage, (string) $client->getResponse()->getContent());
    }

    private function creerDepot(
        Structure $structure,
        string $nom,
        int $capacite,
        string $latitude,
        string $longitude
    ): Depot {
        $depot = (new Depot())
            ->setNom($nom)
            ->setCategorie(1)
            ->setLatitude($latitude)
            ->setLongitude($longitude)
            ->setAdresse('1 rue du Test')
            ->setCodePostal('75001')
            ->setVille('Paris')
            ->setCapaciteMaxPaniers($capacite)
            ->setReferentNom('Référent test')
            ->setReferentTel('0102030405');

        $structure->addDepot($depot);
        $this->em()->persist($depot);

        return $depot;
    }

    private function creerPanier(Depot $depot): PanierLivraison
    {
        $panier = (new PanierLivraison())
            ->setStatut('a_preparer')
            ->setDepot($depot)
            ->setLivraisonTournee(null);

        $this->em()->persist($panier);

        return $panier;
    }
}

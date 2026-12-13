<?php

namespace App\DataFixtures;

use App\Entity\Abonnement;
use App\Entity\Adherent;
use App\Entity\Adhesion;
use App\Entity\Calendrier;
use App\Entity\CalendrierJour;
use App\Entity\Chauffeur;
use App\Entity\Depot;
use App\Entity\Employe;
use App\Entity\EtapeTournee;
use App\Entity\Groupe;
use App\Entity\Ingredient;
use App\Entity\LivraisonTournee;
use App\Entity\PanierLivraison;
use App\Entity\Produit;
use App\Entity\Recette;
use App\Entity\RecetteIngredient;
use App\Entity\Reglement;
use App\Entity\Saison;
use App\Entity\Structure;
use App\Entity\Tournee;
use App\Entity\TypeAdhesion;
use App\Entity\Utilisateur;
use App\Entity\Vehicule;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Jeu de données réduit et lisible, réservé à la démonstration.
 *
 * Utilisation :
 *   php bin/console doctrine:fixtures:load --group=demo
 *
 * Ce groupe remplace le jeu complet (AppFixtures, groupe par défaut).
 * Pour revenir au jeu complet : php bin/console doctrine:fixtures:load
 *
 * Contenu : 1 structure, 13 comptes, 10 adhérents, 8 dépôts, 3 véhicules,
 * 2 chauffeurs, 2 tournées, 6 produits, 4 recettes, 8 ingrédients.
 */
class DemoFixtures extends Fixture implements FixtureGroupInterface
{
    public function __construct(private UserPasswordHasherInterface $hasher)
    {
    }

    public static function getGroups(): array
    {
        return ['demo'];
    }

    public function load(ObjectManager $manager): void
    {
        // ==========================================
        // 1. STRUCTURE PILOTE
        // ==========================================
        $structure = new Structure();
        $structure->setNomCommercial('Les Jardins de Thaon');
        $structure->setRaisonSocial('Association Cocagne Vosges');
        $structure->setSiegeSocialAdresse('Chemin du Pré Serpent, 88150 Thaon-les-Vosges');
        $structure->setAdresseGestion('Chemin du Pré Serpent, 88150 Thaon-les-Vosges');
        $structure->setTelephone('0329001122');
        $structure->setEmail('contact@cocagne-vosges.fr');
        $structure->setPointDepartLat('48.2508');
        $structure->setPointDepartLng('6.4203');
        $manager->persist($structure);

        // ==========================================
        // 2. COMPTES UTILISATEURS
        // ==========================================
        $comptes = [
            ['email' => 'prof@cocagne.fr', 'nom' => 'Cocagne', 'prenom' => 'Prof', 'tel' => '0600000000', 'roles' => ['ROLE_ADMIN']],
            ['email' => 'employe@cocagne.fr', 'nom' => 'Dubois', 'prenom' => 'Marc', 'tel' => '0622334455', 'roles' => ['ROLE_USER']],
            ['email' => 'nadia.leroy@cocagne.fr', 'nom' => 'Leroy', 'prenom' => 'Nadia', 'tel' => '0633445566', 'roles' => ['ROLE_USER']],
            ['email' => 'client@cocagne.fr', 'nom' => 'Martin', 'prenom' => 'Sophie', 'tel' => '0611223344', 'roles' => ['ROLE_USER']],
            ['email' => 'lucas.bernard@mail.fr', 'nom' => 'Bernard', 'prenom' => 'Lucas', 'tel' => '0612457890', 'roles' => ['ROLE_USER']],
            ['email' => 'claire.petit@mail.fr', 'nom' => 'Petit', 'prenom' => 'Claire', 'tel' => '0623568910', 'roles' => ['ROLE_USER']],
            ['email' => 'thomas.robert@mail.fr', 'nom' => 'Robert', 'prenom' => 'Thomas', 'tel' => '0634679012', 'roles' => ['ROLE_USER']],
            ['email' => 'emma.richard@mail.fr', 'nom' => 'Richard', 'prenom' => 'Emma', 'tel' => '0645780123', 'roles' => ['ROLE_USER']],
            ['email' => 'hugo.durand@mail.fr', 'nom' => 'Durand', 'prenom' => 'Hugo', 'tel' => '0656891234', 'roles' => ['ROLE_USER']],
            ['email' => 'julie.moreau@mail.fr', 'nom' => 'Moreau', 'prenom' => 'Julie', 'tel' => '0667902345', 'roles' => ['ROLE_USER']],
            ['email' => 'antoine.simon@mail.fr', 'nom' => 'Simon', 'prenom' => 'Antoine', 'tel' => '0678013456', 'roles' => ['ROLE_USER']],
            ['email' => 'camille.laurent@mail.fr', 'nom' => 'Laurent', 'prenom' => 'Camille', 'tel' => '0689124567', 'roles' => ['ROLE_USER']],
            ['email' => 'nicolas.michel@mail.fr', 'nom' => 'Michel', 'prenom' => 'Nicolas', 'tel' => '0690235678', 'roles' => ['ROLE_USER']],
        ];

        $utilisateurs = [];
        foreach ($comptes as $index => $compte) {
            $utilisateur = new Utilisateur();
            $utilisateur->setEmail($compte['email']);
            $utilisateur->setNom($compte['nom']);
            $utilisateur->setPrenom($compte['prenom']);
            $utilisateur->setTelephone($compte['tel']);
            $utilisateur->setActif(true);
            $utilisateur->setRoles($compte['roles']);
            $utilisateur->setPassword($this->hasher->hashPassword($utilisateur, 'test'));
            $utilisateur->setStructure($structure);
            $manager->persist($utilisateur);
            $utilisateurs[$index] = $utilisateur;
        }

        // Adherent et Employe partagent l'identifiant de l'Utilisateur :
        // on doit générer les identifiants avant de les créer.
        $manager->flush();

        // ==========================================
        // 3. EMPLOYÉS & CHAUFFEURS
        // ==========================================
        $employePrincipal = new Employe();
        $employePrincipal->setUtilisateur($utilisateurs[1]);
        $employePrincipal->setPoste('Chauffeur-livreur');
        $employePrincipal->setMatricule('EMP-001');
        $employePrincipal->setDateEmbauche(new \DateTimeImmutable('2022-03-14'));
        $employePrincipal->setActif(true);
        $manager->persist($employePrincipal);

        $employeSecondaire = new Employe();
        $employeSecondaire->setUtilisateur($utilisateurs[2]);
        $employeSecondaire->setPoste('Chauffeur-livreuse');
        $employeSecondaire->setMatricule('EMP-002');
        $employeSecondaire->setDateEmbauche(new \DateTimeImmutable('2024-05-06'));
        $employeSecondaire->setActif(true);
        $manager->persist($employeSecondaire);

        $chauffeurPrincipal = new Chauffeur();
        $chauffeurPrincipal->setNom('Dubois');
        $chauffeurPrincipal->setPrenom('Marc');
        $chauffeurPrincipal->setNumeroPermis('123456789ABC');
        $chauffeurPrincipal->setDateValiditePermis(new \DateTime('2028-06-30'));
        $chauffeurPrincipal->setDateFimoFco(new \DateTime('2026-03-15'));
        $chauffeurPrincipal->setEmploye($employePrincipal);
        $manager->persist($chauffeurPrincipal);

        $chauffeurSecondaire = new Chauffeur();
        $chauffeurSecondaire->setNom('Leroy');
        $chauffeurSecondaire->setPrenom('Nadia');
        $chauffeurSecondaire->setNumeroPermis('987654321XYZ');
        $chauffeurSecondaire->setDateValiditePermis(new \DateTime('2029-01-31'));
        $chauffeurSecondaire->setDateFimoFco(new \DateTime('2026-05-12'));
        $chauffeurSecondaire->setEmploye($employeSecondaire);
        $manager->persist($chauffeurSecondaire);

        // ==========================================
        // 4. ADHÉRENTS (10)
        // ==========================================
        $donneesAdherents = [
            ['civilite' => 'Mme', 'nom' => 'Martin', 'prenom' => 'Sophie', 'tel' => '0611223344', 'adresse' => '15 Rue des Jardins', 'cp' => '88100', 'ville' => 'Saint-Dié-des-Vosges', 'pro' => false],
            ['civilite' => 'M.', 'nom' => 'Bernard', 'prenom' => 'Lucas', 'tel' => '0612457890', 'adresse' => '8 Rue de la Plaine', 'cp' => '88190', 'ville' => 'Golbey', 'pro' => false],
            ['civilite' => 'Mme', 'nom' => 'Petit', 'prenom' => 'Claire', 'tel' => '0623568910', 'adresse' => '24 Quai des Bons Enfants', 'cp' => '88000', 'ville' => 'Épinal', 'pro' => false],
            ['civilite' => 'M.', 'nom' => 'Robert', 'prenom' => 'Thomas', 'tel' => '0634679012', 'adresse' => '3 Avenue Gambetta', 'cp' => '88150', 'ville' => 'Thaon-les-Vosges', 'pro' => false],
            ['civilite' => 'Mme', 'nom' => 'Richard', 'prenom' => 'Emma', 'tel' => '0645780123', 'adresse' => '19 Rue Carnot', 'cp' => '88700', 'ville' => 'Rambervillers', 'pro' => false],
            ['civilite' => 'M.', 'nom' => 'Durand', 'prenom' => 'Hugo', 'tel' => '0656891234', 'adresse' => '11 Rue de Lorraine', 'cp' => '88130', 'ville' => 'Charmes', 'pro' => false],
            ['civilite' => 'Mme', 'nom' => 'Moreau', 'prenom' => 'Julie', 'tel' => '0667902345', 'adresse' => '42 Rue d\'Alsace', 'cp' => '88100', 'ville' => 'Saint-Dié-des-Vosges', 'pro' => false],
            ['civilite' => 'M.', 'nom' => 'Simon', 'prenom' => 'Antoine', 'tel' => '0678013456', 'adresse' => '7 Rue du Lac', 'cp' => '88400', 'ville' => 'Gérardmer', 'pro' => false],
            ['civilite' => 'Mme', 'nom' => 'Laurent', 'prenom' => 'Camille', 'tel' => '0689124567', 'adresse' => '5 Rue Charles de Gaulle', 'cp' => '88200', 'ville' => 'Remiremont', 'pro' => true],
            ['civilite' => 'M.', 'nom' => 'Michel', 'prenom' => 'Nicolas', 'tel' => '0690235678', 'adresse' => '14 Rue du Cameroun', 'cp' => '88600', 'ville' => 'Bruyères', 'pro' => false],
        ];

        $adherents = [];
        foreach ($donneesAdherents as $index => $info) {
            $adherent = new Adherent();
            $adherent->setUtilisateur($utilisateurs[$index + 3]);
            $adherent->setCivilite($info['civilite']);
            $adherent->setNom($info['nom']);
            $adherent->setPrenom($info['prenom']);
            $adherent->setAdresse($info['adresse']);
            $adherent->setCodePostal($info['cp']);
            $adherent->setVille($info['ville']);
            $adherent->setTelephoneSecondaire($info['tel']);
            $adherent->setOptinSms(true);
            $adherent->setOptinEmail(true);
            $adherent->setEstProfessionnel($info['pro']);
            $adherent->setDispenseAdhesion(false);
            $manager->persist($adherent);
            $adherents[] = $adherent;
        }

        // ==========================================
        // 5. PRODUITS (6)
        // ==========================================
        $donneesProduits = [
            ['nom' => 'Panier Simple', 'unite' => 'pièce', 'prix' => '13.80', 'marge' => '40.00', 'cagettes' => 1],
            ['nom' => 'Panier Familial', 'unite' => 'pièce', 'prix' => '23.70', 'marge' => '40.00', 'cagettes' => 2],
            ['nom' => 'Panier Découverte', 'unite' => 'pièce', 'prix' => '18.90', 'marge' => '38.00', 'cagettes' => 1],
            ['nom' => 'Boîte 6 Œufs Bio', 'unite' => 'boîte', 'prix' => '3.60', 'marge' => '30.00', 'cagettes' => 1],
            ['nom' => 'Pain de Campagne Bio', 'unite' => 'pièce', 'prix' => '4.90', 'marge' => '25.00', 'cagettes' => 1],
            ['nom' => 'Jus de pomme bio', 'unite' => 'bouteille', 'prix' => '3.20', 'marge' => '30.00', 'cagettes' => 1],
        ];

        $produits = [];
        foreach ($donneesProduits as $data) {
            $produit = new Produit();
            $produit->setNom($data['nom']);
            $produit->setUnite($data['unite']);
            $produit->setPrix($data['prix']);
            $produit->setMarge($data['marge']);
            $produit->setEncombrementCagettes($data['cagettes']);
            $manager->persist($produit);
            $produits[] = $produit;
        }

        // ==========================================
        // 6. CALENDRIERS & SAISON
        // ==========================================
        $calendrierMardi = new Calendrier();
        $calendrierMardi->setNom('Planning Mardi');
        $calendrierMardi->setFrequence('hebdomadaire');
        $manager->persist($calendrierMardi);

        $calendrierVendredi = new Calendrier();
        $calendrierVendredi->setNom('Planning Vendredi');
        $calendrierVendredi->setFrequence('hebdomadaire');
        $manager->persist($calendrierVendredi);

        $jours = [
            ['prep' => '2026-12-07', 'livr' => '2026-12-08', 'cal' => $calendrierMardi],
            ['prep' => '2026-12-10', 'livr' => '2026-12-11', 'cal' => $calendrierVendredi],
            ['prep' => '2026-12-14', 'livr' => '2026-12-15', 'cal' => $calendrierMardi],
            ['prep' => '2026-12-17', 'livr' => '2026-12-18', 'cal' => $calendrierVendredi],
        ];

        foreach ($jours as $jour) {
            $calendrierJour = new CalendrierJour();
            $calendrierJour->setDatePreparation(new \DateTime($jour['prep']));
            $calendrierJour->setDateLivraison(new \DateTime($jour['livr']));
            $calendrierJour->setEstLivrable(true);
            $calendrierJour->setEstDecale(false);
            $calendrierJour->setCalendrier($jour['cal']);
            $manager->persist($calendrierJour);
        }

        $saison = new Saison();
        $saison->setLibelle('Saison Automne-Hiver 2026/2027');
        $saison->setDateDebut(new \DateTime('2026-11-01'));
        $saison->setDateFin(new \DateTime('2027-04-30'));
        $saison->setStructure($structure);
        $manager->persist($saison);

        // ==========================================
        // 7. FLOTTE (3 véhicules)
        // ==========================================
        $donneesVehicules = [
            ['immat' => 'BB-204-EP', 'modele' => 'Renault Trafic Utilitaire', 'capacite' => 60, 'actif' => true],
            ['immat' => 'AA-101-TH', 'modele' => 'Renault Kangoo Maxi E-Tech', 'capacite' => 40, 'actif' => true],
            ['immat' => 'EE-500-HS', 'modele' => 'Citroën Berlingo (Révision)', 'capacite' => 30, 'actif' => false],
        ];

        $vehicules = [];
        foreach ($donneesVehicules as $data) {
            $vehicule = new Vehicule();
            $vehicule->setImmatriculation($data['immat']);
            $vehicule->setNomModel($data['modele']);
            $vehicule->setCapacitePanier($data['capacite']);
            $vehicule->setActif($data['actif']);
            $vehicule->setStructure($structure);
            $manager->persist($vehicule);
            $vehicules[] = $vehicule;
        }

        // ==========================================
        // 8. POINTS DE DÉPÔT (8)
        // ==========================================
        $donneesDepots = [
            [
                'nom' => 'Centre Social Épinal Ouest',
                'cat' => 1, 'lat' => '48.1705000', 'lng' => '6.4310000',
                'adresse' => '2 Rue de la Louvière', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 35, 'ref_nom' => 'Nadia Benali', 'ref_tel' => '0329345566',
                'creneaux' => 'Mardi & Vendredi 14h00 - 18h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Ligue de l\'Enseignement Épinal',
                'cat' => 1, 'lat' => '48.1772000', 'lng' => '6.4448000',
                'adresse' => '15 Rue du Général de Reffye', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 40, 'ref_nom' => 'Hélène Didier', 'ref_tel' => '0329696464',
                'creneaux' => 'Vendredi 14h00 - 18h30', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Biocoop Épinal',
                'cat' => 1, 'lat' => '48.1719000', 'lng' => '6.4435000',
                'adresse' => '7 Rue du Boudiou', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 25, 'ref_nom' => 'Romain Gérard', 'ref_tel' => '0329354141',
                'creneaux' => 'Mardi & Vendredi 15h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Botanic Épinal',
                'cat' => 1, 'lat' => '48.1636000', 'lng' => '6.4842000',
                'adresse' => 'Avenue des Terres Saint-Jean', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 35, 'ref_nom' => 'Émilie Mathieu', 'ref_tel' => '0329348800',
                'creneaux' => 'Vendredi 14h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'FIVES Golbey',
                'cat' => 2, 'lat' => '48.2036000', 'lng' => '6.4312000',
                'adresse' => '2 Rue des Amériques', 'cp' => '88190', 'ville' => 'Golbey',
                'capacite' => 25, 'ref_nom' => 'Christophe Noir', 'ref_tel' => '0329319900',
                'creneaux' => 'Vendredi 11h30 - 16h30', 'reserve' => 'Accès badge personnel Fives', 'mdp' => 'FIVES88',
            ],
            [
                'nom' => 'Épicerie Bio Le Panier Vosgien',
                'cat' => 1, 'lat' => '48.1743000', 'lng' => '6.4512000',
                'adresse' => '23 Rue de la Maix', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 22, 'ref_nom' => 'François Lemoine', 'ref_tel' => '0329356789',
                'creneaux' => 'Vendredi 15h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'AMAP Les Jardins de Chantraine',
                'cat' => 1, 'lat' => '48.1612000', 'lng' => '6.4315000',
                'adresse' => '14 Rue de la Forêt', 'cp' => '88000', 'ville' => 'Chantraine',
                'capacite' => 18, 'ref_nom' => 'Élodie Marchand', 'ref_tel' => '0329345678',
                'creneaux' => 'Mardi 17h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Mairie de Chantraine',
                'cat' => 1, 'lat' => '48.1618000', 'lng' => '6.4332000',
                'adresse' => '1 Place de la Mairie', 'cp' => '88000', 'ville' => 'Chantraine',
                'capacite' => 15, 'ref_nom' => 'Nathalie Perrin', 'ref_tel' => '0329390123',
                'creneaux' => 'Vendredi 14h00 - 17h00', 'reserve' => null, 'mdp' => null,
            ],
        ];

        $depots = [];
        foreach ($donneesDepots as $data) {
            $depot = new Depot();
            $depot->setNom($data['nom']);
            $depot->setCategorie($data['cat']);
            $depot->setLatitude($data['lat']);
            $depot->setLongitude($data['lng']);
            $depot->setAdresse($data['adresse']);
            $depot->setCodePostal($data['cp']);
            $depot->setVille($data['ville']);
            $depot->setCapaciteMaxPaniers($data['capacite']);
            $depot->setReferentNom($data['ref_nom']);
            $depot->setReferentTel($data['ref_tel']);
            $depot->setCreneauxRecuperation($data['creneaux']);
            $depot->setTexteReserve($data['reserve']);
            $depot->setMotDePasseDepot($data['mdp']);
            $depot->setStructure($structure);
            $manager->persist($depot);
            $depots[] = $depot;
        }

        // ==========================================
        // 9. INGRÉDIENTS, RECETTES & LIAISONS
        // ==========================================
        $donneesIngredients = [
            'Carotte Bio' => 'Légumes racines',
            'Potimarron' => 'Courges',
            'Pomme de terre' => 'Tubercules',
            'Blette' => 'Légumes feuilles',
            'Courgette bio' => 'Légumes fruits',
            'Chou-fleur' => 'Légumes fleurs',
            'Pomme Golden' => 'Fruits',
            'Oignon jaune' => 'Légumes bulbes',
        ];

        $ingredients = [];
        foreach ($donneesIngredients as $nom => $rayon) {
            $ingredient = new Ingredient();
            $ingredient->setNom($nom);
            $ingredient->setRayon($rayon);
            $manager->persist($ingredient);
            $ingredients[$nom] = $ingredient;
        }

        $donneesRecettes = [
            [
                'titre' => 'Soupe de carottes au cumin',
                'description' => "Une soupe douce et parfumée, idéale pour les soirées d'hiver.",
                'instructions' => "1. Éplucher les carottes. 2. Faire revenir avec du cumin. 3. Cuire 25 min et mixer.",
                'prep' => 15, 'cuisson' => 25, 'nb' => 4,
                'ingredients' => [['Carotte Bio', '800', 'g'], ['Oignon jaune', '1', 'pièce'], ['Pomme de terre', '2', 'pièce']],
            ],
            [
                'titre' => 'Velouté de potimarron rôti',
                'description' => "Un velouté onctueux qui met en valeur le goût noisette du potimarron.",
                'instructions' => "1. Couper le potimarron en dés. 2. Rôtir au four 30 min. 3. Mixer avec du bouillon.",
                'prep' => 20, 'cuisson' => 30, 'nb' => 4,
                'ingredients' => [['Potimarron', '1', 'pièce'], ['Oignon jaune', '1', 'pièce']],
            ],
            [
                'titre' => 'Gratin de blettes et pommes de terre',
                'description' => "Un gratin généreux et réconfortant, parfait pour un repas familial.",
                'instructions' => "1. Blanchir les blettes. 2. Alterner les couches. 3. Gratiner 35 min.",
                'prep' => 25, 'cuisson' => 35, 'nb' => 6,
                'ingredients' => [['Blette', '600', 'g'], ['Pomme de terre', '1', 'kg']],
            ],
            [
                'titre' => 'Tarte fine aux courgettes et chèvre',
                'description' => "Une tarte fine et estivale, avec une pâte croustillante et un cœur fondant.",
                'instructions' => "1. Étaler la pâte. 2. Disposer les courgettes. 3. Ajouter le chèvre et cuire 30 min.",
                'prep' => 20, 'cuisson' => 30, 'nb' => 4,
                'ingredients' => [['Courgette bio', '3', 'pièce'], ['Oignon jaune', '1', 'pièce']],
            ],
        ];

        foreach ($donneesRecettes as $data) {
            $recette = new Recette();
            $recette->setTitre($data['titre']);
            $recette->setDescription($data['description']);
            $recette->setInstructions($data['instructions']);
            $recette->setTempsPreparationMin($data['prep']);
            $recette->setTempsCuissonMin($data['cuisson']);
            $recette->setNbPersonnes($data['nb']);
            $recette->setPartageNational(true);
            $recette->setStructureOrigine($structure);
            $manager->persist($recette);

            foreach ($data['ingredients'] as [$nomIngredient, $quantite, $unite]) {
                $liaison = new RecetteIngredient();
                $liaison->setRecette($recette);
                $liaison->setIngredient($ingredients[$nomIngredient]);
                $liaison->setQuantite($quantite);
                $liaison->setUnite($unite);
                $manager->persist($liaison);
            }
        }

        // ==========================================
        // 10. ADHÉSIONS, ABONNEMENTS & RÈGLEMENTS
        // ==========================================
        $typeStandard = new TypeAdhesion();
        $typeStandard->setLibelle('Adhésion Standard');
        $typeStandard->setMontant('15.00');
        $typeStandard->setStructure($structure);
        $manager->persist($typeStandard);

        $typeSolidaire = new TypeAdhesion();
        $typeSolidaire->setLibelle('Adhésion Solidaire');
        $typeSolidaire->setMontant('5.00');
        $typeSolidaire->setStructure($structure);
        $manager->persist($typeSolidaire);

        $groupeBenevoles = new Groupe();
        $groupeBenevoles->setCodeGroupe('BENE');
        $groupeBenevoles->setLibelle('Bénévoles');
        $manager->persist($groupeBenevoles);

        $groupeEncadrants = new Groupe();
        $groupeEncadrants->setCodeGroupe('ENCA');
        $groupeEncadrants->setLibelle('Encadrants');
        $manager->persist($groupeEncadrants);

        $modesReglement = ['Prelevement', 'Carte bancaire', 'Cheque', 'Especes'];
        $abonnements = [];

        foreach ($adherents as $index => $adherent) {
            $adhesion = new Adhesion();
            $adhesion->setDateReglement(new \DateTime('2026-01-15'));
            $adhesion->setEstAJour(true);
            $adhesion->setAdherent($adherent);
            $adhesion->setTypeAdhesion($index % 3 === 0 ? $typeSolidaire : $typeStandard);
            $adhesion->setSaison($saison);
            $manager->persist($adhesion);

            $produitChoisi = $produits[$index % 3];
            $abonnement = new Abonnement();
            $abonnement->setDateDebut(new \DateTime('2026-11-01'));
            $abonnement->setDateFin(new \DateTime('2027-11-01'));
            $abonnement->setRemisePourcentage($index % 4 === 0 ? '5.00' : '0.00');
            $abonnement->setStatut('actif');
            $abonnement->setAdherent($adherent);
            $abonnement->setProduit($produitChoisi);
            $abonnement->setCalendrier($index % 2 === 0 ? $calendrierVendredi : $calendrierMardi);
            $abonnement->setDepot($depots[$index % count($depots)]);
            $manager->persist($abonnement);
            $abonnements[] = $abonnement;

            $reglement = new Reglement();
            $reglement->setDateReglement(new \DateTimeImmutable('2026-10-25'));
            $reglement->setMontant($produitChoisi->getPrix());
            $reglement->setModeReglement($modesReglement[$index % count($modesReglement)]);
            $reglement->setStatut('valide');
            $reglement->setAdherent($adherent);
            $reglement->setAbonnement($abonnement);
            $manager->persist($reglement);
        }

        // ==========================================
        // 11. TOURNÉES (2)
        // ==========================================
        $donneesTournees = [
            [
                'code' => 'T-MARDI-01',
                'nom' => 'Tournée Épinal & Golbey',
                'prep' => 'Lundi',
                'livr' => 'Mardi',
                'couleur' => '#2E7D32',
                'vehicule' => $vehicules[0],
                'depots' => [$depots[0], $depots[1], $depots[2], $depots[3], $depots[4]],
            ],
            [
                'code' => 'T-VENDREDI-01',
                'nom' => 'Tournée Chantraine',
                'prep' => 'Jeudi',
                'livr' => 'Vendredi',
                'couleur' => '#43A047',
                'vehicule' => $vehicules[1],
                'depots' => [$depots[6], $depots[7], $depots[5]],
            ],
        ];

        $tournees = [];
        foreach ($donneesTournees as $data) {
            $tournee = new Tournee();
            $tournee->setCodeTournee($data['code']);
            $tournee->setNom($data['nom']);
            $tournee->setJourPreparation($data['prep']);
            $tournee->setJourLivraison($data['livr']);
            $tournee->setCouleur($data['couleur']);
            $tournee->setVehicule($data['vehicule']);
            $tournee->setSaison($saison);
            $tournee->setStructure($structure);
            $manager->persist($tournee);
            $tournees[] = $tournee;

            foreach ($data['depots'] as $position => $depot) {
                $etape = new EtapeTournee();
                $etape->setTournee($tournee);
                $etape->setDepot($depot);
                $etape->setOrdrePassage($position + 1);
                $etape->setHeureEstimee(new \DateTime(sprintf('%02d:%02d', 8 + intdiv($position, 2), ($position % 2) * 30)));
                $manager->persist($etape);
            }
        }

        // ==========================================
        // 12. LIVRAISONS & PANIERS
        // ==========================================
        $livraisons = [];
        $datesLivraison = ['2026-12-08', '2026-12-15'];

        foreach ($tournees as $indexTournee => $tournee) {
            foreach ($datesLivraison as $indexDate => $date) {
                $livraison = new LivraisonTournee();
                $livraison->setTournee($tournee);
                $livraison->setVehicule($tournee->getVehicule());
                $livraison->setChauffeur($indexTournee === 0 ? $chauffeurPrincipal : $chauffeurSecondaire);
                $livraison->setDateLivraison(new \DateTime($date));
                $livraison->setStatut($indexDate === 0 ? 'planifiee' : 'livree');
                $livraison->setDistanceKm((string) (35 + $indexTournee * 12 + $indexDate * 3));
                $livraison->setDureeMinutes(90 + $indexTournee * 20 + $indexDate * 10);
                $manager->persist($livraison);
                $livraisons[] = $livraison;
            }
        }

        foreach ($abonnements as $index => $abonnement) {
            $panier = new PanierLivraison();
            $panier->setAbonnement($abonnement);
            $panier->setDepot($abonnement->getDepot());
            $panier->setStatut($index % 5 === 0 ? 'livre' : 'a_preparer');
            if ($index % 5 === 0) {
                $panier->setDateStatutLivre(new \DateTime('2026-12-01'));
            }
            $panier->setLivraisonTournee($livraisons[$index % count($livraisons)]);
            $manager->persist($panier);
        }

        $manager->flush();
    }
}

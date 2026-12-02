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
use App\Entity\Reglement;
use App\Entity\Saison;
use App\Entity\Structure;
use App\Entity\Tournee;
use App\Entity\TypeAdhesion;
use App\Entity\Utilisateur;
use App\Entity\Vehicule;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    private UserPasswordHasherInterface $hasher;

    public function __construct(UserPasswordHasherInterface $hasher)
    {
        $this->hasher = $hasher;
    }

    public function load(ObjectManager $manager): void
    {
        // ==========================================
        // 1. STRUCTURE PILOTE (Jardin de Thaon-les-Vosges)
        // ==========================================
        $structure = new Structure();
        $structure->setNomCommercial('Jardins de Cocagne');
        $structure->setRaisonSocial('Association Cocagne Vosges');
        $structure->setSiegeSocialAdresse('Chemin du Pré Serpent, 88150 Thaon-les-Vosges');
        $structure->setAdresseGestion('Chemin du Pré Serpent, 88150 Thaon-les-Vosges');
        $structure->setTelephone('0329001122');
        $structure->setEmail('contact@cocagne-vosges.fr');
        $structure->setPointDepartLat('48.2508');
        $structure->setPointDepartLng('6.4203');
        $manager->persist($structure);

        // ==========================================
        // 2. COMPTES UTILISATEURS DE BASE + ADHÉRENTS
        // ==========================================
        $admin = new Utilisateur();
        $admin->setEmail('prof@cocagne.fr');
        $admin->setNom('Prof');
        $admin->setPrenom('Cocagne');
        $admin->setTelephone('0600000000');
        $admin->setActif(true);
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($this->hasher->hashPassword($admin, 'test'));
        $admin->setStructure($structure);
        $manager->persist($admin);

        $userEmploye = new Utilisateur();
        $userEmploye->setEmail('employe@cocagne.fr');
        $userEmploye->setNom('Dubois');
        $userEmploye->setPrenom('Marc');
        $userEmploye->setTelephone('0622334455');
        $userEmploye->setActif(true);
        $userEmploye->setRoles(['ROLE_USER']);
        $userEmploye->setPassword($this->hasher->hashPassword($userEmploye, 'test'));
        $userEmploye->setStructure($structure);
        $manager->persist($userEmploye);

        // Liste d'adhérents réalistes (le 1er conserve client@cocagne.fr)
        $listeClients = [
            ['email' => 'client@cocagne.fr', 'civilite' => 'Mme', 'nom' => 'Martin', 'prenom' => 'Sophie', 'tel' => '0611223344', 'adresse' => '15 Rue des Jardins', 'cp' => '88100', 'ville' => 'Saint-Dié-des-Vosges', 'pro' => false],
            ['email' => 'lucas.bernard@mail.fr', 'civilite' => 'M.', 'nom' => 'Bernard', 'prenom' => 'Lucas', 'tel' => '0612457890', 'adresse' => '8 Rue de la Plaine', 'cp' => '88190', 'ville' => 'Golbey', 'pro' => false],
            ['email' => 'claire.petit@mail.fr', 'civilite' => 'Mme', 'nom' => 'Petit', 'prenom' => 'Claire', 'tel' => '0623568910', 'adresse' => '24 Quai des Bons Enfants', 'cp' => '88000', 'ville' => 'Épinal', 'pro' => false],
            ['email' => 'thomas.robert@mail.fr', 'civilite' => 'M.', 'nom' => 'Robert', 'prenom' => 'Thomas', 'tel' => '0634679012', 'adresse' => '3 Avenue Gambetta', 'cp' => '88150', 'ville' => 'Thaon-les-Vosges', 'pro' => false],
            ['email' => 'emma.richard@mail.fr', 'civilite' => 'Mme', 'nom' => 'Richard', 'prenom' => 'Emma', 'tel' => '0645780123', 'adresse' => '19 Rue Carnot', 'cp' => '88700', 'ville' => 'Rambervillers', 'pro' => false],
            ['email' => 'hugo.durand@mail.fr', 'civilite' => 'M.', 'nom' => 'Durand', 'prenom' => 'Hugo', 'tel' => '0656891234', 'adresse' => '11 Rue de Lorraine', 'cp' => '88130', 'ville' => 'Charmes', 'pro' => false],
            ['email' => 'julie.moreau@mail.fr', 'civilite' => 'Mme', 'nom' => 'Moreau', 'prenom' => 'Julie', 'tel' => '0667902345', 'adresse' => '42 Rue d\'Alsace', 'cp' => '88100', 'ville' => 'Saint-Dié-des-Vosges', 'pro' => false],
            ['email' => 'antoine.simon@mail.fr', 'civilite' => 'M.', 'nom' => 'Simon', 'prenom' => 'Antoine', 'tel' => '0678013456', 'adresse' => '7 Rue du Lac', 'cp' => '88400', 'ville' => 'Gérardmer', 'pro' => false],
            ['email' => 'camille.laurent@mail.fr', 'civilite' => 'Mme', 'nom' => 'Laurent', 'prenom' => 'Camille', 'tel' => '0689124567', 'adresse' => '5 Rue Charles de Gaulle', 'cp' => '88200', 'ville' => 'Remiremont', 'pro' => true],
            ['email' => 'nicolas.michel@mail.fr', 'civilite' => 'M.', 'nom' => 'Michel', 'prenom' => 'Nicolas', 'tel' => '0690235678', 'adresse' => '14 Rue du Cameroun', 'cp' => '88600', 'ville' => 'Bruyères', 'pro' => false],
        ];

        $utilisateursClients = [];
        foreach ($listeClients as $info) {
            $compte = new Utilisateur();
            $compte->setEmail($info['email']);
            $compte->setNom($info['nom']);
            $compte->setPrenom($info['prenom']);
            $compte->setTelephone($info['tel']);
            $compte->setActif(true);
            $compte->setRoles(['ROLE_USER']);
            $compte->setPassword($this->hasher->hashPassword($compte, 'test'));
            $compte->setStructure($structure);
            $manager->persist($compte);
            $utilisateursClients[] = ['compte' => $compte, 'info' => $info];
        }

        // Flush intermédiaire pour générer les IDs des utilisateurs avant Adherent / Employe
        $manager->flush();

        // Employé
        $employe = new Employe();
        $employe->setUtilisateur($userEmploye);
        $employe->setPoste('Préparateur de commandes');
        $employe->setMatricule('EMP-001');
        $employe->setDateEmbauche(new \DateTimeImmutable('2022-03-14'));
        $employe->setActif(true);
        $manager->persist($employe);

        // Adhérents
        $adherents = [];
        foreach ($utilisateursClients as $item) {
            $info = $item['info'];
            $adherent = new Adherent();
            $adherent->setUtilisateur($item['compte']);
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
        // 3. PRODUITS (Paniers & Compléments)
        // ==========================================
        $donneesProduits = [
            ['nom' => 'Panier Simple', 'unite' => 'pièce', 'prix' => '13.80', 'marge' => '40.00', 'cagettes' => 1],
            ['nom' => 'Panier Familial', 'unite' => 'pièce', 'prix' => '23.70', 'marge' => '40.00', 'cagettes' => 2],
            ['nom' => 'Panier Fruits Bio', 'unite' => 'pièce', 'prix' => '11.50', 'marge' => '35.00', 'cagettes' => 1],
            ['nom' => 'Boîte 6 Œufs Bio', 'unite' => 'boîte', 'prix' => '3.60', 'marge' => '30.00', 'cagettes' => 1],
            ['nom' => 'Pain de Campagne Bio', 'unite' => 'pièce', 'prix' => '4.90', 'marge' => '25.00', 'cagettes' => 1],
        ];

        $produits = [];
        foreach ($donneesProduits as $p) {
            $produit = new Produit();
            $produit->setNom($p['nom']);
            $produit->setUnite($p['unite']);
            $produit->setPrix($p['prix']);
            $produit->setMarge($p['marge']);
            $produit->setEncombrementCagettes($p['cagettes']);
            $manager->persist($produit);
            $produits[] = $produit;
        }

        // ==========================================
        // 4. CALENDRIERS & SAISONS
        // ==========================================
        $calendrierMardi = new Calendrier();
        $calendrierMardi->setNom('Planning Mardi');
        $calendrierMardi->setFrequence('hebdomadaire');
        $manager->persist($calendrierMardi);

        $calendrierVendredi = new Calendrier();
        $calendrierVendredi->setNom('Planning Vendredi');
        $calendrierVendredi->setFrequence('hebdomadaire');
        $manager->persist($calendrierVendredi);

        $datesJours = [
            ['prep' => '2026-11-23', 'livr' => '2026-11-24', 'cal' => $calendrierMardi],
            ['prep' => '2026-11-26', 'livr' => '2026-11-27', 'cal' => $calendrierVendredi],
            ['prep' => '2026-11-30', 'livr' => '2026-12-01', 'cal' => $calendrierMardi],
            ['prep' => '2026-12-03', 'livr' => '2026-12-04', 'cal' => $calendrierVendredi],
        ];

        foreach ($datesJours as $dj) {
            $jour = new CalendrierJour();
            $jour->setDatePreparation(new \DateTime($dj['prep']));
            $jour->setDateLivraison(new \DateTime($dj['livr']));
            $jour->setEstLivrable(true);
            $jour->setEstDecale(false);
            $jour->setCalendrier($dj['cal']);
            $manager->persist($jour);
        }

        $saisonEte = new Saison();
        $saisonEte->setLibelle('Saison Été 2026');
        $saisonEte->setDateDebut(new \DateTime('2026-05-01'));
        $saisonEte->setDateFin(new \DateTime('2026-10-31'));
        $saisonEte->setStructure($structure);
        $manager->persist($saisonEte);

        $saisonHiver = new Saison();
        $saisonHiver->setLibelle('Saison Automne-Hiver 2026/2027');
        $saisonHiver->setDateDebut(new \DateTime('2026-11-01'));
        $saisonHiver->setDateFin(new \DateTime('2027-04-30'));
        $saisonHiver->setStructure($structure);
        $manager->persist($saisonHiver);

        // ==========================================
        // 5. FLOTTE DE CAMIONNETTES (VÉHICULES)
        // ==========================================
        $donneesVehicules = [
            ['immat' => 'AA-101-TH', 'modele' => 'Renault Kangoo Maxi E-Tech', 'capacite' => 40, 'actif' => true],
            ['immat' => 'BB-204-EP', 'modele' => 'Renault Trafic Utilitaire', 'capacite' => 60, 'actif' => true],
            ['immat' => 'CC-309-SD', 'modele' => 'Renault Master Grand Volume', 'capacite' => 85, 'actif' => true],
            ['immat' => 'DD-412-VG', 'modele' => 'Iveco Daily Frigorifique', 'capacite' => 110, 'actif' => true],
            ['immat' => 'EE-500-HS', 'modele' => 'Citroën Berlingo (Révision)', 'capacite' => 30, 'actif' => false],
        ];

        $vehicules = [];
        foreach ($donneesVehicules as $v) {
            $vehicule = new Vehicule();
            $vehicule->setImmatriculation($v['immat']);
            $vehicule->setNomModel($v['modele']);
            $vehicule->setCapacitePanier($v['capacite']);
            $vehicule->setActif($v['actif']);
            $vehicule->setStructure($structure);
            $manager->persist($vehicule);
            $vehicules[] = $vehicule;
        }

        // Chauffeurs
        $chauffeur = new Chauffeur();
        $chauffeur->setNom('Dubois');
        $chauffeur->setPrenom('Marc');
        $chauffeur->setNumeroPermis('123456789ABC');
        $chauffeur->setEmploye($employe);
        $manager->persist($chauffeur);

        // ==========================================
        // 6. POINTS DE DÉPÔTS (15 PDD réels dans les Vosges)
        // Catégories : 1 = Ouvert, 2 = Réservé, 3 = Pro
        // ==========================================
        $donneesDepots = [
            [
                'nom' => 'Biocoop Saint-Dié-des-Vosges',
                'cat' => 1, 'lat' => '48.2852000', 'lng' => '6.9522000',
                'adresse' => '14 Rue d\'Alsace', 'cp' => '88100', 'ville' => 'Saint-Dié-des-Vosges',
                'capacite' => 20, 'ref_nom' => 'Jean Dupont', 'ref_tel' => '0329561234',
                'creneaux' => 'Vendredi 14h00 - 18h30', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Boulangerie Bio Le Pain Perdu Charmes',
                'cat' => 1, 'lat' => '48.3722000', 'lng' => '6.2928000',
                'adresse' => '18 Rue Maurice Barrès', 'cp' => '88130', 'ville' => 'Charmes',
                'capacite' => 20, 'ref_nom' => 'Claire Vosges', 'ref_tel' => '0329381122',
                'creneaux' => 'Vendredi 15h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'CSE Papeteries de Clairefontaine',
                'cat' => 2, 'lat' => '48.3635000', 'lng' => '6.8672000',
                'adresse' => '19 Rue de l\'Abbaye', 'cp' => '88480', 'ville' => 'Étival-Clairefontaine',
                'capacite' => 30, 'ref_nom' => 'Marc Lefèvre', 'ref_tel' => '0329424242',
                'creneaux' => 'Vendredi 12h00 - 17h00', 'reserve' => 'Réservé aux salariés du site', 'mdp' => 'CLAIRE88',
            ],
            [
                'nom' => 'Centre Social Épinal Ouest',
                'cat' => 1, 'lat' => '48.1705000', 'lng' => '6.4310000',
                'adresse' => '2 Rue de la Louvière', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 35, 'ref_nom' => 'Nadia Benali', 'ref_tel' => '0329345566',
                'creneaux' => 'Mardi & Vendredi 14h00 - 18h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Cuisine Centrale Ville de Remiremont',
                'cat' => 3, 'lat' => '48.0167000', 'lng' => '6.5914000',
                'adresse' => '12 Rue des Brasseries', 'cp' => '88200', 'ville' => 'Remiremont',
                'capacite' => 15, 'ref_nom' => 'Patrick Colin', 'ref_tel' => '0329621020',
                'creneaux' => 'Vendredi 08h30 - 11h30', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'MJC Gérardmer',
                'cat' => 1, 'lat' => '48.0725000', 'lng' => '6.8785000',
                'adresse' => '13 Rue Carnot', 'cp' => '88400', 'ville' => 'Gérardmer',
                'capacite' => 25, 'ref_nom' => 'Sylvie Marchal', 'ref_tel' => '0329631133',
                'creneaux' => 'Vendredi 15h30 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Mairie de Bruyères',
                'cat' => 1, 'lat' => '48.2082000', 'lng' => '6.7186000',
                'adresse' => 'Place Stanislas', 'cp' => '88600', 'ville' => 'Bruyères',
                'capacite' => 20, 'ref_nom' => 'Olivier Perrin', 'ref_tel' => '0329505252',
                'creneaux' => 'Vendredi 14h00 - 17h30', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Mairie de Rambervillers',
                'cat' => 1, 'lat' => '48.3458000', 'lng' => '6.6347000',
                'adresse' => '1 Place du 30 Septembre', 'cp' => '88700', 'ville' => 'Rambervillers',
                'capacite' => 25, 'ref_nom' => 'Isabelle Henry', 'ref_tel' => '0329651200',
                'creneaux' => 'Vendredi 14h30 - 18h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'FIVES Golbey',
                'cat' => 2, 'lat' => '48.2036000', 'lng' => '6.4312000',
                'adresse' => '2 Rue des Amériques', 'cp' => '88190', 'ville' => 'Golbey',
                'capacite' => 25, 'ref_nom' => 'Christophe Noir', 'ref_tel' => '0329319900',
                'creneaux' => 'Vendredi 11h30 - 16h30', 'reserve' => 'Accès badge personnel Fives', 'mdp' => 'FIVES88',
            ],
            [
                'nom' => 'Denninger Golbey',
                'cat' => 1, 'lat' => '48.1950000', 'lng' => '6.4375000',
                'adresse' => '36 Bis Rue de la Plaine', 'cp' => '88190', 'ville' => 'Golbey',
                'capacite' => 40, 'ref_nom' => 'Laurent Denninger', 'ref_tel' => '0329342020',
                'creneaux' => 'Vendredi 13h30 - 18h30', 'reserve' => null, 'mdp' => null,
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
                'nom' => 'Église Saint-Antoine Épinal',
                'cat' => 1, 'lat' => '48.1818000', 'lng' => '6.4539000',
                'adresse' => 'Rue Armand Colle', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 30, 'ref_nom' => 'Benoît Claudel', 'ref_tel' => '0329821515',
                'creneaux' => 'Vendredi 15h00 - 18h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Adinolfi Les Forges',
                'cat' => 3, 'lat' => '48.1778000', 'lng' => '6.3944000',
                'adresse' => '7 Allée des Primevères', 'cp' => '88390', 'ville' => 'Les Forges',
                'capacite' => 20, 'ref_nom' => 'Marco Adinolfi', 'ref_tel' => '0329315544',
                'creneaux' => 'Vendredi 11h00 - 15h00', 'reserve' => null, 'mdp' => null,
            ],
        ];

        foreach ($donneesDepots as $d) {
            $depot = new Depot();
            $depot->setNom($d['nom']);
            $depot->setCategorie($d['cat']);
            $depot->setLatitude($d['lat']);
            $depot->setLongitude($d['lng']);
            $depot->setAdresse($d['adresse']);
            $depot->setCodePostal($d['cp']);
            $depot->setVille($d['ville']);
            $depot->setCapaciteMaxPaniers($d['capacite']);
            $depot->setReferentNom($d['ref_nom']);
            $depot->setReferentTel($d['ref_tel']);
            $depot->setCreneauxRecuperation($d['creneaux']);
            $depot->setTexteReserve($d['reserve']);
            $depot->setMotDePasseDepot($d['mdp']);
            $depot->setStructure($structure);
            $manager->persist($depot);
        }

        // ==========================================
        // 7. INGRÉDIENTS, RECETTES, GROUPES & TYPES ADHÉSION
        // ==========================================
        $donneesIngredients = [
            ['Carotte Bio', 'Légumes racines'],
            ['Potimarron', 'Courges'],
            ['Poireau', 'Légumes tiges'],
            ['Pomme de terre', 'Tubercules'],
            ['Blette', 'Légumes feuilles'],
            ['Panais', 'Légumes racines'],
        ];
        foreach ($donneesIngredients as [$nomIng, $rayon]) {
            $ingredient = new Ingredient();
            $ingredient->setNom($nomIng);
            $ingredient->setRayon($rayon);
            $manager->persist($ingredient);
        }

        $donneesRecettes = [
            ['Soupe de carottes au cumin', '1. Éplucher les carottes. 2. Faire revenir avec du cumin. 3. Cuire 25 min et mixer.', 4],
            ['Velouté de potimarron rôti', '1. Couper le potimarron en dés. 2. Rôtir au four 30 min. 3. Mixer avec du bouillon.', 4],
            ['Gratin de blettes et pommes de terre', '1. Blanchir les blettes. 2. Alterner couches de pommes de terre et blettes. 3. Gratiner 35 min.', 6],
        ];
        foreach ($donneesRecettes as [$titre, $instructions, $nbPers]) {
            $recette = new Recette();
            $recette->setTitre($titre);
            $recette->setInstructions($instructions);
            $recette->setNbPersonnes($nbPers);
            $recette->setPartageNational(true);
            $manager->persist($recette);
        }

        $typeAdhesion = new TypeAdhesion();
        $typeAdhesion->setLibelle('Adhésion Standard');
        $typeAdhesion->setMontant('15.00');
        $typeAdhesion->setStructure($structure);
        $manager->persist($typeAdhesion);

        $typeAdhesionSolidaire = new TypeAdhesion();
        $typeAdhesionSolidaire->setLibelle('Adhésion Solidaire');
        $typeAdhesionSolidaire->setMontant('5.00');
        $typeAdhesionSolidaire->setStructure($structure);
        $manager->persist($typeAdhesionSolidaire);

        $groupeBene = new Groupe();
        $groupeBene->setCodeGroupe('BENE');
        $groupeBene->setLibelle('Bénévoles');
        $manager->persist($groupeBene);

        $groupeEnc = new Groupe();
        $groupeEnc->setCodeGroupe('ENCA');
        $groupeEnc->setLibelle('Encadrants');
        $manager->persist($groupeEnc);

        // ==========================================
        // 8. ADHÉSIONS, ABONNEMENTS & RÈGLEMENTS
        // ==========================================
        foreach ($adherents as $index => $adherent) {
            $adhesion = new Adhesion();
            $adhesion->setDateReglement(new \DateTime('2026-01-15'));
            $adhesion->setEstAJour(true);
            $adhesion->setAdherent($adherent);
            $manager->persist($adhesion);

            $produitChoisi = $produits[$index % 2]; // Alternance Panier Simple / Familial
            $calendrierChoisi = ($index % 2 === 0) ? $calendrierVendredi : $calendrierMardi;

            $abonnement = new Abonnement();
            $abonnement->setDateDebut(new \DateTime('2026-11-01'));
            $abonnement->setDateFin(new \DateTime('2027-11-01'));
            $abonnement->setRemisePourcentage('0.00');
            $abonnement->setStatut('actif');
            $abonnement->setAdherent($adherent);
            $abonnement->setProduit($produitChoisi);
            $abonnement->setCalendrier($calendrierChoisi);
            $manager->persist($abonnement);

            $reglement = new Reglement();
            $reglement->setDateReglement(new \DateTimeImmutable('2026-10-25'));
            $reglement->setMontant($produitChoisi->getPrix());
            $reglement->setModeReglement('Prelevement');
            $reglement->setStatut('valide');
            $reglement->setAdherent($adherent);
            $reglement->setAbonnement($abonnement);
            $manager->persist($reglement);
        }

        // ==========================================
        // 9. TOURNÉES DE DÉMONSTRATION
        // ==========================================
        $donneesTournees = [
            ['code' => 'T-MARDI-01', 'nom' => 'Tournée Épinal & Golbey', 'prep' => 'Lundi', 'livr' => 'Mardi', 'couleur' => '#2E7D32', 'vehicule' => $vehicules[1]],
            ['code' => 'T-VENDREDI-01', 'nom' => 'Tournée Plaine Vosgienne', 'prep' => 'Jeudi', 'livr' => 'Vendredi', 'couleur' => '#86EF7D', 'vehicule' => $vehicules[0]],
            ['code' => 'T-VENDREDI-02', 'nom' => 'Tournée Montagne & Saint-Dié', 'prep' => 'Jeudi', 'livr' => 'Vendredi', 'couleur' => '#43A047', 'vehicule' => $vehicules[2]],
        ];

        foreach ($donneesTournees as $t) {
            $tournee = new Tournee();
            $tournee->setCodeTournee($t['code']);
            $tournee->setNom($t['nom']);
            $tournee->setJourPreparation($t['prep']);
            $tournee->setJourLivraison($t['livr']);
            $tournee->setCouleur($t['couleur']);
            $tournee->setVehicule($t['vehicule']);
            $tournee->setSaison($saisonHiver);
            $tournee->setStructure($structure);
            $manager->persist($tournee);
        }

        // ==========================================
        // 10. FLUSH FINAL
        // ==========================================
        $manager->flush();
    }
}
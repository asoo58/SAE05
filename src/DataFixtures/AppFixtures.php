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

        // Comptes supplémentaires pour les chauffeurs-livreurs
        $donneesEmployesSupplementaires = [
            ['email' => 'nadia.leroy@cocagne.fr', 'nom' => 'Leroy', 'prenom' => 'Nadia', 'tel' => '0633445566', 'poste' => 'Chauffeur-livreur', 'matricule' => 'EMP-002', 'embauche' => '2024-05-06'],
            ['email' => 'julien.weber@cocagne.fr', 'nom' => 'Weber', 'prenom' => 'Julien', 'tel' => '0644556677', 'poste' => 'Chauffeur-livreur', 'matricule' => 'EMP-003', 'embauche' => '2023-09-18'],
            ['email' => 'sofia.hoffmann@cocagne.fr', 'nom' => 'Hoffmann', 'prenom' => 'Sofia', 'tel' => '0655667788', 'poste' => 'Chauffeur-livreuse', 'matricule' => 'EMP-004', 'embauche' => '2025-02-03'],
        ];

        $utilisateursEmployesSupplementaires = [];
        foreach ($donneesEmployesSupplementaires as $infoEmploye) {
            $compteEmploye = new Utilisateur();
            $compteEmploye->setEmail($infoEmploye['email']);
            $compteEmploye->setNom($infoEmploye['nom']);
            $compteEmploye->setPrenom($infoEmploye['prenom']);
            $compteEmploye->setTelephone($infoEmploye['tel']);
            $compteEmploye->setActif(true);
            $compteEmploye->setRoles(['ROLE_USER']);
            $compteEmploye->setPassword($this->hasher->hashPassword($compteEmploye, 'test'));
            $compteEmploye->setStructure($structure);
            $manager->persist($compteEmploye);
            $utilisateursEmployesSupplementaires[] = [
                'compte' => $compteEmploye,
                'info' => $infoEmploye,
            ];
        }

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
            ['email' => 'marie.garcia@mail.fr', 'civilite' => 'Mme', 'nom' => 'Garcia', 'prenom' => 'Marie', 'tel' => '0612345678', 'adresse' => '6 Rue des Écoles', 'cp' => '88000', 'ville' => 'Épinal', 'pro' => false],
            ['email' => 'paul.roux@mail.fr', 'civilite' => 'M.', 'nom' => 'Roux', 'prenom' => 'Paul', 'tel' => '0623456789', 'adresse' => '17 Rue de la Chipotte', 'cp' => '88100', 'ville' => 'Saint-Dié-des-Vosges', 'pro' => false],
            ['email' => 'lea.fournier@mail.fr', 'civilite' => 'Mme', 'nom' => 'Fournier', 'prenom' => 'Léa', 'tel' => '0634567890', 'adresse' => '9 Rue du Général Leclerc', 'cp' => '88190', 'ville' => 'Golbey', 'pro' => false],
            ['email' => 'maxime.girard@mail.fr', 'civilite' => 'M.', 'nom' => 'Girard', 'prenom' => 'Maxime', 'tel' => '0645678901', 'adresse' => '22 Rue de Lorraine', 'cp' => '88150', 'ville' => 'Thaon-les-Vosges', 'pro' => false],
            ['email' => 'chloe.lemaire@mail.fr', 'civilite' => 'Mme', 'nom' => 'Lemaire', 'prenom' => 'Chloé', 'tel' => '0656789012', 'adresse' => '3 Rue des Jardins', 'cp' => '88000', 'ville' => 'Chantraine', 'pro' => false],
            ['email' => 'gabriel.faure@mail.fr', 'civilite' => 'M.', 'nom' => 'Faure', 'prenom' => 'Gabriel', 'tel' => '0667890123', 'adresse' => '11 Rue de la République', 'cp' => '88400', 'ville' => 'Gérardmer', 'pro' => false],
            ['email' => 'ines.andre@mail.fr', 'civilite' => 'Mme', 'nom' => 'André', 'prenom' => 'Inès', 'tel' => '0678901234', 'adresse' => '5 Rue du Moulin', 'cp' => '88200', 'ville' => 'Remiremont', 'pro' => true],
            ['email' => 'louis.mercier@mail.fr', 'civilite' => 'M.', 'nom' => 'Mercier', 'prenom' => 'Louis', 'tel' => '0689012345', 'adresse' => '14 Rue de la Gare', 'cp' => '88600', 'ville' => 'Bruyères', 'pro' => false],
            ['email' => 'manon.blanc@mail.fr', 'civilite' => 'Mme', 'nom' => 'Blanc', 'prenom' => 'Manon', 'tel' => '0690123456', 'adresse' => '8 Rue des Tilleuls', 'cp' => '88700', 'ville' => 'Rambervillers', 'pro' => false],
            ['email' => 'jules.guerin@mail.fr', 'civilite' => 'M.', 'nom' => 'Guérin', 'prenom' => 'Jules', 'tel' => '0611223345', 'adresse' => '2 Rue du Stade', 'cp' => '88130', 'ville' => 'Charmes', 'pro' => false],
            ['email' => 'sarah.boyer@mail.fr', 'civilite' => 'Mme', 'nom' => 'Boyer', 'prenom' => 'Sarah', 'tel' => '0622334456', 'adresse' => '19 Rue de la Plaine', 'cp' => '88380', 'ville' => 'Arches', 'pro' => false],
            ['email' => 'adam.chevalier@mail.fr', 'civilite' => 'M.', 'nom' => 'Chevalier', 'prenom' => 'Adam', 'tel' => '0633445567', 'adresse' => '7 Route de Remiremont', 'cp' => '88200', 'ville' => 'Saint-Nabord', 'pro' => false],
            ['email' => 'lina.francois@mail.fr', 'civilite' => 'Mme', 'nom' => 'François', 'prenom' => 'Lina', 'tel' => '0644556678', 'adresse' => '12 Rue des Vosges', 'cp' => '88120', 'ville' => 'Vagney', 'pro' => false],
            ['email' => 'noah.legendre@mail.fr', 'civilite' => 'M.', 'nom' => 'Legendre', 'prenom' => 'Noah', 'tel' => '0655667789', 'adresse' => '4 Chemin des Prés', 'cp' => '88250', 'ville' => 'La Bresse', 'pro' => false],
            ['email' => 'zoe.meyer@mail.fr', 'civilite' => 'Mme', 'nom' => 'Meyer', 'prenom' => 'Zoé', 'tel' => '0666778890', 'adresse' => '21 Rue d\'Alsace', 'cp' => '88100', 'ville' => 'Saint-Dié-des-Vosges', 'pro' => true],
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

        // Employé principal
        $employe = new Employe();
        $employe->setUtilisateur($userEmploye);
        $employe->setPoste('Préparateur de commandes');
        $employe->setMatricule('EMP-001');
        $employe->setDateEmbauche(new \DateTimeImmutable('2022-03-14'));
        $employe->setActif(true);
        $manager->persist($employe);

        $employes = [$employe];
        foreach ($utilisateursEmployesSupplementaires as $itemEmploye) {
            $employeSupplementaire = new Employe();
            $employeSupplementaire->setUtilisateur($itemEmploye['compte']);
            $employeSupplementaire->setPoste($itemEmploye['info']['poste']);
            $employeSupplementaire->setMatricule($itemEmploye['info']['matricule']);
            $employeSupplementaire->setDateEmbauche(new \DateTimeImmutable($itemEmploye['info']['embauche']));
            $employeSupplementaire->setActif(true);
            $manager->persist($employeSupplementaire);
            $employes[] = $employeSupplementaire;
        }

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
            ['nom' => 'Panier Découverte', 'unite' => 'pièce', 'prix' => '18.90', 'marge' => '38.00', 'cagettes' => 1],
            ['nom' => 'Panier Duo', 'unite' => 'pièce', 'prix' => '29.50', 'marge' => '40.00', 'cagettes' => 2],
            ['nom' => 'Panier Bébé', 'unite' => 'pièce', 'prix' => '16.20', 'marge' => '35.00', 'cagettes' => 1],
            ['nom' => 'Panier Végétarien', 'unite' => 'pièce', 'prix' => '21.40', 'marge' => '38.00', 'cagettes' => 2],
            ['nom' => 'Panier Grand Famille', 'unite' => 'pièce', 'prix' => '31.90', 'marge' => '42.00', 'cagettes' => 3],
            ['nom' => 'Jus de pomme bio', 'unite' => 'bouteille', 'prix' => '3.20', 'marge' => '30.00', 'cagettes' => 1],
            ['nom' => 'Fromage blanc bio', 'unite' => 'pot', 'prix' => '3.90', 'marge' => '28.00', 'cagettes' => 1],
            ['nom' => 'Miel d\'acacia bio', 'unite' => 'pot', 'prix' => '6.50', 'marge' => '35.00', 'cagettes' => 1],
            ['nom' => 'Farine de blé bio', 'unite' => 'sachet', 'prix' => '2.80', 'marge' => '25.00', 'cagettes' => 1],
            ['nom' => 'Lentilles vertes bio', 'unite' => 'sachet', 'prix' => '4.20', 'marge' => '30.00', 'cagettes' => 1],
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

        $produitsPanier = array_values(array_filter(
            $produits,
            static fn (Produit $produit): bool => str_starts_with((string) $produit->getNom(), 'Panier')
        ));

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
            ['prep' => '2026-12-07', 'livr' => '2026-12-08', 'cal' => $calendrierMardi],
            ['prep' => '2026-12-10', 'livr' => '2026-12-11', 'cal' => $calendrierVendredi],
            ['prep' => '2026-12-14', 'livr' => '2026-12-15', 'cal' => $calendrierMardi],
            ['prep' => '2026-12-17', 'livr' => '2026-12-18', 'cal' => $calendrierVendredi],
            ['prep' => '2027-01-04', 'livr' => '2027-01-05', 'cal' => $calendrierMardi],
            ['prep' => '2027-01-07', 'livr' => '2027-01-08', 'cal' => $calendrierVendredi],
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
            ['immat' => 'FF-618-EP', 'modele' => 'Renault Expert L2H1', 'capacite' => 75, 'actif' => true],
            ['immat' => 'GG-725-RM', 'modele' => 'Peugeot Partner Long', 'capacite' => 45, 'actif' => true],
            ['immat' => 'HH-832-GE', 'modele' => 'Ford Transit Custom', 'capacite' => 70, 'actif' => true],
            ['immat' => 'II-940-SD', 'modele' => 'Mercedes Sprinter 314', 'capacite' => 120, 'actif' => true],
            ['immat' => 'JJ-048-VG', 'modele' => 'Volkswagen Caddy (Entretien)', 'capacite' => 35, 'actif' => false],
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
        $donneesChauffeurs = [
            ['nom' => 'Dubois', 'prenom' => 'Marc', 'permis' => '123456789ABC', 'validite' => '2028-06-30', 'fimo' => '2026-03-15', 'employe' => $employes[0]],
            ['nom' => 'Leroy', 'prenom' => 'Nadia', 'permis' => '987654321XYZ', 'validite' => '2029-01-31', 'fimo' => '2026-05-12', 'employe' => $employes[1]],
            ['nom' => 'Weber', 'prenom' => 'Julien', 'permis' => '456789123DEF', 'validite' => '2027-11-30', 'fimo' => '2026-02-20', 'employe' => $employes[2]],
            ['nom' => 'Hoffmann', 'prenom' => 'Sofia', 'permis' => '321654987GHI', 'validite' => '2030-04-15', 'fimo' => '2026-06-10', 'employe' => $employes[3]],
        ];

        $chauffeurs = [];
        foreach ($donneesChauffeurs as $c) {
            $chauffeur = new Chauffeur();
            $chauffeur->setNom($c['nom']);
            $chauffeur->setPrenom($c['prenom']);
            $chauffeur->setNumeroPermis($c['permis']);
            $chauffeur->setDateValiditePermis(new \DateTime($c['validite']));
            $chauffeur->setDateFimoFco(new \DateTime($c['fimo']));
            $chauffeur->setEmploye($c['employe']);
            $manager->persist($chauffeur);
            $chauffeurs[] = $chauffeur;
        }

        // ==========================================
        // 6. POINTS DE DÉPÔTS (30 PDD réels dans les Vosges)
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
            [
                'nom' => 'AMAP Les Jardins de Chantraine',
                'cat' => 1, 'lat' => '48.1612000', 'lng' => '6.4315000',
                'adresse' => '14 Rue de la Forêt', 'cp' => '88000', 'ville' => 'Chantraine',
                'capacite' => 18, 'ref_nom' => 'Élodie Marchand', 'ref_tel' => '0329345678',
                'creneaux' => 'Mardi 17h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Épicerie Bio Le Panier Vosgien',
                'cat' => 1, 'lat' => '48.1743000', 'lng' => '6.4512000',
                'adresse' => '23 Rue de la Maix', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 22, 'ref_nom' => 'François Lemoine', 'ref_tel' => '0329356789',
                'creneaux' => 'Vendredi 15h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Maison de Quartier La Vierge',
                'cat' => 1, 'lat' => '48.1685000', 'lng' => '6.4387000',
                'adresse' => '5 Rue de la Vierge', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 25, 'ref_nom' => 'Samira Haddad', 'ref_tel' => '0329367890',
                'creneaux' => 'Vendredi 14h00 - 18h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Lycée Professionnel Épinal',
                'cat' => 2, 'lat' => '48.1832000', 'lng' => '6.4621000',
                'adresse' => '2 Rue de la Manufacture', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 35, 'ref_nom' => 'Christine Aubry', 'ref_tel' => '0329378901',
                'creneaux' => 'Vendredi 11h30 - 14h00', 'reserve' => 'Réservé aux personnels du lycée', 'mdp' => 'LYCEE88',
            ],
            [
                'nom' => 'Centre Commercial Les Mercuriales',
                'cat' => 1, 'lat' => '48.1864000', 'lng' => '6.4498000',
                'adresse' => '1 Rue des Mercuriales', 'cp' => '88000', 'ville' => 'Épinal',
                'capacite' => 30, 'ref_nom' => 'David Colin', 'ref_tel' => '0329389012',
                'creneaux' => 'Vendredi 14h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Mairie de Chantraine',
                'cat' => 1, 'lat' => '48.1618000', 'lng' => '6.4332000',
                'adresse' => '1 Place de la Mairie', 'cp' => '88000', 'ville' => 'Chantraine',
                'capacite' => 15, 'ref_nom' => 'Nathalie Perrin', 'ref_tel' => '0329390123',
                'creneaux' => 'Vendredi 14h00 - 17h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Salle des Fêtes de Deyvillers',
                'cat' => 1, 'lat' => '48.2031000', 'lng' => '6.4208000',
                'adresse' => '2 Rue de l\'Église', 'cp' => '88000', 'ville' => 'Deyvillers',
                'capacite' => 20, 'ref_nom' => 'Michel Laurent', 'ref_tel' => '0329401234',
                'creneaux' => 'Vendredi 15h00 - 18h30', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Domaine de la Framboisine',
                'cat' => 3, 'lat' => '48.2192000', 'lng' => '6.4105000',
                'adresse' => '12 Chemin des Framboisiers', 'cp' => '88000', 'ville' => 'Deyvillers',
                'capacite' => 18, 'ref_nom' => 'Isabelle Grandjean', 'ref_tel' => '0329412345',
                'creneaux' => 'Vendredi 09h00 - 12h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Intermarché Arches',
                'cat' => 1, 'lat' => '48.1213000', 'lng' => '6.5291000',
                'adresse' => '1 Route de Remiremont', 'cp' => '88380', 'ville' => 'Arches',
                'capacite' => 40, 'ref_nom' => 'Karim Benali', 'ref_tel' => '0329423456',
                'creneaux' => 'Vendredi 14h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Camping La Chaume du Bois',
                'cat' => 1, 'lat' => '48.1252000', 'lng' => '6.5354000',
                'adresse' => '5 Chemin du Camping', 'cp' => '88380', 'ville' => 'Archettes',
                'capacite' => 15, 'ref_nom' => 'Sophie Renaud', 'ref_tel' => '0329434567',
                'creneaux' => 'Vendredi 16h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Mairie de Saint-Nabord',
                'cat' => 1, 'lat' => '48.0471000', 'lng' => '6.5792000',
                'adresse' => '1 Place de la Mairie', 'cp' => '88200', 'ville' => 'Saint-Nabord',
                'capacite' => 20, 'ref_nom' => 'Alain Mougel', 'ref_tel' => '0329445678',
                'creneaux' => 'Vendredi 14h00 - 17h30', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Espace Culturel de Vagney',
                'cat' => 1, 'lat' => '48.0112000', 'lng' => '6.7163000',
                'adresse' => '2 Rue des Écoles', 'cp' => '88120', 'ville' => 'Vagney',
                'capacite' => 25, 'ref_nom' => 'Céline Didier', 'ref_tel' => '0329456789',
                'creneaux' => 'Vendredi 15h00 - 19h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Mairie de La Bresse',
                'cat' => 1, 'lat' => '48.0054000', 'lng' => '6.8742000',
                'adresse' => '1 Place de la Mairie', 'cp' => '88250', 'ville' => 'La Bresse',
                'capacite' => 20, 'ref_nom' => 'Rémi Claudel', 'ref_tel' => '0329467890',
                'creneaux' => 'Vendredi 14h00 - 17h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Coopérative La Bresse',
                'cat' => 3, 'lat' => '48.0021000', 'lng' => '6.8685000',
                'adresse' => '10 Route de Gérardmer', 'cp' => '88250', 'ville' => 'La Bresse',
                'capacite' => 30, 'ref_nom' => 'Yves Mathieu', 'ref_tel' => '0329478901',
                'creneaux' => 'Vendredi 10h00 - 15h00', 'reserve' => null, 'mdp' => null,
            ],
            [
                'nom' => 'Médiathèque de Remiremont',
                'cat' => 1, 'lat' => '48.0164000', 'lng' => '6.5893000',
                'adresse' => '4 Rue de la Courtine', 'cp' => '88200', 'ville' => 'Remiremont',
                'capacite' => 25, 'ref_nom' => 'Anne-Sophie Henry', 'ref_tel' => '0329489012',
                'creneaux' => 'Vendredi 14h00 - 18h30', 'reserve' => null, 'mdp' => null,
            ],
        ];

        $depots = [];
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
            $depots[] = $depot;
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
            ['Courgette bio', 'Légumes fruits'],
            ['Aubergine bio', 'Légumes fruits'],
            ['Tomate ancienne', 'Légumes fruits'],
            ['Poivron rouge', 'Légumes fruits'],
            ['Oignon jaune', 'Légumes bulbes'],
            ['Ail rose', 'Légumes bulbes'],
            ['Chou-fleur', 'Légumes fleurs'],
            ['Brocoli', 'Légumes fleurs'],
            ['Épinard frais', 'Légumes feuilles'],
            ['Betterave rouge', 'Légumes racines'],
            ['Radis rose', 'Légumes racines'],
            ['Navet', 'Légumes racines'],
            ['Céleri-rave', 'Légumes racines'],
            ['Fenouil', 'Légumes tiges'],
            ['Persil plat', 'Aromatiques'],
            ['Basilic', 'Aromatiques'],
            ['Thym', 'Aromatiques'],
            ['Pomme Golden', 'Fruits'],
            ['Poire Williams', 'Fruits'],
            ['Fraise Gariguette', 'Fruits'],
            ['Framboise', 'Fruits'],
            ['Myrtille', 'Fruits'],
            ['Quetsche', 'Fruits'],
            ['Rhubarbe', 'Fruits'],
            ['Châtaigne', 'Fruits à coque'],
        ];
        foreach ($donneesIngredients as [$nomIng, $rayon]) {
            $ingredient = new Ingredient();
            $ingredient->setNom($nomIng);
            $ingredient->setRayon($rayon);
            $manager->persist($ingredient);
        }

        $donneesRecettes = [
            [
                'titre' => 'Soupe de carottes au cumin',
                'description' => "Une soupe douce et parfumée, idéale pour les soirées d'hiver.",
                'instructions' => "1. Éplucher les carottes. 2. Faire revenir avec du cumin. 3. Cuire 25 min et mixer.",
                'prep' => 15, 'cuisson' => 25, 'nb' => 4,
            ],
            [
                'titre' => 'Velouté de potimarron rôti',
                'description' => "Un velouté onctueux qui met en valeur le goût noisette du potimarron.",
                'instructions' => "1. Couper le potimarron en dés. 2. Rôtir au four 30 min. 3. Mixer avec du bouillon.",
                'prep' => 20, 'cuisson' => 30, 'nb' => 4,
            ],
            [
                'titre' => 'Gratin de blettes et pommes de terre',
                'description' => "Un gratin généreux et réconfortant, parfait pour un repas familial.",
                'instructions' => "1. Blanchir les blettes. 2. Alterner couches de pommes de terre et blettes. 3. Gratiner 35 min.",
                'prep' => 25, 'cuisson' => 35, 'nb' => 6,
            ],
            [
                'titre' => 'Tarte fine aux courgettes et chèvre',
                'description' => "Une tarte fine et estivale, avec une pâte croustillante et un cœur fondant.",
                'instructions' => "1. Étaler la pâte. 2. Disposer les courgettes en fines rondelles. 3. Ajouter le chèvre et cuire 30 min à 180 °C.",
                'prep' => 20, 'cuisson' => 30, 'nb' => 4,
            ],
            [
                'titre' => 'Curry de potimarron et pois chiches',
                'description' => "Un curry végétarien doux et épicé, riche en couleurs et en saveurs.",
                'instructions' => "1. Faire revenir l'oignon et l'ail. 2. Ajouter le potimarron et le curry. 3. Incorporer les pois chiches et le lait de coco. 4. Mijoter 25 min.",
                'prep' => 15, 'cuisson' => 25, 'nb' => 4,
            ],
            [
                'titre' => 'Salade de betterave et pomme',
                'description' => "Une salade fraîche et croquante, relevée d'une vinaigrette au miel.",
                'instructions' => "1. Cuire les betteraves. 2. Couper en dés les betteraves et les pommes. 3. Mélanger avec une vinaigrette au miel.",
                'prep' => 20, 'cuisson' => 40, 'nb' => 4,
            ],
            [
                'titre' => 'Gratin de chou-fleur',
                'description' => "Un grand classique du gratin, crémeux et doré au four.",
                'instructions' => "1. Cuire le chou-fleur 15 min. 2. Préparer une béchamel. 3. Mélanger et gratiner 25 min.",
                'prep' => 15, 'cuisson' => 25, 'nb' => 4,
            ],
            [
                'titre' => 'Soupe de poireaux et pommes de terre',
                'description' => "Une soupe rustique et douce, économique et réconfortante.",
                'instructions' => "1. Émincer les poireaux. 2. Faire revenir avec les pommes de terre. 3. Couvrir d'eau et cuire 30 min. 4. Mixer.",
                'prep' => 15, 'cuisson' => 30, 'nb' => 4,
            ],
            [
                'titre' => 'Compote de pommes et quetsches',
                'description' => "Une compote maison légèrement acidulée, à savourer tiède ou froide.",
                'instructions' => "1. Éplucher les pommes et les quetsches. 2. Couper en morceaux. 3. Cuire 20 min avec un peu de sucre. 4. Mixer.",
                'prep' => 15, 'cuisson' => 20, 'nb' => 6,
            ],
            [
                'titre' => 'Risotto d\'épinards',
                'description' => "Un risotto crémeux et vert, parfait avec un peu de parmesan.",
                'instructions' => "1. Faire revenir l'oignon. 2. Ajouter le riz et le bouillon petit à petit. 3. Incorporer les épinards en fin de cuisson.",
                'prep' => 10, 'cuisson' => 25, 'nb' => 4,
            ],
            [
                'titre' => 'Cake aux carottes et noix',
                'description' => "Un cake moelleux et gourmand, idéal pour le goûter.",
                'instructions' => "1. Râper les carottes. 2. Mélanger la farine, les œufs et l'huile. 3. Ajouter les carottes et les noix. 4. Cuire 45 min à 180 °C.",
                'prep' => 20, 'cuisson' => 45, 'nb' => 8,
            ],
        ];

        $recettes = [];
        foreach ($donneesRecettes as $r) {
            $recette = new Recette();
            $recette->setTitre($r['titre']);
            $recette->setDescription($r['description']);
            $recette->setInstructions($r['instructions']);
            $recette->setTempsPreparationMin($r['prep']);
            $recette->setTempsCuissonMin($r['cuisson']);
            $recette->setNbPersonnes($r['nb']);
            $recette->setPartageNational(true);
            $recette->setStructureOrigine($structure);
            $manager->persist($recette);
            $recettes[] = $recette;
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
        $abonnements = [];
        $modesReglement = ['Prelevement', 'Carte bancaire', 'Cheque', 'Especes'];

        foreach ($adherents as $index => $adherent) {
            $adhesion = new Adhesion();
            $adhesion->setDateReglement(new \DateTime('2026-01-15'));
            $adhesion->setEstAJour(true);
            $adhesion->setAdherent($adherent);
            $adhesion->setTypeAdhesion($index % 3 === 0 ? $typeAdhesionSolidaire : $typeAdhesion);
            $adhesion->setSaison($saisonHiver);
            $manager->persist($adhesion);

            $produitChoisi = $produitsPanier[$index % count($produitsPanier)];
            $calendrierChoisi = ($index % 2 === 0) ? $calendrierVendredi : $calendrierMardi;
            $depotChoisi = $depots[$index % count($depots)];

            $abonnement = new Abonnement();
            $abonnement->setDateDebut(new \DateTime('2026-11-01'));
            $abonnement->setDateFin(new \DateTime('2027-11-01'));
            $abonnement->setRemisePourcentage($index % 4 === 0 ? '5.00' : '0.00');
            $abonnement->setStatut('actif');
            $abonnement->setAdherent($adherent);
            $abonnement->setProduit($produitChoisi);
            $abonnement->setCalendrier($calendrierChoisi);
            $abonnement->setDepot($depotChoisi);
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
        // 9. TOURNÉES DE DÉMONSTRATION
        // ==========================================
        $donneesTournees = [
            ['code' => 'T-MARDI-01', 'nom' => 'Tournée Épinal & Golbey', 'prep' => 'Lundi', 'livr' => 'Mardi', 'couleur' => '#2E7D32', 'vehicule' => $vehicules[1], 'depots' => [0, 3, 10, 11, 14, 16]],
            ['code' => 'T-VENDREDI-01', 'nom' => 'Tournée Plaine Vosgienne', 'prep' => 'Jeudi', 'livr' => 'Vendredi', 'couleur' => '#86EF7D', 'vehicule' => $vehicules[0], 'depots' => [1, 6, 7, 9, 12, 13]],
            ['code' => 'T-VENDREDI-02', 'nom' => 'Tournée Montagne & Saint-Dié', 'prep' => 'Jeudi', 'livr' => 'Vendredi', 'couleur' => '#43A047', 'vehicule' => $vehicules[2], 'depots' => [2, 4, 5, 8, 15, 17]],
            ['code' => 'T-MARDI-02', 'nom' => 'Tournée Épinal Nord', 'prep' => 'Lundi', 'livr' => 'Mardi', 'couleur' => '#1E88E5', 'vehicule' => $vehicules[3], 'depots' => [18, 19, 20, 21, 22]],
            ['code' => 'T-VENDREDI-03', 'nom' => 'Tournée Vallée de la Vologne', 'prep' => 'Jeudi', 'livr' => 'Vendredi', 'couleur' => '#8E24AA', 'vehicule' => $vehicules[5], 'depots' => [23, 24, 25, 26, 27]],
            ['code' => 'T-VENDREDI-04', 'nom' => 'Tournée Hautes Vosges', 'prep' => 'Jeudi', 'livr' => 'Vendredi', 'couleur' => '#F4511E', 'vehicule' => $vehicules[6], 'depots' => [28, 29, 3, 10]],
            ['code' => 'T-MARDI-03', 'nom' => 'Tournée Remiremont & Arches', 'prep' => 'Lundi', 'livr' => 'Mardi', 'couleur' => '#00897B', 'vehicule' => $vehicules[7], 'depots' => [17, 18, 23, 24, 25]],
        ];

        $tournees = [];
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
            $tournees[] = $tournee;

            foreach ($t['depots'] as $position => $indexDepot) {
                $etape = new EtapeTournee();
                $etape->setTournee($tournee);
                $etape->setDepot($depots[$indexDepot]);
                $etape->setOrdrePassage($position + 1);
                $etape->setHeureEstimee(new \DateTime(sprintf('%02d:%02d', 8 + intdiv($position, 2), ($position % 2) * 30)));
                $manager->persist($etape);
            }
        }

        // ==========================================
        // 10. LIVRAISONS & PANIERS DE DÉMONSTRATION
        // ==========================================
        $livraisons = [];
        $datesLivraison = ['2026-12-08', '2026-12-15'];

        foreach ($tournees as $indexTournee => $tournee) {
            foreach ($datesLivraison as $indexDate => $date) {
                $livraison = new LivraisonTournee();
                $livraison->setTournee($tournee);
                $livraison->setVehicule($tournee->getVehicule());
                $livraison->setChauffeur($chauffeurs[($indexTournee + $indexDate) % count($chauffeurs)]);
                $livraison->setDateLivraison(new \DateTime($date));
                $livraison->setStatut($indexDate === 0 ? 'planifiee' : 'livree');
                $livraison->setDistanceKm((string) (35 + $indexTournee * 8 + $indexDate * 3));
                $livraison->setDureeMinutes(90 + $indexTournee * 15 + $indexDate * 10);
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

        // ==========================================
        // 11. FLUSH FINAL
        // ==========================================
        $manager->flush();
    }
}
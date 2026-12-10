<?php

namespace App\Controller;

use App\Entity\Ingredient;
use App\Entity\Recette;
use App\Entity\RecetteIngredient;
use App\Repository\IngredientRepository;
use App\Repository\ProduitRepository;
use App\Repository\RecetteRepository;
use App\Repository\SaisonRepository;
use App\Repository\StructureRepository;
use App\Service\VecteurRecetteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

#[Route('/recettes')]
final class RecetteController extends AbstractController
{
    #[Route('', name: 'app_recettes_index', methods: ['GET'])]
    public function index(
        Request $request,
        RecetteRepository $recetteRepository,
        ProduitRepository $produitRepository,
        SaisonRepository $saisonRepository,
        StructureRepository $structureRepository,
        VecteurRecetteService $vecteurService,
        CacheInterface $cache
    ): Response {
        $terme = trim((string) $request->query->get('q', ''));
        $idProduit = $this->lireEntierOptionnel($request->query->get('produit'));
        $saisonCulturale = (string) $request->query->get('saison', '');
        $idSaison = $this->lireEntierOptionnel($request->query->get('saison_assoc'));
        $idStructure = $this->lireEntierOptionnel($request->query->get('structure'));
        $portee = (string) $request->query->get('portee', 'nationale');
        $uniquementNational = ($portee !== 'toutes');

        $mode = (string) $request->query->get('mode', 'hybride');
        if (!in_array($mode, ['hybride', 'vectoriel', 'textuel'], true)) {
            $mode = 'hybride';
        }

        $vecteurRequete = $terme !== '' ? $vecteurService->genererVecteurSql($terme) : null;

        $resultats = $recetteRepository->rechercherHybride(
            $terme,
            $vecteurRequete,
            $idProduit,
            $saisonCulturale !== '' ? $saisonCulturale : null,
            $idSaison,
            $mode,
            $idStructure,
            $uniquementNational
        );

        $filtres = $cache->get('recettes_filtres_v1', function (ItemInterface $item) use ($produitRepository, $structureRepository, $saisonRepository): array {
            $item->expiresAfter(600);

            return [
                'produits' => $produitRepository->createQueryBuilder('p')
                    ->select('p.id, p.nom')
                    ->orderBy('p.nom', 'ASC')
                    ->getQuery()
                    ->getArrayResult(),
                'structures' => $structureRepository->createQueryBuilder('s')
                    ->select('s.id, s.nom_commercial AS nomCommercial')
                    ->orderBy('s.nom_commercial', 'ASC')
                    ->getQuery()
                    ->getArrayResult(),
                'saisons_assoc' => $saisonRepository->createQueryBuilder('sa')
                    ->select('sa.id, sa.libelle')
                    ->orderBy('sa.date_debut', 'DESC')
                    ->getQuery()
                    ->getArrayResult(),
            ];
        });

        return $this->render('recette/index.html.twig', [
            'resultats' => $resultats,
            'terme' => $terme,
            'id_produit' => $idProduit,
            'saison_selectionnee' => $saisonCulturale,
            'id_saison' => $idSaison,
            'id_structure' => $idStructure,
            'portee' => $portee,
            'mode' => $mode,
            'saison_actuelle' => $vecteurService->saisonActuelle(),
            'produits' => $filtres['produits'],
            'structures' => $filtres['structures'],
            'saisons_assoc' => $filtres['saisons_assoc'],
        ]);
    }

    #[Route('/nouvelle', name: 'app_recettes_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $em,
        ProduitRepository $produitRepository,
        IngredientRepository $ingredientRepository,
        SaisonRepository $saisonRepository,
        StructureRepository $structureRepository,
        VecteurRecetteService $vecteurService
    ): Response {
        $recette = new Recette();

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('recette_form', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Jeton de sécurité invalide.');

                return $this->redirectToRoute('app_recettes_new');
            }

            $this->hydraterDepuisRequete($recette, $request, $em, $produitRepository, $ingredientRepository, $saisonRepository, $structureRepository);
            $em->persist($recette);
            $em->flush();

            // Calcul et stockage du tsvector + embedding VECTOR(768)
            $vecteurService->indexerRecette($recette);

            $this->addFlash('success', sprintf('La recette « %s » a été enregistrée et indexée (texte + vecteur).', $recette->getTitre()));

            return $this->redirectToRoute('app_recettes_show', ['id' => $recette->getId()]);
        }

        return $this->render('recette/form.html.twig', [
            'recette' => $recette,
            'est_edition' => false,
            'produits' => $produitRepository->findBy([], ['nom' => 'ASC']),
            'ingredients_existants' => $ingredientRepository->findBy([], ['nom' => 'ASC']),
            'saisons_assoc' => $saisonRepository->findBy([], ['date_debut' => 'DESC']),
            'structures' => $structureRepository->findBy([], ['nom_commercial' => 'ASC']),
        ]);
    }

    #[Route('/{id}', name: 'app_recettes_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        Recette $recette,
        RecetteRepository $recetteRepository
    ): Response {
        return $this->render('recette/show.html.twig', [
            'recette' => $recette,
            'etapes' => $this->decouperEtapes($recette->getInstructions()),
            'similaires' => $recetteRepository->trouverSimilaires($recette, 4),
        ]);
    }

    #[Route('/{id}/modifier', name: 'app_recettes_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        Recette $recette,
        Request $request,
        EntityManagerInterface $em,
        ProduitRepository $produitRepository,
        IngredientRepository $ingredientRepository,
        SaisonRepository $saisonRepository,
        StructureRepository $structureRepository,
        VecteurRecetteService $vecteurService
    ): Response {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('recette_form', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Jeton de sécurité invalide.');

                return $this->redirectToRoute('app_recettes_edit', ['id' => $recette->getId()]);
            }

            $this->hydraterDepuisRequete($recette, $request, $em, $produitRepository, $ingredientRepository, $saisonRepository, $structureRepository);
            $em->flush();

            // Recalcul du tsvector + embedding VECTOR(768)
            $vecteurService->indexerRecette($recette);

            $this->addFlash('success', sprintf('La recette « %s » a été mise à jour.', $recette->getTitre()));

            return $this->redirectToRoute('app_recettes_show', ['id' => $recette->getId()]);
        }

        return $this->render('recette/form.html.twig', [
            'recette' => $recette,
            'est_edition' => true,
            'produits' => $produitRepository->findBy([], ['nom' => 'ASC']),
            'ingredients_existants' => $ingredientRepository->findBy([], ['nom' => 'ASC']),
            'saisons_assoc' => $saisonRepository->findBy([], ['date_debut' => 'DESC']),
            'structures' => $structureRepository->findBy([], ['nom_commercial' => 'ASC']),
        ]);
    }

    #[Route('/{id}/supprimer', name: 'app_recettes_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        Recette $recette,
        Request $request,
        EntityManagerInterface $em
    ): Response {
        if ($this->isCsrfTokenValid('supprimer_recette_' . $recette->getId(), (string) $request->request->get('_token'))) {
            $titre = $recette->getTitre();
            $em->remove($recette);
            $em->flush();
            $this->addFlash('success', sprintf('La recette « %s » a été supprimée.', $titre));
        }

        return $this->redirectToRoute('app_recettes_index');
    }

    private function hydraterDepuisRequete(
        Recette $recette,
        Request $request,
        EntityManagerInterface $em,
        ProduitRepository $produitRepository,
        IngredientRepository $ingredientRepository,
        SaisonRepository $saisonRepository,
        StructureRepository $structureRepository
    ): void {
        $recette->setTitre(trim((string) $request->request->get('titre', '')));
        $recette->setDescription(trim((string) $request->request->get('description', '')) ?: null);
        $recette->setInstructions(trim((string) $request->request->get('instructions', '')));
        $recette->setTempsPreparationMin($this->lireEntierOptionnel($request->request->get('temps_preparation_min')));
        $recette->setTempsCuissonMin($this->lireEntierOptionnel($request->request->get('temps_cuisson_min')));
        $recette->setNbPersonnes(max(1, $this->lireEntierOptionnel($request->request->get('nb_personnes')) ?? 4));
        $recette->setPartageNational($request->request->getBoolean('partage_national'));

        // Jardin de Cocagne auteur (back-office d'origine)
        $idStructureOrigine = $this->lireEntierOptionnel($request->request->get('id_structure_origine'));
        if ($idStructureOrigine !== null) {
            $recette->setStructureOrigine($structureRepository->find($idStructureOrigine));
        } elseif ($recette->getStructureOrigine() === null) {
            $utilisateur = $this->getUser();
            if ($utilisateur && method_exists($utilisateur, 'getStructure') && $utilisateur->getStructure()) {
                $recette->setStructureOrigine($utilisateur->getStructure());
            } else {
                $recette->setStructureOrigine($structureRepository->findOneBy([]));
            }
        }

        // Photo : soit fichier uploadé depuis l'ordinateur, soit URL / chemin saisi
        $fichierPhoto = $request->files->get('photo_fichier');
        if ($fichierPhoto instanceof UploadedFile && $fichierPhoto->isValid()) {
            $extension = strtolower((string) ($fichierPhoto->guessExtension() ?: $fichierPhoto->getClientOriginalExtension()));
            if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $dossierUploads = $this->getParameter('kernel.project_dir') . '/public/uploads/recettes';
                if (!is_dir($dossierUploads)) {
                    mkdir($dossierUploads, 0775, true);
                }
                $nomFichier = uniqid('recette_', true) . '.' . $extension;
                $fichierPhoto->move($dossierUploads, $nomFichier);
                $recette->setPhotoUrl('uploads/recettes/' . $nomFichier);
            }
        } elseif ($request->request->has('photo_url')) {
            $urlPhoto = trim((string) $request->request->get('photo_url', ''));
            if ($urlPhoto !== '' || $request->request->getBoolean('supprimer_photo')) {
                $recette->setPhotoUrl($urlPhoto !== '' ? $urlPhoto : null);
            }
        }

        $saisonCode = (string) $request->request->get('saison_culturale', 'toutes');
        $recette->setSaisonCulturale(in_array($saisonCode, ['printemps', 'ete', 'automne', 'hiver', 'toutes'], true) ? $saisonCode : 'toutes');

        $idSaison = $this->lireEntierOptionnel($request->request->get('id_saison'));
        $recette->setSaison($idSaison !== null && $idSaison > 0 ? $saisonRepository->find($idSaison) : null);

        // Mise à jour des paniers / produits associés
        foreach ($recette->getProduits()->toArray() as $ancienProduit) {
            $recette->removeProduit($ancienProduit);
        }
        $idsProduits = $request->request->all('produits');
        foreach ($idsProduits as $idProd) {
            $idNettoye = $this->lireEntierOptionnel($idProd);
            if ($idNettoye !== null) {
                $produit = $produitRepository->find($idNettoye);
                if ($produit) {
                    $recette->addProduit($produit);
                }
            }
        }

        // Remplacement propre des ingrédients (clé primaire composée id_recette + id_ingredient)
        if ($recette->getId() !== null) {
            foreach ($recette->getIngredients()->toArray() as $ancienneLigne) {
                $recette->removeIngredient($ancienneLigne);
                $em->remove($ancienneLigne);
            }
            $em->flush();
        }

        $noms = $request->request->all('ingredient_nom');
        $quantites = $request->request->all('ingredient_quantite');
        $unites = $request->request->all('ingredient_unite');
        $dejaAjoutes = [];

        foreach ($noms as $index => $nomBrut) {
            $nom = trim((string) $nomBrut);
            if ($nom === '') {
                continue;
            }
            $cle = mb_strtolower($nom);
            if (isset($dejaAjoutes[$cle])) {
                continue;
            }
            $dejaAjoutes[$cle] = true;

            $ingredient = $ingredientRepository->findOneBy(['nom' => $nom]);
            if (!$ingredient) {
                $ingredient = (new Ingredient())->setNom($nom)->setRayon('Légumes');
                $em->persist($ingredient);
            }

            $ligne = new RecetteIngredient();
            $ligne->setRecette($recette);
            $ligne->setIngredient($ingredient);

            $qte = trim((string) ($quantites[$index] ?? ''));
            if ($qte !== '') {
                $ligne->setQuantite(str_replace(',', '.', $qte));
            }
            $unite = trim((string) ($unites[$index] ?? ''));
            $ligne->setUnite($unite !== '' ? $unite : null);

            $recette->addIngredient($ligne);
            $em->persist($ligne);
        }
    }

    private function lireEntierOptionnel(mixed $valeur): ?int
    {
        if ($valeur === null) {
            return null;
        }
        $texte = trim((string) $valeur);
        if ($texte === '' || !ctype_digit($texte)) {
            return null;
        }

        return (int) $texte;
    }

    /**
     * Découpe un bloc d'instructions en étapes individuelles propres
     * (gère les sauts de ligne ET les suites "1. ... 2. ... 3. ..." sur une même ligne).
     *
     * @return string[]
     */
    private function decouperEtapes(?string $instructions): array
    {
        $texte = trim(str_replace(["\r\n", "\r"], "\n", (string) $instructions));
        if ($texte === '') {
            return [];
        }

        if (str_contains($texte, "\n")) {
            $lignes = array_values(array_filter(array_map('trim', explode("\n", $texte)), static fn (string $l): bool => $l !== ''));
        } else {
            $lignes = preg_split('/(?:^|\s+)\d{1,2}\s*[\.\)]\s+/', $texte, -1, PREG_SPLIT_NO_EMPTY) ?: [$texte];
        }

        $etapes = [];
        foreach ($lignes as $ligne) {
            $propre = trim((string) preg_replace('/^(?:étape\s*)?\d{1,2}\s*[\.\)\-:]\s*/iu', '', $ligne));
            if ($propre !== '') {
                $etapes[] = $propre;
            }
        }

        return $etapes;
    }
}
<?php

namespace App\Entity;

use App\Repository\RecetteRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: RecetteRepository::class)]
#[ORM\Index(name: 'idx_recette_tsv', columns: ['tsv_recherche'])]
#[ORM\Index(name: 'idx_recette_embedding', columns: ['embedding'])]
class Recette
{
    #[Groups(['api_read'])]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[Groups(['api_read'])]
    #[ORM\Column(length: 200)]
    private ?string $titre = null;

    #[Groups(['api_read'])]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[Groups(['api_read'])]
    #[ORM\Column(type: Types::TEXT)]
    private ?string $instructions = null;

    #[Groups(['api_read'])]
    #[ORM\Column(nullable: true)]
    private ?int $temps_preparation_min = null;

    #[Groups(['api_read'])]
    #[ORM\Column(nullable: true)]
    private ?int $temps_cuisson_min = null;

    #[Groups(['api_read'])]
    #[ORM\Column(options: ['default' => 4])]
    private int $nb_personnes = 4;

    #[Groups(['api_read'])]
    #[ORM\Column(options: ['default' => true])]
    private bool $partage_national = true;

    #[Groups(['api_read'])]
    #[ORM\Column(length: 20, options: ['default' => 'toutes'])]
    private string $saisonCulturale = 'toutes';

    #[Groups(['api_read'])]
    #[ORM\Column(name: 'photo_url', length: 255, nullable: true)]
    private ?string $photoUrl = null;

    // tsv_recherche : TSVECTOR
    #[ORM\Column(type: 'tsvector', nullable: true)]
    private ?string $tsvRecherche = null;

    // embedding : VECTOR(768)
    #[ORM\Column(type: 'vector', nullable: true)]
    private ?string $embedding = null;

    #[Groups(['api_read'])]
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'id_structure_origine', nullable: true, onDelete: 'SET NULL')]
    private ?Structure $structureOrigine = null;

    #[Groups(['api_read'])]
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'id_saison', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Saison $saison = null;

    /** @var Collection<int, Produit> */
    #[Groups(['api_read'])]
    #[ORM\ManyToMany(targetEntity: Produit::class)]
    #[ORM\JoinTable(name: 'recette_produit')]
    #[ORM\JoinColumn(name: 'id_recette', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'id_produit', referencedColumnName: 'id_produit', onDelete: 'CASCADE')]
    private Collection $produits;

    /** @var Collection<int, RecetteIngredient> */
    #[ORM\OneToMany(targetEntity: RecetteIngredient::class, mappedBy: 'recette', cascade: ['persist'], orphanRemoval: true)]
    private Collection $ingredients;

    public function __construct()
    {
        $this->ingredients = new ArrayCollection();
        $this->produits = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    public function setInstructions(string $instructions): static
    {
        $this->instructions = $instructions;

        return $this;
    }

    public function getTempsPreparationMin(): ?int
    {
        return $this->temps_preparation_min;
    }

    public function setTempsPreparationMin(?int $temps_preparation_min): static
    {
        $this->temps_preparation_min = $temps_preparation_min;

        return $this;
    }

    public function getTempsCuissonMin(): ?int
    {
        return $this->temps_cuisson_min;
    }

    public function setTempsCuissonMin(?int $temps_cuisson_min): static
    {
        $this->temps_cuisson_min = $temps_cuisson_min;

        return $this;
    }

    public function getNbPersonnes(): ?int
    {
        return $this->nb_personnes;
    }

    public function setNbPersonnes(int $nb_personnes): static
    {
        $this->nb_personnes = $nb_personnes;

        return $this;
    }

    public function isPartageNational(): ?bool
    {
        return $this->partage_national;
    }

    public function setPartageNational(bool $partage_national): static
    {
        $this->partage_national = $partage_national;

        return $this;
    }

    public function getSaisonCulturale(): string
    {
        return $this->saisonCulturale;
    }

    public function setSaisonCulturale(string $saisonCulturale): static
    {
        $this->saisonCulturale = $saisonCulturale;

        return $this;
    }

    public function getPhotoUrl(): ?string
    {
        return $this->photoUrl;
    }

    public function setPhotoUrl(?string $photoUrl): static
    {
        $this->photoUrl = $photoUrl;

        return $this;
    }

    public function getTsvRecherche(): ?string
    {
        return $this->tsvRecherche;
    }

    public function setTsvRecherche(?string $tsvRecherche): static
    {
        $this->tsvRecherche = $tsvRecherche;

        return $this;
    }

    public function getEmbedding(): ?string
    {
        return $this->embedding;
    }

    public function setEmbedding(?string $embedding): static
    {
        $this->embedding = $embedding;

        return $this;
    }

    public function getStructureOrigine(): ?Structure
    {
        return $this->structureOrigine;
    }

    public function setStructureOrigine(?Structure $structure): static
    {
        $this->structureOrigine = $structure;

        return $this;
    }

    public function getSaison(): ?Saison
    {
        return $this->saison;
    }

    public function setSaison(?Saison $saison): static
    {
        $this->saison = $saison;

        return $this;
    }

    /** @return Collection<int, Produit> */
    public function getProduits(): Collection
    {
        return $this->produits;
    }

    public function addProduit(Produit $produit): static
    {
        if (!$this->produits->contains($produit)) {
            $this->produits->add($produit);
        }

        return $this;
    }

    public function removeProduit(Produit $produit): static
    {
        $this->produits->removeElement($produit);

        return $this;
    }

    /** @return Collection<int, RecetteIngredient> */
    public function getIngredients(): Collection
    {
        return $this->ingredients;
    }

    public function addIngredient(RecetteIngredient $recetteIngredient): static
    {
        if (!$this->ingredients->contains($recetteIngredient)) {
            $this->ingredients->add($recetteIngredient);
            $recetteIngredient->setRecette($this);
        }

        return $this;
    }

    public function removeIngredient(RecetteIngredient $recetteIngredient): static
    {
        $this->ingredients->removeElement($recetteIngredient);

        return $this;
    }
}
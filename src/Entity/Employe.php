<?php

namespace App\Entity;

use App\Repository\EmployeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: EmployeRepository::class)]
class Employe
{
    #[Groups(['api_read'])]
    #[ORM\Id]
    #[ORM\OneToOne]
    #[ORM\JoinColumn(name: 'id_employe', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?Utilisateur $utilisateur = null;

    #[Groups(['api_read'])]
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $poste = null;

    #[Groups(['api_read'])]
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $matricule = null;

    #[Groups(['api_read'])]
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateEmbauche = null;

    #[Groups(['api_read'])]
    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    #[ORM\OneToOne(mappedBy: 'employe')]
    private ?Chauffeur $chauffeur = null;

    public function getUtilisateur(): ?Utilisateur
    {
        return $this->utilisateur;
    }

    public function setUtilisateur(?Utilisateur $utilisateur): static
    {
        $this->utilisateur = $utilisateur;

        return $this;
    }

    #[Groups(['api_read'])]
    public function getId(): ?int
    {
        return $this->utilisateur?->getId();
    }

    public function getPoste(): ?string
    {
        return $this->poste;
    }

    public function setPoste(?string $poste): static
    {
        $this->poste = $poste;

        return $this;
    }

    public function getMatricule(): ?string
    {
        return $this->matricule;
    }

    public function setMatricule(?string $matricule): static
    {
        $this->matricule = $matricule;

        return $this;
    }

    public function getDateEmbauche(): ?\DateTimeImmutable
    {
        return $this->dateEmbauche;
    }

    public function setDateEmbauche(?\DateTimeImmutable $dateEmbauche): static
    {
        $this->dateEmbauche = $dateEmbauche;

        return $this;
    }

    public function isActif(): ?bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function getChauffeur(): ?Chauffeur
    {
        return $this->chauffeur;
    }

    public function setChauffeur(?Chauffeur $chauffeur): static
    {
        if ($chauffeur === null && $this->chauffeur !== null) {
            $this->chauffeur->setEmploye(null);
        }

        if ($chauffeur !== null && $chauffeur->getEmploye() !== $this) {
            $chauffeur->setEmploye($this);
        }

        $this->chauffeur = $chauffeur;

        return $this;
    }
}
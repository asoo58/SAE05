<?php

namespace App\Entity;

use App\Repository\ChauffeurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: ChauffeurRepository::class)]
class Chauffeur
{
    #[Groups(['api_read'])]
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_chauffeur')]
    private ?int $id = null;

    #[Groups(['api_read'])]
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $nom = null;

    #[Groups(['api_read'])]
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $prenom = null;

    #[Groups(['api_read'])]
    #[ORM\OneToOne(inversedBy: 'chauffeur')]
    #[ORM\JoinColumn(name: 'id_employe', referencedColumnName: 'id_employe', nullable: true, onDelete: 'SET NULL')]
    private ?Employe $employe = null;

    #[Groups(['api_read'])]
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $numero_permis = null;

    #[Groups(['api_read'])]
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $date_validite_permis = null;

    #[Groups(['api_read'])]
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $date_fimo_fco = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(?string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getEmploye(): ?Employe
    {
        return $this->employe;
    }

    public function setEmploye(?Employe $employe): static
    {
        $this->employe = $employe;

        return $this;
    }

    public function getNumeroPermis(): ?string
    {
        return $this->numero_permis;
    }

    public function setNumeroPermis(?string $numero_permis): static
    {
        $this->numero_permis = $numero_permis;

        return $this;
    }

    public function getDateValiditePermis(): ?\DateTime
    {
        return $this->date_validite_permis;
    }

    public function setDateValiditePermis(?\DateTime $date_validite_permis): static
    {
        $this->date_validite_permis = $date_validite_permis;

        return $this;
    }

    public function getDateFimoFco(): ?\DateTime
    {
        return $this->date_fimo_fco;
    }

    public function setDateFimoFco(?\DateTime $date_fimo_fco): static
    {
        $this->date_fimo_fco = $date_fimo_fco;

        return $this;
    }
}
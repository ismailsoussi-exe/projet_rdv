<?php

namespace App\Entity;

use App\Repository\CreneauRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un créneau d'oral de 30 minutes.
 * Il est libre tant qu'aucun étudiant ne l'a réservé (champs "etudiant…" vides).
 */
#[ORM\Entity(repositoryClass: CreneauRepository::class)]
#[ORM\Index(columns: ['langue', 'semestre', 'debut'])]
class Creneau
{
    public const DUREE_MINUTES = 30;

    public const LANGUES = ['en' => 'Anglais', 'es' => 'Espagnol', 'de' => 'Allemand'];
    public const SEMESTRES = ['S1', 'S2'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Code de la langue : en, es ou de. */
    #[ORM\Column(length: 2)]
    private ?string $langue = null;

    /** S1 ou S2. */
    #[ORM\Column(length: 2)]
    private ?string $semestre = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $debut = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $professeur = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $etudiantNom = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $etudiantPrenom = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $etudiantFiliere = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $etudiantEmail = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reserveLe = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLangue(): ?string
    {
        return $this->langue;
    }

    public function setLangue(string $langue): static
    {
        $this->langue = $langue;

        return $this;
    }

    public function getSemestre(): ?string
    {
        return $this->semestre;
    }

    public function setSemestre(string $semestre): static
    {
        $this->semestre = $semestre;

        return $this;
    }

    public function getDebut(): ?\DateTimeImmutable
    {
        return $this->debut;
    }

    public function setDebut(\DateTimeImmutable $debut): static
    {
        $this->debut = $debut;

        return $this;
    }

    public function getFin(): ?\DateTimeImmutable
    {
        return $this->debut?->modify('+'.self::DUREE_MINUTES.' minutes');
    }

    public function getProfesseur(): ?string
    {
        return $this->professeur;
    }

    public function setProfesseur(?string $professeur): static
    {
        $this->professeur = $professeur;

        return $this;
    }

    public function isReserve(): bool
    {
        return null !== $this->reserveLe;
    }

    /** Un étudiant peut le prendre : libre et pas encore passé. */
    public function isReservable(): bool
    {
        return !$this->isReserve() && $this->debut > new \DateTimeImmutable();
    }

    /** Réserve le créneau pour un étudiant. */
    public function reserver(string $nom, string $prenom, string $filiere, string $email): static
    {
        $this->etudiantNom = $nom;
        $this->etudiantPrenom = $prenom;
        $this->etudiantFiliere = $filiere;
        $this->etudiantEmail = mb_strtolower($email);
        $this->reserveLe = new \DateTimeImmutable();

        return $this;
    }

    public function getEtudiantNom(): ?string
    {
        return $this->etudiantNom;
    }

    public function getEtudiantPrenom(): ?string
    {
        return $this->etudiantPrenom;
    }

    public function getEtudiantNomComplet(): string
    {
        return trim($this->etudiantPrenom.' '.$this->etudiantNom);
    }

    public function getEtudiantFiliere(): ?string
    {
        return $this->etudiantFiliere;
    }

    public function getEtudiantEmail(): ?string
    {
        return $this->etudiantEmail;
    }

    public function getReserveLe(): ?\DateTimeImmutable
    {
        return $this->reserveLe;
    }
}

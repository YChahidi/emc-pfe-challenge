<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\FormuleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Formule d'abonnement : fixe les droits de prêt et de réservation de l'adhérent. */
#[ORM\Entity(repositoryClass: FormuleRepository::class)]
#[UniqueEntity(fields: ['nom'])]
class Formule
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $nom;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\Positive]
    private int $maxPrets;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\Positive]
    private int $dureePretJours;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $maxProlongations;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $maxReservations;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2)]
    #[Assert\PositiveOrZero]
    private string $prixAnnuel;

    public function __construct(
        string $nom,
        int $maxPrets,
        int $dureePretJours,
        int $maxProlongations,
        int $maxReservations,
        string $prixAnnuel,
    ) {
        $this->nom = $nom;
        $this->maxPrets = $maxPrets;
        $this->dureePretJours = $dureePretJours;
        $this->maxProlongations = $maxProlongations;
        $this->maxReservations = $maxReservations;
        $this->prixAnnuel = $prixAnnuel;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getMaxPrets(): int
    {
        return $this->maxPrets;
    }

    public function setMaxPrets(int $maxPrets): static
    {
        $this->maxPrets = $maxPrets;

        return $this;
    }

    public function getDureePretJours(): int
    {
        return $this->dureePretJours;
    }

    public function setDureePretJours(int $jours): static
    {
        $this->dureePretJours = $jours;

        return $this;
    }

    public function getMaxProlongations(): int
    {
        return $this->maxProlongations;
    }

    public function setMaxProlongations(int $max): static
    {
        $this->maxProlongations = $max;

        return $this;
    }

    public function getMaxReservations(): int
    {
        return $this->maxReservations;
    }

    public function setMaxReservations(int $max): static
    {
        $this->maxReservations = $max;

        return $this;
    }

    public function getPrixAnnuel(): string
    {
        return $this->prixAnnuel;
    }

    public function setPrixAnnuel(string $prixAnnuel): static
    {
        $this->prixAnnuel = $prixAnnuel;

        return $this;
    }

    public function __toString(): string
    {
        return $this->nom;
    }
}

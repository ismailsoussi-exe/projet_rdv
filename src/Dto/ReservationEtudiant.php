<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ce que l'étudiant saisit pour réserver un créneau (pas de compte à créer).
 */
class ReservationEtudiant
{
    /** Seules les adresses de la Catho sont acceptées (cf. page d'accueil). */
    public const DOMAINE_MAIL = 'univ-catholille.fr';

    public const FILIERES = ['P1', 'P2', 'P3', 'Classe sup', 'Économie', 'Finance', 'Gestion'];

    #[Assert\NotBlank(message: 'Indiquez votre nom.')]
    #[Assert\Length(max: 100)]
    public ?string $nom = null;

    #[Assert\NotBlank(message: 'Indiquez votre prénom.')]
    #[Assert\Length(max: 100)]
    public ?string $prenom = null;

    #[Assert\NotBlank(message: 'Choisissez votre filière.')]
    #[Assert\Choice(choices: self::FILIERES, message: 'Choisissez une filière de la liste.')]
    public ?string $filiere = null;

    #[Assert\NotBlank(message: 'Indiquez votre adresse mail.')]
    #[Assert\Email(message: 'Cette adresse mail n\'est pas valide.')]
    #[Assert\Regex(
        pattern: '/@univ-catholille\.fr$/i',
        message: 'Seules les adresses @univ-catholille.fr sont acceptées.',
    )]
    #[Assert\Length(max: 180)]
    public ?string $email = null;
}

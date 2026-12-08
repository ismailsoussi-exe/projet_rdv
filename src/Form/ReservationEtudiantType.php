<?php

namespace App\Form;

use App\Dto\ReservationEtudiant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ReservationEtudiantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'attr' => ['placeholder' => 'Dupont', 'autocomplete' => 'family-name'],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'attr' => ['placeholder' => 'Camille', 'autocomplete' => 'given-name'],
            ])
            ->add('filiere', ChoiceType::class, [
                'label' => 'Filière',
                'choices' => array_combine(ReservationEtudiant::FILIERES, ReservationEtudiant::FILIERES),
                'placeholder' => '-- Choisir --',
            ])
            ->add('email', EmailType::class, [
                'label' => 'Mail catho',
                'help' => 'Seule votre adresse @'.ReservationEtudiant::DOMAINE_MAIL.' est acceptée. La confirmation sera envoyée à cette adresse.',
                'attr' => ['placeholder' => 'prenom.nom@'.ReservationEtudiant::DOMAINE_MAIL, 'autocomplete' => 'email'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ReservationEtudiant::class]);
    }
}

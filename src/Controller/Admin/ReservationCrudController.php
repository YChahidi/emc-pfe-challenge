<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\StatutReservation;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Lecture seule : la file d'attente est gérée par le service de réservation.
 *
 * @extends AbstractCrudController<Reservation>
 */
final class ReservationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setDefaultSort(['creeeLe' => 'DESC'])
            ->setSearchFields(['oeuvre.titre', 'adherent.numeroCarte', 'adherent.nom']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('statut')->setChoices(ChoixEnum::de(StatutReservation::class)))
            ->add('siteRetrait');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('oeuvre', 'Œuvre');
        yield AssociationField::new('adherent', 'Adhérent');
        yield AssociationField::new('siteRetrait', 'Site de retrait');
        yield DateTimeField::new('creeeLe', 'Créée le');
        yield ChoiceField::new('statut')
            ->setChoices(ChoixEnum::de(StatutReservation::class))
            ->renderAsBadges(ChoixEnum::badges(['EN_ATTENTE' => 'info', 'A_RETIRER' => 'warning', 'HONOREE' => 'success', 'ANNULEE' => 'secondary', 'EXPIREE' => 'danger']));
        yield AssociationField::new('exemplaire', 'Exemplaire attribué');
        yield DateField::new('limiteRetrait', 'Retrait avant le');
    }
}

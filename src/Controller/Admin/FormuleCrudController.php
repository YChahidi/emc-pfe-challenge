<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Formule;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** @extends AbstractCrudController<Formule> */
final class FormuleCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public static function getEntityFqcn(): string
    {
        return Formule::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur(
            $crud,
            ['nom', 'maxPrets', 'dureePretJours', 'maxProlongations', 'maxReservations', 'prixAnnuel'],
            static fn (string $nom, int $maxPrets, int $dureePretJours, int $maxProlongations, int $maxReservations, string $prixAnnuel) => new Formule($nom, $maxPrets, $dureePretJours, $maxProlongations, $maxReservations, $prixAnnuel),
        )
            ->setEntityLabelInSingular('Formule')
            ->setEntityLabelInPlural('Formules')
            ->setDefaultSort(['prixAnnuel' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield self::obligatoireALaCreation(TextField::new('nom'), $pageName);
        yield self::obligatoireALaCreation(IntegerField::new('maxPrets', 'Prêts simultanés max.'), $pageName);
        yield self::obligatoireALaCreation(IntegerField::new('dureePretJours', 'Durée de prêt (jours)'), $pageName);
        yield self::obligatoireALaCreation(IntegerField::new('maxProlongations', 'Prolongations max.'), $pageName);
        yield self::obligatoireALaCreation(IntegerField::new('maxReservations', 'Réservations max.'), $pageName);
        yield self::obligatoireALaCreation(NumberField::new('prixAnnuel', 'Prix annuel (MAD)')->setStoredAsString()->setNumDecimals(2), $pageName);
    }
}

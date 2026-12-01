<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Adherent;
use App\Entity\Formule;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** @extends AbstractCrudController<Adherent> */
final class AdherentCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public static function getEntityFqcn(): string
    {
        return Adherent::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur(
            $crud,
            ['numeroCarte', 'nom', 'prenom', 'formule', 'finAbonnement'],
            static fn (string $numeroCarte, string $nom, string $prenom, Formule $formule, \DateTimeImmutable $finAbonnement) => new Adherent($numeroCarte, $nom, $prenom, $formule, $finAbonnement),
        )
            ->setEntityLabelInSingular('Adhérent')
            ->setEntityLabelInPlural('Adhérents')
            ->setDefaultSort(['nom' => 'ASC'])
            ->setSearchFields(['numeroCarte', 'nom', 'prenom']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // L'historique de prêts et de pénalités doit être conservé.
        return $actions->disable(Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('formule')->add('finAbonnement');
    }

    public function configureFields(string $pageName): iterable
    {
        yield self::obligatoireALaCreation(TextField::new('numeroCarte', 'N° de carte')->setDisabled(Crud::PAGE_EDIT === $pageName), $pageName);
        yield self::obligatoireALaCreation(TextField::new('nom'), $pageName);
        yield self::obligatoireALaCreation(TextField::new('prenom', 'Prénom'), $pageName);
        yield self::obligatoireALaCreation(AssociationField::new('formule'), $pageName);
        yield self::obligatoireALaCreation(DateField::new('finAbonnement', 'Fin d\'abonnement')->setFormTypeOption('input', 'datetime_immutable'), $pageName);
        yield AssociationField::new('user', 'Compte en ligne')->setRequired(false)->setHelp('Facultatif : adhérent inscrit au guichet sans compte.');
    }
}

<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Site;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** @extends AbstractCrudController<Site> */
final class SiteCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public static function getEntityFqcn(): string
    {
        return Site::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur($crud, ['nom', 'adresse'], static fn (string $nom, string $adresse) => new Site($nom, $adresse))
            ->setEntityLabelInSingular('Site')
            ->setEntityLabelInPlural('Sites')
            ->setDefaultSort(['nom' => 'ASC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Un site porte des exemplaires, des prêts, des transferts : on ne le supprime pas.
        return $actions->disable(Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield self::obligatoireALaCreation(TextField::new('nom'), $pageName);
        yield self::obligatoireALaCreation(TextField::new('adresse'), $pageName);
    }
}

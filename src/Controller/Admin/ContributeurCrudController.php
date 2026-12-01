<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Contributeur;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** @extends AbstractCrudController<Contributeur> */
final class ContributeurCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public static function getEntityFqcn(): string
    {
        return Contributeur::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur($crud, ['nom'], static fn (string $nom) => new Contributeur($nom))
            ->setEntityLabelInSingular('Contributeur')
            ->setEntityLabelInPlural('Contributeurs')
            ->setDefaultSort(['nom' => 'ASC'])
            ->setSearchFields(['nom', 'prenom']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield self::obligatoireALaCreation(TextField::new('nom'), $pageName);
        yield TextField::new('prenom', 'Prénom')->setHelp('Vide pour un pseudonyme ou un studio (Hergé, Zep…).');
        yield AssociationField::new('contributions')->hideOnForm();
    }
}

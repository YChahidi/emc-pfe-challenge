<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Entity\Oeuvre;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

/** @extends AbstractCrudController<Edition> */
final class EditionCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public static function getEntityFqcn(): string
    {
        return Edition::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur($crud, ['oeuvre'], static fn (Oeuvre $oeuvre) => new Edition($oeuvre))
            ->setEntityLabelInSingular('Édition')
            ->setEntityLabelInPlural('Éditions')
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['isbn', 'editeur', 'oeuvre.titre']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        // Une édition ne change pas d'œuvre (pas de setter) : champ figé après la création.
        yield self::obligatoireALaCreation(
            AssociationField::new('oeuvre', 'Œuvre')->autocomplete()->setDisabled(Crud::PAGE_EDIT === $pageName),
            $pageName,
        );
        yield TextField::new('isbn', 'ISBN')->setHelp('ISBN-10 ou ISBN-13, tirets acceptés.');
        yield TextField::new('editeur', 'Éditeur');
        yield IntegerField::new('annee', 'Année')->setThousandsSeparator('');
        yield TextField::new('langue')->setHelp('Code langue, ex. fre, ara, eng.')->hideOnIndex();
        yield UrlField::new('couvertureUrl', 'Couverture (URL)')->hideOnIndex();
        yield AssociationField::new('contributions')->hideOnForm()
            ->formatValue(static fn ($valeur, ?Edition $edition) => null === $edition ? '' : implode(', ', array_map('strval', $edition->getContributions()->toArray())));
        yield AssociationField::new('exemplaires')->hideOnForm();
    }
}

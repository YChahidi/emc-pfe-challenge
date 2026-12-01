<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Oeuvre;
use App\Enum\TypeOeuvre;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/** @extends AbstractCrudController<Oeuvre> */
final class OeuvreCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public static function getEntityFqcn(): string
    {
        return Oeuvre::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur($crud, ['titre', 'type'], static fn (string $titre, TypeOeuvre $type) => new Oeuvre($titre, $type))
            ->setEntityLabelInSingular('Œuvre')
            ->setEntityLabelInPlural('Œuvres')
            ->setDefaultSort(['titre' => 'ASC'])
            ->setSearchFields(['titre', 'resume']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('type')->setChoices(ChoixEnum::de(TypeOeuvre::class)));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield self::obligatoireALaCreation(TextField::new('titre'), $pageName);
        yield self::obligatoireALaCreation(
            ChoiceField::new('type')->setChoices(ChoixEnum::de(TypeOeuvre::class))->renderAsBadges(ChoixEnum::badges(['LIVRE' => 'primary', 'BD' => 'warning', 'DVD' => 'info'])),
            $pageName,
        );
        yield TextareaField::new('resume', 'Résumé')->hideOnIndex();
        yield AssociationField::new('editions', 'Éditions')->hideOnForm();
    }
}

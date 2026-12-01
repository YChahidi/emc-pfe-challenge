<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Contributeur;
use App\Entity\Contribution;
use App\Entity\Edition;
use App\Enum\RoleContribution;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;

/**
 * Contribution immuable : on la crée ou on la supprime, on ne la modifie pas.
 * La suppression est sûre (aucune table ne référence une contribution).
 *
 * @extends AbstractCrudController<Contribution>
 */
final class ContributionCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public static function getEntityFqcn(): string
    {
        return Contribution::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur(
            $crud,
            ['edition', 'contributeur', 'role'],
            static fn (Edition $edition, Contributeur $contributeur, RoleContribution $role) => new Contribution($edition, $contributeur, $role),
        )
            ->setEntityLabelInSingular('Contribution')
            ->setEntityLabelInPlural('Contributions')
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['contributeur.nom', 'edition.oeuvre.titre']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::EDIT);
    }

    public function configureFields(string $pageName): iterable
    {
        yield self::obligatoireALaCreation(AssociationField::new('edition', 'Édition')->autocomplete(), $pageName);
        yield self::obligatoireALaCreation(AssociationField::new('contributeur')->autocomplete(), $pageName);
        yield self::obligatoireALaCreation(ChoiceField::new('role', 'Rôle')->setChoices(ChoixEnum::de(RoleContribution::class)), $pageName);
    }
}

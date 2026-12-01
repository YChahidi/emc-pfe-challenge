<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Penalite;
use App\Enum\TypePenalite;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Lecture seule : calcul et encaissement des pénalités passeront par un service.
 *
 * @extends AbstractCrudController<Penalite>
 */
final class PenaliteCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Penalite::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Pénalité')
            ->setEntityLabelInPlural('Pénalités')
            ->setDefaultSort(['creeeLe' => 'DESC'])
            ->setSearchFields(['adherent.numeroCarte', 'adherent.nom']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(BooleanFilter::new('payee', 'Payée'))
            ->add(ChoiceFilter::new('type')->setChoices(ChoixEnum::de(TypePenalite::class)))
            ->add('adherent');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('adherent', 'Adhérent');
        yield ChoiceField::new('type')
            ->setChoices(ChoixEnum::de(TypePenalite::class))
            ->renderAsBadges(ChoixEnum::badges(['RETARD' => 'warning', 'PERTE' => 'danger', 'DEGRADATION' => 'info']));
        yield NumberField::new('montant', 'Montant (MAD)')->setStoredAsString()->setNumDecimals(2);
        yield DateTimeField::new('creeeLe', 'Le');
        // Propriété « payee », accesseur estPayee() : on lit la propriété directement.
        yield BooleanField::new('payee', 'Payée')->renderAsSwitch(false)
            ->formatValue(static fn ($valeur, ?Penalite $penalite) => $penalite?->estPayee());
        yield AssociationField::new('pret', 'Prêt d\'origine')->hideOnIndex();
    }
}

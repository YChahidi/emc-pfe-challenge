<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Pret;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;

/**
 * Lecture seule : prêt, retour et prolongation passeront par les services métier.
 *
 * @extends AbstractCrudController<Pret>
 */
final class PretCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Pret::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Prêt')
            ->setEntityLabelInPlural('Prêts')
            ->setDefaultSort(['debut' => 'DESC'])
            ->setSearchFields(['exemplaire.codeBarre', 'adherent.numeroCarte', 'adherent.nom']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(NullFilter::new('retour', 'Situation')->setChoiceLabels('En cours', 'Rendu'))
            ->add('echeance')
            ->add('adherent');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('exemplaire');
        yield AssociationField::new('adherent', 'Adhérent');
        yield DateTimeField::new('debut', 'Début');
        yield DateField::new('echeance', 'Échéance');
        // formatValue() reçoit la valeur brute : on formate nous-mêmes la date.
        yield DateTimeField::new('retour')->formatValue(static fn ($valeur, ?Pret $pret) => $pret?->getRetour()?->format('d/m/Y H:i') ?? 'En cours');
        yield IntegerField::new('nbProlongations', 'Prolongations');
    }
}

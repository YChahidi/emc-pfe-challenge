<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Transfert;
use App\Enum\MotifTransfert;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;

/**
 * Lecture seule : envoi et réception passeront par le service de transfert.
 *
 * @extends AbstractCrudController<Transfert>
 */
final class TransfertCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Transfert::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Transfert')
            ->setEntityLabelInPlural('Transferts')
            ->setDefaultSort(['envoyeLe' => 'DESC'])
            ->setSearchFields(['exemplaire.codeBarre']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(NullFilter::new('recuLe', 'Situation')->setChoiceLabels('En cours', 'Réceptionné'))
            ->add(ChoiceFilter::new('motif')->setChoices(ChoixEnum::de(MotifTransfert::class)));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('exemplaire');
        yield AssociationField::new('siteDepart', 'Départ');
        yield AssociationField::new('siteArrivee', 'Arrivée');
        yield ChoiceField::new('motif')->setChoices(ChoixEnum::de(MotifTransfert::class));
        yield DateTimeField::new('envoyeLe', 'Envoyé le');
        // formatValue() reçoit la valeur brute : on formate nous-mêmes la date.
        yield DateTimeField::new('recuLe', 'Reçu le')->formatValue(static fn ($valeur, ?Transfert $t) => $t?->getRecuLe()?->format('d/m/Y H:i') ?? 'En cours');
    }
}

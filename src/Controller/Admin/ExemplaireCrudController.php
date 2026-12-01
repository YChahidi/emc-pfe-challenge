<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Entity\Exemplaire;
use App\Entity\Site;
use App\Enum\EtatExemplaire;
use App\Enum\StatutExemplaire;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Statut et site actuel en lecture seule : ils changent par les services (prêt, retour, transfert).
 *
 * @extends AbstractCrudController<Exemplaire>
 */
final class ExemplaireCrudController extends AbstractCrudController
{
    use CreationParConstructeurTrait;

    public const BADGES_STATUT = [
        'DISPONIBLE' => 'success', 'EMPRUNTE' => 'primary', 'MIS_DE_COTE' => 'warning',
        'EN_TRANSIT' => 'info', 'PERDU' => 'danger', 'RETIRE' => 'secondary',
    ];

    public static function getEntityFqcn(): string
    {
        return Exemplaire::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $this->creationParConstructeur(
            $crud,
            ['codeBarre', 'edition', 'siteRattachement', 'prixRemplacement'],
            static fn (string $codeBarre, Edition $edition, Site $siteRattachement, string $prixRemplacement) => new Exemplaire($codeBarre, $edition, $siteRattachement, $prixRemplacement),
        )
            ->setEntityLabelInSingular('Exemplaire')
            ->setEntityLabelInPlural('Exemplaires')
            ->setDefaultSort(['codeBarre' => 'ASC'])
            ->setSearchFields(['codeBarre', 'edition.isbn', 'edition.oeuvre.titre']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Pas de suppression : un exemplaire sorti du fonds passe RETIRE (désherbage), via un service.
        return $actions->disable(Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('statut')->setChoices(ChoixEnum::de(StatutExemplaire::class)))
            ->add(ChoiceFilter::new('etat', 'État')->setChoices(ChoixEnum::de(EtatExemplaire::class)))
            ->add('siteRattachement')
            ->add('siteActuel');
    }

    public function configureFields(string $pageName): iterable
    {
        // Code-barres et édition sans setter : figés après la création.
        yield self::obligatoireALaCreation(TextField::new('codeBarre', 'Code-barres')->setDisabled(Crud::PAGE_EDIT === $pageName), $pageName);
        yield self::obligatoireALaCreation(AssociationField::new('edition', 'Édition')->autocomplete()->setDisabled(Crud::PAGE_EDIT === $pageName), $pageName);
        yield self::obligatoireALaCreation(AssociationField::new('siteRattachement', 'Site de rattachement'), $pageName);
        yield AssociationField::new('siteActuel', 'Site actuel')->hideOnForm();
        yield ChoiceField::new('statut')
            ->setChoices(ChoixEnum::de(StatutExemplaire::class))
            ->renderAsBadges(ChoixEnum::badges(self::BADGES_STATUT))
            ->hideOnForm();
        yield ChoiceField::new('etat', 'État')->setChoices(ChoixEnum::de(EtatExemplaire::class))->hideWhenCreating();
        yield self::obligatoireALaCreation(
            NumberField::new('prixRemplacement', 'Prix de remplacement (MAD)')->setStoredAsString()->setNumDecimals(2),
            $pageName,
        );
    }
}

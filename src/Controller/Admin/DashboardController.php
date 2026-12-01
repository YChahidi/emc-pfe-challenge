<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\StatutExemplaire;
use App\Enum\StatutReservation;
use App\Repository\ExemplaireRepository;
use App\Repository\PenaliteRepository;
use App\Repository\PretRepository;
use App\Repository\ReservationRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

/** Accès réservé à ROLE_BIBLIOTHECAIRE par access_control (security.yaml). */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly ExemplaireRepository $exemplaires,
        private readonly PretRepository $prets,
        private readonly ReservationRepository $reservations,
        private readonly PenaliteRepository $penalites,
    ) {
    }

    public function index(): Response
    {
        $parStatut = $this->exemplaires->compterParStatut();

        return $this->render('admin/tableau_de_bord.html.twig', [
            'exemplairesDisponibles' => $parStatut[StatutExemplaire::DISPONIBLE->value] ?? 0,
            'exemplairesTotal' => array_sum($parStatut),
            'pretsEnCours' => $this->prets->compterEnCours(),
            'pretsEnRetard' => $this->prets->compterEnRetard(new \DateTimeImmutable('today')),
            'reservationsEnFile' => $this->reservations->compterEnFile(),
            'reservationsEnTransit' => $this->reservations->compterEnTransit(),
            'reservationsARetirer' => $this->reservations->compterParStatut(StatutReservation::A_RETIRER),
            'penalitesImpayees' => $this->penalites->totalImpaye(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Médiathèques d\'Agadir')
            ->setLocales(['fr']);
    }

    public function configureCrud(): Crud
    {
        return parent::configureCrud()
            ->setDateFormat('dd/MM/yyyy')
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setPaginatorPageSize(30);
    }

    public function configureActions(): Actions
    {
        return parent::configureActions()
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-gauge');
        yield MenuItem::linkToRoute('Guichet', 'fa fa-cash-register', 'app_guichet');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(OeuvreCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
        yield MenuItem::linkTo(ExemplaireCrudController::class, 'Exemplaires', 'fa fa-barcode');
        yield MenuItem::linkTo(ContributeurCrudController::class, 'Contributeurs', 'fa fa-feather');
        yield MenuItem::linkTo(ContributionCrudController::class, 'Contributions', 'fa fa-link');

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkTo(AdherentCrudController::class, 'Adhérents', 'fa fa-id-card');
        yield MenuItem::linkTo(FormuleCrudController::class, 'Formules', 'fa fa-tags');

        yield MenuItem::section('Circulation (lecture seule)');
        yield MenuItem::linkTo(PretCrudController::class, 'Prêts', 'fa fa-right-left');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-clock');
        yield MenuItem::linkTo(PenaliteCrudController::class, 'Pénalités', 'fa fa-coins');
        yield MenuItem::linkTo(TransfertCrudController::class, 'Transferts', 'fa fa-truck');

        yield MenuItem::section('Réseau');
        yield MenuItem::linkTo(SiteCrudController::class, 'Sites', 'fa fa-building');

        yield MenuItem::section();
        yield MenuItem::linkToLogout('Se déconnecter', 'fa fa-right-from-bracket');
    }
}

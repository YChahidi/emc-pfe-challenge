<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Adherent;
use App\Entity\Oeuvre;
use App\Entity\Pret;
use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\RegleMetierException;
use App\Repository\PenaliteRepository;
use App\Repository\PretRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Security\ProprietaireVoter;
use App\Service\PretService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Espace adhérent. Chaque prêt ou réservation désigné dans l'URL doit appartenir à l'adhérent
 * connecté (ProprietaireVoter) ; sinon 404, pour ne pas révéler son existence.
 */
#[IsGranted('ROLE_USER')]
final class CompteController extends AbstractController
{
    public function __construct(
        private readonly PretRepository $prets,
        private readonly ReservationRepository $reservations,
    ) {
    }

    #[Route('/mon-compte', name: 'app_compte', methods: ['GET'])]
    public function index(PenaliteRepository $penalites): Response
    {
        $adherent = $this->adherent();

        return $this->render('compte/index.html.twig', [
            'adherent' => $adherent,
            'prets' => $this->prets->enCoursPour($adherent),
            'reservations' => $this->reservations->activesPour($adherent),
            'penalites' => $penalites->pour($adherent),
            'impaye' => $penalites->totalImpayePour($adherent),
            'aujourdhui' => new \DateTimeImmutable('today'),
        ]);
    }

    #[Route('/mon-compte/historique', name: 'app_compte_historique', methods: ['GET'])]
    public function historique(): Response
    {
        return $this->render('compte/historique.html.twig', [
            'prets' => $this->prets->historiquePour($this->adherent()),
        ]);
    }

    #[Route('/mon-compte/prets/{id}', name: 'app_compte_pret', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, subject: 'pret', statusCode: 404)]
    public function pret(Pret $pret): Response
    {
        return $this->render('compte/pret.html.twig', ['pret' => $pret, 'aujourdhui' => new \DateTimeImmutable('today')]);
    }

    #[Route('/mon-compte/prets/{id}/prolonger', name: 'app_compte_prolonger', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, subject: 'pret', statusCode: 404)]
    #[IsCsrfTokenValid(new Expression('"prolonger-" ~ args["pret"].getId()'), tokenKey: '_token')]
    public function prolonger(Pret $pret, PretService $service): RedirectResponse
    {
        try {
            $service->prolonger($pret);
            $this->addFlash('succes', \sprintf('« %s » est prolongé jusqu\'au %s.', $pret->getExemplaire()->getEdition()->getOeuvre()->getTitre(), $pret->getEcheance()->format('d/m/Y')));
        } catch (RegleMetierException $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('app_compte', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/mon-compte/reservations/{id}', name: 'app_compte_reservation', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, subject: 'reservation', statusCode: 404)]
    public function reservation(Reservation $reservation): Response
    {
        return $this->render('compte/reservation.html.twig', ['reservation' => $reservation]);
    }

    #[Route('/mon-compte/reservations/{id}/annuler', name: 'app_compte_annuler', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(ProprietaireVoter::PROPRIETAIRE, subject: 'reservation', statusCode: 404)]
    #[IsCsrfTokenValid(new Expression('"annuler-" ~ args["reservation"].getId()'), tokenKey: '_token')]
    public function annuler(Reservation $reservation, ReservationService $service): RedirectResponse
    {
        try {
            $service->annuler($reservation);
            $this->addFlash('succes', \sprintf('Réservation de « %s » annulée.', $reservation->getOeuvre()->getTitre()));
        } catch (RegleMetierException $e) {
            $this->addFlash('erreur', $e->getMessage());
        }

        return $this->redirectToRoute('app_compte', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/oeuvres/{id}/reserver', name: 'app_oeuvre_reserver', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid(new Expression('"reserver-" ~ args["oeuvre"].getId()'), tokenKey: '_token')]
    public function reserver(Oeuvre $oeuvre, Request $request, SiteRepository $sites, ReservationService $service): RedirectResponse
    {
        $adherent = $this->adherent();
        $site = $sites->find($request->request->getInt('site'));
        if (null === $site) {
            $this->addFlash('erreur', 'Choisissez le site où vous retirerez le document.');

            return $this->redirectToRoute('app_oeuvre', ['id' => $oeuvre->getId()], Response::HTTP_SEE_OTHER);
        }

        try {
            $reservation = $service->reserver($adherent, $oeuvre, $site);
            $this->addFlash('succes', match (true) {
                null !== $reservation->getLimiteRetrait() => \sprintf('« %s » vous attend à %s : à retirer avant le %s.', $oeuvre->getTitre(), $site->getNom(), $reservation->getLimiteRetrait()->format('d/m/Y')),
                null !== $reservation->getExemplaire() => \sprintf('« %s » est réservé : un exemplaire est en route vers %s, nous vous préviendrons à son arrivée.', $oeuvre->getTitre(), $site->getNom()),
                default => \sprintf('« %s » est réservé : vous êtes dans la file d\'attente, retrait à %s.', $oeuvre->getTitre(), $site->getNom()),
            });

            return $this->redirectToRoute('app_compte', status: Response::HTTP_SEE_OTHER);
        } catch (RegleMetierException $e) {
            $this->addFlash('erreur', $e->getMessage());

            return $this->redirectToRoute('app_oeuvre', ['id' => $oeuvre->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    /** L'adhérent du compte connecté ; un compte sans fiche adhérent (bibliothécaire) n'a pas d'espace. */
    private function adherent(): Adherent
    {
        $user = $this->getUser();
        $adherent = $user instanceof User ? $user->getAdherent() : null;

        return $adherent ?? throw $this->createAccessDeniedException('Cet espace est réservé aux adhérents.');
    }
}

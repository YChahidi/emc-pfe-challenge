<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Exemplaire;
use App\Entity\Site;
use App\Entity\Transfert;
use App\Enum\StatutExemplaire;
use App\Exception\RegleMetierException;
use App\Repository\AdherentRepository;
use App\Repository\ExemplaireRepository;
use App\Repository\PenaliteRepository;
use App\Repository\PretRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Repository\TransfertRepository;
use App\Service\IncidentService;
use App\Service\Montant;
use App\Service\PretService;
use App\Service\RetourService;
use App\Service\TransfertService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Guichet du bibliothécaire : les opérations passent par les services métier ;
 * les refus (RegleMetierException) sont affichés tels quels.
 */
#[Route('/guichet')]
#[IsGranted('ROLE_BIBLIOTHECAIRE')]
final class GuichetController extends AbstractController
{
    private const SESSION_SITE = 'guichet_site';

    public function __construct(
        private readonly SiteRepository $sites,
        private readonly AdherentRepository $adherents,
        private readonly ExemplaireRepository $exemplaires,
        private readonly PretRepository $prets,
        private readonly ReservationRepository $reservations,
        private readonly TransfertRepository $transferts,
        private readonly PenaliteRepository $penalites,
    ) {
    }

    #[Route('', name: 'app_guichet', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $carte = $this->normaliser($request->query->getString('carte'));
        $adherent = '' === $carte ? null : $this->adherents->findOneBy(['numeroCarte' => $carte]);
        if ('' !== $carte && null === $adherent) {
            $this->addFlash('erreur', "Aucun adhérent avec la carte « $carte ».");
        }

        return $this->render('guichet/index.html.twig', [
            'site' => $this->siteCourant($request),
            'sites' => $this->sites->findBy([], ['nom' => 'ASC']),
            'carte' => $carte,
            'adherent' => $adherent,
            'pretsEnCours' => null === $adherent ? [] : $this->prets->enCoursPour($adherent),
            'reservations' => null === $adherent ? [] : $this->reservations->activesPour($adherent),
            'impaye' => null === $adherent ? '0.00' : $this->penalites->totalImpayePour($adherent),
            'transferts' => $this->transferts->enCours(),
            'aujourdhui' => new \DateTimeImmutable('today'),
        ]);
    }

    #[Route('/site', name: 'app_guichet_site', methods: ['POST'])]
    #[IsCsrfTokenValid('guichet', tokenKey: '_token')]
    public function changerSite(Request $request): RedirectResponse
    {
        $site = $this->sites->find($request->request->getInt('site'));
        if (null !== $site) {
            $request->getSession()->set(self::SESSION_SITE, $site->getId());
            $this->addFlash('info', "Poste rattaché à : {$site->getNom()}.");
        }

        return $this->retour();
    }

    #[Route('/emprunter', name: 'app_guichet_emprunter', methods: ['POST'])]
    #[IsCsrfTokenValid('guichet', tokenKey: '_token')]
    public function emprunter(Request $request, PretService $service): RedirectResponse
    {
        $carte = $this->normaliser($request->request->getString('carte'));
        $adherent = $this->adherents->findOneBy(['numeroCarte' => $carte]);
        if (null === $adherent) {
            $this->addFlash('erreur', "Aucun adhérent avec la carte « $carte ».");

            return $this->retour();
        }
        if (null !== $exemplaire = $this->exemplaire($request)) {
            $this->tenter(function () use ($service, $adherent, $exemplaire): void {
                $pret = $service->emprunter($adherent, $exemplaire);
                $this->addFlash('succes', \sprintf(
                    'Prêt enregistré : %s pour %s, à rendre le %s.',
                    $this->designation($exemplaire), $adherent->getNomComplet(), $pret->getEcheance()->format('d/m/Y'),
                ));
            });
        }

        return $this->retour($carte);
    }

    #[Route('/rendre', name: 'app_guichet_rendre', methods: ['POST'])]
    #[IsCsrfTokenValid('guichet', tokenKey: '_token')]
    public function rendre(Request $request, RetourService $service): RedirectResponse
    {
        $exemplaire = $this->exemplaire($request);
        $carte = $request->request->getString('carte');
        if (null !== $exemplaire) {
            $site = $this->siteCourant($request);
            $this->tenter(function () use ($service, $exemplaire, $site, &$carte): void {
                $pret = $service->rendre($exemplaire, $site);
                $carte = $pret->getAdherent()->getNumeroCarte();
                $penalite = $this->penalites->retardPour($pret);
                $this->addFlash('succes', trim(\sprintf(
                    'Retour enregistré : %s (%s). %s %s',
                    $this->designation($exemplaire),
                    $pret->getAdherent()->getNomComplet(),
                    null === $penalite ? '' : 'Pénalité de retard : '.Montant::affichage($penalite->getMontant()).' MAD.',
                    $this->consigne($exemplaire),
                )));
            });
        }

        return $this->retour($carte);
    }

    #[Route('/prolonger', name: 'app_guichet_prolonger', methods: ['POST'])]
    #[IsCsrfTokenValid('guichet', tokenKey: '_token')]
    public function prolonger(Request $request, PretService $service): RedirectResponse
    {
        $exemplaire = $this->exemplaire($request);
        $carte = $request->request->getString('carte');
        if (null !== $exemplaire) {
            $this->tenter(function () use ($service, $exemplaire, &$carte): void {
                $pret = $this->prets->trouverEnCoursPour($exemplaire) ?? throw RegleMetierException::aucunPretEnCours($exemplaire);
                $carte = $pret->getAdherent()->getNumeroCarte();
                $service->prolonger($pret);
                $this->addFlash('succes', \sprintf('Prêt prolongé : %s, à rendre le %s.', $this->designation($exemplaire), $pret->getEcheance()->format('d/m/Y')));
            });
        }

        return $this->retour($carte);
    }

    #[Route('/perte', name: 'app_guichet_perte', methods: ['POST'])]
    #[IsCsrfTokenValid('guichet', tokenKey: '_token')]
    public function perte(Request $request, IncidentService $service): RedirectResponse
    {
        $exemplaire = $this->exemplaire($request);
        $carte = $request->request->getString('carte');
        if (null !== $exemplaire) {
            $this->tenter(function () use ($service, $exemplaire, &$carte): void {
                $pret = $this->prets->trouverEnCoursPour($exemplaire) ?? throw RegleMetierException::aucunPretEnCours($exemplaire);
                $carte = $pret->getAdherent()->getNumeroCarte();
                $penalite = $service->declarerPerte($pret);
                $this->addFlash('succes', \sprintf(
                    'Perte déclarée : %s. Pénalité de %s MAD (prix de remplacement) pour %s.',
                    $this->designation($exemplaire), Montant::affichage($penalite->getMontant()), $pret->getAdherent()->getNomComplet(),
                ));
            });
        }

        return $this->retour($carte);
    }

    #[Route('/degradation', name: 'app_guichet_degradation', methods: ['POST'])]
    #[IsCsrfTokenValid('guichet', tokenKey: '_token')]
    public function degradation(Request $request, IncidentService $service): RedirectResponse
    {
        $exemplaire = $this->exemplaire($request);
        $carte = $request->request->getString('carte');
        if (null !== $exemplaire) {
            $pret = $this->prets->dernierPour($exemplaire);
            if (null === $pret) {
                $this->addFlash('erreur', "L'exemplaire {$exemplaire->getCodeBarre()} n'a jamais été prêté : aucune dégradation à imputer.");
            } else {
                $carte = $pret->getAdherent()->getNumeroCarte();
                $this->tenter(function () use ($service, $pret, $exemplaire, $request): void {
                    $penalite = $service->declarerDegradation($pret, $request->request->getString('montant'));
                    $this->addFlash('succes', \sprintf(
                        'Dégradation enregistrée : %s, pénalité de %s MAD pour %s ; exemplaire noté abîmé.',
                        $this->designation($exemplaire), Montant::affichage($penalite->getMontant()), $pret->getAdherent()->getNomComplet(),
                    ));
                });
            }
        }

        return $this->retour($carte);
    }

    #[Route('/transferts/{id}/receptionner', name: 'app_guichet_receptionner', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('guichet', tokenKey: '_token')]
    public function receptionner(Transfert $transfert, TransfertService $service): RedirectResponse
    {
        $exemplaire = $transfert->getExemplaire();
        $this->tenter(function () use ($service, $transfert, $exemplaire): void {
            $service->receptionner($transfert);
            $this->addFlash('succes', \sprintf('Transfert réceptionné à %s : %s. %s', $transfert->getSiteArrivee()->getNom(), $this->designation($exemplaire), $this->consigne($exemplaire)));
        });

        return $this->retour();
    }

    // ——— Outils ———

    /** Exécute l'opération ; un refus métier devient un message d'erreur. */
    private function tenter(callable $operation): void
    {
        try {
            $operation();
        } catch (RegleMetierException $e) {
            $this->addFlash('erreur', $e->getMessage());
        }
    }

    private function exemplaire(Request $request): ?Exemplaire
    {
        $code = $this->normaliser($request->request->getString('code'));
        $exemplaire = '' === $code ? null : $this->exemplaires->findOneBy(['codeBarre' => $code]);
        if (null === $exemplaire) {
            $this->addFlash('erreur', '' === $code ? 'Saisissez ou scannez un code-barres.' : "Aucun exemplaire avec le code-barres « $code ».");
        }

        return $exemplaire;
    }

    /** Ce que le bibliothécaire doit faire de l'exemplaire après l'opération. */
    private function consigne(Exemplaire $exemplaire): string
    {
        return match ($exemplaire->getStatut()) {
            StatutExemplaire::MIS_DE_COTE => ($r = $this->reservations->trouverARetirerPour($exemplaire))
                ? \sprintf('À mettre de côté pour %s (carte %s), à retirer avant le %s.', $r->getAdherent()->getNomComplet(), $r->getAdherent()->getNumeroCarte(), $r->getLimiteRetrait()?->format('d/m/Y'))
                : 'À mettre de côté.',
            StatutExemplaire::EN_TRANSIT => ($t = $this->transferts->enCoursPour($exemplaire))
                ? \sprintf('À envoyer à %s (%s).', $t->getSiteArrivee()->getNom(), mb_strtolower($t->getMotif()->libelle()))
                : 'À envoyer à l\'autre site.',
            StatutExemplaire::DISPONIBLE => 'À remettre en rayon.',
            default => '',
        };
    }

    private function designation(Exemplaire $exemplaire): string
    {
        return \sprintf('« %s » (%s)', $exemplaire->getEdition()->getOeuvre()->getTitre(), $exemplaire->getCodeBarre());
    }

    private function siteCourant(Request $request): Site
    {
        $site = $this->sites->find((int) $request->getSession()->get(self::SESSION_SITE));

        return $site ?? $this->sites->findOneBy([], ['nom' => 'ASC']) ?? throw $this->createNotFoundException('Aucun site configuré.');
    }

    private function normaliser(string $saisie): string
    {
        return mb_strtoupper(trim($saisie));
    }

    private function retour(string $carte = ''): RedirectResponse
    {
        return $this->redirectToRoute('app_guichet', '' === $carte ? [] : ['carte' => $carte], Response::HTTP_SEE_OTHER);
    }
}

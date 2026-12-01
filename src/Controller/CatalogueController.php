<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Oeuvre;
use App\Enum\TypeOeuvre;
use App\Repository\ExemplaireRepository;
use App\Repository\OeuvreRepository;
use App\Repository\SiteRepository;
use App\Service\CatalogueService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Catalogue public, accessible sans connexion. */
final class CatalogueController extends AbstractController
{
    private const PAR_PAGE = 20;

    #[Route('/', name: 'app_catalogue', methods: ['GET'])]
    public function index(Request $request, OeuvreRepository $oeuvres, ExemplaireRepository $exemplaires): Response
    {
        $texte = trim($request->query->getString('q'));
        $champ = \in_array($request->query->getString('champ'), OeuvreRepository::CHAMPS_RECHERCHE, true) ? $request->query->getString('champ') : 'tout';
        $type = TypeOeuvre::tryFrom($request->query->getString('type'));
        $page = max(1, $request->query->getInt('page', 1));

        $resultats = $oeuvres->rechercher($texte, $champ, $type, $page, self::PAR_PAGE);
        $liste = iterator_to_array($resultats->getIterator());
        $total = \count($resultats);

        return $this->render('catalogue/index.html.twig', [
            'texte' => $texte,
            'champ' => $champ,
            'type' => $type,
            'types' => TypeOeuvre::cases(),
            'oeuvres' => $liste,
            'disponibles' => $exemplaires->disponiblesParSitePour($liste),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAR_PAGE)),
        ]);
    }

    #[Route('/oeuvres/{id}', name: 'app_oeuvre', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function fiche(Oeuvre $oeuvre, CatalogueService $catalogue, SiteRepository $sites): Response
    {
        return $this->render('catalogue/fiche.html.twig', [
            'oeuvre' => $oeuvre,
            'disponibilite' => $catalogue->disponibilite($oeuvre),
            'sites' => $sites->findBy([], ['nom' => 'ASC']),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page d'accueil provisoire : oriente le personnel vers le back-office (l'espace adhérent viendra plus tard). */
final class AccueilController extends AbstractController
{
    #[Route('/', name: 'app_accueil')]
    public function index(): Response
    {
        if ($this->isGranted('ROLE_BIBLIOTHECAIRE')) {
            return $this->redirectToRoute('admin');
        }

        return $this->render('accueil.html.twig');
    }
}

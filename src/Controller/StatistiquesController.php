<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Statistiques;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_BIBLIOTHECAIRE')]
final class StatistiquesController extends AbstractController
{
    #[Route('/statistiques', name: 'app_statistiques', methods: ['GET'])]
    public function index(Request $request, Statistiques $statistiques): Response
    {
        $aujourdhui = new \DateTimeImmutable('today');
        $du = self::date($request->query->getString('du')) ?? $aujourdhui->modify('-1 year +1 day');
        $au = self::date($request->query->getString('au')) ?? $aujourdhui;
        if ($du > $au) {
            $this->addFlash('erreur', 'La date de début doit précéder la date de fin : les deux dates ont été inversées.');
            [$du, $au] = [$au, $du];
        }

        return $this->render('statistiques/index.html.twig', [
            'du' => $du,
            'au' => $au,
            'stats' => $statistiques->calculer($du, $au),
        ]);
    }

    private static function date(string $saisie): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie);

        return false === $date ? null : $date;
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_apres_connexion');
        }

        return $this->render('@EasyAdmin/page/login.html.twig', [
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'last_username' => $authenticationUtils->getLastUsername(),
            'page_title' => 'Médiathèques d\'Agadir',
            'csrf_token_intention' => 'authenticate',
            'action' => $this->generateUrl('app_login'),
            'target_path' => $this->generateUrl('app_apres_connexion'),
            'username_label' => 'Adresse e-mail',
            'password_label' => 'Mot de passe',
            'sign_in_label' => 'Se connecter',
        ]);
    }

    /** Après la connexion, chacun arrive sur sa page de travail. */
    #[Route('/apres-connexion', name: 'app_apres_connexion', methods: ['GET'])]
    public function apresConnexion(): Response
    {
        return match (true) {
            $this->isGranted('ROLE_BIBLIOTHECAIRE') => $this->redirectToRoute('app_guichet'),
            $this->getUser() instanceof User && null !== $this->getUser()->getAdherent() => $this->redirectToRoute('app_compte'),
            default => $this->redirectToRoute('app_catalogue'),
        };
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le pare-feu (security.yaml).');
    }
}

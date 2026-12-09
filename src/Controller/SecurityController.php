<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    /**
     * Affiche le formulaire de connexion.
     * La vérification (POST) est faite par le firewall (form_login dans security.yaml).
     *
     * @Route("/login", name="app_login")
     */
    public function login(Request $request, AuthenticationUtils $authenticationUtils): Response
    {
        // déjà connecté → pas besoin de se reconnecter
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        // Page où revenir après la connexion (ex: /login?retour=/trajet/1).
        // On accepte seulement un chemin interne ("/..." mais pas "//site.com").
        $retour = (string) $request->query->get('retour', '');
        if (0 !== strpos($retour, '/') || 0 === strpos($retour, '//')) {
            $retour = '';
        }

        return $this->render('security/login.html.twig', [
            'retour' => $retour,
            // dernier email tapé (pour pré-remplir le champ)
            'last_username' => $authenticationUtils->getLastUsername(),
            // erreur de connexion s'il y en a une (mauvais mot de passe...)
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    /**
     * Cette méthode n'est jamais exécutée : le firewall intercepte /logout.
     *
     * @Route("/logout", name="app_logout")
     */
    public function logout(): void
    {
        throw new \LogicException('Intercepté par le firewall (logout dans security.yaml).');
    }
}

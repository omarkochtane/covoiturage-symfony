<?php

namespace App\Controller;

use App\Form\PhotoProfilType;
use App\Repository\TrajetRepository;
use App\Service\AvatarUploader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    /**
     * Page d'accueil PUBLIQUE : tout le monde voit les trajets, connecté ou non.
     *
     * @Route("/", name="app_home")
     */
    public function index(Request $request, TrajetRepository $trajetRepository): Response
    {
        // Recherche par paramètres GET : /?depart=Tunis&arrivee=Sousse&date=2026-11-28
        $depart = trim((string) $request->query->get('depart', ''));
        $arrivee = trim((string) $request->query->get('arrivee', ''));
        $dateTexte = (string) $request->query->get('date', '');
        $date = \DateTime::createFromFormat('Y-m-d', $dateTexte) ?: null;

        return $this->render('home/index.html.twig', [
            'trajets' => $trajetRepository->rechercher($depart, $arrivee, $date),
            'recherche' => ['depart' => $depart, 'arrivee' => $arrivee, 'date' => $date ? $dateTexte : ''],
        ]);
    }

    /**
     * Page accessible uniquement aux utilisateurs connectés (voir access_control).
     * Permet aussi de changer sa photo de profil.
     *
     * @Route("/profil", name="app_profil")
     */
    public function profil(Request $request, AvatarUploader $avatars): Response
    {
        $user = $this->getUser();
        $form = $this->createForm(PhotoProfilType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $avatars->enregistrer($user, $form->get('photo')->getData());
                $this->getDoctrine()->getManager()->flush();
                $this->addFlash('success', 'Photo de profil mise à jour.');

                return $this->redirectToRoute('app_profil');
            } catch (\RuntimeException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->render('home/profil.html.twig', ['photoForm' => $form->createView()]);
    }

    /**
     * @Route("/profil/photo/supprimer", name="app_profil_photo_supprimer", methods={"POST"})
     */
    public function supprimerPhoto(Request $request, AvatarUploader $avatars): Response
    {
        if (!$this->isCsrfTokenValid('supprimer-photo', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
        $avatars->supprimer($this->getUser());
        $this->getDoctrine()->getManager()->flush();
        $this->addFlash('success', 'Photo supprimée.');

        return $this->redirectToRoute('app_profil');
    }
}

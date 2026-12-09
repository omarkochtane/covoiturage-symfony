<?php

namespace App\Controller;

use App\Entity\Trajet;
use App\Form\TrajetType;
use App\Repository\ReservationRepository;
use App\Repository\TrajetRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/trajet")
 */
class TrajetController extends AbstractController
{
    /**
     * Les trajets publiés par le conducteur connecté (passés et à venir).
     *
     * @Route("/mes-trajets", name="trajet_mes", methods={"GET"})
     */
    public function mesTrajets(TrajetRepository $trajetRepository): Response
    {
        return $this->render('trajet/mes_trajets.html.twig', [
            'trajets' => $trajetRepository->findBy(['conducteur' => $this->getUser()], ['dateHeure' => 'DESC']),
        ]);
    }

    /**
     * @Route("/new", name="trajet_new", methods={"GET","POST"})
     */
    public function new(Request $request): Response
    {
        $user = $this->getUser();

        // Pas de voiture → impossible de publier un trajet
        if ($user->getVoitures()->isEmpty()) {
            $this->addFlash('warning', 'Ajoutez d\'abord une voiture pour publier un trajet.');

            return $this->redirectToRoute('voiture_new');
        }

        $trajet = new Trajet();
        $form = $this->createForm(TrajetType::class, $trajet, ['conducteur' => $user]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $trajet->setConducteur($user);

            $em = $this->getDoctrine()->getManager();
            $em->persist($trajet);
            $em->flush();

            $this->addFlash('success', 'Trajet publié !');

            return $this->redirectToRoute('trajet_show', ['id' => $trajet->getId()]);
        }

        return $this->render('trajet/form.html.twig', [
            'form' => $form->createView(),
            'titre' => 'Publier un trajet',
        ]);
    }

    /**
     * Détail d'un trajet : PUBLIC (visible sans connexion).
     * Les actions (réserver...) sont réservées aux utilisateurs connectés.
     *
     * @Route("/{id}", name="trajet_show", requirements={"id"="\d+"}, methods={"GET"})
     */
    public function show(Trajet $trajet, ReservationRepository $reservationRepository): Response
    {
        // Trajet $trajet : Symfony va chercher le trajet en base grâce à {id} (ParamConverter)
        $user = $this->getUser();

        return $this->render('trajet/show.html.twig', [
            'trajet' => $trajet,
            // réservation en cours de l'utilisateur connecté sur ce trajet (null si aucune)
            'maReservation' => $user ? $reservationRepository->findActive($user, $trajet) : null,
            'estPasse' => $trajet->getDateHeure() < new \DateTime(),
        ]);
    }

    /**
     * @Route("/{id}/edit", name="trajet_edit", requirements={"id"="\d+"}, methods={"GET","POST"})
     */
    public function edit(Request $request, Trajet $trajet): Response
    {
        $this->verifierConducteur($trajet);

        $form = $this->createForm(TrajetType::class, $trajet, ['conducteur' => $this->getUser()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->getDoctrine()->getManager()->flush();
            $this->addFlash('success', 'Trajet modifié.');

            return $this->redirectToRoute('trajet_show', ['id' => $trajet->getId()]);
        }

        return $this->render('trajet/form.html.twig', [
            'form' => $form->createView(),
            'titre' => 'Modifier le trajet',
        ]);
    }

    /**
     * Suppression en POST + jeton CSRF.
     * Les réservations du trajet sont supprimées avec lui (orphanRemoval).
     *
     * @Route("/{id}/delete", name="trajet_delete", requirements={"id"="\d+"}, methods={"POST"})
     */
    public function delete(Request $request, Trajet $trajet): Response
    {
        $this->verifierConducteur($trajet);

        if (!$this->isCsrfTokenValid('delete-trajet'.$trajet->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $em = $this->getDoctrine()->getManager();
        $em->remove($trajet);
        $em->flush();
        $this->addFlash('success', 'Trajet supprimé.');

        return $this->redirectToRoute('trajet_mes');
    }

    private function verifierConducteur(Trajet $trajet): void
    {
        if ($trajet->getConducteur() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Ce trajet ne vous appartient pas.');
        }
    }
}

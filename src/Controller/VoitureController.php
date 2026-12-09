<?php

namespace App\Controller;

use App\Entity\Voiture;
use App\Form\VoitureType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * CRUD des voitures du conducteur connecté.
 * Accès limité à ROLE_CONDUCTEUR (voir access_control dans security.yaml).
 *
 * @Route("/voiture")
 */
class VoitureController extends AbstractController
{
    /**
     * @Route("", name="voiture_index", methods={"GET"})
     */
    public function index(): Response
    {
        return $this->render('voiture/index.html.twig', [
            'voitures' => $this->getUser()->getVoitures(),
        ]);
    }

    /**
     * @Route("/new", name="voiture_new", methods={"GET","POST"})
     */
    public function new(Request $request): Response
    {
        $voiture = new Voiture();
        $form = $this->createForm(VoitureType::class, $voiture);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // la voiture appartient toujours à l'utilisateur connecté
            $voiture->setProprietaire($this->getUser());

            $em = $this->getDoctrine()->getManager();
            $em->persist($voiture);
            $em->flush();

            $this->addFlash('success', 'Voiture ajoutée.');

            return $this->redirectToRoute('voiture_index');
        }

        return $this->render('voiture/form.html.twig', [
            'form' => $form->createView(),
            'titre' => 'Ajouter une voiture',
        ]);
    }

    /**
     * @Route("/{id}/edit", name="voiture_edit", requirements={"id"="\d+"}, methods={"GET","POST"})
     */
    public function edit(Request $request, Voiture $voiture): Response
    {
        $this->verifierProprietaire($voiture);

        $form = $this->createForm(VoitureType::class, $voiture);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->getDoctrine()->getManager()->flush();
            $this->addFlash('success', 'Voiture modifiée.');

            return $this->redirectToRoute('voiture_index');
        }

        return $this->render('voiture/form.html.twig', [
            'form' => $form->createView(),
            'titre' => 'Modifier la voiture',
        ]);
    }

    /**
     * Suppression en POST + jeton CSRF (jamais par un simple lien GET).
     *
     * @Route("/{id}/delete", name="voiture_delete", requirements={"id"="\d+"}, methods={"POST"})
     */
    public function delete(Request $request, Voiture $voiture): Response
    {
        $this->verifierProprietaire($voiture);

        if (!$this->isCsrfTokenValid('delete-voiture'.$voiture->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        // Une voiture utilisée par des trajets ne peut pas être supprimée (clé étrangère)
        if (!$voiture->getTrajets()->isEmpty()) {
            $this->addFlash('danger', 'Impossible : cette voiture est utilisée par des trajets. Supprimez d\'abord ces trajets.');

            return $this->redirectToRoute('voiture_index');
        }

        $em = $this->getDoctrine()->getManager();
        $em->remove($voiture);
        $em->flush();
        $this->addFlash('success', 'Voiture supprimée.');

        return $this->redirectToRoute('voiture_index');
    }

    private function verifierProprietaire(Voiture $voiture): void
    {
        if ($voiture->getProprietaire() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Cette voiture ne vous appartient pas.');
        }
    }
}

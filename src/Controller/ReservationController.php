<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Entity\Trajet;
use App\Repository\ReservationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Cycle d'une réservation :
 *   passager réserve → "en_attente" → le conducteur accepte (places retirées du trajet) ou refuse.
 *   Le passager peut annuler ; si elle était acceptée, les places sont rendues au trajet.
 */
class ReservationController extends AbstractController
{
    /**
     * @Route("/trajet/{id}/reserver", name="reservation_new", requirements={"id"="\d+"}, methods={"POST"})
     */
    public function reserver(Request $request, Trajet $trajet, ReservationRepository $repo): Response
    {
        $user = $this->getUser();
        $retour = $this->redirectToRoute('trajet_show', ['id' => $trajet->getId()]);

        if (!$this->isCsrfTokenValid('reserver'.$trajet->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $nbPlaces = (int) $request->request->get('nbPlaces', 1);

        // Toutes les règles métier, avec un message clair pour chacune
        if ($trajet->getConducteur() === $user) {
            $this->addFlash('danger', 'Vous ne pouvez pas réserver votre propre trajet.');
        } elseif ($trajet->getDateHeure() < new \DateTime()) {
            $this->addFlash('danger', 'Ce trajet est déjà passé.');
        } elseif ($nbPlaces < 1 || $nbPlaces > $trajet->getPlacesDisponibles()) {
            $this->addFlash('danger', sprintf('Nombre de places invalide (disponibles : %d).', $trajet->getPlacesDisponibles()));
        } elseif ($repo->findActive($user, $trajet)) {
            $this->addFlash('warning', 'Vous avez déjà une réservation en cours sur ce trajet.');
        } else {
            $reservation = (new Reservation())
                ->setTrajet($trajet)
                ->setPassager($user)
                ->setNbPlaces($nbPlaces);

            $em = $this->getDoctrine()->getManager();
            $em->persist($reservation);
            $em->flush();

            $this->addFlash('success', 'Demande envoyée ! Le conducteur doit maintenant l\'accepter.');
        }

        return $retour;
    }

    /**
     * Réservations du passager connecté.
     *
     * @Route("/reservation", name="reservation_mes", methods={"GET"})
     */
    public function mesReservations(ReservationRepository $repo): Response
    {
        return $this->render('reservation/mes_reservations.html.twig', [
            'reservations' => $repo->findPourPassager($this->getUser()),
        ]);
    }

    /**
     * @Route("/reservation/{id}/annuler", name="reservation_annuler", requirements={"id"="\d+"}, methods={"POST"})
     */
    public function annuler(Request $request, Reservation $reservation): Response
    {
        if ($reservation->getPassager() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Cette réservation ne vous appartient pas.');
        }
        if (!$this->isCsrfTokenValid('annuler'.$reservation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        // si elle était acceptée, on rend les places au trajet
        if ($reservation->isAcceptee()) {
            $trajet = $reservation->getTrajet();
            $trajet->setPlacesDisponibles($trajet->getPlacesDisponibles() + $reservation->getNbPlaces());
        }

        $em = $this->getDoctrine()->getManager();
        $em->remove($reservation);
        $em->flush();

        $this->addFlash('success', 'Réservation annulée.');

        return $this->redirectToRoute('reservation_mes');
    }

    /**
     * Demandes reçues par le conducteur connecté.
     *
     * @Route("/reservation/demandes", name="reservation_demandes", methods={"GET"})
     */
    public function demandes(ReservationRepository $repo): Response
    {
        return $this->render('reservation/demandes.html.twig', [
            'reservations' => $repo->findDemandesPourConducteur($this->getUser()),
        ]);
    }

    /**
     * @Route("/reservation/{id}/{decision}", name="reservation_decider",
     *     requirements={"id"="\d+", "decision"="accepter|refuser"}, methods={"POST"})
     */
    public function decider(Request $request, Reservation $reservation, string $decision): Response
    {
        $trajet = $reservation->getTrajet();

        if ($trajet->getConducteur() !== $this->getUser()) {
            throw $this->createAccessDeniedException('Ce trajet ne vous appartient pas.');
        }
        if (!$this->isCsrfTokenValid('decider'.$reservation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        // on ne décide qu'une fois
        if (Reservation::STATUT_EN_ATTENTE !== $reservation->getStatut()) {
            $this->addFlash('warning', 'Cette demande a déjà été traitée.');
        } elseif ('accepter' === $decision) {
            // les places ont pu être prises entre-temps
            if ($reservation->getNbPlaces() > $trajet->getPlacesDisponibles()) {
                $this->addFlash('danger', 'Plus assez de places disponibles pour accepter cette demande.');
            } else {
                $trajet->setPlacesDisponibles($trajet->getPlacesDisponibles() - $reservation->getNbPlaces());
                $reservation->setStatut(Reservation::STATUT_ACCEPTEE);
                $this->addFlash('success', 'Réservation de '.$reservation->getPassager()->getNom().' acceptée.');
            }
        } else {
            $reservation->setStatut(Reservation::STATUT_REFUSEE);
            $this->addFlash('success', 'Réservation refusée.');
        }

        $this->getDoctrine()->getManager()->flush();

        // revenir à la page d'où vient la demande (page trajet ou liste des demandes)
        $retour = (string) $request->request->get('retour', '');
        if (0 === strpos($retour, '/') && 0 !== strpos($retour, '//')) {
            return $this->redirect($retour);
        }

        return $this->redirectToRoute('reservation_demandes');
    }
}

<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\MessageRepository;
use App\Repository\ReservationRepository;
use App\Service\ChatToken;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Discussions entre passager et conducteur d'une réservation acceptée.
 *
 * Symfony ne transporte pas les messages : il vérifie les droits, signe un jeton
 * et affiche la page. Le navigateur parle ensuite directement au serveur gRPC
 * Node.js (chat-server/) en gRPC-Web.
 */
class DiscussionController extends AbstractController
{
    /**
     * Liste des discussions de l'utilisateur, avec les messages non lus.
     *
     * @Route("/discussion", name="discussion_index")
     */
    public function index(ReservationRepository $reservations, MessageRepository $messages): Response
    {
        $user = $this->getUser();
        $nonLus = $messages->nonLusParReservation($user);

        $discussions = [];
        foreach ($reservations->findDiscussions($user) as $reservation) {
            $discussions[] = [
                'reservation' => $reservation,
                'trajet' => $reservation->getTrajet(),
                'interlocuteur' => self::interlocuteur($reservation, $user),
                'dernier' => $messages->dernierMessage($reservation),
                'nonLus' => $nonLus[$reservation->getId()] ?? 0,
            ];
        }

        // La discussion avec le message le plus récent en premier
        usort($discussions, function ($a, $b) {
            return ($b['dernier'] ? $b['dernier']->getEnvoyeLe() : null) <=> ($a['dernier'] ? $a['dernier']->getEnvoyeLe() : null);
        });

        return $this->render('discussion/index.html.twig', ['discussions' => $discussions]);
    }

    /**
     * @Route("/discussion/{id}", name="discussion_show", requirements={"id"="\d+"})
     */
    public function show(Request $request, Reservation $reservation, ChatToken $chatToken): Response
    {
        $user = $this->getUser();
        $estConducteur = $user === $reservation->getTrajet()->getConducteur();

        // Seuls le passager et le conducteur de la réservation peuvent discuter
        if (!$estConducteur && $user !== $reservation->getPassager()) {
            throw $this->createAccessDeniedException('Vous ne participez pas à cette réservation.');
        }

        if (!$reservation->isAcceptee()) {
            $this->addFlash('warning', 'La discussion s\'ouvre une fois la réservation acceptée.');

            return $this->redirectToRoute($estConducteur ? 'reservation_demandes' : 'reservation_mes');
        }

        return $this->render('discussion/show.html.twig', [
            'reservation' => $reservation,
            'trajet' => $reservation->getTrajet(),
            'interlocuteur' => self::interlocuteur($reservation, $user),
            // jeton + adresse utilisés par public/js/chat.js pour parler au serveur gRPC
            'chatToken' => $chatToken->generer($user, $reservation),
            'chatUrl' => $chatToken->url($request->getHost()),
        ]);
    }

    /** L'autre personne de la discussion : le passager pour le conducteur, et inversement. */
    private static function interlocuteur(Reservation $reservation, User $user): User
    {
        $conducteur = $reservation->getTrajet()->getConducteur();

        return $user === $conducteur ? $reservation->getPassager() : $conducteur;
    }
}

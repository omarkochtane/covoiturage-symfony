<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\User;

/**
 * Fabrique les jetons qui autorisent un utilisateur à parler au serveur gRPC du chat.
 *
 * Format : base64url(json) . "." . base64url(HMAC-SHA256(json, CHAT_SECRET))
 * Le serveur gRPC Node.js connaît le même secret et vérifie la signature :
 * il n'a donc pas besoin d'interroger Symfony pour savoir qui parle.
 *
 *  - jeton de discussion   : rid = id de la réservation
 *  - jeton de notifications : rid = 0 (ne donne accès à aucune discussion)
 */
class ChatToken
{
    private const DUREE = 4 * 3600; // 4 heures

    private $secret;
    private $chatUrl;

    public function __construct(string $chatSecret, string $chatUrl)
    {
        $this->secret = $chatSecret;
        $this->chatUrl = $chatUrl;
    }

    public function generer(User $user, Reservation $reservation): string
    {
        return $this->signer($user, $reservation->getId());
    }

    public function genererPourNotifications(User $user): string
    {
        return $this->signer($user, 0);
    }

    /**
     * Adresse du serveur de chat pour le navigateur : port de CHAT_URL, hôte de la page.
     * Ex. : page ouverte sur un téléphone via http://192.168.1.19:8000
     *       → chat sur http://192.168.1.19:8081 (et non 127.0.0.1, qui serait le téléphone lui-même).
     */
    public function url(string $hoteDeLaPage): string
    {
        $parts = parse_url($this->chatUrl);

        return sprintf('%s://%s:%d', $parts['scheme'] ?? 'http', $hoteDeLaPage, $parts['port'] ?? 8081);
    }

    private function signer(User $user, int $reservationId): string
    {
        $payload = json_encode([
            'uid' => $user->getId(),
            'nom' => $user->getNom(),
            'rid' => $reservationId,
            'exp' => time() + self::DUREE,
        ]);

        $signature = hash_hmac('sha256', $payload, $this->secret, true);

        return self::base64url($payload).'.'.self::base64url($signature);
    }

    private static function base64url(string $donnees): string
    {
        return rtrim(strtr(base64_encode($donnees), '+/', '-_'), '=');
    }
}

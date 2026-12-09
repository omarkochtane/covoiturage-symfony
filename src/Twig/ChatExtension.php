<?php

namespace App\Twig;

use App\Entity\User;
use App\Repository\MessageRepository;
use App\Service\ChatToken;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Fonctions Twig utilisées par la barre de navigation sur toutes les pages :
 *   messages_non_lus()          → nombre affiché dans la pastille « Messages »
 *   chat_notifications_config() → adresse + jeton pour le flux de notifications gRPC
 */
class ChatExtension extends AbstractExtension
{
    private $security;
    private $messages;
    private $chatToken;
    private $requestStack;

    public function __construct(Security $security, MessageRepository $messages, ChatToken $chatToken, RequestStack $requestStack)
    {
        $this->security = $security;
        $this->messages = $messages;
        $this->chatToken = $chatToken;
        $this->requestStack = $requestStack;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('messages_non_lus', [$this, 'messagesNonLus']),
            new TwigFunction('chat_notifications_config', [$this, 'notificationsConfig']),
        ];
    }

    public function messagesNonLus(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->messages->compterNonLus($user) : 0;
    }

    public function notificationsConfig(): ?array
    {
        $user = $this->security->getUser();
        $request = $this->requestStack->getMasterRequest();
        if (!$user instanceof User || !$request) {
            return null;
        }

        return [
            'url' => $this->chatToken->url($request->getHost()),
            'token' => $this->chatToken->genererPourNotifications($user),
        ];
    }
}

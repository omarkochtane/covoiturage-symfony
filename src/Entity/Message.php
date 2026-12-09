<?php

namespace App\Entity;

use App\Repository\MessageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Message du chat entre le passager et le conducteur d'une réservation.
 *
 * Symfony crée la table (migration) ; c'est le serveur gRPC Node.js
 * (chat-server/) qui écrit et lit les messages.
 *
 * @ORM\Entity(repositoryClass=MessageRepository::class)
 * @ORM\Table(indexes={@ORM\Index(name="idx_message_reservation_date", columns={"reservation_id", "envoye_le"})})
 */
class Message
{
    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\ManyToOne(targetEntity=Reservation::class)
     * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
     */
    private $reservation;

    /**
     * @ORM\ManyToOne(targetEntity=User::class)
     * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
     */
    private $auteur;

    /**
     * Texte du message (peut être vide si le message est une image).
     *
     * @ORM\Column(type="text")
     */
    private $contenu = '';

    /**
     * Nom du fichier image envoyé (dans public/uploads/chat/), ou null.
     *
     * @ORM\Column(type="string", length=100, nullable=true)
     */
    private $image;

    /**
     * Lu par le destinataire ?
     *
     * @ORM\Column(type="boolean", options={"default": false})
     */
    private $lu = false;

    /**
     * @ORM\Column(type="datetime")
     */
    private $envoyeLe;

    public function __construct()
    {
        $this->envoyeLe = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function setReservation(?Reservation $reservation): self
    {
        $this->reservation = $reservation;

        return $this;
    }

    public function getAuteur(): ?User
    {
        return $this->auteur;
    }

    public function setAuteur(?User $auteur): self
    {
        $this->auteur = $auteur;

        return $this;
    }

    public function getContenu(): ?string
    {
        return $this->contenu;
    }

    public function setContenu(string $contenu): self
    {
        $this->contenu = $contenu;

        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): self
    {
        $this->image = $image;

        return $this;
    }

    public function isLu(): bool
    {
        return $this->lu;
    }

    public function setLu(bool $lu): self
    {
        $this->lu = $lu;

        return $this;
    }

    public function getEnvoyeLe(): ?\DateTimeInterface
    {
        return $this->envoyeLe;
    }

    public function setEnvoyeLe(\DateTimeInterface $envoyeLe): self
    {
        $this->envoyeLe = $envoyeLe;

        return $this;
    }
}

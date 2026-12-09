<?php

namespace App\Repository;

use App\Entity\Message;
use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Message|null find($id, $lockMode = null, $lockVersion = null)
 * @method Message|null findOneBy(array $criteria, array $orderBy = null)
 * @method Message[]    findAll()
 * @method Message[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /** Messages reçus par $user, non lus, sur ses réservations acceptées. */
    private function nonLusPour(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('m')
            ->join('m.reservation', 'r')
            ->join('r.trajet', 't')
            ->andWhere('m.lu = false')
            ->andWhere('m.auteur != :user')
            ->andWhere('r.statut = :acceptee')
            ->andWhere('r.passager = :user OR t.conducteur = :user')
            ->setParameter('user', $user)
            ->setParameter('acceptee', Reservation::STATUT_ACCEPTEE);
    }

    public function compterNonLus(User $user): int
    {
        return (int) $this->nonLusPour($user)->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();
    }

    /** @return array<int, int> id de réservation => nombre de messages non lus */
    public function nonLusParReservation(User $user): array
    {
        $lignes = $this->nonLusPour($user)
            ->select('IDENTITY(m.reservation) AS rid, COUNT(m.id) AS n')
            ->groupBy('m.reservation')
            ->getQuery()->getArrayResult();

        return array_column($lignes, 'n', 'rid');
    }

    /** Dernier message de la réservation, ou null. */
    public function dernierMessage(Reservation $reservation): ?Message
    {
        return $this->findOneBy(['reservation' => $reservation], ['envoyeLe' => 'DESC', 'id' => 'DESC']);
    }
}

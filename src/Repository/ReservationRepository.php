<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\Trajet;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Reservation|null find($id, $lockMode = null, $lockVersion = null)
 * @method Reservation|null findOneBy(array $criteria, array $orderBy = null)
 * @method Reservation[]    findAll()
 * @method Reservation[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * Réservation en cours (en attente ou acceptée) d'un passager sur un trajet, s'il y en a une.
     */
    public function findActive(User $passager, Trajet $trajet): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.passager = :p')->setParameter('p', $passager)
            ->andWhere('r.trajet = :t')->setParameter('t', $trajet)
            ->andWhere('r.statut IN (:statuts)')
            ->setParameter('statuts', [Reservation::STATUT_EN_ATTENTE, Reservation::STATUT_ACCEPTEE])
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    /**
     * Les réservations d'un passager, les plus récentes d'abord.
     *
     * @return Reservation[]
     */
    public function findPourPassager(User $passager): array
    {
        return $this->createQueryBuilder('r')
            ->join('r.trajet', 't')->addSelect('t')
            ->join('t.conducteur', 'c')->addSelect('c')
            ->andWhere('r.passager = :p')->setParameter('p', $passager)
            ->orderBy('t.dateHeure', 'DESC')
            ->getQuery()->getResult();
    }

    /**
     * Les demandes reçues par un conducteur sur ses trajets (en attente d'abord).
     *
     * @return Reservation[]
     */
    public function findDemandesPourConducteur(User $conducteur): array
    {
        return $this->createQueryBuilder('r')
            ->join('r.trajet', 't')->addSelect('t')
            ->join('r.passager', 'p')->addSelect('p')
            ->andWhere('t.conducteur = :c')->setParameter('c', $conducteur)
            // DQL ne trie pas directement sur un CASE : on le sélectionne en HIDDEN puis on trie dessus
            ->addSelect("CASE WHEN r.statut = 'en_attente' THEN 0 ELSE 1 END AS HIDDEN ordreStatut")
            ->addOrderBy('ordreStatut', 'ASC')
            ->addOrderBy('t.dateHeure', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Réservations acceptées où l'utilisateur est passager ou conducteur : ses discussions.
     *
     * @return Reservation[]
     */
    public function findDiscussions(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->join('r.trajet', 't')->addSelect('t')
            ->join('r.passager', 'p')->addSelect('p')
            ->join('t.conducteur', 'c')->addSelect('c')
            ->andWhere('r.statut = :acceptee')->setParameter('acceptee', Reservation::STATUT_ACCEPTEE)
            ->andWhere('r.passager = :u OR t.conducteur = :u')->setParameter('u', $user)
            ->orderBy('t.dateHeure', 'DESC')
            ->getQuery()->getResult();
    }
}

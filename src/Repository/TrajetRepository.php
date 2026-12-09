<?php

namespace App\Repository;

use App\Entity\Trajet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Trajet|null find($id, $lockMode = null, $lockVersion = null)
 * @method Trajet|null findOneBy(array $criteria, array $orderBy = null)
 * @method Trajet[]    findAll()
 * @method Trajet[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class TrajetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Trajet::class);
    }

    /**
     * Trajets à venir avec des places libres, filtrés si on donne départ / arrivée / date.
     *
     * @return Trajet[]
     */
    public function rechercher(?string $depart, ?string $arrivee, ?\DateTimeInterface $date): array
    {
        $qb = $this->createQueryBuilder('t')
            ->join('t.conducteur', 'c')->addSelect('c')
            ->join('t.voiture', 'v')->addSelect('v')
            ->andWhere('t.dateHeure >= :maintenant')
            ->andWhere('t.placesDisponibles > 0')
            ->setParameter('maintenant', new \DateTime())
            ->orderBy('t.dateHeure', 'ASC');

        if ($depart) {
            $qb->andWhere('t.villeDepart LIKE :depart')->setParameter('depart', '%'.$depart.'%');
        }
        if ($arrivee) {
            $qb->andWhere('t.villeArrivee LIKE :arrivee')->setParameter('arrivee', '%'.$arrivee.'%');
        }
        if ($date) {
            $debut = (clone $date)->setTime(0, 0);
            $fin = (clone $date)->setTime(23, 59, 59);
            $qb->andWhere('t.dateHeure BETWEEN :debut AND :fin')
                ->setParameter('debut', $debut)
                ->setParameter('fin', $fin);
        }

        return $qb->getQuery()->getResult();
    }
}

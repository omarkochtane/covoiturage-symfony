<?php

namespace App\DataFixtures;

use App\Entity\Reservation;
use App\Entity\Trajet;
use App\Entity\User;
use App\Entity\Voiture;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Security\Core\Encoder\UserPasswordEncoderInterface;

/**
 * Données de démonstration.
 * Lancer : php bin/console doctrine:fixtures:load
 * ATTENTION : cette commande VIDE la base avant d'insérer.
 *
 * Comptes de test (mot de passe pour tous : "password") :
 *   - ahmed@demo.tn  (conducteur)
 *   - sarra@demo.tn  (conducteur + passager)
 *   - youssef@demo.tn (passager)
 */
class AppFixtures extends Fixture
{
    private $encoder;

    public function __construct(UserPasswordEncoderInterface $encoder)
    {
        $this->encoder = $encoder;
    }

    public function load(ObjectManager $manager)
    {
        $ahmed = $this->user('Ahmed Ben Ali', 'ahmed@demo.tn', '22111222', [User::ROLE_CONDUCTEUR]);
        $sarra = $this->user('Sarra Trabelsi', 'sarra@demo.tn', '55333444', [User::ROLE_CONDUCTEUR, User::ROLE_PASSAGER]);
        $youssef = $this->user('Youssef Gharbi', 'youssef@demo.tn', '98555666', [User::ROLE_PASSAGER]);
        foreach ([$ahmed, $sarra, $youssef] as $u) {
            $manager->persist($u);
        }

        $polo = (new Voiture())->setMarque('Volkswagen')->setModele('Polo')->setMatricule('215 TU 4521')->setNbPlaces(4)->setProprietaire($ahmed);
        $clio = (new Voiture())->setMarque('Renault')->setModele('Clio')->setMatricule('198 TU 1203')->setNbPlaces(3)->setProprietaire($sarra);
        $manager->persist($polo);
        $manager->persist($clio);

        // [départ, arrivée, dans X jours, heure, prix, places, conducteur, voiture, description]
        $trajets = [
            ['Tunis', 'Sousse', 1, '07:30', '15', 3, $ahmed, $polo, 'Départ de la station Bab Saadoun.'],
            ['Tunis', 'Sfax', 2, '06:00', '25', 2, $sarra, $clio, 'Autoroute A1, une pause café.'],
            ['Sousse', 'Monastir', 2, '17:15', '5', 4, $ahmed, $polo, null],
            ['Nabeul', 'Tunis', 3, '08:00', '10', 3, $sarra, $clio, 'Petits bagages uniquement.'],
            ['Tunis', 'Bizerte', 4, '09:45', '8', 2, $ahmed, $polo, null],
            ['Sfax', 'Gabès', 5, '14:00', '12', 3, $sarra, $clio, 'Non-fumeur.'],
        ];

        $objets = [];
        foreach ($trajets as [$dep, $arr, $jours, $heure, $prix, $places, $conducteur, $voiture, $desc]) {
            $date = new \DateTime('+'.$jours.' days '.$heure);
            $t = (new Trajet())
                ->setVilleDepart($dep)
                ->setVilleArrivee($arr)
                ->setDateHeure($date)
                ->setPrix($prix)
                ->setPlacesDisponibles($places)
                ->setDescription($desc)
                ->setConducteur($conducteur)
                ->setVoiture($voiture);
            $manager->persist($t);
            $objets[] = $t;
        }

        // Réservations de démo :
        // Youssef attend une réponse d'Ahmed sur Tunis → Sousse
        $manager->persist((new Reservation())->setPassager($youssef)->setTrajet($objets[0])->setNbPlaces(1));
        // Sarra a été acceptée par Ahmed sur Tunis → Bizerte (1 place déjà retirée du trajet)
        $acceptee = (new Reservation())->setPassager($sarra)->setTrajet($objets[4])->setNbPlaces(1)
            ->setStatut(Reservation::STATUT_ACCEPTEE);
        $objets[4]->setPlacesDisponibles($objets[4]->getPlacesDisponibles() - 1);
        $manager->persist($acceptee);

        $manager->flush();
    }

    private function user(string $nom, string $email, string $tel, array $roles): User
    {
        $u = (new User())->setNom($nom)->setEmail($email)->setTelephone($tel)->setRoles($roles);
        $u->setPassword($this->encoder->encodePassword($u, 'password'));

        return $u;
    }
}

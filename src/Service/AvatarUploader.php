<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Enregistre la photo de profil : recadrée en carré 320×320, en JPEG,
 * sous un nom aléatoire dans public/uploads/avatars/.
 */
class AvatarUploader
{
    private const TAILLE = 320;

    private $dossier;

    public function __construct(string $projectDir)
    {
        $this->dossier = $projectDir.'/public/uploads/avatars';
    }

    public function enregistrer(User $user, UploadedFile $fichier): void
    {
        $source = @imagecreatefromstring((string) file_get_contents($fichier->getPathname()));
        if (!$source) {
            throw new \RuntimeException('Image illisible.');
        }

        // Recadrage centré en carré
        $largeur = imagesx($source);
        $hauteur = imagesy($source);
        $cote = min($largeur, $hauteur);
        $carre = imagecreatetruecolor(self::TAILLE, self::TAILLE);
        imagefill($carre, 0, 0, imagecolorallocate($carre, 5, 12, 17)); // fond pour les PNG transparents
        imagecopyresampled(
            $carre, $source,
            0, 0, (int) (($largeur - $cote) / 2), (int) (($hauteur - $cote) / 2),
            self::TAILLE, self::TAILLE, $cote, $cote
        );

        if (!is_dir($this->dossier)) {
            mkdir($this->dossier, 0775, true);
        }
        $nom = bin2hex(random_bytes(16)).'.jpg';
        imagejpeg($carre, $this->dossier.'/'.$nom, 85);
        imagedestroy($source);
        imagedestroy($carre);

        $this->supprimer($user);
        $user->setPhoto($nom);
    }

    public function supprimer(User $user): void
    {
        $ancienne = $user->getPhoto();
        // basename : on ne supprime jamais en dehors du dossier des avatars
        if ($ancienne && is_file($this->dossier.'/'.basename($ancienne))) {
            unlink($this->dossier.'/'.basename($ancienne));
        }
        $user->setPhoto(null);
    }
}

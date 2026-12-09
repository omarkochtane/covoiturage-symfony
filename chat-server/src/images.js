// Images envoyées dans le chat : reçues en binaire (champ bytes du message gRPC),
// vérifiées, puis enregistrées dans public/uploads/chat/ de Symfony, qui les sert.
import { randomBytes } from "node:crypto";
import { mkdir, writeFile } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { Code, ConnectError } from "@connectrpc/connect";

export const TAILLE_MAX = 5 * 1024 * 1024; // 5 Mo

const DOSSIER =
  process.env.UPLOAD_DIR || path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../public/uploads/chat");

// On se fie au contenu réel du fichier (signature binaire), pas au type annoncé par le client.
function detecterExtension(octets) {
  const debut = (n) => Buffer.from(octets.subarray(0, n));
  if (debut(3).equals(Buffer.from([0xff, 0xd8, 0xff]))) return "jpg";
  if (debut(8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))) return "png";
  if (debut(4).toString("latin1") === "GIF8") return "gif";
  if (debut(4).toString("latin1") === "RIFF" && Buffer.from(octets.subarray(8, 12)).toString("latin1") === "WEBP")
    return "webp";
  return null;
}

/** Enregistre l'image et renvoie son nom de fichier (aléatoire, impossible à deviner). */
export async function enregistrerImage(octets) {
  if (octets.length > TAILLE_MAX) {
    throw new ConnectError("Image trop lourde (5 Mo max.)", Code.InvalidArgument);
  }
  const extension = detecterExtension(octets);
  if (!extension) {
    throw new ConnectError("Format d'image non accepté (JPEG, PNG, GIF ou WebP)", Code.InvalidArgument);
  }
  await mkdir(DOSSIER, { recursive: true });
  const nom = `${randomBytes(16).toString("hex")}.${extension}`;
  await writeFile(path.join(DOSSIER, nom), octets);
  return nom;
}

// Accès MySQL : même base que Symfony (table `message` créée par les migrations Doctrine).
import mysql from "mysql2/promise";
import { Code, ConnectError } from "@connectrpc/connect";

const pool = mysql.createPool({
  host: process.env.DB_HOST || "127.0.0.1",
  port: Number(process.env.DB_PORT || 3306),
  user: process.env.DB_USER || "root",
  password: process.env.DB_PASSWORD || "",
  database: process.env.DB_NAME || "covoiturage_sf",
  charset: "utf8mb4",
  connectionLimit: 10,
});

// Chemins publics servis par Symfony (dossier public/)
export const cheminAvatar = (fichier) => (fichier ? `/uploads/avatars/${fichier}` : "");
export const cheminImage = (fichier) => (fichier ? `/uploads/chat/${fichier}` : "");

/**
 * Vérifie en base que la réservation est toujours acceptée et que
 * l'utilisateur est bien le passager ou le conducteur du trajet.
 * (Le jeton dit QUI parle ; la base dit s'il a encore le DROIT de parler.)
 * Renvoie l'id de l'autre participant (le destinataire).
 */
export async function verifierAcces(uid, reservationId) {
  const [rows] = await pool.query(
    `SELECT r.statut, r.passager_id, t.conducteur_id
       FROM reservation r
       JOIN trajet t ON t.id = r.trajet_id
      WHERE r.id = ?`,
    [reservationId]
  );
  const r = rows[0];
  if (!r) {
    throw new ConnectError("Réservation introuvable", Code.NotFound);
  }
  if (uid !== r.passager_id && uid !== r.conducteur_id) {
    throw new ConnectError("Vous ne participez pas à cette réservation", Code.PermissionDenied);
  }
  if (r.statut !== "acceptee") {
    throw new ConnectError("La discussion n'est ouverte que pour une réservation acceptée", Code.FailedPrecondition);
  }
  return { destinataireId: uid === r.passager_id ? r.conducteur_id : r.passager_id };
}

const SELECT_MESSAGE = `
  SELECT m.*, u.nom AS auteur_nom, u.photo AS auteur_photo
    FROM message m JOIN \`user\` u ON u.id = m.auteur_id`;

function versMessage(row) {
  return {
    id: BigInt(row.id),
    reservationId: row.reservation_id,
    auteurId: row.auteur_id,
    auteurNom: row.auteur_nom,
    auteurPhoto: cheminAvatar(row.auteur_photo),
    contenu: row.contenu,
    imageUrl: cheminImage(row.image),
    envoyeLe: BigInt(new Date(row.envoye_le).getTime()),
  };
}

export async function enregistrerMessage(reservationId, auteurId, contenu, image) {
  const [res] = await pool.query(
    "INSERT INTO message (reservation_id, auteur_id, contenu, image, lu, envoye_le) VALUES (?, ?, ?, ?, 0, NOW())",
    [reservationId, auteurId, contenu, image || null]
  );
  const [rows] = await pool.query(`${SELECT_MESSAGE} WHERE m.id = ?`, [res.insertId]);
  return versMessage(rows[0]);
}

export async function historique(reservationId) {
  const [rows] = await pool.query(`${SELECT_MESSAGE} WHERE m.reservation_id = ? ORDER BY m.envoye_le, m.id`, [
    reservationId,
  ]);
  return rows.map(versMessage);
}

/** Marque comme lus les messages que l'utilisateur a reçus dans cette discussion. */
export async function marquerLu(reservationId, uid) {
  await pool.query("UPDATE message SET lu = 1 WHERE reservation_id = ? AND auteur_id <> ? AND lu = 0", [
    reservationId,
    uid,
  ]);
}

/** Nombre total de messages reçus et non lus, sur toutes les discussions de l'utilisateur. */
export async function compterNonLus(uid) {
  const [rows] = await pool.query(
    `SELECT COUNT(*) AS n
       FROM message m
       JOIN reservation r ON r.id = m.reservation_id
       JOIN trajet t ON t.id = r.trajet_id
      WHERE m.lu = 0 AND m.auteur_id <> ? AND r.statut = 'acceptee'
        AND (r.passager_id = ? OR t.conducteur_id = ?)`,
    [uid, uid, uid]
  );
  return Number(rows[0].n);
}

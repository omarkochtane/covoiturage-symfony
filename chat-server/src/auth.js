// Vérification du jeton signé par Symfony (src/Service/ChatToken.php).
// Format : base64url(json) "." base64url(HMAC-SHA256(json, CHAT_SECRET))
import { createHmac, timingSafeEqual } from "node:crypto";
import { Code, ConnectError } from "@connectrpc/connect";

const SECRET = process.env.CHAT_SECRET;
if (!SECRET) {
  throw new Error("CHAT_SECRET manquant : copiez la valeur de ../.env dans chat-server/.env");
}

/**
 * Renvoie { uid, nom, rid } si le jeton est valide pour cette réservation,
 * sinon lève une erreur gRPC UNAUTHENTICATED ou PERMISSION_DENIED.
 */
export function verifierJeton(token, reservationId) {
  const [payloadB64, signatureB64] = String(token || "").split(".");
  if (!payloadB64 || !signatureB64) {
    throw new ConnectError("Jeton absent ou mal formé", Code.Unauthenticated);
  }

  const payload = Buffer.from(payloadB64, "base64url");
  const attendue = createHmac("sha256", SECRET).update(payload).digest();
  const recue = Buffer.from(signatureB64, "base64url");
  if (recue.length !== attendue.length || !timingSafeEqual(recue, attendue)) {
    throw new ConnectError("Signature du jeton invalide", Code.Unauthenticated);
  }

  let donnees;
  try {
    donnees = JSON.parse(payload.toString("utf8"));
  } catch {
    throw new ConnectError("Jeton illisible", Code.Unauthenticated);
  }

  if (typeof donnees.exp !== "number" || donnees.exp * 1000 < Date.now()) {
    throw new ConnectError("Jeton expiré, rechargez la page", Code.Unauthenticated);
  }
  if (donnees.rid !== reservationId) {
    throw new ConnectError("Ce jeton ne concerne pas cette réservation", Code.PermissionDenied);
  }

  return { uid: donnees.uid, nom: donnees.nom, rid: donnees.rid };
}

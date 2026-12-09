// Client gRPC natif (HTTP/2) en ligne de commande, pour tester le serveur sans navigateur.
//
//   npm run test:client -- <id_utilisateur> <id_reservation> "message"
//
// Il fabrique un jeton avec CHAT_SECRET (comme Symfony), lit l'historique,
// écoute le flux pendant quelques secondes et envoie un message.
import { createHmac } from "node:crypto";
import { createClient } from "@connectrpc/connect";
import { createGrpcTransport } from "@connectrpc/connect-node";
import { ChatService } from "../gen/chat_pb.js";

const [uid, rid, texte = "Bonjour depuis le client gRPC natif"] = process.argv.slice(2);
if (!uid || !rid) {
  console.error('Usage : npm run test:client -- <id_utilisateur> <id_reservation> "message"');
  process.exit(1);
}

const reservationId = Number(rid);
const payload = JSON.stringify({ uid: Number(uid), nom: "client-test", rid: reservationId, exp: Math.floor(Date.now() / 1000) + 600 });
const signature = createHmac("sha256", process.env.CHAT_SECRET).update(payload).digest();
const token = `${Buffer.from(payload).toString("base64url")}.${signature.toString("base64url")}`;

const transport = createGrpcTransport({ baseUrl: `http://127.0.0.1:${process.env.GRPC_PORT || 50051}` });
const client = createClient(ChatService, transport);

const { messages } = await client.historique({ token, reservationId });
console.log(`Historique (${messages.length} messages) :`);
for (const m of messages) console.log(`  ${m.auteurNom} : ${m.contenu}`);

const arret = new AbortController();
const ecoute = (async () => {
  try {
    for await (const m of client.ecouterMessages({ token, reservationId }, { signal: arret.signal })) {
      console.log(`[flux] ${m.auteurNom} : ${m.contenu}`);
    }
  } catch (e) {
    if (!arret.signal.aborted) throw e;
  }
})();

await new Promise((r) => setTimeout(r, 300));
const { message } = await client.envoyerMessage({ token, reservationId, contenu: texte });
console.log(`Envoyé (id ${message.id})`);

await new Promise((r) => setTimeout(r, 1500));
arret.abort();
await ecoute;

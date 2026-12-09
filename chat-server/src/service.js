// Implémentation du service gRPC défini dans proto/chat.proto.
import { EventEmitter } from "node:events";
import { Code, ConnectError } from "@connectrpc/connect";
import { ChatService } from "../gen/chat_pb.js";
import { verifierJeton } from "./auth.js";
import { compterNonLus, enregistrerMessage, historique, marquerLu, verifierAcces } from "./db.js";
import { enregistrerImage } from "./images.js";

const LONGUEUR_MAX = 1000;

// Bus en mémoire :
//  - "reservation:<id>" : écouté par les flux EcouterMessages d'une discussion
//  - "utilisateur:<id>" : écouté par le flux EcouterNotifications d'un utilisateur
const bus = new EventEmitter();
bus.setMaxListeners(0);
const canalReservation = (id) => `reservation:${id}`;
const canalUtilisateur = (id) => `utilisateur:${id}`;

async function autoriser(req) {
  const session = verifierJeton(req.token, req.reservationId);
  const { destinataireId } = await verifierAcces(session.uid, session.rid);
  return { ...session, destinataireId };
}

/**
 * Transforme des événements du bus en flux gRPC (async generator) :
 * chaque événement reçu sur `canal` est envoyé au client, jusqu'à ce qu'il se déconnecte.
 */
async function* fluxDepuisBus(canal, signal, transformer = (x) => x) {
  const file = [];
  let reveiller = null;
  const surEvenement = (evt) => {
    file.push(evt);
    if (reveiller) reveiller();
  };
  bus.on(canal, surEvenement);
  try {
    while (!signal.aborted) {
      if (file.length === 0) {
        await new Promise((resolve) => {
          reveiller = resolve;
          signal.addEventListener("abort", resolve, { once: true });
        });
        reveiller = null;
      }
      while (file.length > 0) {
        yield await transformer(file.shift());
      }
    }
  } finally {
    bus.off(canal, surEvenement);
  }
}

export default (router) =>
  router.service(ChatService, {
    // rpc EnvoyerMessage — unaire
    async envoyerMessage(req) {
      const session = await autoriser(req);
      const contenu = req.contenu.trim();
      const avecImage = req.image.length > 0;

      if (contenu === "" && !avecImage) {
        throw new ConnectError("Le message est vide", Code.InvalidArgument);
      }
      if (contenu.length > LONGUEUR_MAX) {
        throw new ConnectError(`Message trop long (${LONGUEUR_MAX} caractères max.)`, Code.InvalidArgument);
      }

      const image = avecImage ? await enregistrerImage(req.image) : null;
      const message = await enregistrerMessage(session.rid, session.uid, contenu, image);

      // 1. Diffusion dans la discussion (les deux pages ouvertes)
      bus.emit(canalReservation(session.rid), message);
      // 2. Notification au destinataire, où qu'il soit sur le site
      bus.emit(canalUtilisateur(session.destinataireId), message);

      console.log(
        `[EnvoyerMessage] réservation ${session.rid} — ${session.nom}: ${contenu}${image ? ` [image ${image}]` : ""}`
      );
      return { message };
    },

    // rpc Historique — unaire
    async historique(req) {
      const session = await autoriser(req);
      return { messages: await historique(session.rid) };
    },

    // rpc EcouterMessages — server streaming
    async *ecouterMessages(req, context) {
      const session = await autoriser(req);
      console.log(`[EcouterMessages] ${session.nom} écoute la réservation ${session.rid}`);
      try {
        yield* fluxDepuisBus(canalReservation(session.rid), context.signal);
      } finally {
        console.log(`[EcouterMessages] ${session.nom} a quitté la réservation ${session.rid}`);
      }
    },

    // rpc MarquerLu — unaire
    async marquerLu(req) {
      const session = await autoriser(req);
      await marquerLu(session.rid, session.uid);
      return { nonLus: await compterNonLus(session.uid) };
    },

    // rpc EcouterNotifications — server streaming
    async *ecouterNotifications(req, context) {
      // Jeton "utilisateur" : signé par Symfony avec rid = 0
      const session = verifierJeton(req.token, 0);
      console.log(`[EcouterNotifications] ${session.nom} connecté`);
      try {
        yield* fluxDepuisBus(canalUtilisateur(session.uid), context.signal, async (message) => ({
          reservationId: message.reservationId,
          auteurNom: message.auteurNom,
          auteurPhoto: message.auteurPhoto,
          apercu: message.contenu ? message.contenu.slice(0, 80) : "📷 Photo",
          nonLus: await compterNonLus(session.uid),
        }));
      } finally {
        console.log(`[EcouterNotifications] ${session.nom} déconnecté`);
      }
    },
  });

// Client gRPC-Web du navigateur, chargé sur toutes les pages quand l'utilisateur est connecté.
// Compilé par esbuild vers public/js/chat.js :  npm run build:client
//
//  1. Notifications : flux EcouterNotifications → pastille « Messages » + alerte à l'écran
//  2. Page de discussion : Historique + flux EcouterMessages + EnvoyerMessage (texte / photo) + MarquerLu
import { Code, createClient } from "@connectrpc/connect";
import { createGrpcWebTransport } from "@connectrpc/connect-web";
import { ChatService } from "../gen/chat_pb.js";

const clients = new Map();
function clientPour(url) {
  if (!clients.has(url)) clients.set(url, createClient(ChatService, createGrpcWebTransport({ baseUrl: url })));
  return clients.get(url);
}

const attendre = (ms) => new Promise((r) => setTimeout(r, ms));
const ERREURS_DEFINITIVES = [Code.Unauthenticated, Code.PermissionDenied, Code.FailedPrecondition, Code.NotFound];

// ---------------------------------------------------------------- pastille « Messages »
const titreInitial = document.title;
function afficherNonLus(n) {
  document.querySelectorAll("[data-non-lus]").forEach((el) => {
    el.textContent = n;
    el.hidden = n === 0;
  });
  document.title = n > 0 ? `(${n}) ${titreInitial}` : titreInitial;
}

function avatarElement(nom, photo, classe = "avatar avatar-sm") {
  if (photo) {
    const img = document.createElement("img");
    img.className = classe;
    img.src = photo;
    img.alt = nom;
    return img;
  }
  const span = document.createElement("span");
  span.className = classe;
  span.textContent = (nom || "?").charAt(0).toUpperCase();
  return span;
}

// ---------------------------------------------------------------- 1. notifications
const zoneNotif = document.getElementById("notifications");
const chat = document.getElementById("chat");

function discussionOuverte() {
  return chat && document.visibilityState === "visible" ? Number(chat.dataset.reservation) : null;
}

function bip() {
  try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.frequency.value = 880;
    gain.gain.setValueAtTime(0.08, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.25);
    osc.connect(gain).connect(ctx.destination);
    osc.start();
    osc.stop(ctx.currentTime + 0.25);
  } catch {
    /* son bloqué par le navigateur : pas grave */
  }
}

function afficherToast(n, lien) {
  const toast = document.createElement("a");
  toast.className = "toast-message";
  toast.href = lien;
  const texte = document.createElement("div");
  const titre = document.createElement("strong");
  titre.textContent = n.auteurNom;
  const apercu = document.createElement("span");
  apercu.textContent = n.apercu;
  texte.append(titre, apercu);
  toast.append(avatarElement(n.auteurNom, n.auteurPhoto, "avatar avatar-md"), texte);
  zoneNotif.appendChild(toast);
  setTimeout(() => toast.classList.add("visible"), 10);
  setTimeout(() => {
    toast.classList.remove("visible");
    setTimeout(() => toast.remove(), 400);
  }, 6000);
}

// Notifications système (barre de notifications du PC / téléphone).
// Le navigateur ne les autorise que sur une page sécurisée (https ou localhost) et après un clic.
function demanderPermissionSysteme() {
  if ("Notification" in window && window.isSecureContext && Notification.permission === "default") {
    Notification.requestPermission();
  }
}
document.addEventListener("click", demanderPermissionSysteme, { once: true });

function notificationSysteme(n, lien) {
  if (!("Notification" in window) || Notification.permission !== "granted" || document.visibilityState === "visible")
    return;
  const notif = new Notification(`Message de ${n.auteurNom}`, {
    body: n.apercu,
    icon: n.auteurPhoto || undefined,
    tag: `reservation-${n.reservationId}`,
  });
  notif.onclick = () => {
    window.focus();
    location.href = lien;
  };
}

async function ecouterNotifications() {
  const client = clientPour(zoneNotif.dataset.url);
  const token = zoneNotif.dataset.token;
  for (;;) {
    try {
      for await (const n of client.ecouterNotifications({ token })) {
        if (discussionOuverte() === n.reservationId) continue; // déjà affiché dans le chat
        const lien = zoneNotif.dataset.discussionUrl + n.reservationId;
        afficherNonLus(n.nonLus);
        afficherToast(n, lien);
        notificationSysteme(n, lien);
        bip();
        // Page « Messages » : met à jour la ligne de la discussion
        const ligne = document.querySelector(`.discussion[data-reservation="${n.reservationId}"]`);
        if (ligne) {
          ligne.classList.add("a-lire");
          const p = ligne.querySelector(".pastille");
          p.textContent = Number(p.textContent || 0) + 1;
          p.hidden = false;
          ligne.querySelector(".discussion-apercu").textContent = n.apercu;
        }
      }
    } catch (e) {
      if (ERREURS_DEFINITIVES.includes(e.code)) return; // jeton expiré : rechargement de page nécessaire
    }
    await attendre(5000); // serveur de chat arrêté : on réessaie
  }
}

if (zoneNotif) ecouterNotifications();

// ---------------------------------------------------------------- 2. page de discussion
if (chat) {
  const client = clientPour(chat.dataset.url);
  const token = chat.dataset.token;
  const reservationId = Number(chat.dataset.reservation);
  const moi = Number(chat.dataset.moi);

  const liste = chat.querySelector(".chat-messages");
  const etat = chat.querySelector(".chat-etat");
  const form = chat.querySelector(".chat-form");
  const champ = form.querySelector("#chat-contenu");
  const bouton = form.querySelector("button[type=submit]");
  const choixImage = form.querySelector("[data-image]");
  const apercu = chat.querySelector(".chat-apercu");
  const erreur = chat.querySelector(".chat-erreur");
  const dejaAffiches = new Set();
  let imageAEnvoyer = null; // { octets: Uint8Array, type: string }

  const heure = new Intl.DateTimeFormat("fr-FR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });

  function afficherEtat(code, texte) {
    etat.dataset.etat = code;
    etat.textContent = texte;
  }

  function afficherErreur(texte) {
    erreur.textContent = texte || "";
    erreur.hidden = !texte;
  }

  function messageVide(texte) {
    liste.innerHTML = "";
    const li = document.createElement("li");
    li.className = "chat-vide mono";
    li.textContent = texte;
    liste.appendChild(li);
  }

  async function marquerLu() {
    if (document.visibilityState !== "visible") return;
    try {
      const { nonLus } = await client.marquerLu({ token, reservationId });
      afficherNonLus(nonLus);
    } catch {
      /* sans importance */
    }
  }

  // Ajoute un message une seule fois (il peut arriver par l'historique ET par le flux).
  function ajouter(m) {
    const id = String(m.id);
    if (dejaAffiches.has(id)) return false;
    dejaAffiches.add(id);
    liste.querySelector(".chat-vide")?.remove();

    const estMoi = m.auteurId === moi;
    const li = document.createElement("li");
    li.className = "chat-message" + (estMoi ? " est-moi" : "");

    if (!estMoi) li.appendChild(avatarElement(m.auteurNom, m.auteurPhoto));

    const bulle = document.createElement("div");
    bulle.className = "chat-bulle";
    const entete = document.createElement("div");
    entete.className = "chat-meta mono";
    entete.textContent = `${estMoi ? "Vous" : m.auteurNom} · ${heure.format(new Date(Number(m.envoyeLe)))}`;
    bulle.appendChild(entete);

    if (m.imageUrl) {
      const lien = document.createElement("a");
      lien.href = m.imageUrl;
      lien.target = "_blank";
      lien.rel = "noopener";
      const img = document.createElement("img");
      img.className = "chat-image";
      img.src = m.imageUrl;
      img.alt = "Photo envoyée";
      img.loading = "lazy";
      img.addEventListener("load", () => (liste.scrollTop = liste.scrollHeight));
      lien.appendChild(img);
      bulle.appendChild(lien);
    }
    if (m.contenu) {
      const texte = document.createElement("p");
      texte.textContent = m.contenu; // textContent : pas d'injection HTML possible
      bulle.appendChild(texte);
    }

    li.appendChild(bulle);
    liste.appendChild(li);
    liste.scrollTop = liste.scrollHeight;
    return !estMoi;
  }

  async function chargerHistorique() {
    const { messages } = await client.historique({ token, reservationId });
    if (messages.length === 0 && dejaAffiches.size === 0) {
      messageVide("Aucun message. Écrivez le premier.");
    }
    messages.forEach(ajouter);
    marquerLu();
  }

  // Flux serveur : reste ouvert et reçoit chaque nouveau message. Se reconnecte en cas de coupure.
  async function ecouter() {
    for (;;) {
      try {
        afficherEtat("connexion", "Connexion…");
        const flux = client.ecouterMessages({ token, reservationId });
        await chargerHistorique(); // rattrape ce qui a pu arriver pendant une coupure
        afficherEtat("ok", "En ligne");
        afficherErreur("");
        for await (const m of flux) {
          if (ajouter(m)) marquerLu(); // message de l'autre personne, lu puisque la page est ouverte
        }
      } catch (e) {
        afficherEtat("ko", "Hors ligne");
        afficherErreur(e.rawMessage || "Serveur de chat injoignable. Nouvelle tentative…");
        if (ERREURS_DEFINITIVES.includes(e.code)) {
          form.querySelectorAll("input, button").forEach((el) => (el.disabled = true));
          return;
        }
      }
      await attendre(3000);
    }
  }

  // Les photos de téléphone font souvent plusieurs Mo : on les réduit avant l'envoi.
  async function preparerImage(fichier) {
    if (fichier.type === "image/gif") {
      return { octets: new Uint8Array(await fichier.arrayBuffer()), type: fichier.type };
    }
    const image = await createImageBitmap(fichier);
    const echelle = Math.min(1, 1600 / Math.max(image.width, image.height));
    const canvas = document.createElement("canvas");
    canvas.width = Math.round(image.width * echelle);
    canvas.height = Math.round(image.height * echelle);
    canvas.getContext("2d").drawImage(image, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((r) => canvas.toBlob(r, "image/jpeg", 0.85));
    return { octets: new Uint8Array(await blob.arrayBuffer()), type: "image/jpeg" };
  }

  function retirerImage() {
    imageAEnvoyer = null;
    choixImage.value = "";
    apercu.hidden = true;
    URL.revokeObjectURL(apercu.querySelector("img").src);
  }

  choixImage.addEventListener("change", async () => {
    const fichier = choixImage.files[0];
    if (!fichier) return;
    try {
      imageAEnvoyer = await preparerImage(fichier);
      apercu.querySelector("img").src = URL.createObjectURL(new Blob([imageAEnvoyer.octets], { type: imageAEnvoyer.type }));
      apercu.hidden = false;
      afficherErreur("");
      champ.focus();
    } catch {
      afficherErreur("Impossible de lire cette image.");
      retirerImage();
    }
  });
  apercu.querySelector("[data-retirer-image]").addEventListener("click", retirerImage);

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const contenu = champ.value.trim();
    if (!contenu && !imageAEnvoyer) return;
    bouton.disabled = true;
    try {
      const { message } = await client.envoyerMessage({
        token,
        reservationId,
        contenu,
        image: imageAEnvoyer ? imageAEnvoyer.octets : new Uint8Array(),
        imageType: imageAEnvoyer ? imageAEnvoyer.type : "",
      });
      ajouter(message);
      champ.value = "";
      if (imageAEnvoyer) retirerImage();
      afficherErreur("");
    } catch (e) {
      afficherErreur(e.rawMessage || "Envoi impossible.");
    } finally {
      bouton.disabled = false;
      champ.focus();
    }
  });

  document.addEventListener("visibilitychange", marquerLu);
  ecouter();
}

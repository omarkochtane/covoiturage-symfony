// Serveur du chat : un seul service gRPC, exposé sur deux ports.
//  - WEB_PORT  (HTTP/1.1) : gRPC-Web + Connect, utilisé par le navigateur (pas besoin d'Envoy)
//  - GRPC_PORT (HTTP/2)   : gRPC natif, pour un client gRPC classique (voir client-test.js)
import http from "node:http";
import http2 from "node:http2";
import os from "node:os";
import { cors } from "@connectrpc/connect";
import { connectNodeAdapter } from "@connectrpc/connect-node";
import routes from "./service.js";

const WEB_PORT = Number(process.env.WEB_PORT || 8081);
const GRPC_PORT = Number(process.env.GRPC_PORT || 50051);
// 0.0.0.0 = accessible depuis les autres appareils du réseau (téléphone sur le même Wi-Fi)
const HOST = process.env.HOST || "0.0.0.0";
const ALLOWED_ORIGIN = process.env.ALLOWED_ORIGIN || "http://127.0.0.1:8000";

// Adresses IPv4 de ce PC sur le réseau local (Wi-Fi, point d'accès mobile…)
const adressesLocales = Object.values(os.networkInterfaces())
  .flat()
  .filter((i) => i && i.family === "IPv4" && !i.internal)
  .map((i) => i.address);

// Origines autorisées : celles de .env + le site Symfony vu depuis chaque adresse réseau du PC.
const portSite = new URL(ALLOWED_ORIGIN.split(",")[0].trim()).port || "8000";
const autorisees = new Set([
  ...ALLOWED_ORIGIN.split(",").map((o) => o.trim()),
  `http://localhost:${portSite}`,
  ...adressesLocales.map((ip) => `http://${ip}:${portSite}`),
]);

// readMaxBytes : une requête peut contenir une image (5 Mo max., voir images.js)
const handler = connectNodeAdapter({ routes, readMaxBytes: 6 * 1024 * 1024 });

// CORS : le site Symfony (port 8000) appelle ce serveur (port 8081) depuis le navigateur.
function avecCors(req, res) {
  const origine = req.headers.origin;
  if (origine && autorisees.has(origine)) {
    res.setHeader("Access-Control-Allow-Origin", origine);
    res.setHeader("Vary", "Origin");
    res.setHeader("Access-Control-Allow-Methods", cors.allowedMethods.join(", "));
    res.setHeader("Access-Control-Allow-Headers", cors.allowedHeaders.join(", "));
    res.setHeader("Access-Control-Expose-Headers", cors.exposedHeaders.join(", "));
    res.setHeader("Access-Control-Max-Age", "7200");
  }
  if (req.method === "OPTIONS") {
    res.writeHead(204).end();
    return;
  }
  handler(req, res);
}

http.createServer(avecCors).listen(WEB_PORT, HOST, () => {
  console.log(`gRPC-Web / Connect : port ${WEB_PORT}`);
  console.log(`gRPC natif (HTTP/2) : port ${GRPC_PORT}`);
  console.log("Site accessible depuis un téléphone du même réseau :");
  for (const ip of adressesLocales) console.log(`  http://${ip}:${portSite}`);
});

http2.createServer(handler).listen(GRPC_PORT, HOST);

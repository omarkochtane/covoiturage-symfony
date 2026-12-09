# Covoiturage — Symfony 4.4 + chat gRPC

> Site de covoiturage en Symfony (MVC) : inscription/connexion, voitures, trajets, réservations (acceptation par le conducteur) et discussion en temps réel passager ↔ conducteur via un serveur **gRPC-Web en Node.js** (`chat-server/`).

## Technologies

- PHP 7.4 / Symfony 4.4 (Doctrine, Twig, Security, Form, Validator)
- MySQL (base `covoiturage_sf`)
- Node.js + gRPC-Web / Connect (`@connectrpc/connect`, `@bufbuild/protobuf`)
- Protocol Buffers (`chat-server/proto/chat.proto`)
- WAMP (Windows)

## Installation

```bash
composer install
copy .env.example .env                       # renseigner DATABASE_URL, APP_SECRET, MAILER_DSN, CHAT_SECRET, CHAT_URL
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
php bin/console doctrine:fixtures:load       # comptes de démonstration (voir src/DataFixtures)

cd chat-server
npm install
copy .env.example .env                       # renseigner DB_*, CHAT_SECRET (identique au site), ports
```
> Utiliser **PHP 7.4** (le PHP 7.3 de WAMP fait planter ce projet). `CHAT_SECRET` doit être identique côté Symfony et côté `chat-server`.

## Lancement

```bash
# Terminal 1 — le site Symfony
php bin/console server:run 0.0.0.0:8000

# Terminal 2 — le serveur de chat gRPC
cd chat-server
npm start
```
Ouvrir <http://127.0.0.1:8000>. La discussion n'est disponible que si la réservation est **acceptée**.

## Notes

- Le chat est facultatif : sans lui, le reste du site fonctionne.
- Les photos téléversées (`public/uploads/`) ne sont pas versionnées.
- La section animée « Comment ça marche » utilisait un composant tiers ThreeUI (threeui.com) : il n'est pas inclus dans ce dépôt (licence tierce).

## Auteur

**Omar Kochtane** — ISET Kélibia

# Changelog

Format : [Keep a Changelog](https://keepachangelog.com), versions [SemVer](https://semver.org).

## [Unreleased]

## [1.1.0] - 2026-12-18

### Added

- Page serveur repensée : onglets (vue d'ensemble, services et disques, moniteurs, réglages), menu d'actions, métriques « en direct », graphiques par métrique (CPU, RAM, charge, disque) avec survol synchronisé, seuils d'alerte et périodes 1 h à 30 j rafraîchies automatiquement.
- Moniteurs liés à un serveur : recherche, filtres par type, sélection multiple et liaison en une fois ; liste filtrable avec les pannes en premier.
- Serveurs : le dashboard et la liste des serveurs reprennent l'affichage du wallboard (CPU/RAM/charge avec seuils et pics, jauge disque, services en panne, statut unifié) via un composant partagé.
- Wallboards : bouton « Rafraîchir les écrans » (recharge les écrans ouverts) et « Afficher l'URL » (jeton conservé chiffré).
- Recherche globale (⌘K / Ctrl K) : moniteurs, serveurs, incidents, groupes, canaux et pages, avec actions rapides (acquitter, clore, pause, snooze, archiver) selon le rôle.

## [1.0.0] - 2026-12-17

### Added

- Parcours « Add a monitor » (site, serveur, autre) et installation serveur en une ligne.
- Groupes imbriqués (couleur, disposition liste/cartes/compact, repliage) à la place des clients.
- Renouvellements automatiques (domaine via RDAP, certificat SSL).
- Import Uptime Kuma, adaptateurs de notification, interface en anglais et français.
- Vérification quotidienne des releases GitHub, bannière de mise à jour, `scripts/update.sh` et `php artisan nocline:update`.
- Archivage d'un serveur (historique conservé, plus d'alertes, restauration en un clic).
- Page incident : chronologie, notes, clôture manuelle, cause et conséquences ; statistiques 30 jours (délais de prise en charge et de résolution).
- Dépendances entre checks : alertes des conséquences regroupées sous la cause (dépendance implicite au serveur).
- Options HTTP avancées : méthode, en-têtes, corps, redirections, TLS, code attendu, mot-clé absent, champ JSON, authentification chiffrée.
- Canaux ntfy, Gotify, Telegram, Microsoft Teams et notifications téléphone/navigateur (PWA installable + Web Push, dépendance `minishlink/web-push`).
- Agent : services systemd, conteneurs Docker, toutes les partitions, swap, iowait, débit réseau et top processus lors des pics ; un check par service/conteneur.
- Wallboard : options par écran (sections, densité, focus sur les problèmes, son), pagination des sites, rétablissements récents, conséquences regroupées, tuiles serveur temps réel.
- Rafraîchissement automatique des fiches serveur et check et de la liste des sondes.

### Changed

- Les clients sont remplacés par des groupes (migration automatique : chaque client devient un groupe).

### Fixed

- Un serveur supprimé laissait ses checks internes actifs : le wallboard l'affichait « down » indéfiniment (nettoyage par migration).
- Les secrets des canaux (jetons, URL de webhook) sont masqués dans les erreurs d'envoi enregistrées.
- Les options de configuration d'un check vidées à l'édition sont bien supprimées.

## [0.2.1] - 2026-11-26

### Added

- Notification preferences on the Alertes page (admin): incidents and renewals (`app_settings`).
- Server software stack from the agent (`host_meta.stack`, UI chips on hosts and dashboard).

### Fixed

- Dashboard « Sites web » sort order (issues and maintenance surfaced first).

### Removed

- Agent auto-migration and PHP fallbacks for the pre-Nocline product name (paths, env vars, install markers).

## [0.2.0] - 2025-11-25

### Changed

- **Rebrand:** product renamed **Nocline** (docs, `nocline:*` Artisan commands, `NOCLINE_*` env vars, `nocline-agent` binaries, repo `mchev/nocline`).
- Agents self-migrate on first **0.2.0** start: `/usr/local/bin/nocline-agent`, `/etc/nocline-agent/`, `nocline-agent.service`.

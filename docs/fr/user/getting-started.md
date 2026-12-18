# Votre première heure avec Nocline

Après l’[installation](installation), suivez ce parcours une fois — il reprend le vocabulaire de l’interface.

## 1. Connexion

Compte administrateur créé dans `/setup`. **Pas d’inscription publique** — voir [comptes et rôles](utilisateurs).

## 2. Ajouter une surveillance

**Add a monitor** (tableau de bord ou menu) :

| Vous avez…       | Choix…                              | Résultat                            |
| ---------------- | ----------------------------------- | ----------------------------------- |
| Un site web      | **A website**                       | HTTP + suivi domaine / SSL          |
| Un serveur Linux | **A server**                        | Ligne d’installation agent à coller |
| Une tâche cron   | **Something else → Scheduled task** | URL secrète de heartbeat            |
| Mail, DNS, port… | **Something else**                  | Type adapté                         |

Détails : [Surveiller](surveiller).

## 3. Activer les alertes

Menu **Alertes** (admin) → au moins un canal (e-mail, Slack…) + **test**. En cas de panne : [incidents](checks-incidents-alertes).

## 4. Options utiles

- **Wallboard** TV → [Sondes et wallboard](sondes-wallboard)
- **Page de statut** client → [Maintenance et statut](maintenance-statut)
- **Uptime Kuma** → [Migration](/fr/migration-kuma)

## Recherche et actions rapides

Appuyez sur **⌘K** (Mac) ou **Ctrl K** — ou cliquez sur **Rechercher** dans le menu — depuis n'importe quelle page. Sans rien taper, vous voyez les incidents ouverts et les pages principales. Tapez pour trouver des moniteurs (nom ou adresse), serveurs, incidents (titre ou dernière erreur), groupes et canaux d'alerte (admins et techs) ; accents et casse n'ont pas d'importance.

**↑ ↓** pour se déplacer, **Entrée** pour ouvrir. Sur un résultat, **Tab** parcourt ses **actions rapides**, proposées seulement si votre rôle le permet : acquitter ou clore un incident, mettre un moniteur en pause / le reprendre ou reporter ses alertes de 4 heures, archiver ou restaurer un serveur. Clore un incident et archiver un serveur demandent confirmation.

## Processus en arrière-plan

Checks, SSL, renouvellements et rollups nécessitent un **worker** et le **scheduler** (inclus dans Docker). → [Déploiement hub](../deploy/hub).

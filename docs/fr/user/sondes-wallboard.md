# Sondes et wallboard

## Sondes

Une sonde est le même binaire `nocline-agent` avec `role: probe`. Elle exécute les checks depuis un autre point du réseau (ex. un VPS externe) : http, tcp, dns et icmp (icmp nécessite `CAP_NET_RAW` : `setcap cap_net_raw+ep` ou `cap_add: NET_RAW` sous Docker). Le hub ne fait jamais d'ICMP lui-même.

1. Menu **Sondes** (admin) > nom + rôle (`primary` : même réseau que le hub, `external` : vue Internet) > _Ajouter_.
2. Sur la machine : `nocline-agent enroll --hub https://votre-hub --token <jeton prb_…>`, puis lancez `nocline-agent`.
3. Dans un check, choisissez **Exécution : sondes** (obligatoire pour icmp/dns) et un **quorum** :
    - _majorité_ (défaut) : down si plus de la moitié des sondes voient une panne ;
    - _une seule_ : down dès qu'une sonde voit une panne (détection rapide) ;
    - _toutes_ : down seulement si toutes les sondes voient une panne.

Seules les sondes actives, ayant répondu récemment, comptent dans le quorum. Chaque sonde ne garde que son dernier résultat par check ; l'historique reste « état + événements ».

## Wallboard

Menu **Wallboards** (admin) : créer un écran (optionnellement limité à un groupe, sous-groupes compris). L'URL `…/wallboard/wb_…` est affichée à la création — conservez-la ; elle sert de secret. Un admin peut la ré-afficher avec **Afficher l'URL** (le jeton est stocké chiffré ; les wallboards créés avant la 1.1 demandent une fois **Nouvelle URL**). **Nouvelle URL** régénère le jeton ; l'ancien lien cesse de fonctionner tout de suite. **Rafraîchir les écrans** (admin ou tech) recharge chaque écran qui affiche le wallboard en ~10 secondes — pratique après un changement de mise en page ou d'options. **Révoquer** = supprimer l'écran. Ouvrez l'URL en plein écran sur la TV ou Raspberry : aucune connexion n'est nécessaire (navigateur Chromium récent conseillé pour le kiosk).

Sur une borne tactile, masquez le curseur système (`unclutter -idle 0.01 -root`) et, si besoin, ajustez `--force-device-scale-factor` dans le lanceur Chromium.

- Rafraîchissement toutes les 10 s ; la page lit une API agrégée mise en cache 10 s (`/api/wallboard/<jeton>`). Après un déploiement (nouveau build front ou bump `VERSION`), l'API expose `hub_revision` : si elle change, l'écran se **recharge tout seul** (kiosk inclus). Optionnel : `NOCLINE_DEPLOY_REVISION` dans `.env` pour forcer la valeur au déploiement.
- Si plus aucune donnée n'arrive pendant 90 s, un bandeau **« Données périmées »** s'affiche et les dernières valeurs restent visibles.
- Contenu : bandeau **TOUT VA BIEN / ATTENTION** (pulsation si problème), **liste des noms en panne** en gros quand il y a une alerte, grille de tuiles **sites** (jusqu’à ~60, favicon inclus) et bande **serveurs** en bas — typo et colonnes adaptées à la taille de l’écran (10″ → TV). Les icônes de sites sont servies via l’URL du wallboard (`/wallboard/<jeton>/favicon/<id>`), pas via la console connectée.
- Les pannes expliquées par une autre (sites derrière un serveur en panne) ne sont pas répétées dans le bandeau : elles apparaissent en **+N impactés** à côté de la cause.
- Les tuiles serveur affichent en direct CPU (avec pics), RAM, charge et disque, l'ancienneté du dernier envoi, et les services ou conteneurs en panne.
- Quand les sites ne tiennent pas à l'écran, la liste défile page par page toutes les 8 secondes. Les rétablissements des 30 dernières minutes s'affichent en bas (« Rétabli … il y a 3 min »).

**Options d'affichage** (par écran, page Wallboards) : afficher les sites et/ou les serveurs, **densité** (automatique, ou compacte pour en voir plus), **focus sur les problèmes** (tant que quelque chose ne va pas, tout ce qui va bien est masqué et compté) et **son à chaque nouvel incident** (cliquez une fois sur l'écran pour autoriser le son — sinon les navigateurs le bloquent).

Pour de meilleures performances en production, utilisez Redis comme cache (`CACHE_STORE=redis`).

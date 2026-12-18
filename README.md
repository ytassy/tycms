<p align="center">
  <img src="src/public/assets_core_vdev/plg_core/images/logo_tycms_1.webp" alt="TyCMS" width="360">
</p>

# TyCMS

**Un CMS PHP léger, conçu pour les hébergements mutualisés.**

Pages et composants, espaces et langues, extensions, formulaires, automatisation,
notifications et mises à jour signées : TyCMS couvre l'essentiel d'un site
éditorial sans imposer un serveur dédié ni une chaîne de build en production.

![PHP](https://img.shields.io/badge/PHP-8.4%20%C3%A0%208.5-777BB4)
![Licence](https://img.shields.io/badge/licence-MIT-green)
![Statut](https://img.shields.io/badge/statut-d%C3%A9veloppement%20actif-orange)

[Site officiel](https://www.tycms.fr/) · [Documentation de développement](Docs/README.md) · [Politique de sécurité](SECURITY.md)

> **Statut : développement actif, version 1.1.x.** Le site officiel est en
> construction. Les guides de `Docs/` décrivent le code actuel et ses contrats ;
> une limite documentée n'est pas une fonctionnalité livrée.

## Positionnement

TyCMS est un CMS plus petit que WordPress ou Joomla, écrit en PHP 8.4 et pensé
d'abord pour tourner sur un hébergement mutualisé : Apache, PHP et MariaDB,
sans Composer, Node ni conteneur en production.

- **Sécurité par défaut** : chaque action passe par un workflow qui vérifie le
  Space réel de la ressource et les permissions ; API protégées par CSRF, SQL
  paramétré, HTML éditorial purifié et mises à jour signées.
- **Extensions vérifiées** : les extensions Core et tierces passent par une API
  dédiée et un catalogue signé, plutôt que par un écosystème ouvert.
- **ZIP autonome** : la release embarque ses dépendances PHP et ses assets
  compilés. Aucune compilation n'est nécessaire sur l'hébergement.

Limites assumées : les migrations ne sont pas automatiquement réversibles
(sauvegarder avant une mise à jour), l'assistant de configuration n'existe pas
encore, et le projet est mené par une seule personne.

## Fonctionnalités

- **Pages et composants** : éditeur visuel, composants Core (texte, images,
  onglets, accordéons, vidéos, Mermaid), historique des versions et canevas
  interactif. Voir le [guide de l'éditeur](Docs/PAGE_EDITOR.md).
- **Espaces, langues et permissions** : plusieurs Spaces (Espaces) sur une installation.
  Un Espace correspond à un site avec son domaine ou un sous-site. Plusieurs
  langues par Space, rôles et ACL contrôlés côté serveur. Voir
  [Rôles](Docs/ROLES.md) et [Langues](Docs/LANGUAGES.md).
- **Extensions** : plugins, modules et templates avec API Core, frontends Vue
  indépendants et catalogue signé. Voir [Extensions](Docs/EXTENSIONS.md).
- **Formulaires** : éditeur par pages et sections, conditions, réponses,
  captcha de preuve de travail sans service externe. Voir
  [Formulaires](Docs/FORMS.md).
- **Automatisation et file de jobs** : scénarios, déclencheurs, actions Core et
  traitements différés. Voir [File de jobs](Docs/JOBS.md).
- **Notifications** : journal d'événements, préférences par compte et canaux
  e-mail, Telegram, Slack, Discord, ntfy et webhook. Voir
  [Notifications](Docs/NOTIFICATIONS.md).
- **Comptes et double authentification** : TOTP, SMS, code e-mail, Telegram et
  codes de secours, page `/mfa`, validation d'adresse et réauthentification des
  actions sensibles. Voir [Double authentification](Docs/MFA.md).
- **Dataviz** : datasets SQL en lecture seule, graphiques ECharts et tableaux
  de bord publiables dans une page. Voir [Dataviz](Docs/DATAVIZ.md).
- **LMS** : cours, topics, leçons, progression et fiches publiques. Voir le
  [chantier LMS](Docs/IA/CurrentWorks/LMS.md).
- **Mises à jour signées** : archive vérifiée par signature Ed25519, préparée
  puis activée depuis l'administration. Voir
  [Consultation des mises à jour](Docs/SYSTEM_UPDATES.md).

## Prérequis

| | Production | Développement |
| --- | --- | --- |
| PHP | 8.4.1 à 8.5.x avec `mysqli`, `openssl`, `curl`, `sodium`, `zip`, `fileinfo` et `mbstring` | fourni par Docker |
| Base | MariaDB, pilote `mysqli` | MariaDB 11.4 |
| Serveur web | Apache avec `mod_rewrite` et `mod_headers`, HTTPS | Apache fourni |
| Autres | CRON, écriture dans `var/`, `logs/`, `tmp/`, `public/medias/` et `extensions/` | Docker Engine et Compose v2, sous Linux |

La racine HTTP doit pointer sur `public/`. Les règles de réécriture fournies
sont celles d'Apache ; un autre serveur web demanderait une adaptation.

## Installation

### Sur un hébergement mutualisé

Le projet est présenté sur <https://www.tycms.fr> (site en construction).
L'archive de release est publiée dans le catalogue signé :
<https://update.tycms.fr/index.php?action=releases>. Télécharger la version
publiée qui y figure, par exemple :

```bash
curl -fLO 'https://update.tycms.fr/index.php?action=package&version=1.1.22'
```

Adapter le numéro de version à celui du catalogue. L'archive se déploie telle
quelle ; il ne faut pas cloner le dépôt Git en production.

```text
tycms-1_1_22/
├── public/          # seule racine HTTP
├── releases/        # code de la release active
├── extensions/      # extensions installées
├── var/             # état local et données
├── logs/  tmp/      # journaux et fichiers temporaires
└── updater/         # moteur de mise à jour, hors racine HTTP
```

1. **Déployer l'archive** et faire pointer le domaine sur `public/`. Si
   l'hébergeur impose une racine web fixe, vérifier qu'elle peut viser ce
   sous-dossier : le site ne fonctionne pas si `public/` n'est pas la racine.

2. **Créer la configuration** à partir de l'exemple livré, après avoir préparé
   une base et un compte SQL dédiés. Renseigner la connexion SQL, un secret
   long et aléatoire, les jetons du CRON et du worker, puis les identifiants
   du premier administrateur :

   ```bash
   cp releases/v1_1_22/configuration.sample.php releases/v1_1_22/configuration.php
   ```

   Ne pas conserver les valeurs d'exemple : en production, le démarrage refuse
   un secret ou des identifiants hérités du modèle. Le fichier
   [`configuration.sample.php`](src/releases/vdev/configuration.sample.php)
   documente toutes les options.

3. **Ouvrir le site.** Sur une base vide, les migrations s'exécutent au premier
   démarrage et créent le premier compte super administrateur (ROOT). Se
   connecter avec ces identifiants (que vous avez saisis dans configuration.php) ; 
   l'administration est servie sur `/administrator`.

4. **Installer les deux tâches CRON**, appelées chaque minute (ou le plus régulièrement possible) avec leurs jetons
   respectifs (que vous avez saisis dans configuration.php) :

   ```cron
   * * * * * curl -fsS 'https://exemple.fr/cron?cron_token=<jeton>' >/dev/null
   * * * * * curl -fsS 'https://exemple.fr/queue-worker?job_worker_token=<jeton>' >/dev/null
   ```

   Le premier exécute les traitements récurrents, le second draine la file de
   jobs. Les contrats sont décrits dans [CRON](Docs/CRON.md) et
   [File de jobs](Docs/JOBS.md).

Une fois le site en ligne, les mises à jour se font depuis l'administration,
onglet Système → Mises à jour. Ne jamais remplacer `public/index.php`,
`public/.htaccess` ni `var/` par ceux d'une archive : ils portent l'état de
l'installation.

### En développement

Aucune installation locale de PHP, Composer, Node ou npm n'est nécessaire.
Le premier lancement télécharge les images et les dépendances.

```bash
./docker/dev/start.sh
```

| Service | Adresse |
| --- | --- |
| Site | <http://localhost:8088> |
| Administration | <http://localhost:8088/administrator> |
| phpMyAdmin | <http://localhost:8081> |
| Adminer | <http://localhost:8082> |
| Mailpit | <http://localhost:8025> |
| Vite (mode dev) | <http://localhost:3000/assets_core_vdev/plg_core/> |

```bash
./docker/dev/stop.sh
```

Le détail des volumes, des comptes SQL, de la sélection d'une extension en HMR
et des builds frontend est dans le
[guide de l'environnement Docker](docker/dev/README.md).

## Tests

```bash
# Tests unitaires PHP, sans base de données
./docker/dev/php.sh releases/vdev/vendor/bin/phpunit \
  --configuration releases/vdev/phpunit.xml --testsuite unit

# Tests Node du frontend
./docker/dev/npm.sh run test:language
```

Les tests d'intégration demandent une base dédiée : suivre
[`src/tests/Integration/README.md`](src/tests/Integration/README.md). Les
commandes et les garde-fous sont récapitulés dans
[Vérification](Docs/IA/VERIFICATION.md).

## Documentation

Les guides de `Docs/` sont la source de vérité des contrats techniques.
L'[index complet](Docs/README.md) permet de trouver le bon document par sujet.

| Sujet | Document |
| --- | --- |
| Index des guides | [Docs/README.md](Docs/README.md) |
| Architecture, requêtes, transactions, sécurité | [ARCHITECTURE.md](Docs/ARCHITECTURE.md) |
| Frontend Vue, modales et composants communs | [FRONTEND.md](Docs/FRONTEND.md) |
| Contrôleurs, routes et réponses | [CONTROLLERS.md](Docs/CONTROLLERS.md) |
| Extensions et build ESM | [EXTENSIONS.md](Docs/EXTENSIONS.md) |
| Environnement local | [docker/dev/README.md](docker/dev/README.md) |
| Fabrication des paquets | [build/README.md](build/README.md), [build_extensions/README.md](build_extensions/README.md) |
| CI et publication | [cicd/README.md](cicd/README.md) |
| État des fonctionnalités et limites | [ETAT_DU_PROJET.md](Docs/IA/ETAT_DU_PROJET.md) |
| Notes de version | [version.md](version.md) |
| Version et compatibilités | [version.json](version.json) |

## Structure du dépôt

| Dossier | Rôle |
| --- | --- |
| `src/public` | Unique racine HTTP en développement : `index.php`, `.htaccess` et assets publiés. |
| `src/releases/vdev` | Release de développement : framework, extensions Core et configuration locale. |
| `src/extensions` | Plugins, modules et templates installés. |
| `src/ria` | Frontend Vue 3, stores Pinia et styles. |
| `Docs` | Documentation de référence. |
| `docker/dev` | Environnement local Apache, PHP, MariaDB, Mailpit et Vite. |
| `build`, `build_extensions` | Fabrication du ZIP système et des ZIP d'extension. |
| `cicd`, `update_server` | Workflows GitHub Actions et serveur de distribution. |

## Contribuer

Les développements partent d'une branche `dev_X_Y` et rejoignent `prod_X_Y`
après validation. Les contrôles GitHub Actions s'exécutent sur les branches
`dev_*` : tests unitaires PHP, tests du serveur de distribution et tests Node.
Un push sur `prod_*` fabrique la release et la propose au serveur de
distribution, où elle reste en attente d'approbation.

- Ouvrir un ticket avec le [modèle prévu](.github/ISSUE_TEMPLATE/tache.yml)
  pour une correction ou une fonctionnalité.
- Lire [`AGENTS.md`](AGENTS.md) avant une contribution assistée par un agent :
  il fixe le périmètre, les conventions et les vérifications attendues.
- Une évolution met à jour le guide concerné et, si l'utilisateur final est
  concerné, les notes de [`version.md`](version.md).

Le projet est maintenu par une seule personne : les délais de réponse sont
indicatifs.

## Sécurité

**Ne pas ouvrir de ticket public pour une faille de sécurité.** Utiliser
l'[avis privé GitHub](https://github.com/ytassy/tycms/security/advisories/new)
ou la [page du projet](https://www.tycms.fr/security). La politique complète,
les versions prises en charge et les délais sont dans
[`SECURITY.md`](SECURITY.md).

## Licence

TyCMS est distribué sous [licence MIT](LICENSE). Copyright (c) 2026 Yann TASSY.

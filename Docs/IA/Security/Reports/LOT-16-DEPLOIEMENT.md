# Lot 16 — Configuration et préparation du déploiement

Passage de détection statique sur la révision
`b7ab724928e27b4b44a51114c8a82fab956c01e2`. Depuis `d351d3a`, les
changements se limitent au dossier d'audit. Les réglages
privés et l'installation hébergée restent à vérifier avec Yann.

| Fiche | Observation | Condition à vérifier |
| --- | --- | --- |
| [SEC-087](../Findings/UnderReview/SEC-087.md) | La création automatique du premier compte ROOT peut reprendre les identifiants fixes livrés en exemple. | Base neuve et identifiants hérités à l'installation. |
| [SEC-088](../Findings/UnderReview/SEC-088.md) | Un secret versionné et accepté par défaut alimente le chiffrement et la signature de jetons. | Installation ayant conservé cette valeur et usages concernés. |
| [SEC-089](../Findings/UnderReview/SEC-089.md) | Le cookie `Secure` et le contrôle d'origine de l'Updater utilisent le contexte HTTPS que reçoit PHP. | Terminaison TLS, transmission du schéma et conservation de l'autorité publique. |

## Configuration et séparation des environnements

| Surface | Contrat observé dans le dépôt |
| --- | --- |
| Initialisation | `dev`, `debug`, `RESET_DATABASE` et `display_errors` valent `false`. `log_errors` vaut `true`. Le bootstrap applique le réglage PHP après chargement de la configuration. Les premières erreurs restent régies par l'hébergement. La branche de configuration absente affiche le chemin absolu attendu et quitte sans code HTTP d'erreur explicite. |
| Fonctions facultatives | Tracking et DataViz se chargent par défaut. La collecte Tracking dépend du réglage par Space. DataViz enregistre un composant de dashboard, alors que le commentaire de la configuration d'exemple indique encore qu'aucun écran n'est livré. Les jetons CRON, worker et éditeur SQL DataViz sont initialement vides. TyCatalog omis suit `dev`. |
| Développement | Le Compose de développement publie Apache, MariaDB, Adminer, phpMyAdmin, Mailpit et les profils Vite sur l'adresse `DOCKER_HOST_IP`. L'exemple fixe cette adresse à `127.0.0.1` et désactive la connexion root automatique d'Adminer et phpMyAdmin. Le guide décrit le risque si l'adresse est élargie. Les modes PHP avec affichage d'erreurs et sans cookie sécurisé de cet environnement restent réservés au développement. |
| Fabrication | `docker/build` fournit PHP CLI, Node et Composer avec des images de base figées par empreinte. Le build lit les fichiers suivis dans l'arbre de travail et n'inclut ni la configuration locale ni l'extension Test. Le ZIP embarque le bootstrap public et son `.htaccess`, les releases, les assets recompilés et l'état initial. Composer utilise le verrou, exclut les dépendances de développement et contrôle les exigences de plateforme. Les métadonnées fixent PHP à `>= 8.4.1` et `< 8.6.0` pour ce build. |
| ACL des extensions | ROOT reste le défaut de la configuration des extensions. La migration Core `1.1.21` retire l'ancienne permission `plg_core__EXTENSION_EDIT` sans attribuer ROOT. L'état de la migration et l'accès effectif des rôles sur la base de production restent à établir. |

[Configuration de base](../../../../src/releases/vdev/configuration.base.php) · [Exemple](../../../../src/releases/vdev/configuration.sample.php) · [Bootstrap de release](../../../../src/releases/vdev/index.php) · [DataViz](../../../../src/releases/vdev/core_extensions/DataViz/Plugin.php) · [Guide Docker DEV](../../../../docker/dev/README.md) · [Image de build](../../../../docker/build/Dockerfile) · [Fabrication](../../../../build/README.md) · [ACL au lot 04](LOT-04.md#configuration-des-extensions)

## Frontière HTTP et stockage

- La racine HTTP attendue est `public/`. Le bootstrap valide l'identifiant
  de release et confine le point d'entrée après résolution du chemin réel.
  La configuration, les releases, les extensions installées, le moteur
  autonome, les journaux, les fichiers temporaires et l'état sous `var/`
  sont privés par disposition des dossiers. Cette protection dépend du
  DocumentRoot et des éventuels alias et liens du serveur.
- Le `.htaccess` public désactive l'indexation. Le refus des accès PHP directs
  hors points d'entrée et le routage dépendent de `mod_rewrite`. Les en-têtes
  `nosniff` et la CSP appliquée aux SVG statiques dépendent de `mod_headers`.
  La conservation des règles des polices dans le ZIP reste suivie par
  SEC-064. L'application des en-têtes aux téléchargements dynamiques reste
  suivie par DOC-003.
- Les cookies de session SQL utilisent le HTTPS vu par Core pour `Secure`,
  avec `HttpOnly` et `SameSite=Lax`. La session PHP reçoit `cookie_secure=true`
  dans la configuration de base, avec possibilité de surcharge locale.
  L'Updater suit SEC-089. La confiance proxy du Core et la provenance de
  l'en-tête Cloudflare de Tracking suivent SEC-010 et SEC-075.
- Le réglage SQL livré vise `127.0.0.1`. Le chiffrement et la vérification
  du certificat sont deux options distinctes. Les branches mysqli du Core
  et PDO de l'Updater les lisent pour leurs connexions. Une base distante
  exige de qualifier le transport et la vérification d'identité sur les
  deux chemins.

[Bootstrap public](../../../../src/public/index.php) · [Règles Apache](../../../../src/public/.htaccess) · [Session SQL](../../../../src/releases/vdev/framework/Session/DatabaseSession.php) · [SQL Core](../../../../src/releases/vdev/framework/DB/Database.php) · [SQL Updater](../../../../src/updater/DatabaseConnection.php) · [DOC-003](LOT-03.md#écarts-documentaires-et-surfaces-autonomes) · [SEC-010](../Findings/UnderReview/SEC-010.md) · [SEC-064](../Findings/UnderReview/SEC-064.md) · [SEC-075](../Findings/UnderReview/SEC-075.md)

## Vérifications d'hébergement à faire avec Yann

| Sujet | Éléments à vérifier sans partager de valeurs sensibles |
| --- | --- |
| HTTP, TLS et proxy | DocumentRoot `public/`, absence d'alias vers les dossiers privés, modules et `AllowOverride`, absence d'exécution dans les dossiers de stockage public, HTTPS et HSTS, filtrage des en-têtes et accès direct à l'origine. Vérifier les cookies et les exemptions de cache des réponses authentifiées et de l'Updater. |
| Accès et configuration | Versions PHP/SQL effectives, `dev`, `debug`, `RESET_DATABASE` et affichage des erreurs désactivés côté production. Outils DEV absents. Premier compte administrateur et accès SSH/ROOT sous contrôle, secret d'installation remplacé, configuration privée et migration des droits d'extension appliquée. |
| Écritures et SQL | Droits des identités PHP/HTTP, dossiers de données et de code, compte SQL limité à la base et privilèges requis pour les migrations. Si SQL est distant, vérifier que les deux connexions valident l'identité du serveur. |
| Sauvegardes et suivi | Sauvegarde externe protégée et restauration éprouvée en environnement isolé. Supervision, rétention et accès aux journaux. Examiner le masquage du chemin du lien Updater dans les journaux d'accès du frontal et du proxy. Le lien désigne l'opération tant qu'elle reste active. |

## Vérifications effectuées et limites

Lecture des sources, des guides et des assertions existantes sur la
configuration, les erreurs PHP, les ACL et la sélection du build. Révision,
liens et diff documentaire contrôlés. Aucun test applicatif, build,
démarrage de conteneur ou accès à l'hébergement. Le passage local du lot
est terminé. Les fiches restent à confirmer et la vérification d'hébergement
reste ouverte. Le lot 17 reprend les constats et les rapproche de la révision
actuelle en vue du bilan local.
[Vérification](../../VERIFICATION.md) · [Lot 17](../PLAN.md#17--revue-croisée-et-bilan)

# Redirections d’URL

TyCMS dispose d’un système générique de redirections internes, par Space. Il
sert notamment à préserver les anciennes URL lors d’une migration ou d’un
changement de structure de site.

Ce contrat est indépendant d’une extension métier. LMS n’ajoute aucune
redirection codée en dur : son outil d’import écrit dans cette table.

## Résolution

Une route active reste prioritaire. Lorsque le routeur ne trouve aucune route,
`Application` appelle le hook `onRouteNotFound()` des extensions. La première
extension qui retourne une `Response` fournit la réponse ; sans réponse, la 404
normale est rendue. Core utilise ce hook pour les redirections.

Une redirection s’applique uniquement :

- à une requête `GET` ou `HEAD` ;
- dont l’en-tête `Accept` demande explicitement du HTML ;
- dans le Space courant.

La source est comparée **exactement** au chemin demandé, query comprise. Une
route existante ne peut donc pas être masquée par une redirection.

Le serveur ne suit jamais plusieurs redirections dans la même requête : il
renvoie une seule réponse 301 ou 302. Le navigateur peut ensuite suivre la
destination, mais TyCMS ne boucle pas lui-même.

## Table `redirects`

| Colonne | Rôle |
| --- | --- |
| `id` | Identifiant. |
| `space_id` | Space de la redirection, clé étrangère vers `spaces`. |
| `source_path` | Chemin source, query comprise. |
| `source_hash` | SHA-256 de `source_path`, pour l’unicité indexable. |
| `target_path` | Destination interne. |
| `status_code` | 301 permanent ou 302 temporaire. |
| `active` | Redirection utilisable ou non. |
| `hits` | Compteur de résolutions. |
| `last_hit_at` | Dernier hit, informatif. |
| `created_by`, `created`, `modified_by`, `modified` | Traçabilité. |

Un même Space ne peut pas avoir deux fois la même source. La source et la
destination sont bornées à 1 024 caractères.

## Validation

Une source doit :

- commencer par `/` ;
- ne pas être protocol-relative (`//…`) ;
- ne contenir ni fragment `#`, ni backslash, ni caractère de contrôle ou
  espace ;
- rester une URL interne : aucun schéma, hôte ou port.

Une destination doit :

- être une URL interne commençant par `/` ;
- ne pas être protocol-relative ;
- ne contenir aucun segment `.` ou `..`, même encodé ;
- ne contenir aucun caractère de contrôle, backslash ou CRLF.

Ces contrôles empêchent une redirection ouverte. Une destination peut contenir
une query et un fragment.

Le code est limité à 301 ou 302. La source et la destination doivent être
différentes.

## Administration

L’onglet **Redirections** de l’écran **Système** liste les redirections du Space
courant, avec les hits et la dernière utilisation. Il permet d’en créer, d’en
modifier et d’en supprimer. L’écran Système est réservé à ROOT ; la permission
`REDIRECT_MANAGE` protège l’API et pourra servir à une vue déléguée.

L’accès utilise la permission `plg_core__REDIRECT_MANAGE`, accordée à ROOT par
migration et délégable par rôle. Le Space vient de la session ; une redirection
d’un autre Space n’est ni lisible ni modifiable par identifiant. L’API
d’administration applique le CSRF commun et le WF vérifie la permission sur le
Space réel.

L’écran n’écrit aucune redirection automatique : c’est un outil de saisie et de
correction. L’outil d’import LMS peut alimenter la table avant l’ouverture de
l’écran.

## Journalisation et limites

- Aucun hit n’est journalisé un par un : seuls les compteurs sont mis à jour.
- Une erreur de lecture de la table ne transforme pas une 404 en 500 ; le
  détail n’est journalisé qu’en développement.
- Les codes `REDIRECT_LOOKUP_FAILED`, `REDIRECT_HIT_FAILED` et
  `REDIRECT_INVALID_TARGET` sont réservés aux diagnostics techniques. Une
  destination invalide en base est ignorée et la 404 reste normale.
- Les motifs, expressions régulières et redirections de domaine ne sont pas
  pris en charge : la source est évaluée exactement.
- L’ordre des paramètres de query compte. Un import doit produire la même
  chaîne que l’ancienne URL.
- Le système ne réécrit pas les liens internes et ne préfixe pas automatiquement
  une langue : la destination doit être l’URL TyCMS complète.
- Une redirection n’est pas mise en cache partagée par le serveur ; le
  navigateur peut conserver un 301.

## Importer des URL Joomla

L’outil d’import LMS génère les lignes à partir des chemins de menu et des URL
de composant connues. Il doit :

- produire une source par ancienne URL réellement publique ;
- viser l’URL TyCMS canonique, langue comprise ;
- ne pas viser un autre site ;
- signaler les URL qu’il ne sait pas résoudre au lieu de les rediriger au
  hasard ;
- rester idempotent : une nouvelle exécution met à jour la ligne au lieu d’en
  créer une seconde.

## Vérifications

- Validation des sources et destinations, y compris les refus d’URL externes,
  protocol-relative et segments parents encodés.
- Résolution d’une source exacte et non-résolution d’une source dont l’ordre
  de query diffère.
- Priorité d’une route active sur une redirection.
- Redirection limitée aux requêtes HTML GET/HEAD.
- Écriture et suppression contrôlées par `REDIRECT_MANAGE` et le Space courant.
- Migration sur une base de test et sur une copie de base existante.

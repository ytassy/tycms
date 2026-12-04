# Modèle de menace

## Objectifs et hypothèses

Préserver la confidentialité des comptes, secrets, configurations, données
non publiées et sauvegardes ; préserver l'intégrité des permissions, contenus,
scénarios, fichiers et releases ; maintenir la disponibilité et borner les coûts.

Décisions confirmées : médias/HLS lisibles par URL, administrateurs de Space
et auteurs de scénarios de confiance limitée, automatisation activée en production.
ROOT, opérateur d'hébergement et signataire des paquets sont des rôles de
confiance pour leurs opérations privilégiées ; leurs comptes/clefs peuvent être
compromis. Le code d'une extension PHP installée a les droits de l'application :
aucune isolation d'exécution par namespace n'est supposée.

Les données d'un compte rendu IA, d'un IdP, d'un webhook, d'une bibliothèque
distante et d'un fichier importé restent non fiables jusqu'à validation.
Un identifiant de Space, un rôle ou une permission transmis par Vue n'est
jamais une preuve d'autorisation.

## Actifs à protéger

| Actif | Propriété attendue | Particularité |
| --- | --- | --- |
| Comptes, mots de passe, sessions et liens SSO | Confidentialité, intégrité, révocation effective | Plusieurs sessions et deux stockages possibles. |
| ROOT, rôles/groupes et ACL d'objets | Délégation bornée et isolation des Spaces | Héritage descendant ; ROOT global fondé sur le Space 1. |
| Pages, brouillons et configurations | Lecture/écriture autorisées ; rendu sûr | Un auteur de contenu ne doit pas exécuter de script dans l'administration. |
| Scénarios, événements et résultats | Principal explicite, droits actuels et budgets | Publication et déclenchement sont deux opérations distinctes. |
| Formulaires, versions, réponses et bindings d'hôte | Confidentialité des réponses, intégrité des conditions/contexte et anti-rejeu | Un formulaire public ne rend pas ses réponses publiques ; une suppression ne réarme pas un jeton consommé. |
| Jetons de comptes de service et exécutions MCP | Identité, Space par défaut, droits actuels, expiration/révocation et sorties maîtrisées | Les autres Spaces restent accessibles selon les droits du compte ; l'identité Bearer reste distincte de la session du navigateur et des comptes Google. |
| Jobs, audiences et livraisons de notifications | Principal explicite, destinataires autorisés, effet borné et reprise sûre | Un traitement différé peut utiliser le compte système ROOT ; sa charge utile ne doit pas transporter de secrets. |
| Connexions personnelles, journal métier et corps SMTP | Propriétaire/Space autorisé, chiffrement et rétention | Le contenu d'un e-mail ou d'un run peut recopier une réponse de formulaire même sans stockage Form. |
| Secrets applicatifs, IA, SMTP, OAuth, webhook et cron | Non divulgation, usage limité et récupération | Le secret applicatif est aussi nécessaire pour relire certaines données chiffrées. |
| Médias/HLS | Intégrité de gestion, chemins et rendu sûrs | Confidentialité de lecture non demandée ; ne pas y déposer de secrets privés. |
| Logs, temporaires et backups | Confidentialité, intégrité, conservation bornée | Leur lecture peut donner accès à d'autres actifs si des secrets y sont copiés. |
| ZIP, signatures, configuration et release active | Authenticité, intégrité et activation cohérente | Une opération interrompue ne doit pas rendre la récupération impossible. |
| CPU, mémoire, disque, SQL et services payants | Disponibilité et coût bornés | Webhooks, regex, compilation, IA, SMTP et scénarios amplifient les appels. |

## Acteurs

| Acteur | Capacités de départ | Limite à préserver |
| --- | --- | --- |
| Visiteur anonyme | Requêtes web, inscription/récupération, lecture des ressources publiques | Aucun accès aux données privées ou à une action métier sans preuve prévue. |
| Membre connecté | Session valide et permissions limitées | Aucun accès à un autre compte, objet ou Space par changement d'ID. |
| Éditeur de contenu | HTML structuré, liens, fichiers et brouillons selon ses droits | Aucun script privilégié, fichier exécutable ni accès réseau arbitraire. |
| Administrateur de Space malveillant/compromis | Configuration, utilisateurs et délégations effectivement accordées | Aucun droit hors de son périmètre ni transfert indu de ROOT. |
| Auteur de scénario malveillant/compromis | Code du langage et publication selon ses permissions | Aucun contournement de WF, principal, capacités ou budgets. |
| Appelant webhook/cron/bouton | Charge utile et éventuellement un jeton valide/volé | Seules les opérations prévues par ce jeton ; pas d'accès global implicite. |
| Répondant d'un formulaire ou créateur de challenges PoW | Session invitée/connectée, jeton public et réponses manipulables | Ni données d'un autre hôte/Space, ni contexte forgé, ni rejeu après suppression, ni amplification illimitée. |
| Client MCP avec jeton valide/volé | Code de scénario et entrées JSON-RPC sous identité service | Aucune action hors des droits réels du compte, ni action exclue, ni droit hérité de la session HTTP ; Space du jeton utilisé par défaut. |
| Déclencheur anonyme du worker et producteur de jobs | Ping public, ou enfilement par un fournisseur installé | Le ping ne choisit pas le payload/principal ; les handlers contrôlent leurs données et leurs destinataires. |
| Utilisateur configurant ses notifications | Connexions personnelles et URL de livraison selon permissions | Aucun accès aux secrets d'un autre compte, SSRF, livraison à une audience indue ou dépassement des quotas. |
| Éditeur de catalogue/publicateur distant | Jeton de capacité par catalogue, ZIP/signature ou URL externe | Aucun autre catalogue ni publication/canal non autorisé ; le client ROOT vérifie le paquet avant installation PHP. |
| Fournisseur externe ou contenu IA hostile | Réponse HTTP/SMTP/OIDC, URL et contenu non fiables | Aucune autorisation dérivée de sa seule réponse, ni extraction de secrets locaux. |
| ROOT/opérateur/signataire compromis | Pouvoirs étendus propres à son rôle | Limiter fuites, exposition et propagation ; identifier sauvegarde et récupération. |
| Dépendance ou extension compromise | Code exécuté au build ou au runtime | Maîtriser provenance, paquet livré et installation ; une signature n'est pas un bac à sable. |

## Frontières principales

```mermaid
flowchart LR
    U[Visiteur ou navigateur] --> W[Serveur web et bootstrap]
    W --> R[Routeur et contrôles transverses]
    R --> C[Contrôleur]
    C --> F[WF et autorisation sur la ressource réelle]
    F --> D[Helpers, SQL et fichiers]
    D --> O[Réponse et rendu navigateur]
    X[Webhook, cron ou bouton] --> A[Authentification du déclencheur]
    A --> P[Principal et exécuteur du scénario]
    P --> F
    MC[Client MCP] --> T[Jeton de service et Space]
    T --> P
    U --> FM[Jeton de formulaire, session et PoW]
    FM --> F
    F --> EV[Événement et audience]
    EV --> J[Job et principal différé]
    Q[Worker secret ou ping public] --> J
    J --> F
    J --> N[Destinataire et canal privé ou externe]
    O --> TR[Rendu de scénario ou préparation Form]
    TR --> P
    D --> E[Services externes]
    B[Build et signature] --> S[Distribution et vérification]
    S --> I[Préparation ROOT puis updater autonome]
    I --> D
```

Le schéma exprime les frontières à vérifier, pas une garantie que chaque
chemin appelle effectivement un WF. Les routes historiques, helpers directs,
fichiers statiques et entrées autonomes sont détaillés dans [les entrées](ENTREES.md).

## Scénarios d'abus à éprouver

| ID | Scénario | Preuve de refus attendue | Lots |
| --- | --- | --- | --- |
| M-01 | Modifier l'ID d'une ressource ou son Space pour lire/écrire ailleurs. | Le serveur relit la ressource et refuse avant lecture protégée/écriture ; listes et aperçus compris. | 04, 08 |
| M-02 | Déléguer une permission non détenue, transmettre ROOT indirectement ou réutiliser un cache ACL périmé. | Refus des délégations indues, héritages et droits d'instance ; retrait appliqué selon le contrat. | 04, 12 |
| M-03 | Voler/fixer une session, modifier l'e-mail, lier une identité ou récupérer le compte. | Vérifications adaptées à l'action, jetons à usage prévu, blocage et révocation éprouvés dans les deux stockages. | 05, 06, 07 |
| M-04 | Déclencher une mutation depuis un autre site, un GET chargé automatiquement ou un callback rejoué. | Preuve d'intention/provenance vérifiée au serveur ; portée des exceptions démontrée. | 03, 06, 07 |
| M-05 | Introduire du HTML/SVG/CSS/Markdown ou une réponse IA qui s'exécute chez un administrateur. | Rendu inoffensif selon le contexte ; sandbox/postMessage/CSP et anciens formats inclus. | 09, 11 |
| M-06 | Téléverser un fichier actif, traverser un chemin ou exploiter un lien pour lire/écraser hors du dossier prévu. | Refus indépendant du navigateur, vérification du chemin réel et absence d'exécution par le serveur web. | 10, 14, 15 |
| M-07 | Faire contacter une IP interne ou exfiltrer des données via URL, DNS, redirection, fournisseur IA ou notification. | Requêtes réseau bornées et destinations autorisées ; secrets et droits séparés du contenu reçu. | 07, 11, 12 |
| M-08 | Publier un scénario puis provoquer une exécution sous un principal plus puissant, ou après retrait de droits. | Identité et Space explicites à chaque action, permission actuelle, aucun recours silencieux à ROOT/service privilégié. | 04, 12 |
| M-09 | Rejouer un webhook/bouton, appeler le cron sans secret ou exploiter son mode résultat. | Authentification, portée, déduplication et sorties maîtrisées ; transactions et effets externes examinés. | 03, 12, 13 |
| M-10 | Saturer regex, parseur, compilation, runs, stockage, e-mails ou appels IA. | Bornes aux couches utiles, quotas concurrents et refus précoce ; pas de test de charge en production. | 03, 08, 11, 12, 16 |
| M-11 | Récupérer un secret via erreur, log, cache, JSON de modèle ou backup public. | Absence de donnée sensible dans les sorties ; ACL et droits disque privés vérifiés. | 02, 13, 15, 16 |
| M-12 | Livrer un paquet altéré, substituer une clé/manifeste, extraire un ZIP sortant ou rejouer une version. | Authentification complète de la chaîne et validation de l'archive avant tout code ou copie sensible. | 02, 14, 15 |
| M-13 | Utiliser/rejouer un lien updater, sauter une étape ou interrompre une migration/restauration. | Secret révocable, CSRF autonome, états et verrous cohérents, récupération sur fixture isolée. | 13, 15 |
| M-14 | Exploiter un hôte/proxy non fiable, un mode DEV ou un outil de diagnostic exposé. | Contrat de confiance explicite et protections de déploiement ; aucune autorité accordée à un en-tête arbitraire. | 03, 16 |
| M-15 | Forger/rejouer une soumission, sa version, ses conditions, son hôte ou sa preuve PoW ; soumettre après suppression. | Claims/session contrôlés, données recalculées, consommation atomique et anti-rejeu persistant ; publication/migration concurrente examinée. | 03, 04, 08 |
| M-16 | Exécuter du code MCP avec un jeton révoqué, viser une ressource hors des droits du compte ou appeler une action exclue du catalogue. | Compte actif et droit courant vérifiés sur le Space réel, aucun cumul avec la session HTTP, budgets et traces sans secrets ; le Space du jeton est un défaut, pas un confinement. | 04, 05, 12, 13 |
| M-17 | Faire rejouer un job avec principal système, récupérer ses données ou livrer après retrait de droits. | Producteur/handler identifiés, type issu du registre, principal/Space explicites, droit/destinataire revalidé selon contrat, reprise idempotente et payload borné. | 04, 08, 12, 13 |
| M-18 | Élargir une audience, voler une connexion personnelle ou utiliser son URL pour contacter le réseau interne. | Audience bornée, filtre compte/Space, propriétaire et permission du canal, garde SSRF et secrets masqués ; fan-out/livraison inclus. | 04, 11, 12, 13 |
| M-19 | Exposer des données privées dans un HTML de scénario, des options de formulaire ou un corps SMTP consultable. | Effets autorisés du runner transitoire, principal auteur, projections publiques et purification ; ACL du détail SMTP et rétention. | 04, 09, 12, 13 |
| M-20 | Exploiter une URL iCal, une réponse compressée ou une récurrence massive ; substituer un paquet dans un catalogue. | Destinations publiques épinglées, taille/expansion bornées ; signatures, archive et capacité de publication vérifiées indépendamment. | 02, 10, 11, 14 |

Le lot 17 combinera ces scénarios : contenu hostile vers session ROOT,
erreur/log vers lien updater, droit retiré vers exécution auteur/service,
et paquet authentifié vers code d'extension. La couverture sera réexaminée
si le code ou la configuration change pendant l'audit.

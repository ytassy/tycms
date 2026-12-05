# Lot 05 — Comptes et authentification

État : **05-D passage ciblé de détection terminé ; C/R différées**.
Révision applicative : `9e6a3892da689785213099a2832c0242d9cb7141`.
Les changements déjà présents au démarrage sont les documents du lot 04 ;
aucun code applicatif modifié. Aucun nouveau test, environnement, jeton réel,
envoi d'e-mail, changement de compte ou accès de production. Les confirmations
et corrections restent séparées ; aucune sécurité globale n'est attestée.

## Périmètre et couverture

| Bloc | Lecture effectuée | Limites |
| --- | --- | --- |
| Connexion locale / composants | AuthenticationController, WFAuthentication, AuthenticationHelper, WFUser::loginUser, UserHelper, LocalPasswordPolicy ; runner et WAF sur ce parcours | SEC-020 ; protection de l'hébergement et autres hooks non attestés |
| Inscription / adhésion | WFUser, WFAuthentication, contrats et attributions du lot 04 ; unicité globale par index SQL | E-mail non vérifié par contrat ; conséquences SSO au lot 07 ; concurrence non exercée |
| Récupération | Contrôleur, WF, PasswordResetHelper, MailHelper, configuration SMTP/main_host du Space et contrôle des modèles | SEC-018 ; aucune capture de message ni consommation de lien |
| Mon compte | Contrôleur privé/no-store, WFMyAccount et MyAccountHelper ; propriétaire, champs, mot de passe, dernier lien et liaison explicite | SEC-019 ; protocole OIDC/OAuth complet reporté au lot 07 |
| Administration du compte | updateUser/updatePassword, ROOT protégé, refus service, helpers, invalidation des liens et révocation | SEC-021/022 ; sessions réelles non rejouées |
| Comptes de service / API tokens | WFServiceAccount, contrôleur, ServiceAccountTokenHelper et résolution MCP ; refus interactifs rapprochés | Aucun bypass de génération/révocation repéré ; SQL réel, fuseaux/hébergement et requêtes en cours non éprouvés |

## Pistes à confirmer

| Fiche | Risque supposé | Préconditions et limites essentielles |
| --- | --- | --- |
| [SEC-018](../Findings/UnderReview/SEC-018.md) | Récupération globale confiée au SMTP du Space demandeur | SpaceAdmin non ROOT contrôle B ; cible ROOT locale active/éligible dans A/1 ; le SMTP reçoit le lien sans clic ni accès à la boîte du ROOT |
| [SEC-019](../Findings/UnderReview/SEC-019.md) | Session compromise → changement d'e-mail → récupération persistante | Session de la victime déjà contrôlée ; compte permettant le mot de passe local ; aucune session acquise pendant l'audit |
| [SEC-020](../Findings/UnderReview/SEC-020.md) | Limitation des échecs de connexion non repérée | Aucun compteur/délai applicatif trouvé sur le parcours lu ; contrôle serveur/proxy à confirmer ; aucun essai répété |
| [SEC-021](../Findings/UnderReview/SEC-021.md) | Mot de passe modifié administrativement sans révocation des sessions repérée | Ancienne session déjà ouverte ; cas à vérifier aussi en stockage SQL ; distinct de la limite PHP et du blocage SEC-013 |
| [SEC-022](../Findings/UnderReview/SEC-022.md) | E-mail modifiable sous USERS_CRUD → récupération sans USERS_ADMIN | Cible locale non ROOT portant éventuellement des droits supérieurs ; aucune session de la victime ni SMTP contrôlé nécessaire |

Toutes ces fiches restent **UnderReview**. L'ordre proposé de confirmation est
SEC-018 puis SEC-022, SEC-021, SEC-019 et SEC-020. La gravité potentielle et la
preuve sont séparées : aucune prise de compte ni exploitation n'a été exécutée.
Chaque fiche décrit le contrôle minimal isolé et les éléments pouvant la réfuter.

## Cas ROOT de SEC-018

Yann précise explicitement la menace à conserver : le SpaceAdmin change le SMTP
de son Space et demande la récupération d'un compte ROOT. L'adresse destinataire
reste celle du ROOT, mais le SMTP contrôlé reçoit le secret dans le contenu du
message. Ce scénario ne demande ni clic de la victime ni modification préalable
de son e-mail, et ne passe pas par les protections ROOT du WF administratif.

La récupération doit rester éligible : compte actif non service, politique SSO
permettant le mot de passe local le cas échéant, e-mails actifs et transport
valide. La confirmation utilisera un ROOT **factice** et un transport capturant
en mémoire avec réussite simulée ; un échec d'envoi efface le jeton et ne permet
pas de conclure à l'exploitation. Le retour de Yann précise le scénario mais
ne remplace pas la preuve technique attendue en phase C.

## Protections déjà présentes

- Connexion : compte verrouillé pendant password_verify/rehash, compte bloqué ou
  service refusé, message générique, rotation de session après réussite. Les
  nouveaux secrets sont bornés à 12–72 octets sans nul ; compatibilité des
  anciens secrets limitée à 4096 octets lors de la connexion.
- Authentification par composant : jeton chiffré lié à une clé privée de session,
  Space et expiration ; page publiée, composant et ancêtres visibles, paramètres
  relus et méthode active. Le secours login-fb est volontairement distinct des
  pages configurées. Ni le jeton ni le CSRF ne comptent les essais de mot de passe.
- Inscription : format/unicité, index unique users.email, exigences MEMBER après
  attribution, compte/groupe dans la transaction ; l'e-mail n'est pas vérifié
  et aucun renforcement n'est supposé livré. SEC-015/017 restent ouverts au lot 04.
- Récupération : 32 octets aléatoires, empreinte SHA-256 seulement en base,
  délai par compte partagé entre Spaces, expiration SQL stricte, consommation
  conditionnelle sous verrou, réponse générique et masquage reset_url des logs.
  Le statut et la politique SSO du Space principal sont recontrôlés ; usage
  du lien indépendant du Space de présentation. Ces protections n'autorisent
  pas un SMTP d'un autre Space à recevoir le secret du compte.
- Mon compte : identité de session, refus bloqué/service, pas d'ID de compte
  accepté, champs limités, réponses privées/no-store et SQL paramétré. Le mot
  de passe courant est exigé pour son changement direct. Les anciennes demandes
  de récupération sont invalidées par un changement d'e-mail.
- Dernier moyen de connexion : compte verrouillé avant retrait d'un lien SSO,
  propriété du lien vérifiée, autre fournisseur disponible ou mot de passe local
  connu requis. La liaison explicite recontrôle utilisateur, fournisseur et
  Space et ne transfère pas une identité d'un autre compte. Le protocole réseau
  n'a pas été audité intégralement ici.
- Administration : contrôle du Space principal, protections ROOT, refus des
  profils/mots de passe de service et séparation USERS_CRUD/USERS_ADMIN ; la
  portée d'autorité de l'e-mail est justement examinée par SEC-022.

## Jetons de comptes de service

Création/liste/révocation/suppression passent d'abord par ROOT dans le WF.
Les secrets utilisent random_bytes(32), sont retournés à la création seulement
et stockés sous SHA-256 ; la liste ne les relit pas. La révocation est un UPDATE
conditionnel ; resolve refuse inconnu/révoqué/expiré. L'expiration facultative
est le contrat existant, pas une anomalie déduite automatiquement.

La lecture du journal au lot 13 a relevé un risque distinct sur les POST
administratifs. Une clé refusée dans l'événement de création ou de révocation
peut annuler leur transaction. La priorité de confirmation est la révocation
d'un jeton encore valide. Voir [SEC-040](../Findings/UnderReview/SEC-040.md).

La résolution MCP vérifie ensuite type service et blocked=0 ; le helper de
jeton seul n'atteste pas l'éligibilité du compte. Les refus interactifs local,
récupération, Mon compte et SSO ont été rapprochés. Le Space du jeton est un
**défaut d'exécution**, pas un confinement ; les autorisations du compte sur
les ressources restent nécessaires. Aucun jeton ni secret réel n'a été créé,
lu ou copié pendant l'analyse.

Limites : pas d'essai de concurrence révocation/requête déjà démarrée, ni de
validation SQL/fuseaux. Les quotas, le protocole et l'exécution MCP relèvent du
lot 12 ; comptes de service Google et jetons TyCatalog sont des mécanismes distincts.

## Suites et vérifications

Les fiches de confirmation sont prêtes à reprendre séparément avec données
factices et transport en mémoire ; aucune correction n'est autorisée par la
seule détection. Les preuves peuvent requalifier ou réfuter une piste.
Les modèles et le SMTP sont décrits dans PASSWORD_RESET.md/MAIL.md ; le contrat
actuel n'est pas une acceptation implicite de ses conséquences inter-Space.

Le passage ciblé **06-D sessions** est maintenant décrit dans [LOT-06](LOT-06.md),
avec les limites de confinement SEC-013/021 et la nouvelle piste SEC-023 sur
l'ordre chargement → rafraîchissement → purge dans DatabaseSession::initialize().
Cette piste reste à confirmer ; aucun résultat SQL n'est acquis. La suite
proposée est 12-MCP/12-jobs et 08-Form selon le plan.

Le relevé annoncé sous `Evidence/LOT-05/detection-sources.json` n'est pas présent
dans le dépôt à la reprise `8fd311b` ; ces empreintes ne sont donc pas disponibles.
Les chemins et la révision du rapport restent les repères de cette analyse ;
aucune preuve rétrospective n'est reconstituée.
Le diff et les liens documentaires sont contrôlés ; aucun test applicatif,
SQL réel, navigateur, SMTP, charge ou hébergement n'est exécuté dans 05-D.

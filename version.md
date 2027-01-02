# Notes de la version en préparation

Ce document présente uniquement les changements utiles aux utilisateurs de Tycms.

## Nouveautés

- Double authentification : application TOTP, SMS (SMS Factor ou OVH SMS), code par e-mail et codes de secours. Un compte peut enregistrer plusieurs applications TOTP et plusieurs numéros SMS.
- Double authentification par Telegram : bot dédié configuré par ROOT, appairage par lien direct ou commande manuelle avec confirmation sur le site, validation par choix d'un numéro parmi trois boutons et un refus, relève périodique sans webhook et réauthentification.
- Page dédiée `/mfa` après la connexion, avant l'ouverture de la session, et composant de page « Double authentification (MFA) » pour gérer ses moyens.
- Réglages d'espace : MFA obligatoire, MFA facultative pour les connexions SSO, types de moyens autorisés et validation des adresses e-mail par lien.
- Validation d'adresse par e-mail à l'inscription locale et SSO lorsque le fournisseur ne l'atteste pas, avec renvoi du lien à la connexion.
- Éditeur de pages : URL d'édition dédiée (`#/content/pages/{id}/edit`), création par un formulaire Nom/Space/Type qui ouvre directement l'éditeur, et petit bouton public « crayon + page » en haut à droite du contenu, transparent puis visible au survol, sans décalage, pour les utilisateurs ayant les droits d'édition.
- Éditeur de scénario : choix de la version du langage. La version courante est la seule non dépréciée ; les versions antérieures restent sélectionnables. Changer de version recompile le scénario avec le langage choisi sans transformer automatiquement sa source.
- Éditeur de pages : interrupteurs « Structure » (activé par défaut), « Conditions » et « Marges » (désactivés par défaut) dans la barre du canevas ; ces trois choix sont mémorisés dans le navigateur. « Conditions » applique ou ignore la visibilité par langue et par taille. « Marges » affiche les marges en bleu clair et les paddings en violet clair, pour les valeurs en px/rem/em et les marges positives ; le repère est exact en rendu net, approximatif en mode Structure. Des poignées permettent de régler directement les marges et paddings en pixels sur le nœud sélectionné ; les marges forment un cadre à 6 px au-delà de leur bord extérieur, bordure comprise et même à marge zéro ; les paddings restent collés au contenu ; un clic dans la zone bleue sélectionne le nœud qui porte la marge ; la valeur est appliquée au relâchement, avec aperçu des zones de marge et de padding pendant le geste (Maj : pas de 10 px, Échap : annulation). La sélection utilise une ombre, sans bordure qui décale le rendu ; en rendu net, un survol affiche aussi une ombre bleue plus claire ; pour les colonnes, un liseré intérieur évite de chevaucher la ligne suivante.
- Éditeur de texte riche : un bouton Code (icône seule) bascule entre l’éditeur visuel et CodeMirror pour modifier le HTML ; en vue code, deux boutons réindentent le HTML, avec 2 espaces ou une tabulation.
- Assistance IA : un onglet « MCP » explique comment brancher une IA externe au serveur MCP (compte de service, jeton, adresse, configuration DeepSeek Harness, outils et dépannage).
- Serveur MCP : consignes de démarrage transmises à l’IA à la connexion et catalogue signalant pour chaque action si le compte a les permissions requises, avec les permissions manquantes.
- Serveur MCP : actions de pages (liste, lecture, création, modification, statut, suppression), budgets configurables dans `configuration.php` (`mcp_max_*`) et plafond de sortie réellement appliqué et annoncé à l’IA.
- Serveur MCP : actions de modification, de changement de statut et de déplacement des entrées de menu ; `dataJson` accepte une map TyCMS en plus de la chaîne JSON ; `listMedia` limite l’arbre au dossier demandé ; `tycms.reference` accepte une section.
- Serveur MCP : chaque action du catalogue expose un schéma de retour structuré (`returnSchema`), disponible via `tycms.get_actions`, en plus de `returnType`.
- Serveur MCP : nouvel outil `tycms.get_actions` pour obtenir le détail d’une ou plusieurs actions.
- Serveur MCP : la référence peut inclure une section `extensions` fournie par les extensions actives ; ces documents ne sont pas ajoutés aux consignes d’initialisation.
- Serveur MCP : la section `pageStyles` de `tycms.reference` expose les styles communs des composants (bordures, alignements, couleurs, espacements, fonds) sans charger de définition complète.


## Changements

- Serveur MCP : `tycms.list_actions` devient une liste résumée et `tycms.reference` ne recopie plus le catalogue d’actions ; utilisez `tycms.get_actions` pour les paramètres, l’exemple d’appel et le schéma de retour.
- Automatisation : les noms des paramètres et des champs de retour des actions sont harmonisés en `camelCase` ; les types de contrat utilisent `map` et `list` au lieu de `array` et `object`. Les API HTTP d’administration sont inchangées ; les scénarios et appels MCP qui utilisaient les anciens noms doivent être adaptés.
- Automatisation : `core::listPageComponents` est remplacé par `core::listPageComponentDefinitions` (liste résumée) ; `core::getPageComponentDefinitions(types)` donne le détail des composants et le schéma commun. Les propriétés des composants restent dans leur format de stockage JSON/PHP (`snake_case`, JSON Schema), distinct du vocabulaire `map`/`list` du langage.
- Serveur MCP : `core::listMenus` expose le nombre de menus dans `count` et le nombre de Spaces dans `spaceCount` ; `core::listPages` expose `count` et `spaceCount`.
- Serveur MCP : la référence précise les diagnostics d’action, les réponses `res::*` et la conversion des documents de page en map ; `listMenus` expose `alias` et `description`, `listMenuTypes.action` donne l’identifiant complet de l’action et `readPageVersion` accepte les champs bruts nuls.
- Extensions : l’alias de transition `@tycms/api` n’est plus servi ; les frontends d’extension importent `@tycms/api/v1`.
- Extensions : une extension installée dont la génération d’API, les bornes ou une dépendance déclarée ne conviennent pas n’est plus chargée ; le tableau de bord la signale et l’administration explique pourquoi et permet de la mettre à jour. La vérification d’une mise à jour du Core signale aussi les extensions dont la génération d’API ou les bornes CMS/PHP ne conviennent pas à la version cible.
- Les moyens de double authentification autorisés par un espace peuvent inclure Telegram ; le composant « Double authentification » propose l'option d'affichage Telegram.
- Éditeur de texte riche : les deux boutons de couleurs de template sont remplacés par une intégration dans le sélecteur de couleur habituel ; les couleurs de template restent proposées en premier.
- Le changement d'adresse e-mail demande une réauthentification récente et une confirmation par lien envoyé à la nouvelle adresse. L'ancienne adresse reste active jusqu'à validation.
- Un changement d'adresse e-mail administratif exige `USERS_ADMIN` ; le champ est verrouillé sans ce droit.
- Le canal « Récupération des comptes » devient « Sécurité des comptes » et porte aussi les codes MFA et les messages de validation d'adresse.
- La réauthentification protège aussi la liaison SSO, la gestion du MFA et le changement de mot de passe lorsqu'un moyen MFA est actif. Le dialogue propose « Se reconnecter » : après connexion, vous revenez sur la page d'origine avec une confirmation récente.
- Éditeur de pages : l'aperçu « Rendu fidèle » est retiré, le canevas interactif central devient le seul aperçu. Les pages en HTML brut ne sont plus prévisualisées dans l'atelier : enregistrez-les puis consultez le site.
- Éditeur de pages : sous 900 px de large, le panneau d'outils occupe un écran entier, au-dessus de l'aperçu. L'éditeur défile sur deux hauteurs d'écran ; l'aperçu n'est plus comprimé dans le reste d'un seul écran.
- Administration : sous 768 px de large, le panneau de navigation se replie sur une seule ligne « Menu administration ». Le bouton l'ouvre sur la hauteur de l'écran, avec un défilement interne, et le choix d'une page le replie.
- Administration : les groupes du panneau de navigation sont à plat, sans séparation, sur un fond bleu plus soutenu et avec un texte blanc. Les entrées pleine largeur se suivent sans espace et forment un seul bloc par groupe ouvert, avec un survol et des pages plus clairs.
- Administration : un seul groupe du panneau de navigation est ouvert à la fois ; ouvrir un groupe referme le précédent et le groupe de la page active s'ouvre à la navigation.
- Administration : sur grand écran, un bouton réduit le panneau de navigation en une colonne d'icônes. Les titres de groupe restent visibles en petit, les libellés passent en infobulle et le choix est mémorisé.
- Administration : la barre de défilement du panneau reprend les couleurs sombres du thème, avec un survol plus clair. Les navigateurs qui ne gèrent pas la personnalisation gardent leur barre habituelle.
- Dataviz : les graphiques adoptent le thème par défaut d'ECharts 6. Les couleurs, la position de la légende et les marges des axes évoluent ; les données et les réglages existants restent inchangés.
- Éditeurs de code : les lignes longues reviennent à la ligne par défaut au lieu de défiler horizontalement.
- Diagrammes Mermaid : le layout ELK n'est plus embarqué. Les diagrammes ou réglages qui le demandent (par exemple `block`, `architecture`, ou `layout: elk`) retombent sur le layout `dagre` ; les autres types restent inchangés.


## Corrections

- Diagrammes Mermaid : un sous-graphe sans direction reprend désormais la direction du diagramme, comme dans l'ancien rendu ELK. Le repli `dagre` ne bascule plus le contenu d'un sous-graphe en colonne dans un `flowchart LR`.
- Serveur MCP : la création de rôles et de groupes dans le Space racine n’échoue plus sur un verrou entre l’audit de la route et l’exécution isolée.
- Administration : un échec d’action signalé par le serveur n’est plus présenté comme une réussite ; les migrations n’annoncent leur succès qu’après confirmation de l’état par le serveur.
- Un compte bloqué ou dont la version d'autorisation change (mot de passe, réinitialisation, blocage, reset MFA) ne peut plus terminer une session MFA en attente.
- Les facteurs Telegram liés à un ancien bot ne sont plus proposés ; ils restent visibles comme inutilisables pour être retirés.
- Éditeur de texte riche : sélectionner du texte n’affiche plus la barre flottante de mise en forme sous la sélection ; les commandes restent dans la barre d’outils du haut.
- Éditeur de pages : une valeur de style incomplète (par exemple une marge sans unité) n'ouvre plus de modale pendant la frappe. Le composant concerné affiche le champ et le format attendu dans le canevas, et la saisie continue.
- Éditeur de pages : les erreurs d'aperçu serveur (composant à canevas API, liste de fichiers, choix des scénarios d'un bouton) restent dans le canevas. Seule la validation à l'enregistrement affiche encore une modale.
- Éditeur de pages : le clic droit sur une colonne n'affiche plus le menu du navigateur en plus du menu de l'éditeur.
- Éditeur de pages : les marges et paddings d'un composant à aperçu serveur (Login, etc.) ne sont plus appliqués deux fois ; l'enveloppe du canevas et l'iframe ne cumulent plus leurs espacements.
- Éditeur de pages : les lignes du canevas utilisent les mêmes gouttières Bootstrap que le rendu public.
- Éditeur de texte riche : la barre d'outils ne se colle plus en haut de la fenêtre après le collage d'un long document.
- Éditeur de scénario : un enregistrement sans nom indique désormais que le nom du scénario est requis, au lieu d’un message de longueur sans champ. Les erreurs de validation serveur précisent aussi le champ concerné.
- Administration : une confirmation demandée pendant un changement de page ou une opération en cours n'est plus perdue ; les boutons ne restent plus bloqués après une réponse manquée.
- Un appel API sans réponse affiche désormais un message et abandonne (trente secondes pour une action courante, dix minutes pour une opération lourde), au lieu de laisser l'interface silencieuse.
- Sécurité : une session compromise ne suffit plus à changer l'adresse de récupération, et un administrateur `USERS_CRUD` ne peut plus changer l'adresse d'authentification d'un compte.
- Le MFA est bloqué quinze minutes après vingt tentatives échouées ; les compteurs sont conservés même lorsque la requête renvoie une erreur, y compris après une annulation ou une expiration de la vérification.
- Les sections MFA sans moyen configuré et sans transport disponible sont masquées ; le code de secours est proposé directement au-dessus de la saisie du code.
- Les échecs SMS indiquent désormais un code `reason` stable dans le journal (`MFA_SMS_SEND_FAILED`), sans réponse brute du fournisseur.
- SMS Factor : l'envoi du code MFA respecte le contrat de l'API et corrige l'erreur « Invalid Request ». Les échecs journalisent aussi le fournisseur, le statut HTTP et le statut applicatif ; un SMS accepté en modération n'est plus traité comme un échec.
- Les plafonds MFA sont datés par événement et leur réservation est sérialisée par compte ; un enrôlement ouvert ne peut plus aboutir pendant un blocage. La réservation relit les événements en `FOR UPDATE` sous REPEATABLE READ ; le reset administratif remet aussi les compteurs de compte à zéro.
- Les plafonds et délais MFA sont réglables dans `configuration.php` (`mfa_send_window_seconds`, `mfa_sms_send_window_max`, `mfa_email_send_window_max`, `mfa_telegram_send_window_max`, `mfa_daily_send_max`, `mfa_send_cooldown_seconds`, `mfa_challenge_max_attempts`, `mfa_account_max_failures`, `mfa_failure_window_seconds`, `mfa_reauth_ttl_seconds`, `mfa_enrollment_ttl_seconds`).
- SMS Factor : le jeton API enregistré est de nouveau reconnu comme disponible dans l'interface MFA.
- Menus : une entrée protégée par un rôle d’accès n’est plus seulement masquée du menu. Sa page répond désormais « Accès interdit » (403) aux visiteurs qui n’ont pas ce rôle, même par un accès direct. La restriction s’applique aussi aux entrées enfants d’un parent protégé.
- Double authentification : la page `/mfa` ne provoque plus d’erreur lorsqu’un utilisateur déjà connecté l’ouvre.
- Automatisation : le diagnostic d’un bouton de page fonctionne à nouveau, y compris lorsque l’automatisation est désactivée.
- TyCatalog : la validation d’un jeton de publication ne s’interrompt plus sur une erreur de fuseau horaire.
- Automatisation : les actions de création, suppression, déplacement et renommage de médias renvoient désormais `true` en cas de succès.

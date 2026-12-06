# Suivi courant de l'audit

## Couverture

Le cadrage est actualisé sur les sources
`c1fe3c6fb31f7a50238a162deac0d79a85dffa70` : [lot 01](LOT-01.md),
[entrées](ENTREES.md), [cartographie](CARTOGRAPHIE.md), [menaces](MENACES.md)
et [inventaires](Inventories/CURRENT.json). Il recense 414 déclarations dans
52 classes annotées et 2019 fichiers ; 263 déclarations sont candidates hors
Matrix/Test, sous réserve d'activation des extensions facultatives.

Le cadrage est suivi d'une analyse ACL/Spaces locale. Le mode courant est
**D : détection seule**, sans nouveaux tests ni confirmation active. Les phases
C (confirmation) et R (correction décidée) seront reprises séparément, notamment
avec une autre IA choisie par Yann. Les preuves existantes restent attachées
à leur révision ; elles ne valident pas les sources ou usages modifiés depuis.

| Lot | État de l'analyse | Travail courant à couvrir |
| --- | --- | --- |
| 01 — Modèle de menace et couverture | Cadrage local actualisé | Inventaires et frontières à éprouver, aucune validation de sécurité |
| 02 — Dépendances et secrets exposés | [Reprise ciblée des verrous et du build](Reports/LOT-02.md#verrous-et-build-courants) terminée | SEC-046/047 à confirmer, SEC-006 écartée sur l'avis retiré. Images réelles, transitives embarquées, ZIP et secrets restent partiels |
| 03 — HTTP, routage, CSRF | [Passage ciblé des exceptions terminé](Reports/LOT-03.md#exceptions-http-et-téléchargements-courants) | SEC-048/049/050 UnderReview. SEC-009/010 et DOC-003 restent ouverts, vérification de déploiement au lot 16 |
| 04 — ACL et Spaces | [04-D passage ciblé terminé](Reports/LOT-04.md), puis [relecture des ACL de configuration d'extension](Reports/LOT-04.md#configuration-des-extensions) sur `89b5bf5` | Correctif SEC-013 vérifié unitairement. SEC-014 accepté. SEC-015/016/017 UnderReview. Défaut ROOT des configurations vérifié statiquement, migration en déploiement à vérifier au lot 16 |
| 05 — Comptes et authentification | 05-D passage ciblé terminé — [rapport](Reports/LOT-05.md), révision `9e6a389` ; C/R différées | SEC-018 à SEC-022 UnderReview, priorité ROOT/SMTP ; confirmations isolées à transmettre. SSO complet, sessions et hébergement non validés |
| 06 — Sessions | 06-D passage ciblé terminé — [rapport](Reports/LOT-06.md), révision `8fd311b` ; C/R différées | SEC-023 UnderReview : session SQL inactive rafraîchie avant purge. SEC-013/021 rapprochés ; PHP effectif, concurrence, navigateur et hébergement non vérifiés |
| 07 — SSO et OAuth | [Passage ciblé de détection terminé](Reports/LOT-07.md) | SEC-051 à SEC-055 UnderReview. Configurations réelles, retours multi-fournisseurs et concurrence à vérifier |
| 08 — Entrées serveur et persistance | Passage ciblé [08-Form-D](Reports/LOT-08-FORM.md) terminé | SEC-030 à SEC-032 UnderReview. Hôtes tiers, concurrence, migration complète et reste des entrées/SQL à examiner |
| 09 — Contenus et frontend | [Passage ciblé de détection terminé](Reports/LOT-09.md), puis [scripts personnalisés](Reports/LOT-09.md#scripts-javascript-personnalisés) | SEC-056 à SEC-060 et SEC-078 UnderReview. Renommage en SVG prioritaire. Droits disque et navigateur à qualifier |
| 10 — Médias et fichiers | [Passage ciblé de détection terminé](Reports/LOT-10.md) | SEC-061 à SEC-065 UnderReview. Concurrence et diffusion statique à vérifier. Activation des archives au lot 15 |
| 11 — Réseau, IA et e-mails | Passage ciblé [11-réseau-D](Reports/LOT-11-RESEAU.md) terminé | SEC-041 à SEC-045 UnderReview, SMTP prioritaire. SDK Google, effets IA, politiques de déploiement et autres clients à couvrir |
| 12 — Automatisation, MCP et jobs | Passages ciblés [12-MCP-D](Reports/LOT-12-MCP.md) et [12-jobs-D](Reports/LOT-12-JOBS.md) terminés | SEC-024 à SEC-029 UnderReview. Transitoire, déclencheurs d'automatisation, catalogue complet des actions et vérifications SQL en concurrence restent ouverts |
| 13 — Chiffrement et confidentialité | Passage ciblé [13-notifications-D](Reports/LOT-13-NOTIFICATIONS.md) terminé | SEC-037 à SEC-040 UnderReview, révocation API prioritaire. Rotation, traces autonomes, rétention effective et réseau restent à examiner |
| 13-tracking — Collecte d'audience | [Détection ciblée, IP et GeoLite2 relues](Reports/LOT-13-TRACKING-DATAVIZ.md#détection-d--ip-et-geolite2-tracking) | SEC-068 à SEC-071 et SEC-075 à SEC-077 UnderReview. Proxies, réseau sortant, stockage et rétention en déploiement à qualifier |
| 13-dataviz — Requêtes et publication | [Détection ciblée, sorties et alias SQL relus](Reports/LOT-13-TRACKING-DATAVIZ.md#détection-d--sorties-publiques-dataviz) | SEC-066/067, SEC-072 à SEC-074 et SEC-079 UnderReview. Bundle et règles de déploiement à qualifier |
| 14 — Build et distribution | Passage ciblé [14-catalogues-D](Reports/LOT-14-CATALOGUES.md) terminé | SEC-033 à SEC-036 UnderReview. Concurrence et interruptions, build complet, distribution système et hébergement à examiner |
| 15 — Updater et récupération | [Passages ciblés sur l'activation et la récupération SQL](Reports/LOT-15-UPDATER.md) | SEC-080 à SEC-086 UnderReview. Récupération après interruption, identité de base et conditions effectives de déploiement à qualifier |
| 16 — Configuration et déploiement | [Passage local terminé](Reports/LOT-16-DEPLOIEMENT.md) | SEC-087 à SEC-089 UnderReview. Vérification de l'installation réelle avec Yann encore ouverte |
| 17 — Revue croisée | [Bilan local de détection terminé](Reports/LOT-17-BILAN.md) | 89 fiches rapprochées du registre. Confirmations, corrections et vérification de l'hébergement encore ouvertes |

États d'analyse : à lancer, en cours, partielle, analysée ; préciser D/C/R
séparément selon [la méthode](README.md#méthode-par-sujet--trois-phases-séparées). Pour chaque lot,
préciser la révision, le périmètre réellement couvert, les preuves et limites.
Une analyse ancienne reste valable pour ses preuves ; elle ne se prolonge pas
automatiquement aux nouveaux appels d'un service partagé.

## Registre des constats

Les avis de dépendances du lot 02 sont qualifiés séparément de leur
exploitabilité applicative : aucune exploitation de TyFramework n'est démontrée
par ces seuls avis. Les observations OBS-001 à OBS-011 et les écarts
DOC-001/DOC-002 restent dans la [cartographie](CARTOGRAPHIE.md), complétée
par DOC-003 sur les en-têtes FileResponse au lot 03.

Créer les fiches dans les catégories de [Findings](Findings/README.md), avec
un identifiant unique par cause principale et les liens vers les lots concernés.
`Resolved` signifie périmètre de correction décidé et vérifié localement,
pas production mise à jour ni audit complet du domaine. Les comportements
PHP et leur exposition au navigateur/serveur sont qualifiés séparément au lot 03.

| ID / fiche | Sujet et lots | Gravité | Confiance / preuve | Décision de Yann | État |
| --- | --- | --- | --- | --- | --- |
| [SEC-001](Findings/Resolved/SEC-001.md) | Confinement Symfony Filesystem — 02/10/14 | Renforcement projet | Version/primitif confirmés ; barrière SCSS présente | Mise à jour compatible autorisée | Vérifiée localement, déploiement inconnu |
| [SEC-002](Findings/Resolved/SEC-002.md) | URL srcset Symfony — 02/09 | Renforcement projet | Attributs exclus des profils lus ; sondes de refus | Mise à jour compatible autorisée | Vérifiée localement, déploiement inconnu |
| [SEC-003](Findings/Resolved/SEC-003.md) | Meta refresh Symfony — 02/09 | Renforcement projet | Élément exclu des profils lus ; sondes de refus | Mise à jour compatible autorisée | Vérifiée localement, déploiement inconnu |
| [SEC-004](Findings/Resolved/SEC-004.md) | Autorités URL malformées Symfony — 02/09 | Renforcement projet | Filtre média supplémentaire ; sonde de refus | Mise à jour compatible autorisée | Vérifiée localement, déploiement inconnu |
| [SEC-005](Findings/Resolved/SEC-005.md) | Vue SSR dans le verrou LMS — 02/09/14 | Renforcement projet ; élevée amont | Version confirmée, SSR non identifié, build client réussi | Alignement Vue LMS autorisé | Vérifiée localement, déploiement inconnu |
| [SEC-006](Findings/Dismissed/SEC-006.md) | Avis picomatch retiré — 02/09/14/16 | Sans objet pour l'avis retiré | Retrait GitHub, audits npm sans avis actif | Aucun changement de version | Dismissed sur le périmètre de cet avis |
| [SEC-007](Findings/Resolved/SEC-007.md) | Synchronisation du verrou Composer et validation du build — 02/14 | Renforcement, aucun exploit démontré | Validation code 2 avant, code 0 après ; seul content-hash modifié | Resynchronisation explicitement autorisée | Corrigée et vérifiée localement ; nettoyage Google borné appliqué par le build |
| [SEC-008](Findings/Resolved/SEC-008.md) | Choix historique de Space sans CSRF — 03/04/06 | Faible | Refus sans/faux jeton avant helper et réussite légitime vérifiés | Jeton au formulaire et vérification avant helper autorisés | Corrigée et vérifiée localement ; ACL au lot 04 |
| [SEC-009](Findings/Confirmed/SEC-009.md) | Déconnexion par GET de menu — 03/06 | Faible | Session détruite sur route dynamique factice | Confirmation ou POST de menu à choisir | Confirmée localement |
| [SEC-010](Findings/UnderReview/SEC-010.md) | Confiance des en-têtes Host/proxy — 03/07/16 | Modérée potentielle | Contexte/Space influencés dans PHP ; serveur non attesté | Mutualisé cible, protection normalement attendue, non vérifiée | UnderReview, aucun risque accepté |
| [SEC-011](Findings/Resolved/SEC-011.md) | Redirection hors site sur URI ambiguë — 03/16 | Modérée potentielle | Contrat de réponse et repli testés ; chemin/query légitime préservés | Redirection interne par défaut, départ SSO explicite autorisés | Corrigée et vérifiée localement ; serveur non éprouvé |
| [SEC-012](Findings/Resolved/SEC-012.md) | Entrée tableau dans un paramètre scalaire — 03/08 | Faible | Refus tableaux/objets et API 400 sans contrôleur ni SQL | Validation de forme et erreur client 400 autorisées | Corrigée et vérifiée localement |
| [SEC-013](Findings/Resolved/SEC-013.md) | Blocage du compte et exécution auteur — 04/05/06/12 | Élevée selon permissions/scénarios publiés | Groupe PHPUnit `SEC-013`, scénarios, actions, jobs et sessions PHP | Suspendre les exécutions sous le compte bloqué. Livrer les e-mails déjà acceptés dans la file. | Correctif vérifié unitairement. Intégration et déploiement à vérifier. |
| [SEC-014](Findings/AcceptedRisks/SEC-014.md) | Suppression de compte et rôle direct hors des Spaces MEMBER — 04/08 | Impact potentiel modéré | Chaîne statique ; cascade SQL non reproduite | Conserver les conditions actuelles et leur effet global sur les autres rôles | Effet global accepté explicitement ; aucun correctif demandé |
| [SEC-015](Findings/UnderReview/SEC-015.md) | Délégation contournable via réglages d'inscription — 04/05/08 | Élevée potentielle selon droits transmis | Chaîne statique, aucune reproduction | Confirmation différée, aucune décision de correction | UnderReview |
| [SEC-016](Findings/UnderReview/SEC-016.md) | Retrait de droits hérités par détachement d'un groupe — 04/12 | Modérée potentielle | Chaîne statique ; règle de retrait à qualifier ; parentId omis devient 0 dans l'action | Confirmation différée, aucune décision de correction | UnderReview |
| [SEC-017](Findings/UnderReview/SEC-017.md) | Contrôle ROOT et attribution automatique concurrents — 04/05/08 | Élevée potentielle, préconditions fortes | Chaîne statique ; verrous FK/jointure/isolation non éprouvés ; conversion concurrente par ROOT nécessaire | Confirmation différée, aucune décision de correction | UnderReview |
| [SEC-018](Findings/UnderReview/SEC-018.md) | Récupération globale via SMTP du Space demandeur — 05/04/11/13 | Élevée potentielle, ROOT éligible compris | Chaîne statique ; transport source contrôlable localement ; aucune capture de mail ni prise de compte reproduite | Confirmation prioritaire, aucune décision de correction | UnderReview |
| [SEC-019](Findings/UnderReview/SEC-019.md) | Session compromise → e-mail → récupération persistante — 05/06/07 | Élevée conditionnelle | Chaîne statique, OBS-002 ; aucune acquisition de session ni récupération exercée | Confirmation et choix de réauthentification différés | UnderReview |
| [SEC-020](Findings/UnderReview/SEC-020.md) | Limitation des échecs de connexion non repérée — 05/16 | Modérée potentielle | Parcours applicatif lu ; hooks et protection d'hébergement à confirmer ; aucun essai répété | Confirmation différée, aucune décision de seuil | UnderReview |
| [SEC-021](Findings/UnderReview/SEC-021.md) | Mot de passe administratif et sessions existantes — 05/06 | Modérée à élevée conditionnelle | Appel de révocation non repéré ; session SQL complète non exercée | Confirmation et garantie de confinement à qualifier | UnderReview |
| [SEC-022](Findings/UnderReview/SEC-022.md) | Changement d'e-mail sous USERS_CRUD → récupération sans USERS_ADMIN — 05/04 | Élevée potentielle, ROOT protégé | Chaîne statique ; compte local non ROOT porteur de droits supérieurs | Confirmation et frontière profil/sécurité à qualifier | UnderReview |
| [SEC-023](Findings/UnderReview/SEC-023.md) | Session SQL inactive chargée et rafraîchie avant purge — 06/05/16 | Modérée potentielle, compte privilégié possible | Chaîne statique ; clé déjà connue et ligne non purgée nécessaires ; aucun SQL exécuté | Confirmation différée, aucune correction décidée | UnderReview |
| [SEC-024](Findings/UnderReview/SEC-024.md) | Expiration des jetons lue dans le fuseau PHP — 05/12/16 | Modérée potentielle | Horodatage écrit en UTC et relu dans le fuseau PHP. Exposition selon le fuseau | Confirmation différée | UnderReview |
| [SEC-025](Findings/UnderReview/SEC-025.md) | Envoi de bienvenue synchrone depuis une action MCP d'écriture — 11/12 | Modérée potentielle | Création de compte autorisée et SMTP actif. Chaîne statique jusqu'au helper de mail | Comportement MCP à décider séparément | UnderReview |
| [SEC-026](Findings/UnderReview/SEC-026.md) | Modifications de fichiers hors rollback SQL MCP — 10/12 | Faible à modérée potentielle | Droits médias requis. Appels immédiats au système de fichiers | Portée de la garantie d'atomicité à préciser | UnderReview |
| [SEC-027](Findings/UnderReview/SEC-027.md) | Ping public actif après désactivation du déclenchement par trafic — 12/16 | Faible à modérée potentielle | Le réglage agit sur le script. Contrôleur lu sans garde équivalente | Confirmation différée | UnderReview |
| [SEC-028](Findings/UnderReview/SEC-028.md) | Annulation et plafond de tentatives ignorés à la reprise de bail — 12 | Modérée potentielle | Transitions SQL lues, effet conditionné à l'interruption et au handler | Contrat de reprise et de relance à confirmer | UnderReview |
| [SEC-029](Findings/UnderReview/SEC-029.md) | Diagnostic de transport non masqué dans l'état du job — 11/12/13 | Faible à modérée potentielle | Copie du texte d'exception jusque dans un champ ROOT. Contenu sensible non observé | Confirmation différée | UnderReview |
| [SEC-030](Findings/UnderReview/SEC-030.md) | Hôte du formulaire non revalidé à la soumission — 04/08 | Faible à modérée potentielle | Jeton valide déjà émis et version encore publiée | Politique lors du retrait de l'instance à qualifier | UnderReview |
| [SEC-031](Findings/UnderReview/SEC-031.md) | Réponses lisibles via l'historique Automation — 04/08/12/13 | Modérée potentielle | Scénario de soumission et lecteur Automation du Space | Frontière entre les deux permissions à qualifier | UnderReview |
| [SEC-032](Findings/UnderReview/SEC-032.md) | Résultat masqué mais présent dans l'API de soumission — 08/12 | Faible à modérée potentielle | Sortie ou message fourni par le scénario configuré | Contrat d'affichage et de confidentialité à qualifier | UnderReview |
| [SEC-033](Findings/UnderReview/SEC-033.md) | Continuité de provenance de mise à jour non imposée — 14 | Modérée potentielle | Opération ROOT et paquet signé par la source fournie | Changement d'éditeur ou de clé à qualifier | UnderReview |
| [SEC-034](Findings/UnderReview/SEC-034.md) | Éléments de restauration supprimés malgré un échec — 14 | Modérée à élevée potentielle | Branche de restauration incomplète et nettoyage avant commit lus | Confirmation et stratégie de reprise différées | UnderReview |
| [SEC-035](Findings/UnderReview/SEC-035.md) | Immuabilité de publication fragilisée par le dépôt concurrent — 14 | Modérée potentielle | Contrôles d'état séparés des écritures et du verrou de dépôt | Concurrence SQL à qualifier | UnderReview |
| [SEC-036](Findings/UnderReview/SEC-036.md) | Licence conservée après changement d'origine — 11/14 | Modérée potentielle | Modification ROOT puis consultation avec licence préexistante | Politique de liaison à la base à préciser | UnderReview |
| [SEC-037](Findings/UnderReview/SEC-037.md) | Préférence désactivée ignorée pour une livraison dont l'acteur manque — 12/13 | Faible à modérée potentielle | Livraison déjà enfilée et connexion encore active | Distinguer acteur anonyme et journal purgé | UnderReview |
| [SEC-038](Findings/UnderReview/SEC-038.md) | Secret de notification non lié à la destination — 11/13 | Modérée potentielle | Connexion appartenant au compte. Aucun transfert observé | Liaison du secret et origine fixe à qualifier | UnderReview |
| [SEC-039](Findings/UnderReview/SEC-039.md) | Nombre de livraisons non borné par événement — 12/13 | Faible à modérée potentielle | Connexions et préférences actives. Charge non mesurée | Plafonds à qualifier | UnderReview |
| [SEC-040](Findings/UnderReview/SEC-040.md) | La clé du journal peut annuler la révocation d'un jeton de service — 05/12/13 | Élevée potentielle si jeton compromis | Contrat du validateur et transaction de route lus. Aucun jeton réel utilisé | Confirmation prioritaire | UnderReview |
| [SEC-041](Findings/UnderReview/SEC-041.md) | Le mot de passe SMTP enregistré peut suivre la destination du test — 11/13 | Élevée potentielle si le compte SMTP est partagé ou sensible | Parcours du POST au transport lu | Confirmation prioritaire | UnderReview |
| [SEC-042](Findings/UnderReview/SEC-042.md) | Destination SMTP choisie depuis le test — 11 | Dépend des accès réseau du serveur | Contrats de destination et d'autorisation lus | Politique de relais à qualifier | UnderReview |
| [SEC-043](Findings/UnderReview/SEC-043.md) | Résolution distante via un éventuel proxy hérité — 11/14 | Dépend du proxy de déploiement | Options des clients et contrat libcurl lus | Vérifier l'egress effectif | UnderReview |
| [SEC-044](Findings/UnderReview/SEC-044.md) | Détail distant dans la réponse de génération d'image — 11/13 | Dépend des données d'erreur du fournisseur | Parcours des erreurs d'appel et de suivi lu | Vérifier le contrat de réponse | UnderReview |
| [SEC-045](Findings/UnderReview/SEC-045.md) | Clé d'un fournisseur IA compatible OpenAI conservée après changement d'hôte — 11/13 | Dépend des droits de la clé | Mise à jour et construction de l'appel lues | Confirmer la liaison à l'origine | UnderReview |
| [SEC-046](Findings/UnderReview/SEC-046.md) | Conversion HTML coûteuse avant SMTP — 02/11 | Dépend de la maîtrise du HTML rendu | PHPMailer 7.0.0 et appel `html2text()` relevés | Examiner les origines et limites du HTML | UnderReview |
| [SEC-047](Findings/UnderReview/SEC-047.md) | Résultat SMTP potentiellement erroné avec STARTTLS — 02/11/13 | Faible amont, dépend du déploiement | PHPMailer 7.0.0 et chemin STARTTLS lus | Vérifier le mode déployé | UnderReview |
| [SEC-048](Findings/UnderReview/SEC-048.md) | Politique de cache des téléchargements authentifiés — 03/12/16 | Dépend du cache et du mode d'authentification | Autorisation des documents et émission FileResponse lues | Vérifier le contrat HTTP | UnderReview |
| [SEC-049](Findings/UnderReview/SEC-049.md) | Lecture et décodage du corps HTTP avant les plafonds métier — 03/08/12/16 | Dépend des plafonds du serveur | Trajet de construction de la requête relu | Qualifier les plafonds d'entrée | UnderReview |
| [SEC-050](Findings/UnderReview/SEC-050.md) | Contrôle d'Origin manquant sur le POST MCP — 03/12 | Écart de protocole, impact dépendant du client | Parcours Bearer et spécification Streamable HTTP lus | Qualifier les origines reconnues | UnderReview |
| [SEC-051](Findings/UnderReview/SEC-051.md) | Définition d'identité modifiable après liaison SSO — 05/07/13 | Élevée potentielle si un lien est réinterprété | Clé SQL, validation de l'identité et mise à jour du fournisseur lues | Prioriser la qualification des liens existants | UnderReview |
| [SEC-052](Findings/UnderReview/SEC-052.md) | Conservation des secrets après changement de serveur de jetons — 07/11/13 | Dépend des secrets présents et des appels ultérieurs | Mise à jour, échange et rafraîchissement lus | Qualifier la liaison au serveur et au client | UnderReview |
| [SEC-053](Findings/UnderReview/SEC-053.md) | Adresse d'un endpoint OAuth générique non contrôlée après DNS — 07/11/16 | Dépend de la configuration et de la sortie réseau | Validation d'URL et clients HTTP lus | Qualifier la politique de sortie | UnderReview |
| [SEC-054](Findings/UnderReview/SEC-054.md) | Retour OAuth utilisant les paramètres courants du fournisseur — 07/11 | Dépend de la configuration multi-fournisseurs | États de session et retours lus | Vérifier le contrat émetteur avant échange | UnderReview |
| [SEC-055](Findings/UnderReview/SEC-055.md) | Rattachement automatique affectant un compte global — 04/05/07 | Élevée potentielle si l'adresse ne prouve plus l'identité | Modes, permission de configuration et écriture globale lus | Prioriser la qualification de la confiance et des effets | UnderReview |
| [SEC-056](Findings/UnderReview/SEC-056.md) | Renommage en SVG sans validation du contenu — 09/10/16 | Potentielle selon les en-têtes statiques | Droits du Space, upload, renommage et règles de diffusion lus | Confirmation prioritaire | UnderReview |
| [SEC-057](Findings/UnderReview/SEC-057.md) | Racine et instructions XML hors de la liste blanche SVG — 09/10 | Écart de validation, effet navigateur inconnu | Contrôles bruts et parcours DOM lus | Vérifier le refus des structures hors contrat | UnderReview |
| [SEC-058](Findings/UnderReview/SEC-058.md) | Sélection d'un scénario en dehors de la liste filtrée — 04/09/12 | Dépend des données restituées | Validation de clé et exécution sous auteur lues | Qualifier les droits de sélection et la diffusion | UnderReview |
| [SEC-059](Findings/UnderReview/SEC-059.md) | Coût cumulé des scénarios de rendu — 09/12/16 | Dépend des scénarios et des limites serveur | Parcours par nœud et limites individuelles lus | Vérifier le contrat de budget de page | UnderReview |
| [SEC-060](Findings/UnderReview/SEC-060.md) | Références de fonds des blocs masqués dans le CSS public — 09/10 | Dépend des métadonnées des médias | Compilation et route CSS lues | Qualifier la visibilité des références | UnderReview |
| [SEC-061](Findings/UnderReview/SEC-061.md) | Racine média résolue hors du périmètre d'un Space — 04/10/16 | Élevée potentielle si la racine pointe hors du Space | Autorisations et résolution du chemin relues | Qualifier les liens déjà présents | UnderReview |
| [SEC-062](Findings/UnderReview/SEC-062.md) | Versions et collisions média vérifiées séparément de l'écriture — 10 | Perte de modification ou écrasement potentiel | Séquence de remplacement lue | Qualifier les opérations concurrentes | UnderReview |
| [SEC-063](Findings/UnderReview/SEC-063.md) | Ancien dossier média recréé pendant un renommage — 10/16 | Incohérence base-disque potentielle | Chargement des Spaces et compensation lus | Vérifier le contrat entre création et déplacement | UnderReview |
| [SEC-064](Findings/UnderReview/SEC-064.md) | Règles Apache des polices absentes du ZIP système — 02/10/16 | Dépend des règles de diffusion existantes | Fichier suivi et sélection de build vérifiés statiquement | Contrôler un artefact produit | UnderReview |
| [SEC-065](Findings/UnderReview/SEC-065.md) | Taille des fichiers de clé HLS contrôlée après lecture — 10/16 | Dépend des fichiers et des ressources serveur | Lecture et vérification de format suivies | Vérifier le contrat de lecture bornée | UnderReview |
| [SEC-066](Findings/UnderReview/SEC-066.md) | Visibilité de la page non revérifiée au rafraîchissement DataViz — 03/04/13 | Divulgation conditionnée aux données, à la durée du jeton et aux droits conservés | Rendu, vérification du jeton et workflow lus | Préciser le délai de révocation attendu | UnderReview |
| [SEC-067](Findings/UnderReview/SEC-067.md) | Délégation de diffusion des datasets SQL aux dashboards — 04/08/13 | Portée dépendant du SQL enregistré et de l'audience | Autorisation d'édition, sélection par Space et lecture publique suivies | Clarifier le contrat de publication | UnderReview |
| [SEC-068](Findings/UnderReview/SEC-068.md) | Refus de suivi et inactivité non réappliqués par le récepteur Tracking — 03/06/13 | Collecte potentielle après refus ou inactivité pour une capacité déjà émise | Collecteur, opt-out et récepteur lus | Préciser le comportement des pages déjà chargées | UnderReview |
| [SEC-069](Findings/UnderReview/SEC-069.md) | Plafond des événements Tracking décidé avant l'écriture du compteur — 03/08/13 | Volume d'écritures conditionné à la concurrence et au schéma | Lectures, écritures et transaction revues | Qualifier les plafonds concurrents et le déploiement de la migration | UnderReview |
| [SEC-070](Findings/UnderReview/SEC-070.md) | Temps et score Tracking calculés à partir d'une lecture antérieure — 08/13 | Cohérence des statistiques et de la purge par score | Écritures du récepteur et du collecteur relues | Qualifier les écritures simultanées | UnderReview |
| [SEC-071](Findings/UnderReview/SEC-071.md) | Erreur SQL de purge pouvant différer les Spaces suivants — 12/13/16 | Rétention dépendant de l'erreur et de la supervision | Boucle de purge, hook et bilan CRON relus | Vérifier le traitement partiel et sa signalisation | UnderReview |
| [SEC-072](Findings/UnderReview/SEC-072.md) | Contexte des variables SQL DataViz non validé — 08/13 | Portée du filtrage conditionnée au modèle enregistré | Modèle, normalisation et garde relus | Qualifier le contrat des positions et blocs | UnderReview |
| [SEC-073](Findings/UnderReview/SEC-073.md) | Transaction HTTP clôturée par la lecture DataViz au rendu — 08/09/13 | Atomicité si des écritures précèdent le calcul du dashboard | Route et connexion communes relues, comportement MariaDB documenté | Qualifier les effets du rendu transactionnel | UnderReview |
| [SEC-074](Findings/UnderReview/SEC-074.md) | Coût cumulé des lectures DataViz non borné avant la résolution et au rendu — 08/09/13/16 | Disponibilité liée à l'audience et au coût des requêtes | Ordre de validation et limites par lecture relus | Établir le budget cumulé et les limites déployées | UnderReview |
| [SEC-075](Findings/UnderReview/SEC-075.md) | Provenance de l'en-tête Cloudflare déléguée au déploiement — 03/13/16 | Intégrité de l'adresse, de la géolocalisation et du score | Modes du résolveur et tests existants relus | Vérifier le filtrage de l'origine et la chaîne proxy | UnderReview |
| [SEC-076](Findings/UnderReview/SEC-076.md) | Adresse GeoLite2 contrôlée après les redirections — 11/13/16 | Destination sortante dépendant de la chaîne et du proxy | Options libcurl et contrat R2 relus | Qualifier la politique de sortie et les destinations par étape | UnderReview |
| [SEC-077](Findings/UnderReview/SEC-077.md) | Publication de GeoLite2 sans continuité du dernier fichier lisible — 10/13/16 | Perte de géolocalisation sous interruption ou fichier illisible | Séquence de remplacement, validation et lecteur relus | Qualifier validation avant publication et reprise | UnderReview |
| [SEC-078](Findings/UnderReview/SEC-078.md) | Scripts personnalisés dans une vue d'administration rendue via un accueil — 04/09/16 | Séparation du JS public et de l'administration conditionnée par le type d'accueil | Sélection, modification et routage de l'accueil puis template relus | Qualifier les deux invariants de routage et de rendu | UnderReview |
| [SEC-079](Findings/UnderReview/SEC-079.md) | Délimiteur d'identifiant non échappé dans les alias SQL DataViz — 08/13 | Compilation des graphiques conditionnée aux alias enregistrés | Métadonnées, construction SQL et contrat MariaDB relus | Qualifier le contrat des alias d'un dataset | UnderReview |
| [SEC-080](Findings/UnderReview/SEC-080.md) | Cause brute d'une erreur de migration renvoyée par l'Updater — 13/15 | Confidentialité dépendant du diagnostic et de l'accès au lien | Chaîne d'exception et sortie JSON relues | Qualifier le contenu avec une cause factice | UnderReview |
| [SEC-081](Findings/UnderReview/SEC-081.md) | Mode privé d'un asset public conservé à la reprise — 14/15/16 | Disponibilité selon les identités PHP et HTTP | Copie, reprise par CRC et publication relues | Qualifier le mode d'un asset repris | UnderReview |
| [SEC-082](Findings/UnderReview/SEC-082.md) | Scripts personnalisés dans un arbre nettoyé par l'Updater — 09/14/15/16 | Perte de fichiers si leur dossier recouvre une cible de l'Updater | Validation du champ, publication et nettoyage relus | Définir les dossiers publics persistants | UnderReview |
| [SEC-083](Findings/UnderReview/SEC-083.md) | Écritures non drainées par la maintenance de l'Updater — 12/15/16 | Perte de dernières écritures ou reconstruction concurrente | Maintenance, instantané et ordre des objets revus | Qualifier les traitements actifs et les événements SQL | UnderReview |
| [SEC-084](Findings/UnderReview/SEC-084.md) | Clé AUTO_INCREMENT explicite à zéro pouvant changer à la restauration — 15 | Intégrité des identifiants et références si la valeur existe | Modes SQL et chemins de réinsertion relus | Qualifier la fidélité des deux restaurations | UnderReview |
| [SEC-085](Findings/UnderReview/SEC-085.md) | Identité de restauration dérivée de la configuration de connexion — 15/16 | Mauvaise cible possible après un changement de routage | Comparaisons de la configuration et du schéma relues | Qualifier l'identité de la base logique | UnderReview |
| [SEC-086](Findings/UnderReview/SEC-086.md) | Retour externe indisponible après interruption laissant `restore_running` — 15/16 | Récupération bloquée si la restauration interne ne peut pas finir | Phases, verrou et API relus | Qualifier la reprise après interruption définitive | UnderReview |
| [SEC-087](Findings/UnderReview/SEC-087.md) | Identifiants hérités pour le premier compte ROOT — 05/16 | Élevée si le site neuf conserve les valeurs d'exemple | Configuration, démarrage sur base neuve et migration relus | Qualifier le refus à la première installation | UnderReview |
| [SEC-088](Findings/UnderReview/SEC-088.md) | Secret d'installation fixe accepté par les usages cryptographiques — 07/08/13/16 | Élevée selon les usages actifs si le secret est hérité | Dérivation des clés, chiffrement et signature de jetons relus | Qualifier le refus et la transition des installations existantes | UnderReview |
| [SEC-089](Findings/UnderReview/SEC-089.md) | HTTPS de l'Updater dépendant du contexte transmis à PHP — 15/16 | Disponibilité et protection du cookie selon la terminaison TLS | Cookie CSRF et comparaison de l'origine relus | Vérifier le schéma et l'autorité reçus par PHP | UnderReview |

États d'une fiche : à confirmer, en attente de décision, correction autorisée,
corrigée à vérifier, vérifiée, risque accepté, reportée ou écartée avec motif.
Une observation écartée conserve sa justification pour éviter de la rouvrir
sans élément nouveau. Une régression réouvre la fiche concernée.

## Priorisation

- **Critique** : compromission étendue, exécution de code ou contrôle global
  avec peu de préconditions ; traiter immédiatement après confirmation.
- **Élevée** : prise de compte, accès inter-Space significatif, fuite de
  secrets ou écriture sensible non autorisée selon un scénario crédible.
- **Modérée** : impact ou préconditions plus limités, abus plausible à contenir.
- **Faible** : portée faible démontrée ; planifier selon le coût et l'exposition.
- **Renforcement** : amélioration préventive sans violation démontrée.

Justifier chaque classement par acteur, exposition, données/actions touchées
et contrôles existants. Documenter la confiance séparément : lecture statique
étayée, reproduction isolée ou hypothèse restant à vérifier. Un score CVSS
éventuel exige son vecteur et ses hypothèses ; ne pas fabriquer de précision.

## Modèle de fiche

```markdown
# SEC-NNN — Titre décrivant le risque

État : à confirmer / en attente de décision / ...
Lots : NN, NN
Révision analysée : SHA
Gravité proposée et justification : ...
Confiance et nature des preuves : ...
Références : CWE et exigence ASVS versionnée, si établies
Observation préparatoire liée : OBS-NNN, si applicable

## Comportement et impact

Attendu, observé, actif touché, acteur, préconditions, exposition et limites.
Préciser si le comportement est volontaire, documenté ou contraire au contrat.

## Preuves

Chemins et lignes à la révision analysée, chaîne entrée → contrôle → effet.
En D : étapes de confirmation minimale à transmettre, sans les exécuter.
En C : reproduction minimale si utile, données factices, résultat attendu/observé.
Protections en aval examinées et raisons de leur efficacité/insuffisance.
Incertitudes restantes, critère de confirmation et contrôle pouvant réfuter la piste.
Aucune valeur sensible ni procédure visant la production.

## Options proposées

Option A : correction, bénéfices, conséquences fonctionnelles et migrations.
Option B : alternative ou limitation, compromis et risque résiduel.
Recommandation et question précise à Yann si un choix est nécessaire.

## Décision courante

Choix explicite de Yann, périmètre autorisé, report ou risque accepté et motif.
Ne pas déduire une autorisation de correction de la seule demande d'analyse.

## Correction et vérification

Révision corrigée, comportement final, tests négatifs et parcours légitimes.
Commandes réellement exécutées, résultats et essais manuels restant à faire.
Validation de concurrence/persistance si nécessaire ; guides mis à jour.
Risques résiduels et conditions de réouverture.
```

## Décisions de périmètre en vigueur

- Dépôt complet et essais locaux isolés ; la production de Yann est la seule
  production actuelle connue. Aucun scan ni essai actif de cette installation
  n'est autorisé par le cadrage ; `tests.yanntassy.fr` reste à préserver.
- Actualiser les documents et inventaires en place, sans copies historiques
  inutiles ; conserver les preuves utiles aux constats et à leurs corrections.
- Mode courant : détection seule, fiches UnderReview prêtes à reprendre ;
  confirmation distincte par Yann ou une autre IA. Aucun nouveau test/sonde
  pendant D. Conserver les preuves acquises, sans déclasser les défauts établis.
- Décision de Yann avant correction ; SEC-014 conserve les conditions de
  suppression actuelles et leur effet global. Le correctif SEC-013 est vérifié
  unitairement sur le périmètre décidé.
- Contrôles proportionnés ; confier les essais visuels simples à Yann et lui
  demander son aide avant un banc navigateur complexe ou un contrôle externe.
- Médias/HLS publics par URL ; administrateurs de Space et auteurs de scénarios
  de confiance limitée ; automatisation activée selon Yann. Composition exacte
  et configuration de son installation non inspectées.
- SEC-008/011/012 : corrections autorisées et vérifiées localement ; ne pas
  déduire le déploiement ni une sécurité globale de ces preuves ciblées.
- SEC-006 : classement motivé par le retrait de l'avis, sans changement
  de version. SEC-009 : comportement de déconnexion à décider après
  réexamen. SEC-010 : protection Host/proxy non attestée par l'hypothèse mutualisée.
- DOC-002/004/005 sont des écarts de guides ; DOC-003 est un contrat
  FileResponse à réexaminer avec ses nouveaux consommateurs, sans exploitation
  démontrée ni correction décidée.
- Findings par état, Reports pour les analyses, Evidence pour les preuves et
  Inventories pour les exports. Git conserve les états remplacés.

## Preuves utiles et reprise

- [Lot 02](Reports/LOT-02.md), [preuves](Evidence/LOT-02/README.md) et
  [Composer](Evidence/LOT-02/ComposerRefresh/README.md) : versions/avis et
  corrections rattachés à leurs sources, pas aux verrous courants.
- [Lot 03](Reports/LOT-03.md), [preuves](Evidence/LOT-03/README.md) et
  [correctifs](Evidence/LOT-03/Fixes/README.md) : analyse HTTP et refus ciblés.
  Les inventaires courants remplacent les anciens exports de cadrage ; les
  fichiers de preuve restent identifiés par la révision du rapport.
- [Plan](PLAN.md) et [point de reprise](Reports/CONTINUATION.md) : ordre conseillé,
  nouveaux sous-lots et commandes de lancement. Aucun lot lancé automatiquement.

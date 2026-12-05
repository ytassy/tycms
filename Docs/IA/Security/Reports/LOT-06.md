# Lot 06 — Sessions

État : **06-D passage ciblé de détection terminé ; C/R différées**.
Révision analysée : `8fd311b10c12045493e9cb58b1f67598c203a452`.
Le diff de `src` depuis la révision applicative du lot 05 (`9e6a389`) est vide.
Ce passage reprend la priorité explicitée dans LOT-05. Aucun code applicatif,
configuration, dépendance ou test modifié ; aucune session réelle utilisée.

## Conclusion et couverture

Une nouvelle piste est enregistrée : [SEC-023](../Findings/UnderReview/SEC-023.md),
session SQL inactive chargée et rafraîchie avant nettoyage. Elle reste à confirmer,
avec les préconditions de connaissance de la clé et de conservation de la ligne.
Les protections de révocation et les limites déjà suivies ne sont pas de nouveaux
constats. Aucune conclusion de sécurité globale du lot ou de l'hébergement.

| Bloc | Lecture effectuée | Résultat et limites |
| --- | --- | --- |
| Chargement HTTP / identité | Application::initialiseOrThrow, Request::cookie, construction WebRequest, runner, hook Core et ControllerManager, AclHelper | Session chargée avant les routes ; pas de contrôle central d'âge ou de statut du compte repéré sur ce parcours. Les WF peuvent recontrôler le compte. |
| SQL | DatabaseSession lu intégralement, schéma initial et modèle ORM Session | SEC-023 ; clé aléatoire, SQL paramétré, nouvelle session invitée si clé inconnue. Pas de SQL réel ni d'essai concurrent. |
| PHP | PhpSession lu intégralement, configurations base/exemple et options du wrapper | strict_mode, HttpOnly et SameSite=Lax ; Secure=true dans la configuration de base. Expiration déléguée à PHP/son stockage, sans comparaison d'âge applicative. Stockage, GC et options de production inconnus. |
| Connexion / fixation | WFUser::loginUser/registerUser, rotation au retour WFSso, setUser/CSRF | Rotation avant affectation de l'identité locale et SSO ; ancien identifiant SQL supprimé, session_regenerate_id(true) en PHP. Protocole OIDC complet au lot 07 ; concurrence non exercée. |
| Révocation / déconnexion | SessionManager, UserController::logout, blocage UserAdminHelper, WFAdminUser::updatePassword, parcours de révocation Mon compte/récupération | Suppression SQL et mémoire courante ; limite PHP déjà documentée. SEC-009, SEC-013 et SEC-021 restent ouverts sur leur périmètre. |
| RunSession / état navigateur | RunSession intégral, points de construction AutomationRunExecutor/McpCodeRunner/JobWorker, BrowserSessionPropertyHelper intégral | RunSession n'accède ni au cookie ni au stockage PHP/SQL ; l'identité vient de l'appelant. L'écriture d'état de scénario exige DatabaseSession et impose préfixe Space, types simples et plafond par valeur. Autorisations des moteurs au lot 12. |

## Expiration SQL : SEC-023

Le SELECT ne vérifie que la clé. Le timestamp et le compteur sont actualisés
avant le DELETE d'inactivité ; l'âge initial n'est plus disponible à ce contrôle.
Le cookie est renouvelé pour `session_lifetime`, 3600 secondes par défaut.
Sa date côté navigateur n'est pas une preuve d'expiration opposable au serveur.

Une requête survenue après expiration peut déjà avoir nettoyé la ligne : le
trafic et la purge limitent donc le scénario. Une clé inconnue, déconnectée,
remplacée ou révoquée en SQL ne récupère pas l'ancienne identité par ce chemin.
La fiche contient les témoins minimaux pour la phase C, sans test écrit ni lancé.

## Révocation et statut du compte

`SessionManager::deleteUserSessions()` supprime les lignes par `user_id` en mode
database, puis détruit la session courante si elle appartient à ce compte.
Le chargement d'une clé supprimée crée une identité invitée. Les écritures
ordinaires de DatabaseSession utilisent UPDATE, sans recréer une ligne supprimée.
Une requête ayant déjà chargé l'identité peut néanmoins poursuivre son traitement
en mémoire ; la concurrence avec rotation/révocation n'est pas validée ici.

- [SEC-021](../Findings/UnderReview/SEC-021.md) : le parcours administratif du
  changement de mot de passe ne révoque pas les sessions dans le code lu.
  Le chargement SQL ne lie pas non plus la session au hash courant. La piste
  reste UnderReview ; pas de session ancienne rejouée ni nouveau test.
- [SEC-013](../Findings/Confirmed/SEC-013.md) : en mode PHP, les autres sessions
  ne sont pas détruites au blocage, et le calcul ACL lu ne filtre pas `blocked`.
  Le cas navigateur reste une variante statique déjà décrite dans la fiche ;
  les WF comme Mon compte refusent explicitement le compte bloqué. La preuve
  acquise sur les scénarios auteur n'est pas étendue à un navigateur réel.
- [SEC-009](../Findings/Confirmed/SEC-009.md) : le logout détruit l'état de la
  session, mais son déclenchement GET reste le défaut déjà établi au lot 03.
  En PHP, destroy ne supprime pas explicitement le cookie ; cela ne prouve
  pas une persistance authentifiée après destruction du stockage.

## PHP, cookies et limites à transmettre

Le wrapper PHP configure cookie_lifetime/gc_maxlifetime et le mode strict,
puis fusionne `session_php_start_options`. Il ne compare pas une date
d'authentification ou de dernière activité avant de rendre `user_id`.
Le commentaire « données gardées 1h après dernière activité » ne suffit pas à
attester un refus strict : relever le gestionnaire PHP, son nettoyage et les
options effectives avant de qualifier ce cas. Aucun défaut PHP confirmé ici.

Le cookie SQL est host-only, HttpOnly et SameSite=Lax ; Secure dépend de la
détection HTTPS. L'absence de Domain explicite ne crée pas une séparation des
Spaces d'un même hôte : le compte est global et le Space est un contexte, les
WF devant autoriser la ressource réelle. Hôtes distincts, HTTPS réel, proxy,
HSTS et cookies observés restent à rapprocher de SEC-010 et du lot 16 avec Yann.
Ne pas déduire une fuite HTTP de la seule présence du code de développement.

`start_date` existe en SQL mais n'est pas utilisé comme durée absolue maximale
dans le gestionnaire lu. Une telle limite demanderait une décision fonctionnelle
distincte ; aucune valeur ni politique nouvelle n'est choisie par cette détection.

La désérialisation SQL autorise les classes PHP. L'entrée directe est la ligne
serveur, pas une chaîne sérialisée reçue du cookie. BrowserSessionPropertyHelper
convertit récursivement en types simples et sérialise lui-même ses valeurs.
Aucune injection d'objet n'est établie sur ce parcours ; les autres producteurs
de données de session et les extensions restent à examiner selon leurs lots.

## Vérifications et reprise

Contrôles réalisés : lecture statique et recherches des usages de session,
expiration, rotation et révocation ; comparaison Git du code depuis le lot 05.
Les tests existants SessionManagerTest et RunSessionTest ont été lus, sans
exécution ; ils ne couvrent pas l'expiration SQL et ne constituent pas une
nouvelle validation. Aucun test applicatif, sonde, environnement, SQL, navigateur,
SMTP, charge ou accès actif de production lancé dans cette phase D.

Les [empreintes de sources](../Evidence/LOT-06/detection-sources.json) portent
les fichiers centraux ; une empreinte n'atteste ni une lecture intégrale de
chaque fichier ni une confirmation. Les contrôles documentaires ont vérifié
le diff (`git diff --check` sans erreur), l'existence de 140 liens locaux des
documents modifiés, les 31 empreintes et l'unicité de SEC-023. Aucun espace
final repéré dans ces documents.

La référence d'empreintes du lot 05 pointait vers un fichier absent du dépôt :
le rapport concerné signale maintenant cette limite, sans fabriquer de preuve
rétrospective. Le point de reprise était aussi resté sur « 05-D en cours »
alors que son rapport indiquait le passage ciblé terminé.

Suite de détection proposée : **12-MCP**, puis 12-jobs et 08-Form selon le plan.
Les confirmations SEC-018/022 restent prioritaires dans une phase distincte ;
SEC-023 est prêt pour une confirmation SQL minimale isolée. Les décisions
SEC-013/014 restent acquises. Aucun lot suivant n'est lancé par ce rapport.

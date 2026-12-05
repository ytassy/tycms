# Lot 07 — SSO et OAuth

Passage ciblé de détection terminé à la révision
`862d5ff139c3e60d5df58e3977f099acec1f53b8`. La comparaison avec la
révision de détection du lot 03 ne relève aucun changement sous `src`.

| Fiche | Observation | Limite de la preuve |
| --- | --- | --- |
| [SEC-051](../Findings/UnderReview/SEC-051.md) | La clé du lien SSO dépend d'un fournisseur et d'un mapping modifiables. | L'impact sur un compte existant dépend de son lien et du changement de configuration. |
| [SEC-052](../Findings/UnderReview/SEC-052.md) | Un changement de serveur de jetons peut conserver le secret client et les autorisations OAuth. | Un appel ultérieur est nécessaire. Aucun consommateur du rafraîchissement dans le socle n'a été retrouvé. |
| [SEC-053](../Findings/UnderReview/SEC-053.md) | Le pilote générique contrôle la forme HTTPS et laisse la résolution au transport HTTP. | Politique réseau et joignabilité réelles inconnues. |
| [SEC-054](../Findings/UnderReview/SEC-054.md) | Les retours partagent un chemin par protocole et utilisent la configuration du fournisseur au moment de l'échange. | Dépend des serveurs d'autorisation enregistrés et des changements de configuration. |
| [SEC-055](../Findings/UnderReview/SEC-055.md) | Le rattachement automatique par e-mail peut remplacer le mot de passe d'un compte global. | Dépend des réglages du Space, du fournisseur, de l'adhésion et de la confiance dans l'adresse. |

## Connexion et liaison OIDC

`UserController::ssoStart()` utilise un POST avec CSRF explicite.
`WFSso::startLogin()` valide le jeton du formulaire publié et le
fournisseur autorisé pour le Space. Le formulaire de connexion et
le secours `login-fb` n'autorisent ni l'inscription ni l'adhésion.
Le retour recontrôle le formulaire d'inscription et les CGU si le
flux venait de Register. La liste du Space doit sélectionner le
fournisseur, et son Space propriétaire est le Space courant ou un
ancêtre. La permission d'administration du fournisseur reste celle
de son Space réel.

Le départ émet un état aléatoire, un nonce et un vérificateur
PKCE S256. La session conserve jusqu'à cinq flux récents, pendant
dix minutes. Le retour consomme son état avant l'échange de code.
La liaison depuis Mon compte contrôle aussi que la session désigne
toujours le compte et le Space du départ. Le workflow refuse une
identité déjà liée à un autre compte et la liaison explicite
préserve le moyen de connexion local. La connexion renouvelle
l'identifiant de session après validation et écriture du lien.
L'atomicité de la consommation d'état entre requêtes concurrentes
avec `DatabaseSession` reste à vérifier. Le code de la session lit
et réécrit un blob de données, tandis que le fournisseur contrôle
également l'usage de son code d'autorisation.

Les deux pilotes OIDC vérifient la signature RS256 puis les claims
d'émetteur, audience, partie autorisée, validité temporelle, nonce
et sujet. Le pilote Google applique un domaine Workspace si
configuré. Les URI de retour sont choisies parmi les URI configurées
selon le schéma, l'hôte et le port, avec un chemin fixe par protocole.
La confiance dans ce contexte HTTP relève de
[SEC-010](../Findings/UnderReview/SEC-010.md). Le retour interne
utilise `AccountReturnPath` et les redirections vers l'IdP passent
par le choix explicite prévu par le framework.

Le mapping du sujet intervient après la validation du JWT
(SEC-051). Le rattachement automatique, distinct de la liaison
explicite, peut réattribuer le moyen de connexion d'un compte
global. Le mode 2 peut accepter un e-mail non vérifié pour un
membre et le mode 1 traite le booléen mappé comme preuve. Cette
lecture confirme le comportement documenté et précise la
confiance nécessaire dans la provenance de l'adresse (SEC-055).

## Intégrations OAuth et transport

- **Départ et retour.** L'API de Mon compte contrôle le CSRF et
  prend l'identité de la session. Le retour OAuth contrôle le
  même utilisateur, le même Space et un fournisseur actif.
  Les deux workflows relisent les endpoints courants à l'échange
  et ne vérifient pas un identifiant d'émetteur dans le retour
  d'autorisation (SEC-054).
- **Jetons.** Les secrets client, les claims liés et les jetons
  OAuth utilisent des usages distincts de `CryptHelper`. Les
  jetons d'intégration restent côté serveur. Le rafraîchissement
  conditionne l'écriture à l'ancienne valeur chiffrée, ce qui
  empêche le rafraîchissement de recréer une ligne supprimée.
  Déconnecter supprime l'autorisation locale sans révocation
  distante, selon le guide. Les changements de destination
  restent à traiter dans SEC-052.
- **Sortie HTTPS.** Le pilote générique refuse les redirections
  et configure huit secondes de délai. Les URL de jetons et de
  clés OIDC ne passent pas par la garde d'adresse publique
  (SEC-053). Le pilote Google utilise les endpoints prévus
  par sa bibliothèque et une URL de clés fixe. Les limites de
  taille de réponse et le comportement effectif du proxy pour
  ces SDK restent à vérifier.
- **Visibilité.** Le modèle masque la configuration, le mapping
  et le secret dans ses projections ordinaires. L'éditeur
  autorisé reçoit les JSON de configuration et un indicateur
  de secret présent. Mon compte ne reçoit ni les données chiffrées
  de liaison ni les jetons.

## Contrôles et travaux restants

Lecture des workflows, clients, paramètres, routes et schémas.
Les tests existants de signature, d'émetteur, d'audience, de nonce,
des conditions de mapping et d'URI de retour ont été repérés. Aucun
test applicatif, appel d'IdP, consentement distant ni accès actif
à la production n'a été réalisé. Les cinq fiches restent **UnderReview**.

Qualifier en priorité les configurations qui peuvent réinterpréter un
lien existant ou rattacher un compte global à partir d'une adresse
(SEC-051 et SEC-055). Les configurations et comptes réellement
déployés, les retours multi-fournisseurs et la concurrence restent
à vérifier. Le [point de reprise](CONTINUATION.md) décrit le passage suivant.

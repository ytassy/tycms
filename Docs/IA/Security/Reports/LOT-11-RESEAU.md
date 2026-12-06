# Lot 11-réseau — Appels externes, IA et SMTP

Passage ciblé de détection terminé sur la révision
`caf30d34e4f5b4c1cfa8042a43d46f8e0d8ebc68`. Le lot 11 reste ouvert.

| Fiche | Constat statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-041](../Findings/UnderReview/SEC-041.md) | Le test SMTP peut conserver le mot de passe enregistré lors d'un changement de destination. | Prioritaire. Un transport joignable et l'authentification SMTP sont nécessaires. |
| [SEC-042](../Findings/UnderReview/SEC-042.md) | Le test SMTP applique les droits du Space sans politique de destination réseau. | Les relais autorisés et leur joignabilité dépendent de l'installation. |
| [SEC-043](../Findings/UnderReview/SEC-043.md) | L'épinglage DNS des clients examinés ne couvre pas la résolution confiée à un proxy HTTP(S) hérité. | La présence du proxy et sa politique n'ont pas été vérifiées. |
| [SEC-044](../Findings/UnderReview/SEC-044.md) | Le détail d'une erreur distante peut remonter dans la réponse de génération d'image. | Le contenu dépend du fournisseur. |
| [SEC-045](../Findings/UnderReview/SEC-045.md) | Un fournisseur IA compatible OpenAI peut garder sa clé lors d'un changement d'hôte. | Le transfert dépend d'un appel ultérieur au fournisseur actif. |

## SMTP et notifications

Le trajet `AdminSpaceController` → `WFSpace::sendTestMail()` →
`MailAdminHelper` → `MailHelper` vérifie le CSRF, la permission sur
le Space, l'activation du courrier et le destinataire. Le helper prépare un
transport SMTP à partir des paramètres soumis et enregistrés. La conservation
du secret de transport est traitée dans SEC-041 et le choix de la destination
dans SEC-042. Le lot 05 couvre séparément l'utilisation du SMTP du Space dans
la récupération globale ([SEC-018](../Findings/UnderReview/SEC-018.md)).

`WebhookUrlGuard` et `CurlNotificationTransport` contrôlent et épinglent
l'adresse en mode destination publique. La possibilité d'autoriser un
relais privé par configuration relève du contrat de notification. Le
[lot 13-notifications](LOT-13-NOTIFICATIONS.md) garde la couverture des
audiences, des droits à la configuration et de la liaison du secret
au profil de livraison (SEC-038).

## Catalogues, iCal et SDK Google

- `SafeDownload` et `PublicUrlGuard` bornent les téléchargements de
  catalogues, contrôlent les adresses et désactivent les redirections
  automatiques. Le [lot 14-catalogues](LOT-14-CATALOGUES.md) couvre les usages
  et le changement de provenance d'une licence (SEC-036). SEC-043 décrit
  la limite commune de l'épinglage côté client.
- `IcalFetcher` accepte HTTP et HTTPS et convertit `webcal` en HTTPS.
  Il contrôle la destination, désactive les redirections et borne à
  cinq millions d'octets les données remises au lecteur après
  décompression, avec 5 s pour la connexion et 10 s au total.
  `IcalEventReader` comporte une borne d'itérations pour l'expansion
  des récurrences. La lecture statique ne mesure pas un budget agrégé
  pour un calendrier complet. Le [lot 12-MCP](LOT-12-MCP.md) couvre
  la permission de publication de l'action.
- `GoogleApiConfig` charge le compte de service chiffré du Space,
  construit le client avec les scopes demandés par l'appelant et
  configure des délais de connexion et de réponse. Les décisions de
  transport du SDK, notamment l'authentification, les redirections et
  le proxy, restent à vérifier à la version installée.

## Fournisseurs IA et client MaxMind

`WFAi` contrôle les droits sur le Space et l'accès au fournisseur
actif, avec une permission supplémentaire pour générer des images.
`AiGatewayHelper` utilise HTTPS, refuse les redirections et borne
le temps et la taille de réponse. Le commentaire du traitement des
erreurs annonce des libellés fixes. Ceux-ci servent au diagnostic
journalisé, tandis que le message public du parcours image peut
contenir du texte distant (SEC-044). La configuration des URL fixes
et des URL compatibles OpenAI suit des règles différentes (SEC-045).

`MaxMindUpdater` utilise une origine HTTPS fixe et permet jusqu'à
trois redirections HTTPS. Il contrôle l'IP de la connexion finale
après le transfert. Ce contrôle ne constitue pas une décision de
destination préalable à chaque redirection. La politique de redirection
attendue reste à qualifier avec les autres clients de distribution. Le
[passage GeoLite2](LOT-13-TRACKING-DATAVIZ.md#détection-d--ip-et-geolite2-tracking)
détaille le contrat fournisseur, l'authentification et le contrôle de
destination dans [SEC-076](../Findings/UnderReview/SEC-076.md).

## Contrôles et travaux restants

Lecture statique sur la révision indiquée. Aucun test applicatif,
appel réseau depuis Tycms ni accès actif à la production. La
documentation officielle de libcurl a servi à vérifier le contrat
de résolution avec un proxy. Le test unitaire SMTP existant a été
lu et documente le contrat actuel avec un transport factice.
`git diff --check`, les liens locaux des documents modifiés et
l'unicité des cinq inscriptions au registre ont été vérifiés.
Les fiches restent **UnderReview**.

Les autres clients, notamment OIDC et la distribution, les politiques
effectives du déploiement, les relais SMTP, le transport du SDK Google,
les quotas et la confirmation des effets des outils IA restent à
couvrir. Prioriser la qualification de SEC-041 dans la phase de
confirmation distincte, avec les priorités déjà consignées. La reprise
de la détection suit le [point de reprise](CONTINUATION.md).

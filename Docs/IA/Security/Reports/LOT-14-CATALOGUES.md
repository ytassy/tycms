# Lot 14-catalogues — Publication, confiance et installation

Passage ciblé de détection terminé sur la révision
`40c75cf953fea49ce45805a03ad563237a7d430d`. Confirmation et correction
différées. Le dépôt a évolué depuis 08-Form, notamment sur Tracking.
Cette nouvelle surface n'entre pas dans le sous-lot catalogues.

| Fiche | Piste | Limite de la preuve |
| --- | --- | --- |
| [SEC-033](../Findings/UnderReview/SEC-033.md) | La mise à jour vérifie le paquet avec la source demandée sans l'attacher à la provenance installée | Requête ROOT, source enregistrée, signature et version supérieure requises. |
| [SEC-034](../Findings/UnderReview/SEC-034.md) | Une erreur peut supprimer l'ancienne version et les informations nécessaires à la reprise | Suppose un échec d'une mise à jour autorisée. Aucun test de panne. |
| [SEC-035](../Findings/UnderReview/SEC-035.md) | Dépôt et publication peuvent diverger sur le contenu d'une version | Concurrence entre opérations autorisées à caractériser sur MariaDB. |
| [SEC-036](../Findings/UnderReview/SEC-036.md) | Une licence peut être réutilisée lors du changement de destination d'une source | Modification ROOT suivie d'une consultation. Aucun transfert effectué. |

## Confiance, réseau et ZIP

- `WFExtensionSource` réserve l'administration, la consultation et les
  opérations de pose à ROOT. Les POST gardent le CSRF du runner. Le choix
  du catalogue officiel préremplit la configuration, les catalogues amis
  restent des références de découverte. Le serveur lit la clé configurée
  pour vérifier le paquet. Les changements de provenance et de destination
  de licence restent suivis dans SEC-033/036.
- `ExtensionPackage` vérifie Ed25519 sur les octets originaux avec un
  domaine dédié. Le manifeste lie l'identité, les compatibilités et les
  empreintes du ZIP et des notes. Le client vérifie l'écart de version
  et les versions sources autorisées lors d'une mise à jour. La liste
  distante est une information de catalogue non signée. Le caractère
  exhaustif de cette liste et la fraîcheur cryptographique de la dernière
  version ne font pas partie de la garantie v1.
- Le téléchargement partagé `SafeDownload` vérifie TLS, refuse les
  redirections, filtre les adresses obtenues et transmet l'adresse à
  cURL pour fixer la résolution. Délais et tailles de lecture sont
  bornés. L'exception HTTP locale est propre au mode DEV. Les garanties
  du filtrage par famille d'adresse et le comportement avec proxy sortant
  restent à examiner au lot 11. La lecture n'atteste aucune configuration
  réseau d'hébergement.
- L'inspection bornée du ZIP refuse les sorties de répertoires, les entrées
  spéciales, les collisions et les extensions exécutables connues dans les
  assets. Elle vérifie la cohérence des métadonnées et le manifeste Vite
  lorsqu'il est déclaré. L'extracteur pose les fichiers dans un dossier
  privé avant de les déplacer. Vérifier les types exécutables réellement
  reconnus par le serveur web au lot 16. Le contrôle de syntaxe PHP et la
  signature ne sont pas un confinement du code d'une extension.
- Le script de signature lu attend une clé hors dépôt avec des permissions
  privées, vérifie le paquet, puis vérifie la signature produite. Le
  README du build indique encore que l'installateur n'est pas implémenté.
  Le processus complet de build et la protection des artefacts hors
  catalogues restent au lot 14 général.

## Publication et distribution

L'administration recharge le catalogue et vérifie son Space réel.
L'API de publication distante n'utilise pas l'identité du navigateur.
Elle exige HTTPS hors DEV et présente le jeton au helper qui vérifie
l'empreinte, le catalogue, la capacité, l'état et l'expiration. Le jeton
de dépôt et celui de publication sont séparables. Le créateur est
transmis comme auteur enregistré, sans relecture de ses droits lors
de l'usage du jeton. L'administration du jeton accepte ROOT ou ADMIN
TyCatalog sur le Space du catalogue. Ce droit est déclaré réservé hors
édition des rôles. Le guide de conception ne mentionne que ROOT.

L'observation déjà consignée sur `TyCatalogTokenHelper::authenticate()`
reste visible dans le code : `DateTimeZone` y est instancié sans import
dans un namespace. Le parcours de résolution d'un Bearer de forme valide
peut échouer avant sa décision de validation. C'est un défaut de
disponibilité, distinct de l'expiration par fuseau de SEC-024. Aucun
contournement d'authentification n'a été établi.

Le dépôt local ou distant vérifie la signature, les notes et l'archive
sans charger le PHP. Pour un dépôt distant, les requêtes partent avant
la vérification cryptographique, avec les bornes du téléchargeur et les
droits de dépôt. Pour une première publication, le code revérifie le
stockage local et se repose sur le dépôt pour une référence externe.
La réactivation revérifie les deux modes. Core contrôle le ZIP à
l'installation même si les octets distants ont changé entre-temps.
SEC-035 suit la coordination des statuts et des contenus en concurrence.

La lecture publique filtre catalogue actif, version publiée et canal
autorisé. Les ZIP locaux exigent une archive existante confinée dans
la racine privée et un état sans date de retrait d'archive. Les ZIP
externes sont présentés au client via l'URL de transport. Le détail de
version peut encore former un lien local pour une archive purgée
qui donnera 404 au téléchargement. La portée du cache HTTP et le
comportement des liens publics après retrait restent à vérifier.

## Activation, restauration et désinstallation

Le chargeur d'extensions parcourt les dossiers visibles. Il peut charger
le nouveau PHP pendant la fenêtre annoncée dans le guide, avant que les
migrations de l'extension soient finalisées. L'état de mise à jour est
posé après le déplacement des dossiers. Une coupure avant son écriture
doit être distinguée d'une interruption après sa création. Les migrations
déjà exécutées ne sont pas annulées par une restauration de fichiers.
SEC-034 décrit la perte possible des éléments de reprise lors d'un échec.

La désinstallation exige une installation catalogue chargée, non-Core,
de version cohérente et sans mise à jour préparée. Elle appelle le hook
de l'extension avec ses droits PHP, déplace les dossiers et supprime la
provenance et l'historique de migrations. Les effets du hook et du stockage
restent à qualifier lors des interruptions. Le verrou protège les
opérations qui le prennent, pas le chargement ordinaire de l'application.

## Vérifications et reprise

Lecture statique du WF et des helpers Core, de `ExtensionPackage`,
`SafeDownload`, du chargeur, de la publication et de la distribution
TyCatalog et du script de signature. Les tests existants ont été
inventoriés pour le ZIP, la signature, les chemins, la protection ROOT,
le stockage et la création de jeton. Aucun test applicatif, réseau,
archive construite, installation, clé privée ou production sollicité.

Contrôles documentaires réussis : diff sans erreur, 187 liens locaux
existants et quatre fiches uniques dans le registre. Aucun fichier
applicatif modifié.

Reprendre par 13-notifications, puis 11-réseau. Garder ouverts le build
complet, les interruptions et la concurrence des transitions, ainsi que
les contrôles d'hébergement.

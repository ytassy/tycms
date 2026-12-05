# Lot 10 — Médias et système de fichiers

Passage ciblé de détection terminé à la révision
`24f7b781959de766ba34a605901c5cbe552fd7db`. Le lot reste ouvert.

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-061](../Findings/UnderReview/SEC-061.md) | Le gestionnaire accepte la résolution réelle d'un dossier de Space symbolique comme racine. | Dépend d'un lien déjà présent et des droits disque de PHP. |
| [SEC-062](../Findings/UnderReview/SEC-062.md) | Vérification de version ou de collision, puis écriture distincte. | Concurrence et comportement du système de fichiers non exercés. |
| [SEC-063](../Findings/UnderReview/SEC-063.md) | La création automatique de dossiers ne partage pas le verrou de renommage d'un Space. | Dépend de la concurrence et de la visibilité des écritures SQL. |
| [SEC-064](../Findings/UnderReview/SEC-064.md) | Le build omet le `.htaccess` des polices annoncé par le guide. | Sélection statique vérifiée. ZIP produit et configuration HTTP non vérifiés. |
| [SEC-065](../Findings/UnderReview/SEC-065.md) | Le parcours public HLS contrôle la taille de la clé après avoir chargé le fichier. | Effet de disponibilité dépendant des fichiers et des limites serveur. |

Le renommage d'un fichier en SVG demeure prioritaire
([SEC-056](../Findings/UnderReview/SEC-056.md)). La liste blanche SVG
incomplète reste documentée dans
[SEC-057](../Findings/UnderReview/SEC-057.md).

## Médias et cohérence des écritures

`WFMedia` relit le Space et applique les permissions du gestionnaire.
`MediaHelper` refuse les segments de remontée, les chemins masqués
et les liens symboliques sous la racine résolue. Les URL publiques
encodent les segments, et le sélecteur de ressources revalide le
fichier du Space et son MIME selon le champ. L'isolation du
gestionnaire dépend toutefois de la racine du dossier de Space
(SEC-061). Les fichiers média restent publics par URL selon le
[guide des médias](../../../MEDIAS.md).

Le nom final doit respecter la liste des extensions autorisées.
L'upload, l'écriture de texte et le renommage contrôlent la liste
des extensions réservées à ROOT pour le fichier écrit ou le nom
cible. Déplacer ou supprimer une ressource existante relève de
`MEDIA_CRUD`. Le téléversement en SVG vérifie son contenu avant
publication. L'audit précédent couvre l'écart de validation lors
du renommage en SVG.

L'upload a une taille maximale configurable par fichier, et le
texte éditable est limité à 1 Mio et validé comme UTF-8. Les
remplacements préparent une copie temporaire et tentent de
restaurer l'ancienne en cas d'échec. Le contrôle optimiste de
version et les vérifications de collision précèdent les opérations
de publication (SEC-062). Le renommage du média d'un Space utilise
une transaction et une compensation, tandis que le chargement du
Space peut recréer un chemin manquant (SEC-063).

## Flux HLS

Le helper vérifie le format de la source, le dossier et les
segments admis. Il réécrit la playlist vers les fichiers HLS
autorisés et refuse les autres instructions. Les playlists et
segments sont bornés avant la lecture. Cette limite ne couvre
pas de la même façon les fichiers de clé (SEC-065).

La route renvoie une réponse `no-store`. L'accès est public
par conception et l'encodage historique de la clé dans la réponse
ne lui donne pas de caractère privé. La migration de la clé
claire vers VKEY1 peut écrire sur le disque lors d'une lecture.
Le guide décrit la fenêtre d'accès statique aux anciennes copies
claires. La coordination de cette migration avec les autres
écritures du dossier et son coût effectif restent à vérifier.

## Polices et ZIP

- **Bibliothèque de polices.** L'ajout exige `FONT_ADD` dans un
  Space ou la gestion sur le Space racine. La gestion vérifie
  `FONT_MANAGE` à la racine. Le téléchargement est limité à des
  sources HTTPS déterminées, sans redirections, avec vérification
  des licences, contrôle de format WOFF2 et reconstruction locale
  du CSS. Un verrou commun et des plafonds par installation
  bornent le travail simultané. Le quota total du stockage partagé
  dépend de l'installation. Le build ne sélectionne pas le
  fichier de règles Apache du dossier (SEC-064).
- **Extensions.** Le contrôle de paquet vérifie l'empreinte,
  les racines, les collisions sans distinction de casse, le
  type d'entrée et les tailles annoncées. L'extracteur confine
  les parents, utilise une création exclusive et vérifie au fil
  de la lecture la taille réelle et le CRC. Le
  [lot 14](LOT-14-CATALOGUES.md) conserve le suivi de la signature
  et du cycle d'installation.
- **Système.** `ArchiveInspector` vérifie les racines, liens,
  fichiers spéciaux et collisions explicites. La préparation
  extrait dans un dossier privé, en mode exclusif, après calcul
  de la place nécessaire. L'analyse de l'activation, des
  migrations et des sauvegardes relève du lot 15.

## Contrôles et limites

Lecture statique des workflows, des helpers et de la sélection du
build, avec vérification des fichiers suivis. Aucun test applicatif,
ZIP, accès à un dossier média réel ni appel à un hébergement n'a été
effectué. Les conditions de concurrence, la configuration Apache
effective, le type MIME et le traitement des extensions composées
restent à vérifier au lot 16. Les cinq fiches restent **UnderReview**.

Le [point de reprise](CONTINUATION.md) décrit le passage suivant.

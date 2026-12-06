# Lot 15 — Updater, sauvegardes et récupération

Le premier passage de détection statique porte sur la révision
`ee60eae094cf4cf711ff4b7dc75b61ba12b9d9dc`. Le passage sur la cohérence des
sauvegardes et la récupération suit plus bas. Les phases de confirmation
restent à mener séparément.
[Guide des mises à jour système](../../../SYSTEM_UPDATES.md)

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-080](../Findings/UnderReview/SEC-080.md) | La réponse d'erreur de l'Updater renvoie le message brut de la cause d'une erreur de migration. | Accès lié à un lien actif et aux protections du POST. Aucun secret réel observé. |
| [SEC-081](../Findings/UnderReview/SEC-081.md) | La reprise peut réutiliser un asset dont la copie est complète, mais dont le mode privé n'a pas encore été changé. | Le défaut de service dépend des identités PHP et HTTP et de leurs droits. |
| [SEC-082](../Findings/UnderReview/SEC-082.md) | La configuration des scripts peut désigner un dossier inclus dans un arbre remplacé ou supprimé par l'Updater. | Dépend de l'emplacement choisi. Un dossier indépendant tel que `public/scripts` reste hors des cibles lues. |

## Du paquet signé à la release active

| Étape | Contrôles relevés |
| --- | --- |
| Core, téléchargement | ROOT dans `WFSystemUpdate`. Vérification du manifeste Ed25519, des contraintes de version/PHP et de la taille et de l'empreinte du ZIP. Le cache publie le paquet vérifié sous verrou. |
| Core, préparation | Revérification du cache et extraction dans le stockage de mise à jour. Le verrou `.prepare.lock` protège la réservation de l'opération et la publication du moteur, de ses assets et du point d'entrée. L'état passe de `preparing` à `prepared`. Une préparation interrompue reste réservée pour un reset contrôlé. |
| Updater, point d'entrée | Le nom secret de 256 bits désigne l'opération `prepared`. GET et POST sont explicitement admis. Le POST vérifie le cookie CSRF propre au chemin, sa copie dans l'en-tête et `Origin` si fourni. Le dispatch relit l'état sous le même verrou que la préparation. Les réponses demandent `private, no-store` et `no-referrer`. |
| Updater, copie | Le ZIP est relu et vérifié par SHA-256. L'Updater filtre les entrées, borne tailles et profondeur, sélectionne uniquement la release et ses assets versionnés. Il copie la configuration locale et vérifie son empreinte. Les cibles sont identifiées par la marque de l'opération. |
| Maintenance et activation | Les phases persistées séparent préparation, mise en maintenance, sauvegarde, migrations, activation et remise en ligne. L'activation vérifie le démarrage cible et publie le pointeur `active_release`. La remise en ligne restaure l'état initial de maintenance et clôt l'opération. |

Les verrous sérialisent les opérations d'Updater. La copie reprend en
vérifiant taille et CRC des fichiers déjà présents. La phase `publishing`
peut reconnaître chaque dossier déjà renommé par son marqueur. L'arrêt
après écriture du contenu et avant changement du mode des assets reste un
cas distinct (SEC-081). L'empreinte du ZIP relie les octets lus au paquet
identifié par le manifeste signé. La confiance dans le dossier préparé dépend
ensuite de ses droits d'écriture. Les états JSON sont publiés par fichier
temporaire et renommage.
L'accès au lien est révoqué par l'état de l'opération lors de la clôture ou
d'un reset. La présence du lien dans les journaux HTTP de l'hébergeur et le
traitement de HTTPS par un proxy restent à examiner au lot 16.
[Préparation Core](../../../../src/releases/vdev/core_extensions/Core/Helper/SystemUpdate/SystemUpdatePreparationHelper.php) · [Stockage d'opération](../../../../src/updater/OperationStore.php) · [Préparation de release](../../../../src/updater/ReleasePreparer.php)

## Activation, interruption et nettoyage

La maintenance vérifie la release source et la copie de sa configuration,
puis écrit le booléen `offline` dans la cible avant la source. Une fois la
phase `migrating` persistée, la relance automatique est refusée. L'activation
peut reprendre après la publication du pointeur tant que les configurations
restent en maintenance et que les marques correspondent. La remise en ligne
mémorise `online_running` avant le changement de maintenance, puis clôt la
progression et révoque le lien via l'état global. Avant migration, l'annulation
supprime les cibles marquées et restaure le booléen initial. Après migration,
le retour à la source dépend d'une restauration interne ou de la confirmation
explicite d'une restauration externe. Le contrôle des processus déjà en cours
au moment du passage en maintenance est repris dans SEC-083.
[Transitions de l'Updater](../../../../src/updater/UpdaterService.php)

La publication et l'activation n'écrasent pas le dossier `public/scripts` :
elles ciblent la release et ses assets versionnés, ainsi que les assets du
moteur de mise à jour lors de la préparation Core. Le nettoyage ROOT retire
le paquet, le moteur, le dossier d'opération avec sa sauvegarde et les
anciennes versions numériques, y compris leurs assets. L'interface de
confirmation annonce cette suppression. Le commentaire PHP dans `online()`
annonce encore que le nettoyage conserve la sauvegarde et les releases.
Un répertoire choisi via `custom_js_directory` qui recouvre des assets gérés
peut disparaître (SEC-082). [Scripts personnalisés](LOT-09.md#scripts-javascript-personnalisés) · [Nettoyage](../../../SYSTEM_UPDATES.md#nettoyage-après-clôture)

## Détection D — Sauvegardes et récupération SQL

Lecture statique à la révision `d351d3a55883cd6551fac91564c19c5c974a3e9b`.
Les sources relues sont identiques à celles du premier passage.
[Guide de la sauvegarde MariaDB](../../../MARIADB_BACKUP.md)

| Fiche | Observation statique | Limite de la preuve |
| --- | --- | --- |
| [SEC-083](../Findings/UnderReview/SEC-083.md) | La maintenance bloque les nouvelles requêtes qui la voient. Les écritures en cours ne sont pas drainées. Les événements SQL sont recréés avant les contraintes finales. | Dépend des traitements actifs et de l'ordonnanceur SQL. L'instantané InnoDB reste cohérent pour les lignes qu'il contient. |
| [SEC-084](../Findings/UnderReview/SEC-084.md) | Les deux modes de restauration effacent `sql_mode` et peuvent remplacer un zéro archivé dans une colonne `AUTO_INCREMENT`. | Nécessite une telle valeur en base. Les effets sur les références restent à confirmer. |
| [SEC-085](../Findings/UnderReview/SEC-085.md) | L'empreinte contrôle les paramètres de connexion et le lecteur contrôle le nom du schéma. L'identité de la destination dépend de l'infrastructure. | Suppose un changement vers un autre service avec un schéma homonyme et les mêmes accès. |
| [SEC-086](../Findings/UnderReview/SEC-086.md) | Après une interruption qui laisse `restore_running`, le retour après restauration externe est indisponible même lorsque le verrou est libéré. | Le cas devient bloquant si la restauration interne échoue à se terminer de nouveau. |

### Sauvegarde et migration

La sauvegarde crée un fichier JSONL privé en `0600` dans le dossier de
l'opération. Elle borne son périmètre à la base sélectionnée, refuse les types
de tables non pris en charge et ouvre un instantané InnoDB avant de lire les
lignes. Les lignes sont parcourues en flux et les définitions SQL sont prises
sur la même connexion. Cet instantané fournit une vue des lignes à un moment
donné. Le guide impose de coordonner les autres écritures et le DDL avant
sauvegarde. L'Updater ne vérifie pas cette coordination (SEC-083).
[Instantané MariaDB](https://mariadb.com/docs/server/ha-and-performance/standard-replication/enhancements-for-start-transaction-with-consistent-snapshot)

La bibliothèque contrôle les droits directs pour qualifier la visibilité et
la capacité de restauration. Un manque de droits hors lecture obligatoire
peut produire une sauvegarde `partial`, indiquée dans le JSONL et dans
l'export SQL. L'export dérive du même JSONL contrôlé et possède sa propre
empreinte. Une migration peut démarrer avec une sauvegarde partielle ou après
omission explicite. Pour une sauvegarde partielle, la confirmation de la
disponibilité d'une sauvegarde externe appartient à l'interface et à
l'opérateur. Le serveur vérifie l'état, la maintenance, les marques des
dossiers préparés et les empreintes des sauvegardes présentes selon le parcours.

`migrating` est écrit avant l'appel à la release cible. Le journal SQL des
migrations est complété après chaque exécution réussie sous le verrou du
moteur de migrations. Une interruption après des effets SQL peut donc
laisser une migration partiellement appliquée. Les états `migrating` et
`migration_failed` interdisent de relancer directement l'étape via l'Updater.
L'exécution charge les extensions locales de l'installation. La carte ne
prouve pas l'atomicité ou l'idempotence de chaque migration d'extension.
Le guide prévoit de garder les détails des exceptions d'extension côté serveur.
Le message de la cause transmis dans la réponse JSON est relevé dans SEC-080.
[Appel de la release](../../../../src/updater/MigrationRunner.php) · [Journal des migrations](../../../../src/releases/vdev/framework/DB/Migrations/Migration.php#L110)

### Restauration et retour à la source

La restauration interne exige une sauvegarde complète. Les métadonnées et le
SHA-256 du JSONL sont vérifiés avant effacement. L'archive est lue en entier
pour vérifier le format, la fin, le nom de la base, la structure des lignes et
les droits nécessaires aux `DEFINER`. Le code ouvre ensuite la reconstruction
du schéma courant et insère les lignes avec paramètres. Les contraintes
différées sont rétablies après les données et les objets SQL. Ce contrôle
structurel et d'intégrité ne rejoue pas le DDL à l'avance sur le serveur.
L'identité effective et la préservation des clés particulières restent à
qualifier (SEC-084 et SEC-085).

La restauration externe est une décision explicite de l'opérateur. Le point
d'entrée vérifie la phase et la maintenance, sans valider le schéma obtenu par
l'intervention externe. La compatibilité du SQL manuel, la disponibilité de
la sauvegarde et le retour effectif à la release source dépendent de cette
intervention. La phase `restore_running` distingue une restauration lancée
d'une restauration déclarée terminée. Une interruption peut la laisser en
place, et le retour externe reste indisponible dans cette phase (SEC-086).

## Vérifications et reprise

Les tests existants ont été relus pour le lien et les POST, le ZIP altéré,
la publication interrompue et le nettoyage, ainsi que l'aller-retour MariaDB,
les archives altérées ou partielles, l'échec de migration et le retour à la
source. Les tests de la bibliothèque utilisent des événements désactivés.
Aucun environnement, test applicatif, SQL ou accès à une installation n'a
été lancé pendant ces passages. SEC-080 à SEC-086 restent UnderReview.

La prochaine reprise porte sur la configuration et le déploiement au lot 16,
en séparant les valeurs versionnées des conditions à établir avec Yann sur
l'hébergement. La confirmation des constats du lot 15 reste distincte.

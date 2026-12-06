# Lot 15 — Updater, activation et fichiers locaux

Premier passage de détection statique à la révision
`ee60eae094cf4cf711ff4b7dc75b61ba12b9d9dc`. Le lot reste ouvert pour la revue
détaillée des sauvegardes, migrations et restaurations SQL.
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
au moment du passage en maintenance reste à qualifier avec la sauvegarde.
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

## Vérifications et reprise

Les tests existants ont été relus pour la révocation, la protection des POST,
le rejet du ZIP altéré, la reprise d'une publication interrompue, l'annulation
en maintenance et le périmètre du nettoyage. Aucun test applicatif, ZIP,
migration, restauration ni accès à une installation n'a été exécuté. Les
fiches restent UnderReview. Reprendre par les garanties de cohérence et de
complétude de `DatabaseBackup`, les migrations et le chemin de restauration
interne ou externe, y compris les états après une erreur SQL.

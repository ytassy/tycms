# Constats de sécurité

Une fiche par cause principale, identifiant `SEC-NNN` stable même si son état
change. Le registre courant est dans [SUIVI.md](../SUIVI.md) ; les résultats et
limites du lot sont dans son rapport. Ne pas recopier la fiche dans chaque lot.

| Catégorie | Signification |
| --- | --- |
| `UnderReview` | Piste détectée : applicabilité, preuve ou qualification encore incomplète. À transmettre pour confirmation ; pas une faille établie. |
| `Confirmed` | Défaut étayé par une preuve suffisante (statique et/ou reproduction, limites précisées), en attente de décision ou correction/vérification. |
| `Resolved` | Périmètre de correction décidé et vérifié, avec ses limites et conditions de réouverture. Cela ne prouve pas le déploiement. |
| `AcceptedRisks` | Acceptation **explicite** par Yann, avec motif, périmètre et conditions de réexamen. |
| `Dismissed` | Hypothèse écartée avec preuve et raison conservées. |

Les catégories sans fiche ne nécessitent pas de dossier vide. Déplacer la
fiche et actualiser les liens lors d'un changement d'état ; conserver son ID.
Une dépendance affectée, un scénario applicatif joignable et une exploitation
reproduite sont trois niveaux de preuve différents. La gravité amont n'est
pas attribuée automatiquement au projet.

Les tests PHPUnit de régression d'un correctif restent dans la suite de leur
domaine. Associer aux tests concernés l'attribut `#[Group('SEC-NNN')]` avec
l'identifiant de la fiche. Dans la fiche, lier les tests et indiquer la
commande PHPUnit avec `--group SEC-NNN`. Les preuves historiques restent
attachées à leur révision dans `Evidence/`.

## Passage de la détection à la confirmation

Le mode courant est la détection seule, décrit dans [la méthode](../README.md#méthode-par-sujet--trois-phases-séparées).
Les nouvelles suspicions vont dans `UnderReview`. Ne pas déclasser les constats
déjà étayés pour refléter un changement d'organisation. En confirmation, chercher
à réfuter la piste avant de la promouvoir ; ni un test simplement « vert », ni
l'absence d'un contrôle dans une seule méthode ne suffisent.

Chaque fiche à transmettre contient : acteur et préconditions, comportement
attendu/observé, chaîne de code précise, protections en aval, impact supposé,
ce qui reste inconnu, puis un scénario minimal avec critères de confirmation
et de réfutation. Ne pas coder ce scénario pendant la détection.

## Lot 02

- Résolues localement : [SEC-001](Resolved/SEC-001.md) (Filesystem),
  [SEC-002](Resolved/SEC-002.md), [SEC-003](Resolved/SEC-003.md) et
  [SEC-004](Resolved/SEC-004.md) (trois causes HtmlSanitizer),
  [SEC-005](Resolved/SEC-005.md) (Vue SSR dans le verrou LMS).
- Résolue localement : [SEC-007](Resolved/SEC-007.md), resynchronisation du verrou
  Composer ; seule son empreinte change, 63 paquets identiques et validation
  réussie. Constat de reproductibilité du build, pas de compromission démontrée.
- Écartée sur le périmètre de l'avis retiré : [SEC-006](Dismissed/SEC-006.md),
  picomatch.
- À confirmer : [SEC-046](UnderReview/SEC-046.md), conversion HTML de
  PHPMailer, et [SEC-047](UnderReview/SEC-047.md), résultat SMTP avec STARTTLS.
- Aucun risque accepté. L'ancienne valeur
  SQL de l'historique, déclarée non utilisée en production par Yann, est
  décrite avec ses limites dans le [rapport](../Reports/LOT-02.md#secrets-et-historique).


## Lot 03

- Résolues après autorisation et vérifications locales :
  [SEC-008](Resolved/SEC-008.md) (CSRF du choix de Space),
  [SEC-011](Resolved/SEC-011.md) (redirection interne bornée),
  [SEC-012](Resolved/SEC-012.md) (forme des paramètres et refus 400).
- Confirmée et ouverte : [SEC-009](Confirmed/SEC-009.md), logout GET, faible.
- En étude : [SEC-010](UnderReview/SEC-010.md), Host/proxy, modérée potentielle ;
  protection du serveur non attestée. DOC-003 (en-têtes FileResponse) reste ouvert.
- À confirmer : [SEC-048](UnderReview/SEC-048.md) sur le cache des
  téléchargements authentifiés, [SEC-049](UnderReview/SEC-049.md) sur
  la lecture du corps avant les plafonds métier et
  [SEC-050](UnderReview/SEC-050.md) sur le contrôle d'origine du POST MCP.
- Aucun risque accepté par l'hypothèse mutualisée ; aucun déploiement vérifié.
  Les preuves ne démontrent ni contournement ACL ni compromission de compte.

## Lot 04

- [SEC-013](Resolved/SEC-013.md) : suspension des exécutions sous un compte
  bloqué, vérifiée par tests unitaires. Les e-mails déjà mis en file suivent
  leur livraison habituelle.
- [SEC-014](AcceptedRisks/SEC-014.md) : Yann conserve explicitement les conditions
  actuelles de suppression et leur effet global sur les autres rôles. Cascade
  SQL décrite statiquement ; aucun correctif demandé.

- À confirmer : [SEC-015](UnderReview/SEC-015.md), délégation via réglages
  d'inscription ; [SEC-016](UnderReview/SEC-016.md), retrait de droits hérités
  par détachement d'un groupe. Chaînes statiques, aucun nouveau test exécuté.

- À confirmer : [SEC-017](UnderReview/SEC-017.md), sérialisation du refus ROOT
  lors d'une attribution automatique de rôle ; aucun scénario SQL exécuté.
## Lot 05

- [SEC-018](UnderReview/SEC-018.md) : lien de récupération d'un compte global
  confié au SMTP du Space demandeur ; chaîne statique, confirmation prioritaire
  sans envoi réseau ni compte réel. Aucun correctif effectué.
- [SEC-019](UnderReview/SEC-019.md) : changement d'e-mail sans réauthentification
  pouvant rendre persistante une session compromise (OBS-002), selon éligibilité
  à la récupération locale ; chaîne statique, aucune reproduction.
- [SEC-020](UnderReview/SEC-020.md) : limitation applicative des échecs de connexion
  non repérée ; protection de l'hébergement inconnue, aucune campagne exécutée.
- [SEC-021](UnderReview/SEC-021.md) : révocation des sessions non repérée après
  changement administratif du mot de passe, y compris en mode SQL.
- [SEC-022](UnderReview/SEC-022.md) : changement d'e-mail sous USERS_CRUD pouvant
  permettre une récupération sans USERS_ADMIN ; les comptes ROOT restent protégés.

## Lot 06

- [SEC-023](UnderReview/SEC-023.md) : session SQL inactive chargée et rafraîchie
  avant la purge ; clé déjà connue et ligne encore présente nécessaires.
  Détection statique uniquement, aucun rejeu de session ni SQL exécuté.
- SEC-013 et SEC-021 restent suivis dans leurs fiches : statut bloqué/PHP et
  changement administratif du mot de passe. Aucun nouveau constat en doublon.

## Lot 07

- [SEC-051](UnderReview/SEC-051.md) — Réinterprétation d'un lien SSO
  après modification de la définition d'identité.
- [SEC-052](UnderReview/SEC-052.md) — Secret client et jetons conservés
  après changement de serveur de jetons.
- [SEC-053](UnderReview/SEC-053.md) — Adresses des endpoints génériques
  résolues sans contrôle de destination dans le pilote.
- [SEC-054](UnderReview/SEC-054.md) — Paramètres courants du fournisseur
  au retour d'un flux déjà démarré.
- [SEC-055](UnderReview/SEC-055.md) — Effet global du rattachement
  automatique d'un compte existant par e-mail.

Le [rapport du lot 07](../Reports/LOT-07.md) précise les contrôles
actuels et les conditions propres à chaque piste.

## Lot 09

- [SEC-056](UnderReview/SEC-056.md) — Renommage en SVG sans validation
  de contenu. Confirmation prioritaire.
- [SEC-057](UnderReview/SEC-057.md) — Liste blanche incomplète à la
  racine du SVG et absence de contrôle explicite des instructions XML.
- [SEC-058](UnderReview/SEC-058.md) — Choix d'un scénario de rendu
  validé sans distinguer une sélection nouvelle d'une référence conservée.
- [SEC-059](UnderReview/SEC-059.md) — Budgets des scénarios indépendants
  pour chaque composant rendu.
- [SEC-060](UnderReview/SEC-060.md) — Références d'images de fond des
  composants masqués présentes dans le CSS public.

Le [rapport du lot 09](../Reports/LOT-09.md) détaille les protections
existantes et les limites de ces pistes.

## Lot 10

- [SEC-061](UnderReview/SEC-061.md) — Racine de Space
  symbolique acceptée par le gestionnaire de médias.
- [SEC-062](UnderReview/SEC-062.md) — Vérifications des versions et
  destinations média séparées de leur écriture.
- [SEC-063](UnderReview/SEC-063.md) — Ancien dossier média recréé
  pendant le renommage du dossier d'un Space.
- [SEC-064](UnderReview/SEC-064.md) — Règles Apache des polices
  absentes de la sélection du ZIP système.
- [SEC-065](UnderReview/SEC-065.md) — Clés HLS lues avant limite
  de taille.

Le [rapport du lot 10](../Reports/LOT-10.md) couvre les chemins,
les protections de stockage et les vérifications restantes.

## Lot 12-MCP

- [SEC-024](UnderReview/SEC-024.md) : l'échéance UTC d'un jeton est relue dans
  le fuseau PHP, avec un refus potentiellement tardif ou prématuré.
- [SEC-025](UnderReview/SEC-025.md) : la création autorisée d'un compte peut
  déclencher son e-mail de bienvenue dans l'exécution MCP.
- [SEC-026](UnderReview/SEC-026.md) : les modifications de fichiers médias
  ne participent pas au rollback SQL d'un programme MCP.

Les trois pistes restent à confirmer. Le [rapport](../Reports/LOT-12-MCP.md)
précise la couverture et les limites.

## Lot 12-jobs

- [SEC-027](UnderReview/SEC-027.md) : le ping public reste accessible lorsque
  le déclenchement par le trafic est désactivé.
- [SEC-028](UnderReview/SEC-028.md) : la reprise d'un bail peut relancer un
  job dont l'annulation est demandée ou dont le plafond est atteint.
- [SEC-029](UnderReview/SEC-029.md) : un diagnostic de transport peut être
  conservé sans le masquage du journal mail.

Le [rapport](../Reports/LOT-12-JOBS.md) consigne les protections et les
limites. Les trois pistes restent à confirmer.

## Lot 08-Form

- [SEC-030](UnderReview/SEC-030.md) : le POST ne revalide pas la page ou
  le composant qui a délivré le jeton.
- [SEC-031](UnderReview/SEC-031.md) : le détail d'un run peut exposer des
  valeurs de réponse avec les seuls droits de lecture Automation.
- [SEC-032](UnderReview/SEC-032.md) : masquer la sortie dans le formulaire
  ne retire pas cette sortie de la réponse API.

Les limites de la lecture statique et les protections prises en compte
figurent dans le [rapport](../Reports/LOT-08-FORM.md).

## Lot 14-catalogues

- [SEC-033](UnderReview/SEC-033.md) : le serveur vérifie la source demandée
  sans la lier à la provenance installée.
- [SEC-034](UnderReview/SEC-034.md) : les éléments de restauration peuvent
  disparaître après un échec de mise à jour.
- [SEC-035](UnderReview/SEC-035.md) : dépôt et publication ne partagent pas
  la même protection contre une transition concurrente.
- [SEC-036](UnderReview/SEC-036.md) : une licence enregistrée peut être envoyée
  à la nouvelle origine de la source.

Les quatre pistes restent à confirmer. Le [rapport](../Reports/LOT-14-CATALOGUES.md)
précise leurs préconditions et le reste de la couverture.

## Lot 13-notifications

- [SEC-040](UnderReview/SEC-040.md) : le validateur des événements peut faire
  annuler la révocation d'un jeton de service. Confirmation prioritaire.
- [SEC-037](UnderReview/SEC-037.md) : une livraison peut ignorer la
  désactivation d'une préférence quand l'acteur manque.
- [SEC-038](UnderReview/SEC-038.md) : le secret peut suivre une destination
  modifiée ou rendue dynamiquement.
- [SEC-039](UnderReview/SEC-039.md) : le plafond d'audience ne borne pas le
  nombre total des livraisons d'un événement.

Le [rapport](../Reports/LOT-13-NOTIFICATIONS.md) consigne les protections
existantes et les limites de la détection.

## Lot 11-réseau

- [SEC-041](UnderReview/SEC-041.md) — Réutilisation du mot de passe SMTP
  quand la destination d'essai change. Confirmation prioritaire.
- [SEC-042](UnderReview/SEC-042.md) — Destination SMTP acceptée sans
  politique de relais côté serveur.
- [SEC-043](UnderReview/SEC-043.md) — Résolution confiée à un éventuel
  proxy malgré l'épinglage côté client.
- [SEC-044](UnderReview/SEC-044.md) — Texte d'erreur distant renvoyé pour
  une génération d'image.
- [SEC-045](UnderReview/SEC-045.md) — Clé IA réutilisée après changement
  d'hôte d'un fournisseur compatible OpenAI.

Le [rapport](../Reports/LOT-11-RESEAU.md) consigne les conditions et la
couverture de ces cinq pistes à confirmer.

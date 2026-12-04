# Lot 01 — Cadrage courant de sécurité

Le cadrage identifie les surfaces à examiner ; il ne valide pas les protections.
La révision source est `c1fe3c6fb31f7a50238a162deac0d79a85dffa70`, avec les
métadonnées d'extraction dans [CURRENT.json](Inventories/CURRENT.json).
Les inventaires sont remplacés en place ; Git conserve leurs états précédents.

## Périmètre et décisions

- Dépôt complet : framework, extensions système/installées présentes, frontend,
  dépendances, build, distribution, updater et configurations versionnées.
- Cadrage documentaire seulement : lecture ciblée et extraction de métadonnées,
  sans nouvel audit complet, correction, installation de dépendances ni test
  applicatif/SQL/navigateur ou appel externe.
- La seule production actuelle est celle de Yann ; sa configuration/release
  exactes restent à rapprocher du dépôt avec lui. Aucun test actif de production.
- Médias et HLS publics par URL ; administrateurs de Space et auteurs de
  scénarios de confiance limitée ; automatisation activée selon Yann.
- Les preuves des constats restent utiles pour décider ou vérifier un refus.
  Elles n'établissent pas la couverture des nouvelles fonctions.

## Livrables courants

| Livrable | Contenu et limite |
| --- | --- |
| [Cartographie](CARTOGRAPHIE.md), [entrées](ENTREES.md), [menaces](MENACES.md) | Actifs, acteurs, frontières, entrées HTTP/internes/autonomes et scénarios d'abus. |
| [ROUTES.csv](ROUTES.csv) | 414 déclarations méthode/verbe dans 52 classes annotées ; source/ligne, paramètres, cible repérée et contrats à éprouver. |
| [PERIMETRE.csv](PERIMETRE.csv) | 2019 fichiers présents suivis ou non ignorés hors dossier Security, avec SHA-256 et lots responsables. Configurations ignorées, runtimes et dépendances installées hors export. |
| [Couverture](COUVERTURE.md), [ASVS.csv](ASVS.csv) | 345 exigences ASVS 5.0.0, affectations et preuves attendues ; tous les statuts restent non vérifiés. |
| [Plan](PLAN.md), [suivi](SUIVI.md), [reprise](Reports/CONTINUATION.md) | Priorités, nouveaux sous-lots et constats utiles ; aucune nouvelle fiche de vulnérabilité. |

Les 263 déclarations hors Matrix/Test comprennent 98 GET et 165 POST,
249 API et 14 non API. Parmi ces candidates : 150 POST relèvent du CSRF du
runner, 28 déclarations portent NoTransaction, 63 une exemption WAF et 20 une
annotation ACL. Ces attributs ne démontrent ni autorisation métier ni efficacité.

Le total suppose les extensions facultatives chargées : Form et Automation
sont actifs par défaut, TyCatalog l'est en DEV seulement sauf surcharge.
Matrix ne retourne pas son contrôleur (148 déclarations dormantes) ; Test
est réservé au DEV (3). Les routes de menu dépendent des données SQL ;
les entrées autonomes et les fichiers statiques ne sont pas inclus dans le total.

## Frontières à reprendre

1. ACL/Space réel et comptes de service, puis MCP et exécutions différées.
2. Form : publication/migration, soumission publique, conditions, hôtes,
   réponses, anti-rejeu et captcha PoW.
3. Jobs, audiences et notifications : principal système, droits retirés,
   destinataires, connexions personnelles, SSRF et données conservées.
4. Catalogues : publication Bearer, API publique, signatures/archives, client
   ROOT d'installation/mise à jour/désinstallation et hooks PHP.
5. Réseau Google/iCal, rendu HTML de scénario et préparation de formulaire :
   budgets, restriction des effets, confidentialité des lectures et purification.

## Méthode et limites

L'extracteur PHP existant du lot 03 charge l'autoload et lit les attributs par
réflexion sans instancier contrôleur/attribut, configuration ou Application.
Les déclarations sont rapprochées des listes de contrôleurs et du chargement
conditionnel ; les contrats métier restent des pistes à suivre jusqu'aux effets.

Les fichiers reçoivent un lot et une empreinte, pas un statut « audité ».
Les contrôles documentaires portent sur la cohérence des exports, les chemins,
les liens et le diff. Aucune conclusion de sécurité globale n'est acquise.
Les limites d'hébergement, la release déployée, les menus SQL et les paramètres
réels seront vérifiés avec Yann dans les lots responsables.

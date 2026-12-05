
Salut, j'ai besoin de toi pour réfléchir à une conception technique.
Le but est d'échanger ensemble sur cette conception. Soit créatif pour me proposer de meilleures idées si tu en trouves.

# Mon début de travail de conception

Nouvelle extension (non-core): plg_workgroup

Deux catégories de besoin se détachent:
- Gestion d'équipe, de personnes
- Gestion d'un "groupe de travail"

## Gestion d'équipe
Il faudrait une gestion de "personnel". Chaque "personne" peut (ou pas) être rattachée à un compte Utilisateur.
Une "Personne" est une entité rattachée à un espace de Travail. Elle possède ces caractéristiques:
- Nom
- Prénom
- Email
- Telephone

Il faudrait prévoir la possibilité de créer des "champs personnalisés" qui se définissent par
- Titre
- Type (texte, case à cocher, liste, date, texte riche etc.)
- Visible dans les tableaux
- Triable
- Filtrable

Téléphone et Commentaires serait deux champs perosnnalisé par défaut ajouté en exemple (et donc supprimable). Inutile de ficher dans le code ces deux notions.


Le ui se construit à partir de l'éditeur de page. 1 Nouveau composant: "Liste de personne". Qui affiche un tableau avec sélection des colonnes.
Et possibilité (toujours dans ce composant) de définir des colonnes "action" qui affiche un bouton pour déclencher des action de scénario. (nouveau type de déclencheur de scénario d'automatisation). Possibilité le cocher une liste de personnes et de déclencher une action sur cette liste. Le clic sur l'action pourrait ouvrir une modale pour remplir des paramètres d'action (exemple Texte Riche pour envoi de mail groupé)

Il faudrait prévoir un système de définition des Actions qui pourrait faire une sorte de surcouche du système de scénario. Pour chaque Action on définit:
- Son nom
- Rôle pour l'accès
- Le scénario à executer
- Formulaire utilisateur (qui sert de data pour le scénario)
Le scénarion soit accepter 2 paramètres:  $userIds et $params


## Gestion de groupes de travail


Un groupe de travail est une entité composé de:
- Membres ayant un rôle dessus (Personne et User avec assignation d'un rôle dessus)
- Documents
- Des attributs:
 - Nom
 - ID du Créateur
 - Statut: Publié, Dépublié, Archivé, Corbeille (même codes que pour les pages ou les menus)
 - Option "accessible en invité" (pas de suer connecté) avec un slug défini
 - Champs personnalisés (comme pour les personnes)
 - Définition de la page à afficher (page construite avec l'éditeur de page). La sélection de la page se fait selon une liste de conditions: la première vérifiée est sélectionné. Les conditions sont associé au rôles. ex: [{"role":1, "page":2},{"role":2, "page":1},{"page":3}]
 
Les Documents: l'espace de travail est composé de "Document". Un document est une instance d'un "Modèle de document".
Un modèle de document se caractérise de cette manière:
- Nom
- Type (Texte riche, mini-tableur, pièce-jointe, Formulaire (réponse à un formulaire utilisateur issu de l'extension plg_form), etc.)
- Occurences: unique, unique par personne, multiple
- Créé par défaut

Un espace de travail s'affiche sur une page entière depuis une url via son slug.
Il affiche la page construite avec l'éditeur de page. Dans l'éditeur de page il y aura des composants spéciaux fournis par l'extension.

Exemples de composants:
- Document unique => Affiche un document (lecture/Ecriture selon droit ou paramètre du composant)
- Liste de documents => Affichage en tableau (colonne personnalisable, edition personnalisble, ouverture dans modale personnalisable)
- Paramètre du groupe de Travail
- Bouton d'action personnalisé (tel que défini précemment). Ca affiche le bouton d'action avec son formulaire de paramétrage.

Il faudra sans doute ajouter une amélioration 
 

## Template de groupe de travail


## Idées en vrac

Notions d'établissement => LEs "Personnes" et les "Groupe de travail" pourrait être segmenter par une notion d'établissement ou de Super-groupe ou une autre termonilogie. La notion d'établissement est simple à comprendre mais c'est limitant. Il faudrait trouver un autre terminologie.

Relance: envoi périodique d’un mail aux personnes pour leur demander leur disponibilité
Tableau des Personnes => Colonne "Action" => Déclenche des scénario d'automatisation. Paramétrable le composant de page: on choisit les colonnes

Accès sans connexion. Il faut prévoir qu'un groupe de travail puisse être ouvert via une url privée avec un code sans utilisateur connecté. Certaines personnes ont du mal avec l'informatique

Log et notification: l'extension utilise le système de log et notif existant
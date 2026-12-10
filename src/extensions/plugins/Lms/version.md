# LMS 0.9.0

- Les composants LMS sont des pages du shell d’administration, dans la section
  **LMS** : Catégories, Cours, Topics, Leçons, Commandes, Prérequis et
  Paramètres. L’écran autonome `/administrator/lms` et sa navigation propre
  sont supprimés ; il n’y a ni redirection ni double mode.
- L’édition d’une leçon utilise les routes internes `#/lms/lessons/new` et
  `#/lms/lessons/{id}` dans le shell.
- Le type de menu public **LMS** n’est plus déclaré. Les entrées existantes
  doivent être supprimées manuellement dans les menus ; aucune migration ne
  les supprime automatiquement.
- Une URL par écran dans le shell :
  `/administrator#/lms/categories`, `#/lms/courses`, `#/lms/topics`,
  `#/lms/lessons`, `#/lms/orders`, `#/lms/acceptances`, `#/lms/settings`.
  L’édition d’une leçon a aussi son URL (`#/lms/lessons/new`,
  `#/lms/lessons/{id}`).
- Listes Catégories, Cours, Topics et Leçons avec filtres au-dessus et tableaux
  à largeur automatique.
- CRUD des topics et des leçons : titre localisé, cours/topic, vidéo/audio,
  type gratuit/payant, `[ALL_LESSONS]`, prérequis, statut, ordre et contenu
  riche.
- Page Prérequis (validations préalables) en lecture seule, avec date,
  utilisateur, cours, leçon et empreinte. Elle exige la nouvelle permission
  `plg_lms__ACCEPTANCES`, car elle affiche le compte et l’adresse e-mail des
  personnes qui ont accepté une leçon.
- Page Commandes encore en attente du lot des commandes ; page Paramètres avec
  l’aide d’accès, réservée désormais à `plg_lms__ADMIN`.
- Le formulaire de configuration ne contient toujours pas de paramètres
  provisoires.

- Liste des cours : le composant de page « Liste des cours » affiche les cours
  publiés d’un espace, avec catégories et sous-catégories, tri, cours en
  vedette, cours accessibles seulement, prix, description courte, progression
  et pagination. Il reprend les options de l’ancien addon Joomla.
- Fiche cours publique à l’URL `/{langue}/lms/course/{id}/{slug}` : titre,
  description, prix, programme par topic et message explicite pour un cours
  payant non acheté. Un signet sans slug, ou dont le slug a changé, est
  redirigé définitivement vers l’adresse actuelle ; un cours introuvable, non
  publié ou réservé à un rôle non détenu répond « page introuvable ».
- Les leçons ne sont pas encore cliquables depuis la fiche cours : leur page
  arrive avec le lot des leçons.

- Rôles par cours, topic et leçon : un cours (par sa publication), un topic ou
  une leçon peut être réservé à un rôle du Space du cours, y compris dans un
  cours gratuit. Les visiteurs qui n’ont pas ce rôle ne voient pas le cours dans
  la liste, ni le topic ou la leçon dans le programme, et la progression ne
  compte que ce qui reste visible. Un élément réservé est donc invisible plutôt
  que verrouillé.
- Les listes d’administration des cours et des topics affichent le rôle retenu.

- Page leçon publique : chaque leçon a désormais son adresse
  `/{langue}/lms/lesson/{id}/{slug}`, avec son contenu, la barre latérale du
  cours, la progression, les liens précédent / suivant et un bouton
  « Marquer comme validée ». Un contenu modifié depuis la validation est signalé
  « à revoir ». Une adresse sans slug ou avec un ancien slug est redirigée.
- Acceptation préalable : si une leçon exige d’avoir accepté d’autres leçons,
  la page affiche la liste à accepter avant d’ouvrir le contenu. Un visiteur
  non connecté est invité à se connecter.
- Lecture à voix haute : lecture, pause, arrêt et réglages (voix, vitesse,
  ton, volume) conservés dans le navigateur, avec mise en évidence du passage
  lu. Impression : bouton dédié. Aucun service externe.
- Validation d’une leçon par une coche : la coche tourne pendant
  l’enregistrement puis reste verte ; une leçon déjà validée n’est pas
  renvoyée. La barre de progression se met à jour sans rechargement.
- Un visiteur non connecté peut cocher ses leçons : ses coches et le
  pourcentage restent dans son navigateur.
- Fiche cours : les leçons du programme sont cliquables et un bouton
  « Commencer » ouvre la première leçon accessible.
- Nouveau composant de page « Lien vers un cours ou une leçon » : l’adresse et
  le libellé sont recalculés à l’affichage, jamais figés dans la page.

- Pages cours et leçon : présentation reprise de l’ancien site, avec la barre
  latérale à gauche (titre du cours, progression en pourcentage, topics
  repliables), l’avertissement quand des leçons ont changé depuis la dernière
  visite, et des cases de validation cliquables directement dans la liste.
  La leçon se termine par les boutons Précédent / Suivant, désactivés aux
  extrémités, et la case de validation de la leçon courante.
- Liste des cours : réglages de largeur et de marge des cartes, ouverture
  directe de la première leçon au clic, contenu riche pour l’état vide et
  sélecteur multiple de catégories avec recherche.

- Commandes : un nouvel écran **Commandes** (réservé à la permission
  `plg_lms__ORDERS`) liste les achats par cours et par statut, crée une commande
  manuelle pour un compte existant et change son statut. Une commande payée
  ouvre les leçons payantes sans limite de durée ; un remboursement ou une
  annulation révoque l’accès, la commande étant conservée pour l’historique.

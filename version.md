# Notes de la version en préparation

Ce document présente uniquement les changements utiles aux utilisateurs de Tycms.

## Nouveautés

- Double authentification : application TOTP, SMS (SMS Factor ou OVH SMS), code par e-mail et codes de secours. Un compte peut enregistrer plusieurs applications TOTP et plusieurs numéros SMS.
- Page dédiée `/mfa` après la connexion, avant l'ouverture de la session, et composant de page « Double authentification (MFA) » pour gérer ses moyens.
- Réglages d'espace : MFA obligatoire, MFA facultative pour les connexions SSO, types de moyens autorisés et validation des adresses e-mail par lien.
- Validation d'adresse par e-mail à l'inscription locale et SSO lorsque le fournisseur ne l'atteste pas, avec renvoi du lien à la connexion.


## Changements

- Le changement d'adresse e-mail demande une réauthentification récente et une confirmation par lien envoyé à la nouvelle adresse. L'ancienne adresse reste active jusqu'à validation.
- Un changement d'adresse e-mail administratif exige `USERS_ADMIN` ; le champ est verrouillé sans ce droit.
- Le canal « Récupération des comptes » devient « Sécurité des comptes » et porte aussi les codes MFA et les messages de validation d'adresse.
- La réauthentification protège aussi la liaison SSO, la gestion du MFA et le changement de mot de passe lorsqu'un moyen MFA est actif. Le dialogue propose « Se reconnecter » : après connexion, vous revenez sur la page d'origine avec une confirmation récente.


## Corrections

- Sécurité : une session compromise ne suffit plus à changer l'adresse de récupération, et un administrateur `USERS_CRUD` ne peut plus changer l'adresse d'authentification d'un compte.
- Le MFA est bloqué quinze minutes après vingt tentatives échouées ; les compteurs sont conservés même lorsque la requête renvoie une erreur, y compris après une annulation ou une expiration de la vérification.
- Les sections MFA sans moyen configuré et sans transport disponible sont masquées ; le code de secours est proposé directement au-dessus de la saisie du code.
- SMS Factor : le jeton API enregistré est de nouveau reconnu comme disponible dans l'interface MFA.
- Menus : une entrée protégée par un rôle d’accès n’est plus seulement masquée du menu. Sa page répond désormais « Accès interdit » (403) aux visiteurs qui n’ont pas ce rôle, même par un accès direct. La restriction s’applique aussi aux entrées enfants d’un parent protégé.


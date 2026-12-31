# Chiffrement applicatif

`Core\Helper\Crypt\CryptHelper` est le service partagé de chiffrement de Core.
Les extensions utilisent le service public `$this->coreServices->crypt()` ; le
code Core interne passe par `Core\Helper\BaseHelper`.

```php
$encrypted = $this->coreServices->crypt()->encrypt('secret', 'mon-extension:jeton:v1');
$plainText = $this->coreServices->crypt()->decrypt($encrypted, 'mon-extension:jeton:v1');

// Clé fournie explicitement pour un besoin indépendant de Configuration.secret.
$encrypted = $this->coreServices->crypt()->encrypt('secret', 'mon-extension:jeton:v1', password: $key);
```

Le deuxième argument est un usage stable et distinct pour chaque type de donnée.
Les mêmes usages et la même clé doivent être fournis pour déchiffrer.
Le contexte HKDF est `tycms:crypt:v1:` suivi de l’usage ; ce contexte et le
préfixe de sortie sont stables et participent au contrat de chiffrement.
Si `password` vaut `null`, le helper utilise `Configuration.secret`. Sa valeur
peut être toute chaîne non vide, sans format imposé. Le helper dérive une clé
de 32 octets par HKDF-SHA-256, distincte selon l’usage, puis chiffre avec
AES-256-GCM et un IV aléatoire de 12 octets. Le tag d’authentification fait
16 octets. La sortie `tycmscrypt:v1:` suivie de base64 se stocke dans du texte
ou du JSON. Un mauvais usage, une mauvaise clé ou des données modifiées
provoquent une exception.

La dérivation assure la taille de clé attendue par AES. Choisir une valeur longue
et aléatoire pour `Configuration.secret`, puis la conserver entre déploiements.
En production, le démarrage du site et du moteur de migrations refuse une
valeur vide ou une valeur d'exemple livrée. Avant une mise à jour d'un site qui
utilise encore un secret d'exemple, inventorier les secrets à rechiffrer ou à
ressaisir et les jetons à renouveler. Changer la valeur sans rechiffrer les
données empêche leur déchiffrement. Le logiciel n'effectue aucune rotation
automatique.

Le format antérieur `SsoCrypto` (libsodium) n’est plus lu. Aucun schéma ou
migration de données n’est ajouté pour ce changement. Les secrets fournisseurs
de développement doivent être réenregistrés ; les liens d’identité sont
réécrits lors d’une nouvelle connexion et les autorisations OAuth doivent
être renouvelées pour fournir des jetons lisibles.

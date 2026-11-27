# Datensis Juris – inscription et logo PDF

- `/register` : inscription sans privilèges. Le compte est en attente et ne peut pas se connecter. Le mot de passe est haché, les formulaires utilisent CSRF.
- Un administrateur ouvre Profil client > Utilisateurs, modifie le compte et décoche « En attente de validation ». Les droits administrateur ne sont jamais attribués par l'inscription publique.
- Si aucun administrateur n'existe : `php bin/console app:creer-administrateur` en terminal interactif. Ne pas charger les fixtures de démonstration sur une base de production.
- Profil client > Coordonnées : importer un PNG/JPEG (2 Mo, 800x800 maximum), enregistrer, puis utiliser Aperçu PDF. La même préférence reste disponible dans Préférences générales. Le logo est stocké dans la base existante (JSON), sans migration. Les nouveaux actes autonomes et les documents exportés utilisent ce logo. Les actes PDF déjà enregistrés ne sont pas réécrits.
- Pas de modification du schéma, des fichiers Docker ni de la configuration Doctrine existante. Utiliser le patch pour conserver la configuration du serveur PostgreSQL. L'archive complète reprend la configuration locale de départ (SQLite) : ne pas écraser la configuration de production avec celle de l'archive.

## Déploiement

Appliquer le patch dans le dépôt de développement, vérifier `git diff`, puis committer et pousser. Sur la VM juridique : `git status --short` avant `git pull --ff-only origin main`. Conserver les modifications locales de déploiement et `.env.server`. En cas de conflit, ne pas utiliser `git reset --hard`.

```sh
sudo docker compose --env-file .env.server -f compose.server.yaml up -d --build juris
sudo docker compose --env-file .env.server -f compose.server.yaml exec juris php bin/console importmap:install
sudo docker compose --env-file .env.server -f compose.server.yaml exec juris php bin/console asset-map:compile
sudo docker compose --env-file .env.server -f compose.server.yaml exec juris chown -R www-data:www-data var
sudo docker compose --env-file .env.server -f compose.server.yaml exec --user www-data juris php bin/console cache:clear --env=prod
```

Avant une recréation en production, vérifier la persistance des répertoires d'actes et de fichiers : `var/actes`, et les autres chemins d'uploads du projet, en plus de `var/share`. Sauvegarder les données existantes avant d'ajouter un volume. Le logo lui-même est conservé dans PostgreSQL.

Les accès existants ne sont pas cloisonnés par cabinet : une inscription n'est donc pas une ouverture de compte autonome multi-tenant. Vérifier l'identité du demandeur avant validation. Prévoir une limitation de débit au reverse proxy avant ouverture publique. Aucun envoi d'e-mail de confirmation n'est ajouté.

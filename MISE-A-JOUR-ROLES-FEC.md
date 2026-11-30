# Datensis Juris — trois rôles et import FEC par exercice

## Fonctionnement

- Collaborateur (`ROLE_USER`) : accès aux sociétés affectées, missions, actes, documents, fiches et FEC.
- Chef de cabinet (`ROLE_CHEF_CABINET`) : mêmes accès, plus création de sociétés qui lui sont affectées automatiquement. Pas d'accès à la liste des comptes, aux rôles, aux notifications ni au portefeuille des autres. Les affectations et transferts restent réservés aux administrateurs.
- Administrateur (`ROLE_ADMIN`) : accès global, affectations, gestion des rôles et notifications. Peut modifier le rôle unique d'un autre compte. Sur son propre compte, Administrateur est conservé obligatoirement ; il peut ajouter Collaborateur et/ou Chef de cabinet. Les permissions héritées permettent la connexion même sans rôle Collaborateur explicite. Une modification de rôles peut nécessiter une nouvelle connexion. Aucun formulaire de création de compte par un administrateur ni de modification de mot de passe, nom ou email d'autrui. Les comptes se créent par inscription. Un compte demandant Chef de cabinet est actif immédiatement comme Collaborateur ; la demande est informative, seul l'administrateur peut le promouvoir. Les notifications sont internes, partagées entre administrateurs, pas d'envoi SMTP.
- Les anciens comptes ROLE_PENDING deviennent des collaborateurs actifs. Les comptes ROLE_ADMIN existants restent administrateurs. Les hashes de mot de passe sont conservés.
- Nouveau dossier : étape Import FEC facultative (utile avant les missions, pas obligatoire pour une création d'entreprise). Un FEC par société et clôture, conservé dans une table dédiée ; importer à nouveau la même clôture remplace uniquement cette synthèse après confirmation. L'import vérifie l'en-tête, dates, comptes, montants, équilibre global, SIREN du nom de fichier et refuse les données non conformes à ces contrôles. Formats texte tabulations ou pipe, 18 premières colonnes commerciales, variante Montant/Sens, colonnes supplémentaires permises, 50 Mo et 5 000 comptes distincts maximum. Pas d'XML ni de FEC multi-fichiers agrégés. Le fichier brut, les références de pièces et les auxiliaires ne sont pas stockés. La vérification ne constitue pas un audit fiscal complet ; elle ne vérifie pas l'équilibre écriture par écriture. L'ancien outil Contrôle FEC reste disponible pour ces contrôles de base.
- Après confirmation, un SIREN ou une date de clôture non renseignés peuvent être renseignés depuis le nom du fichier. Les données légales déjà renseignées ne sont pas écrasées. L'identité réelle, le capital légal, les associés, dirigeants, statuts et le bilan officiel ne sont pas déductibles de ce fichier seul. Les données dérivées des comptes sont indicatives.
- À la création d'une mission annuelle, choisir la clôture du FEC dans le formulaire pour préremplir les champs compatibles (clôture, résultat calculé, ventes, report, réserves). Les réponses existantes ne sont pas changées. Vérifier les montants et compléter les champs juridiques avant génération. La source et l'empreinte SHA-256 sont conservées dans les réponses. Une réimportation ne modifie pas les missions existantes.

## Windows (PowerShell)

Le patch est basé sur la version multi-sociétés fournie précédemment, et non sur une copie actuelle de GitHub. Vérifier avant application ; en cas de conflit, ne pas forcer ni remplacer les fichiers serveur.

```powershell
cd C:\Users\Hugo\Documents\juridique-ml2c-conseil
git status --short
git apply --check "$HOME\Downloads\Datensis-Juris-roles-fec.patch"
git apply "$HOME\Downloads\Datensis-Juris-roles-fec.patch"
```

Arrêter le serveur Symfony local, sauvegarder la base locale (si elle est bien var/data.db). Ne pas copier une base SQLite pendant des écritures actives.

```powershell
Copy-Item var/data.db ("var/data-backup-" + (Get-Date -Format yyyyMMdd-HHmmss) + ".db")
php bin/console doctrine:migrations:sync-metadata-storage --env=dev
php bin/console doctrine:migrations:list --env=dev
```

Si la migration multi-sociétés du 27/11 n'est pas enregistrée localement, exécuter la version ciblée ; elle gère désormais SQLite et ignore une colonne dossier_id déjà présente en SQLite. Si le schéma est en désaccord, arrêter et analyser le SQL affiché par `doctrine:schema:update --dump-sql`, sans forcer une suppression.

```powershell
php bin/console doctrine:migrations:execute 'App\Migrations\Version20261127110000' --up --no-interaction --env=dev
```

Appliquer la nouvelle migration (si non exécutée) :

```powershell
php bin/console doctrine:migrations:execute 'App\Migrations\Version20261130100000' --up --no-interaction --env=dev
php bin/console doctrine:schema:validate --env=dev
php bin/console cache:clear --env=dev
```

Tester les trois rôles, inscription, notification, import FEC et génération d'une mission annuelle. Puis envoyer les fichiers modifiés :

```powershell
git add src/ templates/ tests/ config/packages/security_roles.yaml MISE-A-JOUR-ROLES-FEC.md
git diff --cached --stat
git commit -m "Trois roles et import FEC par exercice"
git push origin main
```

## Production (VM juridique)

Prérequis : migration du 27/11 déjà appliquée à PostgreSQL ; tester d'abord sur une copie. Sauvegarder la base, les documents, les volumes et les configurations locales. Sur la VM BDD, utiliser `pg_dump -Fc -d datensis_juris` en tant que rôle autorisé ; vérifier que la sauvegarde peut être lue avec `pg_restore -l` et idéalement restaurée sur une base de test. Sur la VM applicative, sauvegarder `var/actes`, `var/share` et les configurations serveur ; confirmer leur persistance après recréation. Le correctif ne remplace ni Dockerfile, ni compose.server.yaml, ni .env.server, ni config/packages/security.yaml. Le nouveau fichier security_roles.yaml complète la hiérarchie. Les optimisations Apache doivent être dans le Dockerfile, les ressources compilées doivent être reproductibles. Ne jamais utiliser git reset --hard ou git clean pour résoudre un conflit.

```bash
cd ~/datensis-juris
git status --short
git pull --ff-only origin main
sudo docker compose --env-file .env.server -f compose.server.yaml build juris
```

Avant la bascule, vérifier le schéma et les migrations, et planifier une courte maintenance. Arrêter l'ancien conteneur après sauvegarde cohérente des données et documents. Ne pas lancer toutes les anciennes migrations (schéma initial créé manuellement).

```bash
sudo docker compose --env-file .env.server -f compose.server.yaml stop juris
sudo docker compose --env-file .env.server -f compose.server.yaml run --rm --no-deps juris php bin/console doctrine:migrations:sync-metadata-storage
sudo docker compose --env-file .env.server -f compose.server.yaml run --rm --no-deps juris php bin/console doctrine:migrations:execute 'App\Migrations\Version20261130100000' --up --no-interaction
sudo docker compose --env-file .env.server -f compose.server.yaml run --rm --no-deps juris php bin/console doctrine:schema:validate
```

Si la validation ou la migration échoue, ne pas démarrer la nouvelle version. Après validation et confirmation de la persistance des documents :

```bash
sudo docker compose --env-file .env.server -f compose.server.yaml up -d juris
sudo docker compose --env-file .env.server -f compose.server.yaml exec juris php bin/console importmap:install && \
sudo docker compose --env-file .env.server -f compose.server.yaml exec juris php bin/console asset-map:compile && \
sudo docker compose --env-file .env.server -f compose.server.yaml exec --user root juris sh -c 'mkdir -p var/sessions && chown -R www-data:www-data var && chmod 700 var/sessions' && \
sudo docker compose --env-file .env.server -f compose.server.yaml exec --user www-data juris php bin/console cache:clear --env=prod
sudo docker compose --env-file .env.server -f compose.server.yaml ps
```

Se reconnecter. Vérifier la connexion, les droits (y compris les URL directes), la conservation des données et la création d'un dossier, l'import FEC et les notifications. Le déploiement réel n'a pas été effectué. PHP lint, Twig, injection de dépendances, mapping Doctrine et tests autonomes du parseur ont été réalisés. PHPUnit et la synchronisation réelle des bases n'ont pas pu être exécutés ici, faute d'extensions PHP et de pilotes SQL. Tester en développement avant production.

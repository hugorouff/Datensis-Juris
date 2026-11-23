# Datensis Juris

Espace de travail juridique pour le cabinet. Il regroupe les dossiers clients, les missions, les questionnaires et la préparation des documents.

## Parcours métier

1. Ouvrir un dossier et sélectionner une mission ou un modèle adapté.
2. Compléter les rubriques du questionnaire et vérifier les données préremplies.
3. Contrôler l’aperçu PDF à côté du questionnaire et générer les documents proposés par le parcours.
4. Poursuivre avec les étapes disponibles de signature, formalités, archivage ou suivi.

Le portefeuille, les modèles, l’atelier des actes, les clauses et les préférences sont accessibles selon les droits. Le profil client regroupe coordonnées, accès utilisateurs et préférences disponibles. La présence d’une étape dans le parcours ne garantit pas qu’un prestataire externe soit configuré.

## Architecture et installation

L’archive analysée utilise **PHP 8.4+ et Symfony 8.1**, avec Twig, AssetMapper, Doctrine et API Platform. Dompdf et PHPWord servent aux documents. Vérifier les extensions exigées par Composer, notamment GD pour PHPWord si requis par le verrou.

Configurer `DATABASE_URL`, `APP_SECRET` et `DEFAULT_URI`. Installer le pilote PDO adapté à SQLite ou PostgreSQL, puis lancer :

```bash
composer install
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console cache:clear
php -S 127.0.0.1:8000 -t public
```

Sous Windows, `METTRE-A-JOUR.bat` applique la mise à jour sur une installation existante. `INSTALLER-SCI.bat` ou `php bin/console app:installer-questionnaire-sci` ajoute le questionnaire SCI. En production, lancer `php bin/console asset-map:compile` si les ressources sont servies via AssetMapper.

## Mise à jour

Sauvegarder la base et garder `.env.local`. Appliquer les migrations sur la bonne base. Tester un dossier existant, la sauvegarde du questionnaire, la prévisualisation PDF et la génération d’un document.

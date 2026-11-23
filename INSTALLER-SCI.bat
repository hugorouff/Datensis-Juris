@echo off
cd /d "%~dp0"
echo Installation des dependances...
call composer install
if errorlevel 1 goto erreur
php bin/console doctrine:migrations:migrate --no-interaction
if errorlevel 1 goto erreur
php bin/console app:installer-questionnaire-sci
if errorlevel 1 goto erreur
php bin/console cache:clear
if errorlevel 1 goto erreur
echo Ouvrez Missions et dossiers, SCI AGRD IMMO, puis la mission reprise SCI.
pause
exit /b 0
:erreur
echo Installation interrompue. Consultez le message ci-dessus et le fichier README.md.
pause
exit /b 1

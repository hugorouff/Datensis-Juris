@echo off
cd /d "%~dp0"
call composer install
if errorlevel 1 goto erreur
php bin/console doctrine:migrations:migrate --no-interaction
if errorlevel 1 goto erreur
php bin/console cache:clear
if errorlevel 1 goto erreur
echo Mise a jour terminee. Le dossier de creation et son apercu sont disponibles dans les missions Statuts constitutifs.
pause
exit /b 0
:erreur
echo Consultez le message ci-dessus et le README.md.
pause
exit /b 1

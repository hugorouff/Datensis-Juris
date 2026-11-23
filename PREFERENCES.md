# Préférences du cabinet

Les trois onglets du compte Juriactes ont été consultés en lecture seule : Livrables (onglet 0), Questionnaires (1), Autres (2). Aucun paramètre n’a été enregistré sur Juriactes. Le projet regroupe leurs fonctions dans Profil client → Préférences générales, avec sa propre présentation verte.

| Rubrique | Fonction locale |
|---|---|
| Formats | PDF permanent ; Word et HTML facultatifs dans les ZIP et les liens proposés. Un export Word demandé directement reste possible. |
| Présentation | Atelier vert, Classique ou Contraste ; police, taille et interligne. Couleur configurable. Les réglages de présentation complets concernent PDF/HTML ; Word reprend la police de lecture et la taille, avec des polices Office équivalentes. |
| Logo | JPEG ou PNG, 800 × 800 pixels et 2 Mo maximum. Affiché dans les PDF et HTML. Remplacement ou retrait explicite, conservation si aucun fichier fourni. |
| Numérotation | Choix par code de modèle installé/fourni, partagé entre ses exemplaires par personne. Application PDF et Word. La liste de Juriactes contient d’autres modèles qui ne sont pas implémentés ici. |
| Feuilles de présence | Portrait/paysage, compact ou normal ; couverture facultative. Application aux modèles dont le code contient presence ou attendance ; cette préférence ne crée pas de modèle ni de livrable. |
| Questionnaires | Préremplissage du quitus, de la confidentialité maximale et du choix de documents anonymisés, uniquement si la réponse est absente. Ne pas préremplir laisse la réponse vide. Une réponse enregistrée reste prioritaire. |
| Confidentialité des comptes | Choix de préparation dans le questionnaire ; aucune demande au greffe n’est déposée automatiquement et aucune éligibilité juridique n’est déterminée. |
| Documents anonymisés | Choix proposé dans les missions. Dans le dossier de création, Non désactive la production des statuts publics ; Oui conserve la version publique existante. Les autres versions dépendent de modèles disponibles. |
| Création de dossier | Préremplissage expert-comptable, client du cabinet et dossier confidentiel, modifiable avant enregistrement. |
| Dossier confidentiel | Filtrage des listes et contrôle des accès directs aux dossiers, missions, documents, archives et actes. Accès réservé aux collaborateurs affectés et aux administrateurs. Les dossiers existants restent non restreints tant que ce choix n’est pas activé. |
| Nommage | Variables date (AAMMJJ), dossier, id_mission, livrable, type_mission, version_livrable. Sans modèle : nom habituel. Noms sécurisés, extension automatique. La révision commence à 1 et augmente à chaque modification persistée du document. |
| Aperçu | Bouton PDF utilisant les préférences déjà enregistrées. |

## Installer cette version

Conservez votre base `var/data.db`, vos fichiers personnels et `.env.local`. Recopiez le code puis lancez `METTRE-A-JOUR.bat` : une migration ajoute trois réponses au dossier et le numéro de révision des documents. Elle ne supprime aucune réponse. Actualisez avec Ctrl+F5.

PHP 8.4.1 minimum ; l’extension GD reste requise par le projet pour Word et certaines images des PDF. Les préférences existantes d’en-tête et de pied de page sont réutilisées.

## À quoi servent les connecteurs ?

Sur Juriactes, ce sont des intégrations avec des services externes. La page consultée propose notamment Pappers/INSEE (informations d’entreprise), des logiciels comptables tels que MyUnisoft ou Pennylane, Docusign/jesignexpert.com (signatures), le Guichet unique INPI (formalités), Welyb (documents). Leur présence dans le catalogue ne signifie pas qu’ils sont tous configurés pour le compte.

Dans ce projet, les anciennes rubriques Connecteurs/Connexions étaient des pages descriptives, sans API active. Elles sont retirées du profil et des dossiers ; les anciennes adresses redirigent vers les pages utiles. Une liaison Datensis ou un autre service demanderait une intégration distincte, les accès nécessaires et sa configuration. Aucun identifiant ni secret de service tiers n’a été ajouté.

## Vérifications

25 tests, 292 assertions : enregistrement des préférences, formats du ZIP, HTML, noms et révisions, valeurs proposées, conservation des réponses, logo et validation, confidentialité des dossiers avec accès direct/listes, feuille de présence paysage à deux pages avec couverture. Le PDF d’aperçu a été rendu et inspecté. Schéma Doctrine et syntaxe Twig/du conteneur validés.

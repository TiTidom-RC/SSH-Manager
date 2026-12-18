# CLAUDE.md

> **Où reprendre** (versions, chantier en cours, suites ; fait foi sur toute note locale) : `../Documentation/_docs/SSH-Manager/resume-notes.md`, à lire en début de session et à mettre à jour à chaque étape.

## Règles fondamentales

- **Cause racine, jamais de rustine** : un correctif traite la cause, à la source, quel que soit le poids du changement. La stabilité, la propreté et la pérennité du code passent toujours en premier.
- **Historique avant correction** : avant de corriger un comportement qui semble faux, vérifier dans l'historique (commits, changelog, doc) s'il s'agit d'un choix. Un choix ne se change qu'après discussion.
- **Un point à la fois** : chaque correctif est traité, vérifié et commité séparément, sans mélanger plusieurs sujets dans un même lot.
- **Paquet installé** : Jeedom installe le plugin depuis l'archive GitHub (`zipball`), qui applique les `export-ignore` de `.gitattributes`. Tout fichier ou dossier de développement ajouté à la racine (outillage, tests, consignes) y est déclaré `export-ignore`.
- **Plugins clients** : d'autres plugins (Monitoring en premier) appellent les méthodes publiques de SSH Manager (`executeCmds`, `checkConnection`, `closeConnection`…), repérées par `sshmanager::VERSION`. Toute modification de ces méthodes préserve leur fonctionnement ; un changement incompatible n'arrive qu'avec une version majeure, et fait passer `VERSION` à la valeur suivante.

## Workflow Git

- **Commits** : faits exclusivement par l'utilisateur via GitHub Desktop. Ne jamais commiter, pousser ni ouvrir de PR soi-même. En fin de tâche, lister les fichiers modifiés. Quand c'est utile pour garder des commits propres et séparés (par exemple avant d'enchaîner sur une autre tâche), signaler que c'est le bon moment pour committer, en précisant le périmètre du commit.

## Compatibilité PHP

- PHP **8.2 minimum, sans repli 7.4** (Debian 12 est la cible minimum supportée depuis la version 2.0.0) ; le code doit aussi fonctionner en PHP 8.4 (Debian 13). Les syntaxes 8.0+ (`match`, `str_contains`/`str_starts_with`, named arguments, `enum`, `readonly`, union types) sont utilisables librement, sans commentaire `// TODO: PHP X.Y`. Ne pas utiliser de syntaxe > 8.2 (la CI teste 8.2).
- La CI (`checkPHPCompat.yml`, PR vers `beta`) analyse `core/`, `desktop/` et `plugin_info/` avec PHPStan niveau 0 en PHP 8.2 et 8.4.
- Le poste de dev tourne en PHP 8.4 (dans WSL, Debian 13), la version la plus haute, pour faire apparaître les régressions et les `Deprecated` (installation : `../Documentation/_docs/dev-environment-wsl.md`).

## Tests

- PHPUnit 13, installé globalement par Composer dans la Debian WSL (`../Documentation/_docs/composer-wsl.md`, § 6). Lancement depuis PowerShell, à la racine du dépôt (WSL reprend le dossier courant) :

  ```powershell
  wsl -d Debian -- bash tests/run.sh
  ```

  Une suite seulement : ajouter `--testsuite Unit` ou `--testsuite Integration` ; un test : `--filter <nom>`.
- `tests/Unit/` : sans serveur. `tests/Integration/` : contre la distribution WSL `ssh-test` (sshd sur `127.0.0.1:2223`, comptes `sshm-*`, secrets dans `~/.ssh-test/env` ; mise en place : `../Documentation/_docs/ssh-test/README.md`), lancée par l'utilisateur avec sa fenêtre `htop`. Sans elle, ces tests sont sautés avec un message.
- `tests/bootstrap.php` copie le plugin dans `/tmp/sshmanager-tests/plugins/sshmanager/` (lien vers `vendor/`) à côté d'un faux `core/php/core.inc.php` : `sshmanager.class.php` charge le Core par un chemin relatif à son emplacement. Rien n'est écrit dans le dépôt.
- `tests/Support/JeedomCore.php` : faux Core, limité à ce qu'utilise SSH Manager, en mémoire (le vrai Core exige une base de données). Chaque méthode imite celle du vrai Core citée en commentaire ; `log::add` garde les lignes pour les tests (`SshManagerTestCase::logMessages()`). Une méthode du Core ajoutée au plugin est ajoutée au faux Core.
- `tests/Support/HostFactory.php` : hôtes de test (mot de passe, clé). `SshManagerTestCase` remet le faux Core à zéro avant chaque test et ferme les connexions après (cache statique de SSH Manager).
- Code des tests : mêmes règles que le plugin (anglais et camelCase, commentaires en français, syntaxe PHP 8.2 au plus). Chaque nouvelle fonctionnalité ou correction vient avec ses tests.

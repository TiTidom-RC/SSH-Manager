# CLAUDE.md

> **Où reprendre** (versions, chantier en cours, suites ; fait foi sur toute note locale) : `../Documentation/_docs/SSH-Manager/resume-notes.md`, à lire en début de session et à mettre à jour à chaque étape.

## Règles fondamentales

- **Cause racine, jamais de rustine** : un correctif traite la cause, à la source, quel que soit le poids du changement. La stabilité, la propreté et la pérennité du code passent toujours en premier.
- **Historique avant correction** : avant de corriger un comportement qui semble faux, vérifier dans l'historique (commits, changelog, doc) s'il s'agit d'un choix. Un choix ne se change qu'après discussion.
- **Un point à la fois** : chaque correctif est traité, vérifié et commité séparément, sans mélanger plusieurs sujets dans un même lot.
- **Paquet installé** : Jeedom installe le plugin depuis l'archive GitHub (`zipball`), qui applique les `export-ignore` de `.gitattributes`. Tout fichier ou dossier de développement ajouté à la racine (outillage, tests, consignes) y est déclaré `export-ignore`.
- **Propriétés des classes `sshmanager` et `sshmanagerCmd`** : leur nom commence toujours par `_`, statiques comprises. Le Core (`DB::getFields`) prend toute autre propriété pour une colonne de la table `eqLogic` ou `cmd`, et l'enregistrement d'un nouvel équipement échoue (« Unknown column … »). `tests/Unit/JeedomPropertiesTest.php` le vérifie.
- **Plugins clients** : d'autres plugins (Monitoring en premier) appellent les méthodes publiques de SSH Manager (`executeCmds`, `checkConnection`, `closeConnection`…), repérées par `sshmanager::VERSION`. Toute modification de ces méthodes préserve leur fonctionnement ; un changement incompatible n'arrive qu'avec une version majeure, et fait passer `VERSION` à la valeur suivante.

## Workflow Git

- **Commits** : faits exclusivement par l'utilisateur via GitHub Desktop. Ne jamais commiter, pousser ni fusionner soi-même. Une PR se crée (`gh pr create`) seulement à la demande de l'utilisateur, qui la relit et la fusionne : titre `vX.Y.Z` pour un plugin, description courte en français, sans mention d'IA ni donnée privée (nom de machine, adresse). En fin de tâche, lister les fichiers modifiés. Quand c'est utile pour garder des commits propres et séparés (par exemple avant d'enchaîner sur une autre tâche), signaler que c'est le bon moment pour committer, en précisant le périmètre du commit.

## Langue des messages

Le plugin est international (six langues) : seule l'interface est traduite ; tout le reste est en anglais, court et technique, pour se retrouver tel quel dans le code.

| Texte | Langue |
| --- | --- |
| **Interface** : pages et fenêtres (`{{…}}`), erreurs renvoyées aux pages (`core/ajax`), erreur d'une commande lancée depuis le dashboard ou un scénario (`sshmanagerCmd::execute()`), centre de messages (`message::add`) | traduit : texte source en français, `__('…', __FILE__)` ; un détail technique y est cité tel quel |
| **Journal** (`log::add`), tous niveaux, `install.php` compris | anglais, jamais traduit |
| **Messages des exceptions `sshmanager_…`** (destinées aux plugins clients) | anglais : c'est du diagnostic ; le plugin client affiche son propre texte traduit |
| **Textes externes** : phpseclib, système, Core, sortie de la commande | jamais traduits ni reformulés, cités entre parenthèses avec leur origine : `(phpseclib: …)`, `(stderr: …)`, `(error: …)` |

Une même erreur a donc deux textes, un par lecteur : dans l'interface, « La commande SSH a échoué : code de retour 1 (sortie d'erreur : …) », traduit ; dans le journal, `Command exited with code 1 (stderr: …)`.

- **La traduction ne se fait qu'aux points d'entrée de l'interface** : `desktop/`, `core/ajax/` et `sshmanagerCmd::execute()` (avec son aide `failureMessage()`), plus les noms des commandes que le plugin crée pour l'utilisateur (« Rafraichir » dans `postSave()`). Un `__()` ailleurs est une erreur. La classe n'écrit que du diagnostic en anglais (journal, exceptions) ; un point d'entrée qui reçoit une exception l'affiche dans sa propre phrase traduite, avec le message anglais en détail : `sprintf(__('Fichier des modèles de commandes introuvable ou invalide (%s)', __FILE__), $e->getMessage())`. Chaque phrase traduite est écrite en clair dans un `__('…')` : l'outil de traduction ne relève que les textes littéraux.

- **Une phrase entière par message**, les variables insérées par `sprintf` ; jamais de morceaux de phrase collés dans un texte traduit (sa clé de traduction doit rester une phrase entière).
- **Repères jamais traduits** dans chaque ligne de journal : `[hôte][libellé]` (`logPrefix()`), étiquette entre crochets (`[VERSION]`, `[CLEANUP]`, `[RefreshAllInfo]`…).
- **Secrets** : `sshmanager::maskSecrets()` masque ce qui est écrit dans le log (commande, résultat, erreur, message d'exception), avant le remplacement des retours à la ligne ; la commande envoyée, le résultat rendu et l'exception gardent leur contenu. Exception voulue : le journal de phpseclib (« Débogage SSH »). Règle commune à plusieurs plugins, avec ses cas (`tests/Fixtures/mask_secrets_common.json`) : une évolution se fait partout (`../Documentation/_docs/secret-masking-plan.md`).
- **Une exception n'est journalisée qu'une fois**, là où elle est levée (`loggedException()`, qui journalise aussi la classe de l'exception d'origine en debug : `Original exception: …`) ; qui l'attrape ne la réécrit pas.
- **Niveaux** : `error` pour une panne (connexion, authentification ; elle déclenche les alertes Jeedom), `warning` pour une demande à revoir (configuration incomplète, hôte introuvable, commande rejetée) ou un échec qui ne concerne qu'une commande (délai dépassé, connexion perdue, code de retour non nul), `info` pour un événement utile, `debug` pour le détail.
- Les fichiers `core/i18n/*.json` sont générés par GitHub Actions (`translations.yml`) à partir des `{{…}}` et des `__()` : ne jamais les éditer.

Règle commune à tous les plugins de l'auteur, notée avec son suivi dans `../Documentation/_docs/plugin-messages-i18n.md` : la modifier là aussi.

## Compatibilité PHP

- PHP **8.2 minimum, sans repli 7.4** (Debian 12 est la cible minimum supportée depuis la version 2.0.0) ; le code doit aussi fonctionner en PHP 8.4 (Debian 13). Les syntaxes 8.0+ (`match`, `str_contains`/`str_starts_with`, named arguments, `enum`, `readonly`, union types) sont utilisables librement, sans commentaire `// TODO: PHP X.Y`. Ne pas utiliser de syntaxe > 8.2 (la CI teste 8.2).
- La CI (`checkPHPCompat.yml`, PR vers `beta`) analyse `core/`, `desktop/` et `plugin_info/` avec PHPStan en PHP 8.2 et 8.4, au niveau fixé dans `phpstan.neon.dist` (6). Les fonctions appelées par Jeedom (hooks, crons, `postConfig_*`, `install.php`) ont un type de retour (`void` en général) et des paramètres en `mixed`, précisés au besoin par un commentaire `@param`. Seules les méthodes que le Core déclare lui-même (`save`, `toHtml`, `execute`, `dontRemoveCmd`) gardent la signature du Core. Les exceptions de PHPStan (ces méthodes, faux positifs dus aux commentaires de type du Core) sont déclarées dans `phpstan.neon.dist`, chacune avec sa raison.
- Le poste de dev tourne en PHP 8.4 (dans WSL, Debian 13), la version la plus haute, pour faire apparaître les régressions et les `Deprecated` (installation : `../Documentation/_docs/dev-environment-wsl.md`).

## Dépendances (Composer)

- `vendor/` est dans le dépôt (le plugin est installé sans Composer). Mise à jour d'une dépendance, depuis la racine du dépôt dans la Debian WSL : toujours avec `-W` (`--with-all-dependencies`), pour que ses propres dépendances suivent si une future version l'exige : `composer update phpseclib/phpseclib -W`. Puis la suite de tests complète.

## Installation et mise à jour (`plugin_info/install.php`)

- Le Core n'appelle pas `sshmanager_update()` si le plugin est désactivé. Ce qui ne dépend pas de la classe du plugin (ménage des fichiers, conversions simples) va dans `sshmanager_post_plugin_install()`, appelée à chaque installation ou mise à jour, même plugin désactivé ; elle n'utilise jamais cette classe, que le Core ne charge pas dans ce cas.
- À la réactivation, le Core sauvegarde les équipements avant d'appeler `sshmanager_install()`, et ignore une sauvegarde refusée : l'équipement reste désactivé. Une correction des équipements se fait donc à la sauvegarde (`preSave()`, `postSave()`), pas seulement dans `sshmanager_update()`.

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

## JavaScript

- Écouteurs posés sur un élément qui survit à la navigation (`document`, `document.body`, `window`, une fenêtre `jeeDialog`) : mécanisme du Core, avec une fonction nommée préfixée par l'identifiant du plugin, `document.body.unRegisterEvent('click', 'sshmanagerPageClick').registerEvent('click', function sshmanagerPageClick(event) { … })`. Le Core les retire au changement de page, et le retrait par nom évite les doublons quand le script est réexécuté. Jamais de garde `window._…Attached`, ni de fonction rangée sur `window`. Pont jQuery : espace de noms, `$('body').off('evt.sshmanagerBridge').on('evt.sshmanagerBridge', …)`.

# Versions

Les versions de ce niveau. [tests/Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) compare ce document à [composer.lock](../composer.lock), [composer.json](../composer.json), au [Dockerfile](../Dockerfile), à [compose.yaml](../compose.yaml) et à [compose.override.yaml](../compose.override.yaml) : le test échoue si une version ne correspond plus.

Pour lire une contrainte comme `8.2.*` ou `^3.8`, voir [la fiche sur Composer](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md).

## Socle

| Élément | Version | Rôle |
|---|---|---|
| PHP | 8.5.14 | Le langage. Version de l'image Docker. `composer.json` exige 8.5.12 au minimum |
| Symfony | `8.2.*` | Le framework. Les composants Symfony sont limités à cette branche |
| FrankenPHP | 1.14.3 | Le serveur web et PHP, voir [docker.md](docker.md) |
| PostgreSQL | 16 | La base de données, image `postgres:16-alpine` lancée par [compose.yaml](../compose.yaml) |
| Mailpit | v1.35.2 | Le faux serveur d'email, lancé par [compose.override.yaml](../compose.override.yaml) |

La CI demande PHP `8.5` : elle reçoit la dernière version disponible de cette branche.

Le numéro majeur de PostgreSQL apparaît aussi dans [.env](../.env) et dans [ci.yml](../.github/workflows/ci.yml). [DatabaseConfigTest](../tests/Config/DatabaseConfigTest.php) compare `.env` à `compose.yaml`. Rien ne vérifie la CI : en changeant de version, pensez-y.

**Un paquet du système n'a pas de version figée : `linux-libc-dev`.** Il vient de l'image de base et contient des fichiers du noyau Linux, utiles à la compilation. Des failles y ont été corrigées après la construction de cette image. Le `Dockerfile` installe donc la version la plus récente, celle du jour de la construction. La ligne est à retirer quand une image de base plus récente contient la correction.

**Des failles connues restent dans l'image de PostgreSQL.** Relevé du 2 janvier 2027, avec Trivy : des failles graves y sont signalées, alors que c'est la version la plus récente de cette image. Pour PostgreSQL, presque toutes viennent de `gosu`, un petit outil qui ne sert qu'au démarrage. Il faut attendre que leurs auteurs publient une image corrigée, puis la mettre à jour ici.

## Ce que ce niveau utilise de nouveau en 8.2

| Nouveauté | Où |
|---|---|
| Les réglages sous `messenger:` et `mailer:`, et non plus sous `framework:` | [messenger.yaml](../config/packages/messenger.yaml), [mailer.yaml](../config/packages/mailer.yaml) |
| La commande `messenger:show` | [La fiche 2](formations/02-message-et-transaction.md#à-essayer) |
| Les événements `HandlerStartingEvent`, `HandlerSuccessEvent` et `HandlerFailureEvent` | [EmailJournal.php](../src/EventListener/EmailJournal.php) |
| `MessengerAssertionsTrait`, pour les tests | [La fiche 8](formations/08-tester-sans-attendre.md#la-file-en-mémoire) |
| L'option `rate_limiter` du transport d'email. **Le projet ne l'utilise pas** | [La fiche 6](formations/06-pannes-et-nouvelles-tentatives.md#limiter-la-file-pas-le-transport-demail) explique pourquoi |

Beaucoup d'exemples sur Internet écrivent encore `framework: messenger:`. Avec la 8.2, placez le contenu sous `messenger:`, au premier niveau.

## Paquets de production (`require`)

| Paquet | Version | Rôle |
|---|---|---|
| `doctrine/doctrine-bundle` | 3.4.2 | L'intégration de Doctrine dans Symfony |
| `doctrine/doctrine-migrations-bundle` | 4.0.1 | Les migrations |
| `doctrine/orm` | 3.8.0 | L'ORM : l'entité `Appointment`, son dépôt et l'`EntityManager` |
| `symfony/asset` | v8.2.3 | Les adresses des fichiers publics |
| `symfony/clock` | v8.2.3 | L'heure courante, que les tests peuvent fixer, et le type `DatePoint` |
| `symfony/console` | v8.2.3 | Les commandes |
| `symfony/doctrine-messenger` | v8.2.3 | **La file dans une table PostgreSQL**, voir [la fiche 2](formations/02-message-et-transaction.md) |
| `symfony/dotenv` | v8.2.3 | La lecture des fichiers `.env` |
| `symfony/flex` | v2.12.0 | Le plugin Composer qui applique les recettes |
| `symfony/form` | v8.2.3 | Le formulaire de réservation |
| `symfony/framework-bundle` | v8.2.3 | Le cœur de Symfony |
| `symfony/lock` | v8.2.3 | Les verrous des deux limiteurs, voir [la fiche 3](formations/03-creneaux-et-concurrence.md#la-limite-de-20-réservations-par-heure) |
| `symfony/mailer` | v8.2.3 | **L'envoi des emails**, voir [la fiche 5](formations/05-ecrire-un-email.md) |
| `symfony/messenger` | v8.2.3 | **Les messages et le worker**, voir [la fiche 1](formations/01-travail-en-arriere-plan.md) |
| `symfony/rate-limiter` | v8.2.3 | La limite des réservations, et celle des envois |
| `symfony/runtime` | v8.2.1 | Le démarrage de l'application depuis `public/index.php` |
| `symfony/security-csrf` | v8.2.0 | La protection CSRF, sans le reste de la sécurité |
| `symfony/translation` | v8.2.3 | Les messages de Symfony en français |
| `symfony/twig-bundle` | v8.2.3 | L'intégration de Twig |
| `symfony/validator` | v8.2.3 | Les règles de la saisie |
| `symfony/yaml` | v8.2.3 | La lecture des fichiers YAML |
| `twig/extra-bundle` | v3.32.0 | Le chargement des extensions de Twig |
| `twig/intl-extra` | v3.32.0 | Le filtre `format_datetime`, pour les dates en français |

## Paquets de développement (`require-dev`)

| Paquet | Version | Rôle |
|---|---|---|
| `dama/doctrine-test-bundle` | v8.8.0 | L'annulation des écritures en base après chaque test |
| `doctrine/doctrine-fixtures-bundle` | 4.3.1 | La commande `doctrine:fixtures:load`, qui **vide les tables des entités** avant de les remplir |
| `friendsofphp/php-cs-fixer` | v3.96.2 | La mise en forme du code |
| `phpstan/extension-installer` | 1.4.4 | Le chargement automatique des extensions de PHPStan |
| `phpstan/phpstan` | 2.4.1 | L'analyse du code sans l'exécuter |
| `phpstan/phpstan-doctrine` | 2.1.10 | Ce que PHPStan doit savoir de Doctrine |
| `phpstan/phpstan-symfony` | 2.1.3 | Ce que PHPStan doit savoir de Symfony |
| `phpunit/phpunit` | 13.5.7 | Le lancement des tests |
| `symfony/browser-kit` | v8.2.3 | Le navigateur simulé des tests |
| `symfony/css-selector` | v8.2.3 | Les sélecteurs CSS dans les assertions |
| `symfony/maker-bundle` | 1.68.0 | Les commandes `make:*` |
| `symfony/stopwatch` | v8.2.0 | Les durées affichées par le Profiler |
| `symfony/web-profiler-bundle` | v8.2.3 | La barre de debug et le Profiler |

`pcov`, qui mesure la couverture, et `pcntl`, qui permet au worker de s'arrêter proprement, sont des extensions de PHP. Le [Dockerfile](../Dockerfile) les installe dans l'image. Dans la CI, `setup-php` installe `pcov` pour le job `quality`.

## Comment le projet a été créé

```bash
symfony new Junior-Nv3 --version=8.2
cd Junior-Nv3
composer config extra.symfony.docker true
composer config allow-plugins.phpstan/extension-installer true
composer require symfony/orm-pack symfony/twig-bundle twig/extra-bundle twig/intl-extra symfony/asset symfony/form symfony/validator symfony/security-csrf symfony/translation symfony/clock symfony/rate-limiter symfony/mailer symfony/messenger symfony/doctrine-messenger
composer require --dev symfony/test-pack symfony/maker-bundle symfony/profiler-pack orm-fixtures dama/doctrine-test-bundle phpstan/phpstan phpstan/extension-installer phpstan/phpstan-symfony phpstan/phpstan-doctrine friendsofphp/php-cs-fixer
```

`symfony/lock` est arrivé ensuite, quand un essai a montré que des envois simultanés dépassaient la limite :

```bash
composer require symfony/lock
```

## Durée de vie

`php bin/console about` indique la fin de maintenance de Symfony 8.2, en juillet 2027 : ce n'est pas une version à support long. PostgreSQL 16 est maintenu [jusqu'en novembre 2028](https://www.postgresql.org/support/versioning/).

# Arborescence du projet

Chaque dossier et fichier du projet, avec son rôle et son origine. La colonne « Origine » indique qui l'a créé : **écrit** veut dire écrit pour ce projet, **recette** veut dire créé par une [recette Flex](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md), **généré** veut dire créé par un outil. Un nom de commande, comme `make:entity`, dit laquelle. **Repris** veut dire copié d'un niveau précédent.

```text
Junior-Nv3/
├── .github/workflows/    Intégration continue
├── bin/                  Exécutables du projet
├── config/               Configuration de Symfony
├── docs/                 Documentation de formation
├── public/               Seul dossier exposé au web
├── src/                  Code PHP de l'application
├── templates/            Templates Twig, pages et emails
├── tests/                Tests automatisés
├── translations/         Traductions du projet, aucune ici
├── var/                  Cache et couverture (non versionné)
└── vendor/               Dépendances PHP (non versionné)
```

## Racine

| Fichier | Rôle | Origine |
|---|---|---|
| [README.md](../README.md) | Présentation du niveau et démarrage | Écrit |
| [AGENTS.md](../AGENTS.md) | Consignes pour les assistants de code | Recette, puis adapté |
| [LICENSE](../LICENSE) | Licence MIT | Écrit |
| [composer.json](../composer.json) | Les dépendances PHP demandées | Généré, puis complété |
| [composer.lock](../composer.lock) | Les versions exactes installées | Généré par Composer |
| [symfony.lock](../symfony.lock) | Les recettes appliquées | Généré par Flex |
| [Dockerfile](../Dockerfile) | L'image de développement, voir [docker.md](docker.md) | Repris, puis complété |
| [compose.yaml](../compose.yaml) | Les services `app`, `worker` et `database` | Recette pour `database`, écrit pour le reste |
| [compose.override.yaml](../compose.override.yaml) | Mailpit, et les ports publiés sur votre machine seulement | Recette, puis modifié |
| [.dockerignore](../.dockerignore) | Ce qui n'entre pas dans l'image | Repris, puis réduit |
| [.env](../.env) | Les variables par défaut : la base, la file, le serveur d'email et l'adresse des liens | Recette, puis modifié |
| [.env.dev](../.env.dev) | Les variables de `dev`, dont un `APP_SECRET` public | Recette |
| [.env.test](../.env.test) | Les variables de `test`, dont la file en mémoire | Recette, puis complété |
| [.gitignore](../.gitignore) | Ce que Git ne suit pas | Recette, puis complété |
| [.editorconfig](../.editorconfig) | Le format des fichiers pour les éditeurs | Recette |
| [.symfony.local.yaml](../.symfony.local.yaml) | Les réglages du serveur local de la Symfony CLI | Recette |
| [phpunit.dist.xml](../phpunit.dist.xml) | La configuration de PHPUnit, dont l'extension qui annule les écritures | Recette, puis complété |
| [phpstan.dist.neon](../phpstan.dist.neon) | La configuration de PHPStan, au niveau 8 | Repris |
| [.php-cs-fixer.dist.php](../.php-cs-fixer.dist.php) | Les règles de mise en forme | Recette |

Les fichiers `.env.local`, `.env.local.php` et `.env.*.local` sont personnels : Git les ignore, et le projet n'en a pas besoin.

## `.github/workflows/`

| Fichier | Rôle |
|---|---|
| [ci.yml](../.github/workflows/ci.yml) | La CI GitHub Actions, voir [ci-cd.md](ci-cd.md) |

## `bin/`

| Fichier | Rôle | Origine |
|---|---|---|
| [console](../bin/console) | Point d'entrée des commandes Symfony | Recette |
| [phpunit](../bin/phpunit) | Lanceur des tests | Recette |

## `config/`

| Fichier | Rôle | Origine |
|---|---|---|
| [bundles.php](../config/bundles.php) | Les bundles actifs par environnement | Flex, puis complété |
| [routes.yaml](../config/routes.yaml) | Le chargement des routes par attributs | Recette |
| [routes/framework.yaml](../config/routes/framework.yaml) | La route d'aperçu des erreurs, en `dev` | Recette |
| [routes/web_profiler.yaml](../config/routes/web_profiler.yaml) | Les routes du Profiler, en `dev` | Recette |
| [services.yaml](../config/services.yaml) | La déclaration des classes de `src/` comme services, et un écouteur réservé aux tests | Recette, puis complété |
| [preload.php](../config/preload.php) | Une optimisation de `prod`, inutilisée ici | Recette |
| [reference.php](../config/reference.php) et [schema.json](../config/schema.json) | La description de toutes les options, à ne pas modifier | Généré |
| [packages/messenger.yaml](../config/packages/messenger.yaml) | **Les files, les nouvelles tentatives et le routage**, voir [la fiche 6](formations/06-pannes-et-nouvelles-tentatives.md) | Recette, puis réécrit |
| [packages/mailer.yaml](../config/packages/mailer.yaml) | **Le serveur d'email et l'expéditeur**, voir [la fiche 5](formations/05-ecrire-un-email.md) | Recette, puis réécrit |
| [packages/rate_limiter.yaml](../config/packages/rate_limiter.yaml) | Les deux limites : réservations et envois | Écrit |
| [packages/lock.yaml](../config/packages/lock.yaml) | Le magasin des verrous | Recette |
| [packages/routing.yaml](../config/packages/routing.yaml) | L'adresse des liens envoyés par email, `DEFAULT_URI` | Recette, puis complété |
| [packages/framework.yaml](../config/packages/framework.yaml) | Le secret, la langue française, la session et le mode test | Recette, puis complété |
| [packages/doctrine.yaml](../config/packages/doctrine.yaml) | La connexion, les entités et le suffixe `_test` | Recette |
| [packages/doctrine_migrations.yaml](../config/packages/doctrine_migrations.yaml) | Le dossier des migrations | Recette |
| [packages/form.yaml](../config/packages/form.yaml) et [packages/csrf_protection.yaml](../config/packages/csrf_protection.yaml) | Les jetons CSRF sans état | Recette |
| [packages/twig.yaml](../config/packages/twig.yaml) | Les réglages de Twig, dont le thème de formulaire | Recette, puis complété |
| [packages/cache.yaml](../config/packages/cache.yaml), [packages/translation.yaml](../config/packages/translation.yaml), [packages/validator.yaml](../config/packages/validator.yaml), [packages/web_profiler.yaml](../config/packages/web_profiler.yaml) | Les réglages du cache, des traductions, de la validation et du Profiler | Recette |

## `docs/`

| Fichier | Rôle |
|---|---|
| [arborescence.md](arborescence.md) | Ce document |
| [versions.md](versions.md) | Les versions et les paquets |
| [base-de-donnees.md](base-de-donnees.md) | Les rendez-vous, la file et les commandes pour les inspecter |
| [docker.md](docker.md) | Les quatre conteneurs, leur ordre de démarrage et les limites de l'image |
| [ci-cd.md](ci-cd.md) | La CI expliquée étape par étape |
| [formations/index.md](formations/index.md) | L'ordre de lecture et le parcours du code |
| [formations/01-travail-en-arriere-plan.md](formations/01-travail-en-arriere-plan.md) | Message, file, handler et worker |
| [formations/02-message-et-transaction.md](formations/02-message-et-transaction.md) | Tout enregistrer, ou rien, et le rappel différé |
| [formations/03-creneaux-et-concurrence.md](formations/03-creneaux-et-concurrence.md) | L'index unique, le verrou et la limite |
| [formations/04-fuseaux-horaires.md](formations/04-fuseaux-horaires.md) | UTC, Paris et les changements d'heure |
| [formations/05-ecrire-un-email.md](formations/05-ecrire-un-email.md) | Les deux versions, Mailpit et `DEFAULT_URI` |
| [formations/06-pannes-et-nouvelles-tentatives.md](formations/06-pannes-et-nouvelles-tentatives.md) | Les délais, la file des échecs et le rythme d'envoi |
| [formations/07-lien-signe.md](formations/07-lien-signe.md) | La signature, l'expiration et leurs limites |
| [formations/08-tester-sans-attendre.md](formations/08-tester-sans-attendre.md) | Ce que les tests simulent |

## `public/`

| Fichier | Rôle | Origine |
|---|---|---|
| [index.php](../public/index.php) | Le contrôleur frontal | Recette |
| [css/app.css](../public/css/app.css) | La feuille de style du site, pas celle des emails | Repris, puis adapté |
| [js/single-submit.js](../public/js/single-submit.js) | Bloque un second envoi du même formulaire | Repris |

## `src/`

| Fichier | Rôle | Origine |
|---|---|---|
| [Kernel.php](../src/Kernel.php) | Le cœur de l'application. Fixe le fuseau de PHP à UTC | Recette, puis complété |
| [Booking/Booker.php](../src/Booking/Booker.php) | **Réserve et annule**, avec les messages, dans une transaction | Écrit |
| [Booking/SlotCalendar.php](../src/Booking/SlotCalendar.php) | Les créneaux proposés | Écrit |
| [Booking/Slot.php](../src/Booking/Slot.php) | Un créneau, en UTC et à l'heure de Paris | Écrit |
| [Booking/SlotTaken.php](../src/Booking/SlotTaken.php) | L'erreur « créneau déjà pris » | Écrit |
| [Booking/BookingData.php](../src/Booking/BookingData.php) | La saisie du formulaire et ses règles | Écrit |
| [Booking/CancellationLink.php](../src/Booking/CancellationLink.php) | Le lien d'annulation signé | Écrit |
| [Controller/BookingController.php](../src/Controller/BookingController.php) | Le calendrier et la réservation | `make:controller`, puis réécrit |
| [Controller/CancellationController.php](../src/Controller/CancellationController.php) | L'annulation | `make:controller`, puis réécrit |
| [Entity/Appointment.php](../src/Entity/Appointment.php) | Un rendez-vous, et l'index unique partiel | `make:entity`, puis réécrit |
| [Repository/AppointmentRepository.php](../src/Repository/AppointmentRepository.php) | Les créneaux pris, et le rendez-vous encore à venir | `make:entity`, puis complété |
| [Message/AppointmentMessage.php](../src/Message/AppointmentMessage.php) | La base des trois messages : un identifiant | Écrit |
| [Message/SendConfirmation.php](../src/Message/SendConfirmation.php), [Message/SendReminder.php](../src/Message/SendReminder.php), [Message/SendCancellation.php](../src/Message/SendCancellation.php) | Un message par email | Écrit |
| [MessageHandler/SendConfirmationHandler.php](../src/MessageHandler/SendConfirmationHandler.php), [MessageHandler/SendReminderHandler.php](../src/MessageHandler/SendReminderHandler.php), [MessageHandler/SendCancellationHandler.php](../src/MessageHandler/SendCancellationHandler.php) | Relisent le rendez-vous et demandent l'envoi | `make:message`, puis adapté |
| [Mail/AppointmentMailer.php](../src/Mail/AppointmentMailer.php) | Construit et envoie l'email | Écrit |
| [Mail/EmailNotSent.php](../src/Mail/EmailNotSent.php) | L'erreur d'envoi, sans adresse ni lien | Écrit |
| [EventListener/EmailJournal.php](../src/EventListener/EmailJournal.php) | Une ligne de journal par message | `make:listener`, puis réécrit |
| [Form/BookingType.php](../src/Form/BookingType.php) | Le formulaire de réservation | `make:form`, puis adapté |
| [Form/PlainTextTransformer.php](../src/Form/PlainTextTransformer.php) et [Form/Extension/PlainTextExtension.php](../src/Form/Extension/PlainTextExtension.php) | Le refus des caractères de contrôle dans tous les champs texte | Repris, puis adapté |
| [DataFixtures/AppFixtures.php](../src/DataFixtures/AppFixtures.php) | Les six rendez-vous de démonstration | Recette, puis réécrit |
| [Migrations/Version20261217171451.php](../src/Migrations/Version20261217171451.php) | La création des deux tables | `make:migration` |

Les fichiers `.gitignore` de `src/Controller/`, `src/Entity/`, `src/Migrations/`, `src/Repository/` et `translations/` sont vides. Les recettes les créent pour que Git garde ces dossiers.

## `templates/`

| Fichier | Rôle | Origine |
|---|---|---|
| [base.html.twig](../templates/base.html.twig) | Le squelette des pages | Recette, puis adapté |
| [booking/index.html.twig](../templates/booking/index.html.twig) | Le calendrier | `make:controller`, puis réécrit |
| [booking/new.html.twig](../templates/booking/new.html.twig) | Le formulaire, ou « Ce créneau n'est plus libre. » | Écrit |
| [booking/booked.html.twig](../templates/booking/booked.html.twig) | La page après une réservation | Écrit |
| [cancellation/confirm.html.twig](../templates/cancellation/confirm.html.twig) | La question avant d'annuler | Écrit |
| [cancellation/done.html.twig](../templates/cancellation/done.html.twig) | La page après une annulation | Écrit |
| [email/base.html.twig](../templates/email/base.html.twig) et [email/base.txt.twig](../templates/email/base.txt.twig) | Le cadre des emails, en HTML et en texte | Écrit |
| [email/confirmation.html.twig](../templates/email/confirmation.html.twig) et [email/confirmation.txt.twig](../templates/email/confirmation.txt.twig) | La confirmation | Écrit |
| [email/reminder.html.twig](../templates/email/reminder.html.twig) et [email/reminder.txt.twig](../templates/email/reminder.txt.twig) | Le rappel | Écrit |
| [email/cancellation.html.twig](../templates/email/cancellation.html.twig) et [email/cancellation.txt.twig](../templates/email/cancellation.txt.twig) | L'annulation | Écrit |
| [form/theme.html.twig](../templates/form/theme.html.twig) | Le thème des formulaires | Repris, puis adapté |
| [bundles/TwigBundle/Exception/error403.html.twig](../templates/bundles/TwigBundle/Exception/error403.html.twig) | Le lien d'annulation expiré | Écrit |
| [bundles/TwigBundle/Exception/error404.html.twig](../templates/bundles/TwigBundle/Exception/error404.html.twig) | La page 404 | Repris, puis adapté |
| [bundles/TwigBundle/Exception/error429.html.twig](../templates/bundles/TwigBundle/Exception/error429.html.twig) | Trop de réservations en une heure | Écrit |
| [bundles/TwigBundle/Exception/error.html.twig](../templates/bundles/TwigBundle/Exception/error.html.twig) | Les autres erreurs | Repris, puis adapté |

## `tests/`

| Fichier | Rôle |
|---|---|
| [bootstrap.php](../tests/bootstrap.php) | Le démarrage des tests (recette) |
| [TrustedHostsTest.php](../tests/TrustedHostsTest.php) | Un hôte inconnu est refusé, les deux noms locaux sont acceptés |
| [object-manager.php](../tests/object-manager.php) | Ce que PHPStan lance pour connaître les types de Doctrine |
| [AppointmentTrait.php](../tests/AppointmentTrait.php) | La création et la relecture d'un rendez-vous, et la remise à zéro des limites |
| [FakeMailTransport.php](../tests/FakeMailTransport.php) | Le faux serveur d'email, en panne à la demande |
| [VisitorErrorPageListener.php](../tests/VisitorErrorPageListener.php) | Montre aux tests les pages d'erreur des visiteurs |
| [verifier-postgresql.sh](../tests/verifier-postgresql.sh) | Les contrôles du site en marche. PHPUnit ne le lance pas |
| [verifier-panne.sh](../tests/verifier-panne.sh) | La preuve qu'une panne ne perd aucun email. PHPUnit ne le lance pas |
| [verifier-couverture.php](../tests/verifier-couverture.php) | Le seuil de couverture. PHPUnit ne le lance pas |
| [KernelTest.php](../tests/KernelTest.php) | Les dates relues en UTC |
| [Config/DatabaseConfigTest.php](../tests/Config/DatabaseConfigTest.php) | Le garde-fou : PostgreSQL, et la base `app_test` |
| [Entity/AppointmentTest.php](../tests/Entity/AppointmentTest.php) | L'annulation, et la conversion en UTC |
| [Repository/AppointmentRepositoryTest.php](../tests/Repository/AppointmentRepositoryTest.php) | L'index unique partiel, et les créneaux pris |
| [Booking/SlotCalendarTest.php](../tests/Booking/SlotCalendarTest.php) | Les créneaux, week-ends et changements d'heure compris |
| [Booking/BookerTest.php](../tests/Booking/BookerTest.php) | Tout ou rien, avec la vraie file |
| [Controller/CalendarTest.php](../tests/Controller/CalendarTest.php) | La page des créneaux |
| [Controller/BookingTest.php](../tests/Controller/BookingTest.php) | La réservation, ses refus et sa limite |
| [Controller/CancellationTest.php](../tests/Controller/CancellationTest.php) | Le lien signé, modifié, expiré ou réutilisé |
| [Controller/ErrorPageTest.php](../tests/Controller/ErrorPageTest.php) | Les pages d'erreur |
| [Mail/EmailTest.php](../tests/Mail/EmailTest.php) | Le contenu des trois emails |
| [Mail/OutageTest.php](../tests/Mail/OutageTest.php) | Les pannes du serveur d'email |
| [Mail/RateLimitTest.php](../tests/Mail/RateLimitTest.php) | La limite est sur la file, pas sur le transport d'email |
| [Mail/EmailNotSentTest.php](../tests/Mail/EmailNotSentTest.php) | Les adresses et les liens masqués |
| [EventListener/EmailJournalTest.php](../tests/EventListener/EmailJournalTest.php) | Le journal ne nomme personne |
| [Form/PlainTextTransformerTest.php](../tests/Form/PlainTextTransformerTest.php) et [Form/ThemeTest.php](../tests/Form/ThemeTest.php) | Les caractères refusés, et l'affichage des erreurs |
| [DataFixtures/AppFixturesTest.php](../tests/DataFixtures/AppFixturesTest.php) | Les rendez-vous de démonstration |
| [Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) | La cohérence de cette documentation avec le code |

## Dossiers générés

Ces dossiers n'existent pas sur GitHub : ils sont recréés sur chaque machine et ignorés par Git.

| Dossier ou fichier | Contenu | Recréé par |
|---|---|---|
| `vendor/` | Le code des dépendances PHP | `composer install` |
| `public/bundles/` | Les fichiers publics des bundles, s'ils en ont | `assets:install`, lancé par `composer install` |
| `var/cache/` | La configuration compilée, par environnement, et les profils du Profiler | Symfony |
| `var/share/` | Les compteurs des limites | Symfony |
| `var/coverage/` | Le rapport de couverture | `bin/phpunit --coverage-clover` |
| `.phpunit.cache/` et `.php-cs-fixer.cache` | Les caches de ces deux outils | Les outils |

Avec Docker, `vendor/` et `var/` sont propres à chaque conteneur, voir [docker.md](docker.md#le-montage-du-projet-et-les-volumes-anonymes). Les données de PostgreSQL vivent dans le volume Docker `database_data`.

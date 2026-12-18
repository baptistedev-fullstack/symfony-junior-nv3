# Guide de formation : Junior Nv3

Ce guide accompagne la lecture du code. Vous n'avez rien à écrire : ouvrez chaque fiche à côté des fichiers qu'elle cite et suivez les liens. Chaque fiche propose quelques essais à faire soi-même.

## Ce que vous saurez expliquer à la fin

- Pourquoi une page ne doit pas attendre un serveur d'email.
- Comment enregistrer un rendez-vous et ses messages ensemble, ou pas du tout.
- Pourquoi vérifier qu'un créneau est libre ne suffit pas.
- Comment garder 9 h à 9 h après un changement d'heure.
- Pourquoi le nom saisi n'apparaît dans aucun email.
- Ce que devient un message quand l'envoi échoue, et pourquoi un email peut arriver deux fois.
- Ce qu'une signature prouve, et ce qu'elle ne protège pas.
- Ce que les tests simulent, et ce qu'il faut vérifier pour de vrai.

## Ordre de lecture

Chaque fiche suit le même plan : ce que c'est, pourquoi ça existe, où le voir dans ce projet, comment lire ce code, à essayer, les commandes officielles utilisées, à retenir.

| Ordre | Fiche | Question à laquelle elle répond |
|---|---|---|
| 1 | [Le travail en arrière-plan](01-travail-en-arriere-plan.md) | Qui envoie l'email, si ce n'est pas la page ? |
| 2 | [Le message et la transaction](02-message-et-transaction.md) | Que se passe-t-il si tout s'arrête au milieu ? |
| 3 | [Les créneaux et la concurrence](03-creneaux-et-concurrence.md) | Et si deux personnes réservent en même temps ? |
| 4 | [Les fuseaux horaires](04-fuseaux-horaires.md) | 9 h, mais où ? |
| 5 | [Écrire un email](05-ecrire-un-email.md) | Que met-on dans un email, et que n'y met-on pas ? |
| 6 | [Les pannes et les nouvelles tentatives](06-pannes-et-nouvelles-tentatives.md) | Que devient un email qui ne part pas ? |
| 7 | [Le lien signé](07-lien-signe.md) | Comment annuler sans compte ? |
| 8 | [Tester sans attendre](08-tester-sans-attendre.md) | Comment tester demain, et une panne ? |

Commencez par les fiches 1 et 2 : les mots « message », « file » et « worker » servent partout ensuite. Les fiches 3 et 4 peuvent se lire dans n'importe quel ordre. La fiche 6 suppose la 1 et la 2.

Puis trois documents de référence, à lire une fois et à rouvrir au besoin :

- [La base de données](../base-de-donnees.md) : les rendez-vous, et la file des messages.
- [Docker](../docker.md) : les quatre conteneurs, et leur ordre de démarrage.
- [CI/CD](../ci-cd.md) : ce que GitHub vérifie à chaque changement.

Deux autres servent de carte : [l'arborescence](../arborescence.md) et [les versions](../versions.md).

## Parcours du code conseillé

Suivez une réservation, du clic jusqu'à l'email. Le parcours a deux parties, dans deux programmes différents.

### Dans la page : `POST /reserver/{slot}`

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 1 | [templates/booking/new.html.twig](../../templates/booking/new.html.twig) | Le formulaire. [single-submit.js](../../public/js/single-submit.js) bloque un second envoi |
| 2 | [src/Controller/BookingController.php](../../src/Controller/BookingController.php) | `#[RateLimit]` compte l'envoi, avant `new()` |
| 3 | [src/Booking/SlotCalendar.php](../../src/Booking/SlotCalendar.php) | `find()` n'accepte qu'un créneau proposé. Sinon, 404 |
| 4 | [src/Repository/AppointmentRepository.php](../../src/Repository/AppointmentRepository.php) | `takenStarts()` : déjà pris, la réponse est 409 |
| 5 | [src/Booking/BookingData.php](../../src/Booking/BookingData.php) | Les règles de la saisie. Sinon, 422 |
| 6 | [src/Booking/Booker.php](../../src/Booking/Booker.php) | `book()` : une transaction, le rendez-vous, puis deux messages |
| 7 | [src/Message/SendConfirmation.php](../../src/Message/SendConfirmation.php) | Le message : un identifiant, rien d'autre |
| 8 | [config/packages/messenger.yaml](../../config/packages/messenger.yaml) | `routing` l'envoie dans la file `async` |
| 9 | [templates/booking/booked.html.twig](../../templates/booking/booked.html.twig) | Après un 303, la page annonce un email à venir |

La page est finie. Aucun email n'est parti.

### Dans le worker : `messenger:consume async`

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 10 | [compose.yaml](../../compose.yaml) | La commande du service `worker` |
| 11 | [config/packages/rate_limiter.yaml](../../config/packages/rate_limiter.yaml) | `outgoing_email` : le worker attend un jeton |
| 12 | [src/MessageHandler/SendConfirmationHandler.php](../../src/MessageHandler/SendConfirmationHandler.php) | Relit le rendez-vous. Annulé ou commencé, il s'arrête là |
| 13 | [src/Mail/AppointmentMailer.php](../../src/Mail/AppointmentMailer.php) | Construit l'email, et traduit une erreur d'envoi |
| 14 | [src/Booking/CancellationLink.php](../../src/Booking/CancellationLink.php) | L'adresse signée |
| 15 | [templates/email/confirmation.html.twig](../../templates/email/confirmation.html.twig) | Le contenu, avec sa version texte à côté |
| 16 | [src/EventListener/EmailJournal.php](../../src/EventListener/EmailJournal.php) | La ligne du journal |

Si l'étape 13 échoue, le message retourne en file : c'est [la fiche 6](06-pannes-et-nouvelles-tentatives.md). Le rappel suit les étapes 10 à 16 la veille du rendez-vous, avec [SendReminderHandler](../../src/MessageHandler/SendReminderHandler.php).

### L'annulation

Le lien de l'email mène à [CancellationController](../../src/Controller/CancellationController.php). L'ouvrir n'affiche qu'une question. Le bouton appelle `Booker::cancel()`, qui met `SendCancellation` en file, et le worker reprend à l'étape 10.

Ces parcours sont rejoués par [BookingTest](../../tests/Controller/BookingTest.php), [EmailTest](../../tests/Mail/EmailTest.php) et [CancellationTest](../../tests/Controller/CancellationTest.php).

## Déjà vu aux niveaux précédents

Ces sujets ne sont pas réexpliqués ici. Rouvrez la fiche correspondante si un point vous échappe.

| Sujet | Fiche | Ce qui sert dans ce niveau |
|---|---|---|
| HTTP et la requête | [Nv1 : 01-http-et-requete.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/01-http-et-requete.md) | Les méthodes `GET` et `POST`, les statuts 303, 403, 404 et 422 |
| Composer et Flex | [Nv1 : 02-composer-et-flex.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md) | Les recettes de Messenger, de Mailer et de Lock |
| Le routage | [Nv1 : 03-routage.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/03-routage.md) | `#[Route]`, et l'exigence sur `{id}` |
| Les contrôleurs | [Nv1 : 04-controleurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/04-controleurs.md) | `render()` et les redirections |
| Twig | [Nv1 : 05-twig.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/05-twig.md) | L'héritage, qui sert aussi aux emails |
| Configuration et environnements | [Nv1 : 06-configuration-et-environnements.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/06-configuration-et-environnements.md) | Les blocs `when@test`, les fichiers `.env` |
| Les tests fonctionnels | [Nv1 : 07-tests.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/07-tests.md) | `WebTestCase`, les fournisseurs de données |
| Git | [Nv1 : 08-git.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/08-git.md) | `git checkout`, pour remettre un fichier en place |
| Les services et l'injection | [Nv2 : 02-injection-de-dependances.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/02-injection-de-dependances.md) | Les services reçus par `Booker` et les handlers |
| Exceptions et erreurs | [Nv2 : 06-exceptions-et-erreurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/06-exceptions-et-erreurs.md) | `SlotTaken` et `EmailNotSent` |
| Les doublures de test | [Nv2 : 07-tests-unitaires-et-doublures.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/07-tests-unitaires-et-doublures.md) | `FakeMailTransport` |
| L'ORM et les entités | [Nv3 : 01-orm-et-entites.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/01-orm-et-entites.md) | Les attributs `#[ORM\...]` de `Appointment` |
| La connexion à la base | [Nv3 : 02-connexion-et-postgresql.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/02-connexion-et-postgresql.md) | `DATABASE_URL`, et pourquoi utiliser `symfony console` |
| Les migrations | [Nv3 : 03-migrations.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/03-migrations.md) | Les deux tables, créées ensemble |
| L'EntityManager et le dépôt | [Nv3 : 04-entity-manager-et-repository.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/04-entity-manager-et-repository.md) | `persist()`, `flush()` et le QueryBuilder |
| Validation, CSRF et échappement | [Nv3 : 06-validation-et-csrf.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/06-validation-et-csrf.md) | Le 422, et le jeton du formulaire |
| Objet de saisie et entité | [Nv4 : 03-objet-de-saisie-et-entite.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/03-objet-de-saisie-et-entite.md) | `BookingData` et `Appointment` |
| La validation | [Nv4 : 04-validation.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/04-validation.md) | `Sequentially`, pour un seul message à la fois |
| Transformateurs | [Nv4 : 05-transformateurs-et-types-sur-mesure.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/05-transformateurs-et-types-sur-mesure.md) | `PlainTextExtension` |
| Les verrous et le double clic | [Nv4 : 07-concurrence-et-donnees-personnelles.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/07-concurrence-et-donnees-personnelles.md) | `flock`, l'index unique et `single-submit.js` |
| Les fixtures | [Nv5 : 02-fixtures.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/02-fixtures.md) | Les six rendez-vous de démonstration |
| Les dates et l'horloge | [Nv5 : 06-recherche-slug-et-dates.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/06-recherche-slug-et-dates.md) | UTC en base, et `ClockInterface` |
| Les pages d'erreur | [Nv5 : 07-pages-derreur.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/07-pages-derreur.md) | Les pages 403, 404 et 429 |
| Les attaques d'un formulaire | [Junior Nv1 : 03-connexion-et-attaques.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/03-connexion-et-attaques.md) | La limite par adresse IP |
| Les tests sur PostgreSQL | [Junior Nv1 : 08-tests-sur-postgresql.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/08-tests-sur-postgresql.md) | La base `app_test`, et la transaction annulée après chaque test |
| Analyse statique et couverture | [Junior Nv1 : 09-analyse-statique-et-couverture.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/09-analyse-statique-et-couverture.md) | PHPStan, PHP-CS-Fixer et le seuil de 90 % |
| L'amélioration progressive | [Junior Nv2 : 01-amelioration-progressive.md](https://github.com/baptistedev-fullstack/symfony-junior-nv2/blob/main/docs/formations/01-amelioration-progressive.md) | Le site marche sans JavaScript |

## Pour essayer

Voir le site tourner aide à lire le code. Démarrez-le comme l'explique [le README](../../README.md#démarrage-avec-docker), puis suivez la partie « À essayer » de chaque fiche. Les essais supposent que les quatre conteneurs tournent.

Trois conseils :

- Réservez avec des adresses en `@example.com`. Ce domaine est réservé aux exemples.
- Après vingt réservations en une heure, le site répond 429. Videz le compteur : `docker compose exec app php bin/console cache:pool:clear cache.rate_limiter`.
- Pour retrouver les données de départ, rechargez les rendez-vous, puis videz la file :

  ```bash
  docker compose exec app php bin/console doctrine:fixtures:load
  docker compose exec database psql -U app -d app -c "DELETE FROM messenger_messages"
  ```

Après un essai qui modifie un fichier du projet, `git status` et `git diff` montrent ce qu'il reste à remettre en place.

Quand vous avez fini, arrêtez tout. `down -v` supprime aussi la base, donc vos rendez-vous :

```bash
docker compose down -v
```

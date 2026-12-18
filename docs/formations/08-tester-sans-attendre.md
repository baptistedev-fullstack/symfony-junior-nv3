# 8. Tester sans attendre

## Ce que c'est

Ce projet dépend du temps et de programmes extérieurs : un rappel part la veille, une panne dure 17 minutes, un serveur d'email répond ou non. Les tests **simulent** tout cela, et durent quelques secondes.

## Pourquoi ça existe

Un test qui attend vraiment n'est jamais lancé. Un test qui dépend d'un vrai serveur échoue pour de mauvaises raisons. Et un test qui envoie de vrais emails finit par écrire à quelqu'un.

Mais une simulation n'est pas la réalité. Il faut savoir ce qu'elle laisse de côté, et le vérifier autrement.

## Où le voir dans ce projet

- [tests/Mail/EmailTest.php](../../tests/Mail/EmailTest.php) : le contenu des emails, et les rappels.
- [tests/Mail/OutageTest.php](../../tests/Mail/OutageTest.php) : les pannes.
- [tests/FakeMailTransport.php](../../tests/FakeMailTransport.php) : un faux serveur d'email.
- [tests/Booking/BookerTest.php](../../tests/Booking/BookerTest.php) : la vraie file, pour les transactions.
- [.env.test](../../.env.test) : la file en mémoire.
- [tests/verifier-panne.sh](../../tests/verifier-panne.sh) : une vraie panne.

## Comment lire ce code

### L'horloge

```php
        self::mockTime('2027-01-04 10:00 UTC');
```

`mockTime()` vient de `ClockSensitiveTrait`. Elle arrête l'horloge de Symfony à cette heure. Le test donne le même résultat aujourd'hui et dans dix ans, et peut sauter au lendemain en une ligne.

Cela marche parce que le code demande l'heure à `ClockInterface`. Un `new \DateTime()` lirait l'heure de la machine.

### La file en mémoire

```dotenv
MESSENGER_TRANSPORT_DSN=in-memory://
```

En test, la file est un tableau PHP, vidé entre deux tests. `MessengerAssertionsTrait`, nouveau en 8.2, permet de la regarder et de la vider :

| Méthode | Effet |
|---|---|
| `assertQueuedMessageCount(1, 'async')` | Vérifie le nombre de messages en file |
| `getQueuedMessages('async')` | Rend les messages |
| `consumeQueuedMessages('async')` | Joue le rôle du worker |

Un test de page s'arrête à la file : le handler n'est pas appelé. Sans `consumeQueuedMessages()`, aucun email n'est construit, et un gabarit cassé passerait inaperçu.

`consumeQueuedMessages()` **respecte** le délai du rappel, selon l'horloge du test. Elle **ignore** les délais des nouvelles tentatives : les six essais s'enchaînent. Puis elle relance l'exception du dernier échec, d'où le `try … catch` de `consumeUntilFinalFailure()`.

### Le faux serveur d'email

```php
        $this->mailServer = new FakeMailTransport();
        static::getContainer()->set('mailer.transports', $this->mailServer);
```

Le test remplace le service `mailer.transports` avant la première requête. `FakeMailTransport` échoue autant de fois qu'on le demande, puis accepte. Il compte les essais :

```php
        $this->assertSame(6, $this->mailServer->attempts);
        $this->assertQueuedMessageCount(0, 'async');
        $this->assertQueuedMessageCount(1, 'failed');
```

Un envoi, cinq nouvelles tentatives, et le message est dans `failed`.

### Aucun email ne part

Avec Mailpit démarré, `symfony php` fournit l'adresse de Mailpit aux tests. Une variable d'environnement passe avant `.env.test` : la suite envoyait 27 emails. `null://null` est donc écrit dans le bloc `when@test` de [mailer.yaml](../../config/packages/mailer.yaml), que rien ne remplace.

### Ce que le test en mémoire ne prouve pas

| Ce qui n'est pas prouvé | Où c'est vérifié |
|---|---|
| Une panne annule le rendez-vous **et** le message : la mémoire ignore les transactions | `BookerTest`, avec la vraie file Doctrine |
| Le worker démarre, lit la table et s'arrête proprement | `verifier-panne.sh` |
| Après une vraie coupure, l'email arrive sans commande | `verifier-panne.sh` |
| Deux réservations vraiment simultanées | [verifier-postgresql.sh](../../tests/verifier-postgresql.sh) |
| Le lien de l'email ouvre le vrai site | `verifier-postgresql.sh` |
| Le worker **attend** quand la limite est atteinte | À la main : [fiche 6](06-pannes-et-nouvelles-tentatives.md#à-essayer), essai 3 |
| Une panne de 17 minutes, jusqu'à `failed` | À la main, une fois, pour ce document |

`BookerTest` change `MESSENGER_TRANSPORT_DSN` avant de démarrer le Kernel, puis la remet dans un `finally` : les tests suivants retrouvent la file en mémoire, même après un échec.

### Ce qui n'a pas été vérifié du tout

- Un vrai serveur d'email, et l'affichage dans Gmail, Outlook ou un téléphone.
- Firefox, Safari et un lecteur d'écran : les pages n'ont été ouvertes que dans Chromium.
- Plusieurs workers en même temps.

## À essayer

Après chaque essai, `git checkout` remet le fichier en place.

1. Lancez les tests des emails, et regardez leur durée :

   ```bash
   docker compose exec app php bin/phpunit tests/Mail
   ```

2. Faites annuler le rendez-vous dès l'ouverture du lien. Dans `CancellationController`, remplacez `if ($request->isMethod('POST') && $booker->cancel($appointment)) {` par `if ($booker->cancel($appointment)) {`. `testOpeningTheLinkChangesNothing()` échoue, avec trois autres tests :

   ```bash
   docker compose exec app php bin/phpunit tests/Controller/CancellationTest.php
   git checkout src/Controller/CancellationController.php
   ```

3. Dans `messenger.yaml`, mettez en commentaire la ligne `failure_transport: failed`. Les tests de panne échouent : le message a disparu.

   ```bash
   docker compose exec app php bin/phpunit tests/Mail/OutageTest.php
   git checkout config/packages/messenger.yaml
   ```

4. Mettez en file hors de la transaction. Dans `Booker::book()`, ajoutez `$this->bus->dispatch(new SendConfirmation(0));` juste après `try {`. Lancez le test de la panne au milieu :

   ```bash
   docker compose exec app php bin/phpunit --filter testFailureSavesNothing
   git checkout src/Booking/Booker.php
   ```

   Il échoue : la panne a annulé le rendez-vous, mais le message écrit hors de la transaction est resté en file. Lancé sans filtre, ce changement fait aussi échouer d'autres tests, qui comptent les messages.

## Commandes officielles utilisées

```bash
symfony php bin/phpunit
symfony php bin/phpunit --filter Outage
```

Documentation officielle : [tester Messenger](https://symfony.com/doc/8.2/messenger.html), [tester Mailer](https://symfony.com/doc/8.2/mailer.html) et [l'horloge dans les tests](https://symfony.com/doc/8.2/components/clock.html).

## À retenir

- Le temps se demande à une horloge, pour pouvoir l'arrêter.
- Un test qui ne vide pas la file ne teste pas le handler.
- Une file en mémoire ne dit rien des transactions, ni du worker.
- Notez ce que vos tests ne prouvent pas, et vérifiez-le au moins une fois pour de vrai.

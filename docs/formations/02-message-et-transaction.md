# 2. Le message et la transaction

## Ce que c'est

Une **transaction** regroupe plusieurs écritures en base : elles sont toutes enregistrées, ou aucune ne l'est.

Réserver demande trois écritures : le rendez-vous, le message de confirmation et le message de rappel. Elles sont dans la même transaction.

## Pourquoi ça existe

Sans elle, un arrêt au mauvais moment laisse une moitié de travail :

| Ce qui est écrit | Conséquence |
|---|---|
| Le rendez-vous, sans le message | La personne ne reçoit jamais de confirmation |
| Le message, sans le rendez-vous | Le worker cherche un rendez-vous qui n'existe pas |

## Où le voir dans ce projet

- [src/Booking/Booker.php](../../src/Booking/Booker.php) : les deux transactions, `book()` et `cancel()`.
- [src/Message/AppointmentMessage.php](../../src/Message/AppointmentMessage.php) : un message ne contient qu'un identifiant.
- [src/MessageHandler/SendReminderHandler.php](../../src/MessageHandler/SendReminderHandler.php) : le rappel relit le rendez-vous avant d'envoyer.
- [src/Migrations/Version20261217171451.php](../../src/Migrations/Version20261217171451.php) : la file est une table, créée avec celle des rendez-vous.
- [tests/Booking/BookerTest.php](../../tests/Booking/BookerTest.php) : une panne au milieu n'enregistre rien.

## Comment lire ce code

### Tout ou rien

```php
            return $this->entityManager->wrapInTransaction(function () use ($slot, $data): Appointment {
                // …
                $this->entityManager->persist($appointment);
                // Avant les messages : c'est la base qui donne l'identifiant.
                $this->entityManager->flush();

                $id = (int) $appointment->getId();
                $this->bus->dispatch(new SendConfirmation($id));
```

`wrapInTransaction()` ouvre la transaction, exécute la fonction, puis valide. Si la fonction lance une exception, tout est annulé.

`flush()` écrit le rendez-vous, mais la transaction n'est pas finie : personne d'autre ne le voit encore. Cela suffit pour obtenir son `id`.

**Cela marche parce que la file est dans la même base.** `dispatch()` écrit une ligne dans `messenger_messages`, avec la même connexion. Une file dans Redis ou RabbitMQ ne connaît pas la transaction de PostgreSQL : le message y resterait, même après une annulation.

### Un identifiant, pas un email

On aurait pu mettre l'email entier dans le message. Le projet n'y met qu'un numéro, pour deux raisons.

- **La file ne garde aucune donnée personnelle** : ni nom, ni adresse, ni lien d'annulation.
- **Le rendez-vous est relu au moment de l'envoi.** Entre-temps, il a pu être annulé. Un email préparé à l'avance ne le saurait pas.

### Le rappel différé

```php
                $remindAt = $slot->startsAt->modify('-24 hours');
                if ($remindAt > $now) {
                    $this->bus->dispatch(new SendReminder($id), [DelayStamp::delayUntil($remindAt)]);
                }
```

Un **stamp** est une étiquette collée sur le message, avec une consigne. `DelayStamp` dit : pas avant cette heure. Le message est en file tout de suite, et le worker l'ignore jusque-là. Aucune tâche planifiée n'est nécessaire.

Si on réserve moins de 24 heures à l'avance, il n'y a pas de rappel : la confirmation vient d'arriver.

### Annuler ne retire pas le rappel

Le rappel d'un rendez-vous annulé reste en file jusqu'à son heure. Le chercher pour le supprimer demanderait de lire le contenu de chaque message. Le handler vérifie donc au moment d'envoyer :

```php
        if (null === $appointment || $appointment->isCancelled()) {
            return;
        }
```

`return`, et non une exception : pour Messenger, le travail est fini. Une exception lancerait de nouvelles tentatives, pour rien.

`findUpcoming()`, dans [AppointmentRepository](../../src/Repository/AppointmentRepository.php), écarte aussi un rendez-vous supprimé ou déjà commencé. Le handler d'annulation fait l'inverse : il ne dit « Rendez-vous annulé » que si le rendez-vous l'est vraiment.

## À essayer

1. Réservez un créneau, **au moins deux jours à l'avance**, puis regardez la file :

   ```bash
   docker compose exec database psql -U app -d app -c "SELECT id, created_at, available_at FROM messenger_messages ORDER BY id"
   ```

   La confirmation est déjà partie. Il reste une ligne par rappel. `available_at` est l'heure d'envoi, en UTC, 24 heures avant le rendez-vous.

2. Demandez la même chose à Symfony :

   ```bash
   docker compose exec app php bin/console messenger:show async
   ```

   La commande répond « No pending messages were found. » **Elle ne liste que les messages à traiter maintenant**, et `messenger:stats` aussi. Pour voir le rappel, donnez l'`id` lu à l'étape 1 à la place de `12` :

   ```bash
   docker compose exec app php bin/console messenger:show async 12 -vv
   ```

   Vous lisez `SendReminder`, et un seul champ : `appointmentId`.

3. Provoquez une panne au milieu. Dans `book()`, ajoutez cette ligne juste après `dispatch(new SendConfirmation($id));` :

   ```php
   throw new \RuntimeException('Panne au milieu.');
   ```

   Réservez : la page affiche l'erreur. Revenez au calendrier : le créneau est toujours libre. Relancez la requête de l'étape 1 : aucun message de plus. Remettez le fichier en place :

   ```bash
   git checkout src/Booking/Booker.php
   ```

4. Voyez partir un rappel sans attendre. Réservez deux créneaux, au moins deux jours à l'avance, puis annulez l'un des deux avec le lien de son email. Avancez tous les rappels, et redémarrez le worker pour qu'il relise la file aussitôt :

   ```bash
   docker compose exec database psql -U app -d app -c "UPDATE messenger_messages SET available_at = created_at"
   docker compose restart worker
   docker compose logs --since 1m worker
   ```

   Le journal montre un `SendReminder` traité pour chaque réservation. Mailpit ne reçoit pas de rappel pour le rendez-vous annulé.

## Commandes officielles utilisées

```bash
symfony console make:migration
symfony console messenger:show async
symfony php bin/phpunit tests/Booking/BookerTest.php
```

Documentation officielle : [le transport Doctrine](https://symfony.com/doc/8.2/messenger.html#doctrine-transport) et [les transactions de Doctrine](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/transactions-and-concurrency.html).

## À retenir

- Le rendez-vous et ses messages sont enregistrés ensemble, ou pas du tout.
- C'est possible parce que la file est dans la même base.
- Un message contient un identifiant. Le handler relit l'état du moment.
- `messenger:show` et `messenger:stats` ne montrent pas les messages différés.

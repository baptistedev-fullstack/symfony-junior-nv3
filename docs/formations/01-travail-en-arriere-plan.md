# 1. Le travail en arrière-plan

## Ce que c'est

Faire un travail **en arrière-plan**, c'est le faire après avoir répondu au visiteur, dans un autre programme. Quatre mots suffisent pour en parler :

| Mot | Sens | Ici |
|---|---|---|
| **Message** | Un petit objet qui dit quoi faire | `SendConfirmation`, « envoie la confirmation du rendez-vous 12 » |
| **File** | L'endroit où les messages attendent | La table `messenger_messages` |
| **Handler** | La classe qui fait le travail | `SendConfirmationHandler` |
| **Worker** | Le programme qui lit la file et appelle les handlers | Le service `worker` de Docker |

Le composant de Symfony s'appelle **Messenger**.

## Pourquoi ça existe

Envoyer un email demande de parler à un autre serveur. Cela peut durer plusieurs secondes, ou échouer. Si la page envoyait l'email elle-même :

- le visiteur attendrait la réponse de ce serveur ;
- un serveur d'email en panne empêcherait de réserver.

Ici, la page écrit une ligne dans la base et répond. Serveur d'email arrêté, la réservation a répondu en 0,03 seconde pendant nos essais.

Ce choix a un prix. La page ne peut pas dire « email envoyé », car elle n'en sait rien. Elle dit donc « Vous recevrez un email de confirmation dans quelques minutes. »

## Où le voir dans ce projet

- [src/Message/AppointmentMessage.php](../../src/Message/AppointmentMessage.php) et ses trois classes filles : les messages.
- [src/Booking/Booker.php](../../src/Booking/Booker.php) : `dispatch()` met un message en file.
- [config/packages/messenger.yaml](../../config/packages/messenger.yaml) : les files, et quel message va dans laquelle.
- [src/MessageHandler/SendConfirmationHandler.php](../../src/MessageHandler/SendConfirmationHandler.php) : un handler.
- [compose.yaml](../../compose.yaml) : le service `worker`.
- [src/EventListener/EmailJournal.php](../../src/EventListener/EmailJournal.php) : ce que le worker écrit dans son journal.

## Comment lire ce code

### Un message ne fait rien

```php
abstract readonly class AppointmentMessage
{
    public function __construct(
        public int $appointmentId,
    ) {
    }
}
```

`SendConfirmation`, `SendReminder` et `SendCancellation` en héritent, sans rien ajouter. Leur nom suffit : il dit quel email envoyer.

### Mettre en file

```php
                $this->bus->dispatch(new SendConfirmation($id));
```

`$this->bus` est le **bus** : il reçoit le message et regarde où l'envoyer. La réponse est dans `messenger.yaml` :

```yaml
    routing:
        # La classe mère suffit pour les trois messages.
        'App\Message\AppointmentMessage': async
```

`async` est le nom d'un **transport**, c'est-à-dire d'une file. Son adresse est dans [.env](../../.env) :

```dotenv
MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0
```

`doctrine://default` veut dire : dans la base du projet. Avec `auto_setup=0`, Messenger ne crée pas la table lui-même : la migration s'en charge.

Sans la ligne de `routing`, il n'y aurait pas d'erreur. Le handler serait appelé tout de suite, dans la page, et le visiteur attendrait.

### Le handler

```php
#[AsMessageHandler]
final readonly class SendConfirmationHandler
```

L'attribut déclare la classe. Le type de l'argument de `__invoke()`, `SendConfirmation`, dit quel message elle traite. Rien d'autre ne relie les deux fichiers.

### Le worker

```yaml
    command: php bin/console messenger:consume async --time-limit=3600 --memory-limit=128M -v
    restart: unless-stopped
```

`messenger:consume` est une boucle : lire un message, appeler son handler, retirer le message, recommencer. Elle ne s'arrête pas d'elle-même. D'où les deux limites : au bout d'une heure ou de 128 Mo, elle se termine, et Docker la relance. La mémoire ne s'accumule pas.

Le worker charge le code **une seule fois**, à son démarrage. Après un changement, il exécute encore l'ancien : `docker compose restart worker`.

### Le journal

Le worker n'a pas de page. `EmailJournal` écrit une ligne par message, que l'option `-v` affiche :

```text
[notice] SendConfirmation, rendez-vous 7 : traité en 74 ms.
```

La ligne dit « traité », pas « envoyé » : un rappel devenu inutile est traité sans envoyer d'email. Elle donne un numéro, jamais un nom ni une adresse, car un journal se copie et se garde longtemps.

`EmailJournal` écoute trois événements, dont `HandlerSuccessEvent`. Ils sont nouveaux en Symfony 8.2.

## À essayer

Le site tourne avec Docker, comme dans [le README](../../README.md#démarrage-avec-docker).

1. Suivez le journal du worker dans un terminal :

   ```bash
   docker compose logs -f worker
   ```

   Réservez un créneau sur <http://localhost:8080>. Une ligne « traité en … ms » apparaît. L'email est dans Mailpit, sur <http://localhost:8026>. `Ctrl+C` quitte le journal sans arrêter le worker.

2. Arrêtez le worker :

   ```bash
   docker compose stop worker
   ```

   Réservez un autre créneau : la page répond comme avant. Aucun email n'arrive. Comptez les messages :

   ```bash
   docker compose exec app php bin/console messenger:stats
   ```

   `async` contient 1 message. Relancez le worker, et l'email arrive :

   ```bash
   docker compose start worker
   ```

3. Demandez à Symfony quel handler traite quel message, et dans quelle file il passe :

   ```bash
   docker compose exec app php bin/console debug:messenger
   ```

4. Faites faire le travail par la page. Dans `messenger.yaml`, sous `async`, remplacez `dsn: '%env(MESSENGER_TRANSPORT_DSN)%'` par `dsn: 'sync://'`. Arrêtez le serveur d'email :

   ```bash
   docker compose stop mailer
   ```

   Réservez : la page répond une erreur 500, et le créneau reste libre. Remettez tout en place :

   ```bash
   git checkout config/packages/messenger.yaml
   docker compose start mailer
   ```

## Commandes officielles utilisées

```bash
symfony console make:message
symfony console make:listener
symfony console messenger:consume async -v
symfony console messenger:stats
symfony console debug:messenger
```

`make:message` crée un message et son handler. `make:listener` a créé `EmailJournal`.

Documentation officielle : [Messenger](https://symfony.com/doc/8.2/messenger.html).

## À retenir

- La page écrit un message et répond. Le worker fait le travail.
- Sans worker, rien n'est perdu et rien ne part : les messages attendent.
- Le routage décide si le travail est fait maintenant ou plus tard.
- Après un changement de code, redémarrez le worker.

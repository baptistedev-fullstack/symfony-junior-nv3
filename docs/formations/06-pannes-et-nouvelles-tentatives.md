# 6. Les pannes et les nouvelles tentatives

## Ce que c'est

Un envoi peut échouer. Messenger le **retente** plus tard, plusieurs fois, en attendant de plus en plus longtemps. Après le dernier échec, il range le message dans une autre file, `failed`, où il attend une décision humaine.

## Pourquoi ça existe

La plupart des pannes sont courtes : un serveur redémarre, le réseau coupe. Réessayer suffit, sans réveiller personne. Attendre de plus en plus longtemps évite d'insister auprès d'un serveur déjà en difficulté.

Quand la panne dure, le message ne doit pas disparaître : la personne attend sa confirmation.

## Où le voir dans ce projet

- [config/packages/messenger.yaml](../../config/packages/messenger.yaml) : les délais, la file `failed` et la limite.
- [config/packages/rate_limiter.yaml](../../config/packages/rate_limiter.yaml) : le rythme d'envoi, `outgoing_email`.
- [src/Mail/EmailNotSent.php](../../src/Mail/EmailNotSent.php) : l'erreur, sans adresse ni lien.
- [tests/Mail/OutageTest.php](../../tests/Mail/OutageTest.php) : les pannes simulées.
- [tests/verifier-panne.sh](../../tests/verifier-panne.sh) : une vraie panne.

## Comment lire ce code

### Cinq nouvelles tentatives

```yaml
            retry_strategy:
                max_retries: 5
                delay: 10000
                multiplier: 3
                max_delay: 600000
```

Les durées sont en millisecondes. Chaque délai est le triple du précédent, sans dépasser 10 minutes :

| Essai | Attente avant cet essai | Temps depuis le premier essai |
|---|---|---|
| 1 | aucune | 0 |
| 2 | 10 s | 10 s |
| 3 | 30 s | 40 s |
| 4 | 90 s | 2 min 10 |
| 5 | 4 min 30 | 6 min 40 |
| 6 | 10 min | 16 min 40 |

Messenger change les premiers délais de 10 % au plus, au hasard, pour que tous les messages ne reviennent pas ensemble. L'essai complet a été fait : serveur arrêté, le message est arrivé dans `failed` au bout de 16 min 36.

**Un email peut donc arriver longtemps après la fin de la panne.** Si le serveur revient juste après le cinquième échec, le message attend encore 10 minutes avant le sixième essai : c'est la pire attente. Le worker ne sait pas que le serveur est revenu : il le découvre à l'essai suivant.

### La file des échecs

```yaml
    failure_transport: failed
```

Sans cette ligne, Messenger **supprime** le message après le dernier échec. Avec elle, il le range dans `failed`. C'est la même table, avec une autre valeur dans `queue_name`. Le worker ne lit que `async` : rien ne repart de `failed` sans vous.

| Commande | Effet |
|---|---|
| `messenger:failed:show` | Liste les messages gardés, et leur erreur |
| `messenger:failed:retry --force` | Les rejoue tous, une fois |
| `messenger:failed:retry 12` | Rejoue le message 12, après une question |
| `messenger:failed:remove 12` | Supprime le message 12 |

### Une adresse que Mailer refuserait ne doit pas entrer

Certaines adresses passent la règle du navigateur, mais pas celle de Mailer : `lea..martin@example.com`, avec deux points de suite, en est une. Acceptée par le formulaire, elle échouerait à chaque essai, puis attendrait dans `failed` un envoi qui ne réussira jamais.

[BookingData](../../src/Booking/BookingData.php) applique donc deux règles l'une après l'autre : celle du navigateur (`VALIDATION_MODE_HTML5`), puis celle de Mailer (`VALIDATION_MODE_STRICT`). L'adresse est refusée dès le formulaire, avec une réponse 422, et la personne peut la corriger.

### Pourquoi `failed` a sa propre stratégie

```yaml
            retry_strategy:
                max_retries: 1000000
                delay: 60000
                multiplier: 1
```

Rejouer un message de `failed` compte aussi comme une tentative. Par défaut, Symfony en accepte trois, **puis supprime le message**. Rejouer la file trop tôt, pendant la panne, perdrait donc des emails. Avec un million de tentatives, le message reste jusqu'à son envoi, ou jusqu'à `messenger:failed:remove`.

Après un rejeu raté, le message attend une minute. Pendant cette minute, `messenger:failed:show` ne le montre pas, et `messenger:failed:retry` annonce quand même « All failed messages have been handled or removed! ». **Attendez une minute et relisez la liste avant de conclure.**

### Pourquoi `failed` n'est pas signée

Messenger sait signer les messages d'une file, avec `sign: true`. La signature utilise `APP_SECRET`. Si on change ce secret, les anciennes signatures deviennent fausses, et Messenger **supprime** les messages concernés. Or `failed` les garde longtemps, et changer un secret est une opération normale. Les messages ne contiennent qu'un identifiant : la signature protégerait peu et ferait perdre des emails. `testKeptMessageSurvivesAChangeOfSecret()` le vérifie.

### Une erreur sans adresse ni lien

Beaucoup de serveurs répètent l'adresse du destinataire dans leur refus. Messenger écrit cette erreur dans ses journaux, et la garde en base avec le message. `EmailNotSent` remplace donc chaque adresse par `[adresse masquée]`, chaque lien par `[lien masqué]` et chaque signature par `[signature masquée]`. L'exception d'origine n'est pas jointe : elle serait enregistrée avec son texte complet.

Le nom du serveur d'email, lui, reste lisible : il sert à comprendre la panne.

### Limiter la file, pas le transport d'email

Un hébergeur d'email bloque souvent un expéditeur trop rapide. Le projet limite donc le rythme :

```yaml
    outgoing_email:
        policy: token_bucket
        limit: 5
        rate: { interval: '2 seconds', amount: 1 }
```

Imaginez un seau de cinq jetons. Chaque message en prend un, et le seau en regagne un toutes les 2 secondes. Cinq messages partent donc tout de suite, puis un toutes les 2 secondes.

Symfony 8.2 permet de placer cette limite à deux endroits :

| Où | Quand la limite est atteinte |
|---|---|
| Sur le transport d'email, dans `mailer.yaml`. **Nouveau en 8.2** | Mailer refuse l'envoi avec une exception |
| Sur la file `async`, dans `messenger.yaml`. **Choisi ici** | Le worker attend, puis continue |

Le premier choix semble naturel, mais c'est un piège. Pour Messenger, une exception est un échec : **chaque refus use une nouvelle tentative**. Dans nos essais, sur 8 envois rapprochés, un message a fini dans `failed` sans aucune panne. Même en demandant à Messenger de réessayer sans fin, le compteur augmente : à la première vraie panne, le message part tout de suite dans `failed`. Sur 12 messages et une panne de 2 min 30, 4 ont fini ainsi. Avec la limite sur la file, les 12 sont arrivés.

Ce choix a trois conséquences :

- Un message qui n'envoie rien, comme le rappel d'un rendez-vous annulé, attend aussi son tour.
- **`messenger:failed:retry` et `messenger:consume failed` ne passent pas par cette limite** : ils lisent `failed`, pas `async`. Si beaucoup de messages attendent, rejouez-les par petits groupes, en donnant leurs numéros.
- **Le compteur est dans `var/`.** Les workers d'un même conteneur, ou d'une même machine avec la Symfony CLI, le partagent. Dans Docker, chaque conteneur a son propre `var/` : deux conteneurs `worker` enverraient chacun 30 emails par minute.

### Un email peut partir deux fois

Le worker envoie l'email, **puis** retire le message de la file. Ce sont deux systèmes différents : aucune transaction ne les réunit.

S'il est coupé brutalement entre les deux, l'email est parti et le message est encore là. Messenger le croit en cours de traitement. Après une heure, il le considère abandonné et le rejoue : la personne reçoit un second email. L'essai a été fait, en tuant le worker juste après un envoi.

L'ordre inverse serait pire : retirer, puis envoyer, pourrait perdre l'email. Entre deux confirmations et aucune, le projet choisit deux.

Un arrêt normal ne pose pas ce problème. `docker compose stop` envoie un signal, le worker finit son message, puis s'arrête. PHP a besoin pour cela de l'extension `pcntl`, installée par le [Dockerfile](../../Dockerfile).

## À essayer

1. Une panne courte. Arrêtez le serveur d'email et suivez le worker :

   ```bash
   docker compose stop mailer
   docker compose logs -f --since 1s worker
   ```

   Réservez. Le journal montre l'échec, puis « Sending for retry #1 using … ms delay ». Dans un autre terminal, relancez le serveur :

   ```bash
   docker compose start mailer
   ```

   L'email arrive à l'essai suivant, sans autre commande.

2. Une panne trop longue, sans attendre 17 minutes. Dans `messenger.yaml`, sous `async`, remplacez `max_retries: 5` par `max_retries: 0`. Puis :

   ```bash
   docker compose restart worker
   docker compose stop mailer
   ```

   Réservez, attendez quelques secondes, et regardez la file des échecs :

   ```bash
   docker compose exec app php bin/console messenger:failed:show
   ```

   Rejouez le message trop tôt, pendant la panne. Attendez une minute, puis relisez la liste : il est toujours là.

   ```bash
   docker compose exec app php bin/console messenger:failed:retry --force
   sleep 65
   docker compose exec app php bin/console messenger:failed:show
   ```

   Relancez le serveur et rejouez. L'email arrive :

   ```bash
   docker compose start mailer
   docker compose exec app php bin/console messenger:failed:retry --force
   ```

   Remettez le réglage en place :

   ```bash
   git checkout config/packages/messenger.yaml
   docker compose restart worker
   ```

3. La limite. Arrêtez le worker, faites huit réservations d'un coup, puis relancez-le :

   ```bash
   docker compose stop worker
   for creneau in $(curl -s http://localhost:8080/ | grep -o '/reserver/[0-9TZ]*' | tail -n 8); do
     curl -s -o /dev/null -w '%{http_code}\n' -H 'Origin: http://localhost:8080' \
       -d 'booking[name]=Essai' -d 'booking[email]=essai@example.com' -d 'booking[_token]=csrf-token' \
       "http://localhost:8080$creneau"
   done
   docker compose start worker
   sleep 12
   docker compose logs -t --since 15s worker
   ```

   Les heures du journal montrent cinq messages presque ensemble, puis un toutes les 2 secondes environ.

4. Lancez la preuve complète, qui dure moins d'une minute :

   ```bash
   bash tests/verifier-panne.sh http://localhost:8080 http://localhost:8026
   ```

## Commandes officielles utilisées

```bash
symfony console messenger:failed:show
symfony console messenger:failed:retry --force
symfony console messenger:failed:remove 12
```

Documentation officielle : [les nouvelles tentatives](https://symfony.com/doc/8.2/messenger.html#retries-failures) et [la limite sur une file](https://symfony.com/doc/8.2/messenger.html#rate-limited-transport).

## À retenir

- Réessayer règle les pannes courtes. `failed` garde le reste.
- `failed` a aussi une stratégie : celle par défaut supprime le message.
- Une limite qui lance une exception use les nouvelles tentatives. Une limite qui attend ne les use pas.
- Envoyer puis retirer : mieux vaut deux emails qu'aucun.

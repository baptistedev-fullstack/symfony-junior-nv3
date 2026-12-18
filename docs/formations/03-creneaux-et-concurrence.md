# 3. Les créneaux et la concurrence

## Ce que c'est

Deux personnes cliquent sur « Réserver » pour le même créneau, au même instant. C'est la **concurrence** : deux requêtes s'exécutent en même temps, et chacune ignore l'autre.

## Pourquoi ça existe

On pense d'abord à vérifier, puis à écrire :

| Instant | Requête de Léa | Requête de Hugo |
|---|---|---|
| 1 | Le créneau est-il libre ? Oui | |
| 2 | | Le créneau est-il libre ? Oui |
| 3 | J'enregistre | |
| 4 | | J'enregistre |

Les deux ont raison au moment où elles lisent, et le créneau est pris deux fois. Aucun `if` en PHP ne peut l'empêcher : la réponse vieillit dès qu'elle est lue. Seule la base voit toutes les écritures.

## Où le voir dans ce projet

- [src/Entity/Appointment.php](../../src/Entity/Appointment.php) : l'index unique.
- [src/Booking/Booker.php](../../src/Booking/Booker.php) : l'erreur de la base devient `SlotTaken`, et le verrou de l'annulation.
- [src/Controller/BookingController.php](../../src/Controller/BookingController.php) : les réponses 409 et 429.
- [public/js/single-submit.js](../../public/js/single-submit.js) : le double clic.
- [config/packages/rate_limiter.yaml](../../config/packages/rate_limiter.yaml) : la limite de 20 réservations par heure.
- [tests/verifier-postgresql.sh](../../tests/verifier-postgresql.sh) : cinq réservations lancées ensemble.

## Comment lire ce code

### Un index unique partiel

```php
#[ORM\UniqueConstraint(name: 'appointment_active_slot', columns: ['starts_at'], options: ['where' => '(cancelled_at IS NULL)'])]
```

Un **index unique** interdit deux lignes avec la même valeur. Celui-ci est **partiel** : il ne regarde que les lignes où `cancelled_at` est vide. Un rendez-vous annulé ne compte plus, et son créneau redevient libre. L'ancienne ligne reste dans la table.

Quand deux écritures arrivent ensemble, PostgreSQL fait attendre la seconde. Si la première réussit, la seconde est refusée.

### De l'erreur à une page claire

```php
        } catch (UniqueConstraintViolationException $e) {
            // Hors de la transaction : elle est déjà annulée.
            throw new SlotTaken('Ce créneau a déjà un rendez-vous.', previous: $e);
        }
```

Le contrôleur attrape `SlotTaken` et répond **409**, « conflit », avec un lien vers les créneaux libres.

Après cette erreur, Doctrine ferme l'EntityManager : on ne peut plus rien lire ni écrire avec lui pendant cette requête. C'est pourquoi `slotTaken()` affiche la page sans interroger la base.

Le contrôleur lit aussi le créneau **avant** d'afficher le formulaire. Cette lecture ne garantit rien. Elle évite de remplir un formulaire qui serait refusé.

### Le double clic

Un double clic envoie deux fois la même réservation. La première réussit. La seconde recevrait la page 409, alors que tout va bien. `single-submit.js` bloque le second envoi. Sans JavaScript, la page 409 explique : « Si vous venez de le réserver, regardez vos emails. »

### Annuler : un verrou sur la ligne

Deux annulations simultanées ne créent pas deux lignes : l'index ne sert donc à rien. Le risque est d'envoyer deux emails. `cancel()` verrouille le rendez-vous :

```php
            $this->entityManager->refresh($appointment, LockMode::PESSIMISTIC_WRITE);
```

La ligne est relue avec `SELECT … FOR UPDATE`. La seconde demande attend la fin de la première, lit un rendez-vous déjà annulé, et s'arrête.

| Situation | Solution |
|---|---|
| Deux demandes **créent** une ligne | Un index unique : il n'y a encore rien à verrouiller |
| Deux demandes **changent** la même ligne | Un verrou sur cette ligne |

### La limite de 20 réservations par heure

Sans limite, n'importe qui pourrait réserver tous les créneaux, ou faire envoyer des emails à un inconnu. `#[RateLimit]`, sur la méthode `new()`, refuse le 21e envoi en une heure avec une réponse **429**. Les envois refusés comptent aussi.

**La clé** dit qui l'on compte. Par défaut, Symfony prend l'adresse IP et le chemin de la page. Le créneau est dans le chemin : chaque créneau aurait eu sa propre limite. Le projet ne garde que l'adresse IP. Une adresse IPv6 compte par réseau `/64`, grâce à `IpUtils::anonymize()` : une même box internet peut changer librement les derniers chiffres de son adresse.

**Le verrou** rend le compteur exact. Il a le même défaut que les créneaux : lire, ajouter un, écrire. La ligne `lock_factory: lock.factory` fait passer les envois d'une même adresse un par un. L'essai a été fait avec 60 envois simultanés : 20 acceptés avec le verrou, 26 à 30 sans lui.

Cette protection a trois limites :

- **Une seule machine.** `LOCK_DSN=flock`, dans [.env](../../.env), verrouille un fichier du disque : un petit fichier vide par adresse IP, dans le dossier temporaire du système. Le compteur est aussi sur le disque, dans `var/share/`. Avec plusieurs serveurs web, chacun compterait de son côté : il faudrait un verrou et un compteur partagés, dans Redis par exemple.
- **Derrière un proxy**, un serveur placé devant le site, Symfony voit l'adresse du proxy. Tous les visiteurs partagent alors la même limite. Il faut déclarer ce proxy avec [`trusted_proxies`](https://symfony.com/doc/8.2/deployment/proxies.html). N'y mettez que vos propres serveurs : sinon, un visiteur choisirait lui-même l'adresse que le site voit.
- **Derrière le même réseau**, des personnes différentes ont la même adresse, donc la même limite.

## À essayer

1. Ouvrez le formulaire du même créneau dans deux onglets. Envoyez le premier, puis le second : il affiche « Ce créneau n'est plus libre. »

2. Lancez cinq réservations ensemble sur le dernier créneau libre. Copiez tout le bloc :

   ```bash
   creneau=$(curl -s http://localhost:8080/ | grep -o '/reserver/[0-9TZ]*' | tail -n 1)
   for i in 1 2 3 4 5; do
     curl -s -o /dev/null -w '%{http_code}\n' -H 'Origin: http://localhost:8080' \
       -d 'booking[name]=Essai' -d "booking[email]=essai$i@example.com" -d 'booking[_token]=csrf-token' \
       "http://localhost:8080$creneau" &
   done
   wait
   ```

   Un seul 303, et quatre 409. L'ordre change d'une fois à l'autre. `csrf-token` est une valeur fixe : c'est l'en-tête `Origin` qui compte.

3. Demandez à PostgreSQL de copier un rendez-vous actif :

   ```bash
   docker compose exec database psql -U app -d app -c "INSERT INTO appointment (starts_at, created_at, name, email) SELECT starts_at, created_at, name, email FROM appointment WHERE cancelled_at IS NULL LIMIT 1"
   ```

   Il refuse : `duplicate key value violates unique constraint "appointment_active_slot"`.

4. Atteignez la limite, avec un créneau qui n'existe pas :

   ```bash
   for i in $(seq 1 21); do curl -s -o /dev/null -w '%{http_code} ' -X POST http://localhost:8080/reserver/inconnu; done
   ```

   Des 404, puis au moins un 429. Vos réservations de l'heure comptent déjà : le 429 peut arriver avant le 21e envoi. Videz ensuite le compteur :

   ```bash
   docker compose exec app php bin/console cache:pool:clear cache.rate_limiter
   ```

## Commandes officielles utilisées

```bash
symfony console make:entity
composer require symfony/rate-limiter symfony/lock
symfony console cache:pool:clear cache.rate_limiter
```

Documentation officielle : [le limiteur](https://symfony.com/doc/8.2/rate_limiter.html), [les verrous](https://symfony.com/doc/8.2/lock.html) et [les index partiels de PostgreSQL](https://www.postgresql.org/docs/16/indexes-partial.html).

## À retenir

- Vérifier puis écrire ne suffit pas : une autre requête passe entre les deux.
- La base décide. Le code traduit son refus en une page claire.
- Un index partiel garde l'historique et libère le créneau.
- Un compteur a le même problème qu'un créneau : il lui faut un verrou.

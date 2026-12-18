# 4. Les fuseaux horaires

## Ce que c'est

« Lundi à 9 h » n'est pas un instant : 9 h à Paris et 9 h à Montréal sont deux moments différents. Un **fuseau horaire** relie l'heure d'un lieu à un instant précis.

**UTC** est l'heure de référence. Elle ne change jamais. Paris a une heure d'avance sur elle en hiver, et deux en été.

La règle du projet tient en une ligne : **UTC en base, Paris à l'écran.**

## Pourquoi ça existe

À Paris, deux jours par an ne font pas 24 heures. Le 28 mars 2027, il n'y en a que 23. Le 31 octobre 2027, il y en a 25. Une heure de Paris enregistrée sans son fuseau serait ambiguë : cette nuit d'octobre, 2 h 30 existe deux fois. En UTC, chaque instant a une seule écriture.

## Où le voir dans ce projet

- [src/Booking/SlotCalendar.php](../../src/Booking/SlotCalendar.php) : calcule les créneaux à l'heure de Paris.
- [src/Booking/Slot.php](../../src/Booking/Slot.php) : garde l'instant en UTC, et le lit à l'heure de Paris.
- [src/Entity/Appointment.php](../../src/Entity/Appointment.php) : convertit en UTC à la création.
- [src/Kernel.php](../../src/Kernel.php) : règle PHP sur UTC.
- [templates/booking/index.html.twig](../../templates/booking/index.html.twig) : `timezone=false`.
- [tests/Booking/SlotCalendarTest.php](../../tests/Booking/SlotCalendarTest.php) : les deux changements d'heure.

## Comment lire ce code

### Composer l'heure à Paris, puis convertir

```php
                    // L'heure est composée à Paris, puis convertie : 9 h reste 9 h avant et après le changement.
                    $local = $day->setTime(intdiv($minutes, 60), $minutes % 60);
                    $slots[] = new Slot(DatePoint::createFromInterface($local));
```

`$day` est un jour à Paris. `setTime()` y place 9 h. `Slot` convertit ensuite en UTC :

| Créneau à Paris | En base |
|---|---|
| Lundi 4 janvier 2027, 9 h | `2027-01-04 08:00:00` |
| Mardi 6 juillet 2027, 9 h | `2027-07-06 07:00:00` |

Les horaires du cabinet sont des heures de Paris. Un calcul en UTC ouvrirait à 10 h en hiver et à 11 h en été, heures de Paris.

### Avancer d'un jour n'est pas avancer de 24 heures

```php
            $day = $today->setDate((int) $today->format('Y'), (int) $today->format('n'), (int) $today->format('j') + $offset);
```

`setDate()` change la date, et garde minuit. Ajouter `$offset` fois 24 heures se décalerait d'une heure après un changement d'heure.

Le rappel, lui, part 24 heures avant, en heures réelles. Si l'heure change entre-temps, il arrive une heure plus tôt ou plus tard que l'heure du rendez-vous. Pour un rappel, cela ne gêne pas.

### À la relecture, le fuseau de PHP

La colonne `starts_at` contient `2027-01-04 08:00:00`, sans fuseau. Doctrine la relit dans le fuseau par défaut de PHP, qui dépend de la machine. `Kernel::boot()` le fixe donc :

```php
        date_default_timezone_set('UTC');
```

### L'identifiant d'un créneau

`20270104T080000Z` désigne un créneau dans une adresse. Le `Z` veut dire UTC. Le visiteur peut écrire ce qu'il veut dans l'adresse : `SlotCalendar::find()` n'accepte que les créneaux du calendrier. Un samedi, une heure passée ou 8 h 17 répondent 404.

### À l'écran

La page dit « Heures de Paris. », et les emails « heure de Paris ». Dans les gabarits, `timezone=false` demande à Twig de ne rien convertir : la date est déjà à l'heure de Paris.

## À essayer

1. Comparez la base et le site. Le calendrier ne montre pas ces rendez-vous, puisqu'ils sont pris :

   ```bash
   docker compose exec database psql -U app -d app -c "SELECT starts_at AS utc, starts_at AT TIME ZONE 'UTC' AT TIME ZONE 'Europe/Paris' AS paris FROM appointment ORDER BY starts_at"
   ```

   L'écart est d'une heure en hiver, de deux en été.

2. Comparez trois jours du calendrier et 72 heures, de part et d'autre du 28 mars 2027 :

   ```bash
   docker compose exec app php -r '$d = new DateTimeImmutable("2027-03-26 09:00", new DateTimeZone("Europe/Paris")); echo $d->modify("+3 days")->format("d/m H:i"), "\n", $d->add(new DateInterval("PT72H"))->format("d/m H:i"), "\n";'
   ```

   La première ligne dit 9 h, la seconde 10 h. Attention : `modify("+72 hours")` aurait aussi donné 9 h, car PHP l'applique à l'heure affichée. `DateInterval` compte des heures réelles.

3. Dans `SlotCalendar::upcoming()`, remplacez `new \DateTimeZone(Slot::TIME_ZONE)` par `new \DateTimeZone('UTC')`. Rechargez le calendrier : la journée ne commence plus à 9 h. Lancez les tests, qui échouent, puis remettez le fichier en place :

   ```bash
   docker compose exec app php bin/phpunit tests/Booking/SlotCalendarTest.php
   git checkout src/Booking/SlotCalendar.php
   ```

## Commandes officielles utilisées

```bash
symfony php bin/phpunit tests/Booking/SlotCalendarTest.php
```

Documentation officielle : [le composant Clock](https://symfony.com/doc/8.2/components/clock.html) et [les dates de PostgreSQL](https://www.postgresql.org/docs/16/datatype-datetime.html).

## À retenir

- UTC en base, l'heure du lieu à l'écran.
- Un horaire d'ouverture se calcule dans le fuseau du lieu, puis se convertit.
- Un jour ne fait pas toujours 24 heures.
- Écrivez toujours de quel lieu est l'heure affichée.

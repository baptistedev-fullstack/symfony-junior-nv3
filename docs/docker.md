# Docker

## L'essentiel

**Docker** fait tourner une application dans un **conteneur**, un environnement isolé qui contient tout ce qu'il lui faut. Ce projet en lance quatre :

| Service | Rôle | Adresse sur votre machine |
|---|---|---|
| `app` | Le site : PHP et le serveur web FrankenPHP | <http://localhost:8080> |
| `worker` | L'envoi des emails | Aucune |
| `database` | PostgreSQL : les rendez-vous et la file | Un port choisi par Docker |
| `mailer` | Mailpit, qui reçoit les emails et les affiche | <http://localhost:8026> |

| Terme | Sens |
|---|---|
| Image | Un modèle figé, construit à partir d'un `Dockerfile` ou téléchargé |
| Conteneur | Une image en cours d'exécution |
| Service | Un conteneur décrit dans `compose.yaml`, avec son nom |
| Montage | Un dossier de votre machine rendu visible dans le conteneur |
| Volume nommé | Un espace de stockage qui a un nom et survit au conteneur, comme `database_data` |
| Volume anonyme | Le même, sans nom, comme `/app/vendor` |

## Ce qui a changé depuis Junior-Nv2

| Fichier | Changement | Pourquoi |
|---|---|---|
| [Dockerfile](../Dockerfile) | L'extension `pcntl` | Le worker reçoit le signal d'arrêt, voir [plus bas](#larrêt-du-worker) |
| [compose.yaml](../compose.yaml) | Le service `worker`, et un volume `/app/var` par conteneur | Envoyer les emails, voir [plus bas](#un-dossier-var-par-conteneur) |
| [compose.override.yaml](../compose.override.yaml) | Le service `mailer` | Lire les emails sans les envoyer |
| [.env](../.env) | `MAILER_DSN` et les adresses des files | Voir [plus bas](#les-ports-inutilisés-de-env) |
| [.dockerignore](../.dockerignore) | Les lignes d'AssetMapper sont retirées | Ce projet ne l'utilise pas |

Le reste est expliqué dans [le document du niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-nv2/blob/main/docs/docker.md).

## L'ordre de démarrage

```bash
docker compose up -d --build --wait database app mailer
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
docker compose up -d --wait worker
```

**Les migrations passent avant le worker.** Il lit la table `messenger_messages` dès son démarrage. Sans elle, il s'arrête, Docker le relance, et cela recommence. **`--wait` le signale**, grâce au [contrôle de santé du worker](#un-contrôle-de-santé-qui-lit-la-file) : l'essai a été fait, `docker compose up -d --wait worker` échoue en 3 secondes avec `container ... is unhealthy`. `docker compose ps` affiche alors `Restarting`, et `docker compose logs worker` donne l'erreur. Le site, lui, peut démarrer sans les tables : il sert justement à lancer la migration.

`-d` rend la main, `--build` construit l'image, `--wait` attend que les services soient prêts. `fixtures:load` **vide la table des rendez-vous** avant de la remplir.

Les fois suivantes, les tables existent. Une seule commande suffit, dans n'importe quel ordre :

```bash
docker compose up -d --wait
```

Après un `docker compose down -v`, la base est vide : reprenez les quatre commandes.

## Usage

```bash
docker compose ps
docker compose logs app
docker compose logs -f worker
docker compose restart worker
docker compose exec database psql -U app -d app
docker compose down
docker compose down -v
```

Dans l'ordre : voir les conteneurs, lire le journal du site, suivre celui du worker (`Ctrl+C` pour quitter), redémarrer le worker, ouvrir `psql` dans la base, tout arrêter, tout arrêter en supprimant aussi les volumes, **base de données comprise**.

Mailpit garde ses emails en mémoire. Ils disparaissent dès que son conteneur s'arrête.

## Le worker

### La même image que le site

```yaml
    image: ${COMPOSE_PROJECT_NAME}-app
    build: .
```

`COMPOSE_PROJECT_NAME` n'est écrit dans aucun fichier : Compose v2 le remplit lui-même avec le nom du dossier, ou avec la valeur de `-p`. Dans le dossier `Junior-Nv3`, l'image s'appelle donc `junior-nv3-app`. Les deux services portent le même nom d'image : elle n'est construite qu'une fois. Seule la commande change. Ils reçoivent aussi les mêmes variables, grâce à `*environment`, et lisent les mêmes fichiers `.env`. C'est nécessaire : le worker **signe** les liens d'annulation avec `APP_SECRET`, et le site les **vérifie** avec le même secret.

### Le redémarrer après un changement de code

```bash
docker compose restart worker
```

Le site relit les fichiers à chaque requête. Le worker les charge une fois et les garde en mémoire. Sans redémarrage, il exécute l'ancien code, **sans aucun message**. Il s'arrête de lui-même au bout d'une heure, et Docker le relance : un changement oublié finit donc par s'appliquer, au moment où on ne l'attend plus.

Cela vaut pour `src/`, `config/`, `templates/email/` et `.env`.

### L'arrêt du worker

`docker compose stop` envoie au worker un signal : « termine ton travail et arrête-toi ». PHP ne reçoit ce signal qu'avec l'extension `pcntl`, absente de l'image FrankenPHP. Le [Dockerfile](../Dockerfile) l'ajoute. Sans elle, Docker attend 10 secondes, puis tue le worker. Un envoi en cours pourrait alors partir deux fois, voir [la fiche 6](formations/06-pannes-et-nouvelles-tentatives.md#un-email-peut-partir-deux-fois).

### Un contrôle de santé qui lit la file

```yaml
    healthcheck:
      test: ["CMD", "php", "bin/console", "messenger:stats", "async"]
      start_period: 30s
      start_interval: 2s
      interval: 30s
      timeout: 10s
      retries: 3
```

L'image FrankenPHP vérifie sa santé en appelant son serveur web. Le worker n'en a pas : ce contrôle-là échouerait toujours. Il est remplacé par `messenger:stats`, qui compte les messages de la file `async`. La commande échoue si la base ne répond pas ou si la table `messenger_messages` manque : ce sont justement les causes de la boucle de redémarrage.

Au démarrage, Docker essaie toutes les 2 secondes pendant 30 secondes au plus (`start_interval`, `start_period`). Ensuite, il essaie toutes les 30 secondes, et déclare le worker en mauvaise santé après 3 échecs. Chaque essai démarre Symfony, une fraction de seconde.

Il n'est pas facultatif. Avec `disable: true`, la version de Compose des runners GitHub refuse `docker compose up -d --wait worker` (`has no healthcheck configured`), alors que Compose v5.5.1 l'accepte.

Ce contrôle dit que le worker peut lire la file, pas qu'il envoie les emails. Pour cela, lisez son journal.

Après une panne de la base, le worker s'arrête et Docker le relance avec un délai croissant. Pendant ce temps, `docker compose up -d --wait` échoue tout de suite. L'essai a été fait : base redémarrée, le worker était de nouveau en bonne santé 20 secondes plus tard, sans commande.

## Le montage du projet et les volumes anonymes

```yaml
    volumes:
      - .:/app
      - /app/vendor
      # …
      - /app/var
```

La première ligne rend votre dossier visible dans le conteneur : pas besoin de reconstruire l'image après un changement de code. Elle rend aussi lisibles, dans ce conteneur de développement, vos fichiers locaux, `.env.local` et clés de déchiffrement compris ; ils ne sont pas dans l'image, car [.dockerignore](../.dockerignore) les exclut.

Ce montage **masque** ce que l'image avait dans `/app`. La deuxième ligne garde le `vendor/` de l'image, installé pour Linux.

### Un dossier `var/` par conteneur

La dernière ligne donne à chaque conteneur son propre cache. S'ils le partageaient, une commande `cache:clear` lancée dans `app` effacerait des fichiers dont le worker se sert encore.

Conséquence : le `var/` de votre machine n'est pas celui du site. Pour regarder dedans :

```bash
docker compose exec app ls var/cache/dev
```

### Après un changement de `composer.lock`

Un volume anonyme se remplit **une seule fois**, à sa création. Si `composer.lock` change, le conteneur garde les anciens paquets, même après une reconstruction de l'image, et sans aucun message. `-V` recrée ces volumes :

```bash
docker compose up -d --build --wait -V
```

La base n'est pas touchée : `database_data` est un volume **nommé**. Après un `docker compose down`, les conteneurs suivants ont des volumes neufs : `--build` suffit.

## Les ports inutilisés de `.env`

[.env](../.env) contient deux adresses qui ne mènent nulle part :

```dotenv
MAILER_DSN=smtp://127.0.0.1:61025
DATABASE_URL="postgresql://app:!ChangeMe!@127.0.0.1:65432/app?serverVersion=16&charset=utf8"
```

Les ports habituels, `1025` et `5432`, appartiennent souvent à **un autre projet** de la même machine. Une commande lancée par habitude pourrait vider sa base, ou remplir son Mailpit. Avec ces ports, elle échoue :

```text
connection to server at "127.0.0.1", port 65432 failed: Connection refused
```

`MAILER_DSN` a une seconde raison de ne pas valoir `null://null` : cette valeur perdrait les emails en silence. Voir [la fiche 5](formations/05-ecrire-un-email.md#mailpit-et-le-port-inutilisé).

Les usages normaux ne lisent pas ces adresses :

| Usage | D'où viennent les adresses |
|---|---|
| Le site, le worker et les commandes dans un conteneur | [compose.yaml](../compose.yaml), avec `database:5432` et `mailer:1025` |
| `symfony console` et `symfony php` sur votre machine | La Symfony CLI, qui demande à Docker les ports publiés |
| La CI | [ci.yml](../.github/workflows/ci.yml) pour le job `quality`, `compose.yaml` pour le job `docker` |

Dans `database:5432`, le port est celui du réseau privé des conteneurs. Il ne désigne pas celui de votre machine.

Mailpit se lit sur le port `8026`, et non `8025`, son port habituel, pour la même raison. Les ports de la base et du SMTP sont choisis par Docker. Ces commandes les donnent :

```bash
docker compose port database 5432
docker compose port mailer 1025
```

**Ils changent quand le conteneur redémarre.** Un worker lancé avec la Symfony CLI garde l'ancien : relancez-le.

## Tous les visiteurs ont la même adresse IP

La limite de 20 réservations par heure compte par adresse IP. Dans le conteneur, Symfony ne voit pas celle du visiteur, mais celle du réseau Docker, la même pour tous. Sur votre machine, cela ne gêne que vos essais. Pour vider le compteur :

```bash
docker compose exec app php bin/console cache:pool:clear cache.rate_limiter
```

Un site en ligne derrière un proxy a le même problème, et un réglage pour le résoudre, `trusted_proxies`. Voir [la fiche 3](formations/03-creneaux-et-concurrence.md#la-limite-de-20-réservations-par-heure).

## Une image de développement uniquement

**Cette image ne doit jamais être mise en ligne ni publiée.** Le [Dockerfile](../Dockerfile) le rappelle dans ses premières lignes. Les raisons, une par une :

- **`APP_SECRET` est public.** Il est écrit dans [.env.dev](../.env.dev), donc sur GitHub. Or il signe les liens : n'importe qui pourrait annuler n'importe quel rendez-vous.
- **Le mode debug est actif** : `APP_ENV=dev` vient de [.env](../.env). Une erreur affiche du code, et le Profiler montre les requêtes de tout le monde, liens d'annulation compris.
- **Le mot de passe de la base est public** : `!ChangeMe!` est la valeur de la recette Symfony, connue de tous.
- **Mailpit montre tous les emails**, sans mot de passe.
- **Le site tourne avec l'utilisateur `root`**, qui a tous les droits. Vérifiez-le avec `docker compose exec app whoami`.
- **Le site répond en HTTP simple**, sans chiffrement.

Ce qui protège tout cela, c'est que personne d'autre ne peut le joindre. Chaque port est publié sur `127.0.0.1` seulement, votre propre machine :

```yaml
    ports:
      - "127.0.0.1::1025"
      - "127.0.0.1:8026:8025"
```

## L'hôte est contrôlé

Le site n'écoute que sur votre machine (`127.0.0.1`). Cela ne suffit pas : votre navigateur est aussi sur votre machine, et il ouvre des pages venues d'ailleurs.

Une page piégée, sur `pirate.example`, peut changer l'adresse de son propre nom pour `127.0.0.1`. Le navigateur croit rester sur `pirate.example`, mais il parle maintenant à votre site, et la page peut lire ses réponses. Cette attaque s'appelle le **DNS rebinding**.

La défense est simple. Le navigateur écrit dans l'en-tête `Host` le nom qu'il croit visiter. Le fichier [.env](../.env) donne la liste des noms acceptés, et Symfony répond par une erreur 400 à tous les autres :

```dotenv
SYMFONY_TRUSTED_HOSTS='^localhost$,^127\.0\.0\.1$'
```

Chaque nom est une expression régulière : `^` marque le début, `$` la fin, et `\.` un vrai point. Sans `^` ni `$`, `localhost.pirate.example` serait accepté. [TrustedHostsTest](../tests/TrustedHostsTest.php) l'essaie.

Pour voir la différence, quand le site tourne :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: pirate.example' http://127.0.0.1:8080/
```

La seconde commande affiche 400. Pour servir le site sous un autre nom, ajoutez ce nom à la variable, et donnez la même adresse à `DEFAULT_URI` : sinon, les liens d'annulation envoyés par email répondraient 400.

## Pannes fréquentes

| Symptôme | Cause probable | Solution |
|---|---|---|
| `port is already allocated` | Le port 8080 ou 8026 est déjà pris | Arrêter l'autre programme |
| Le worker redémarre sans cesse, `relation "messenger_messages" does not exist` | La migration n'a pas été jouée | `docker compose exec app php bin/console doctrine:migrations:migrate` |
| On réserve, et aucun email n'arrive | Le worker ou Mailpit est arrêté | `docker compose ps`, puis `docker compose logs worker` |
| L'email montre l'ancien texte | Le worker n'a pas été redémarré | `docker compose restart worker` |
| Le lien d'annulation répond 404 | Le site est ouvert avec une autre adresse que `DEFAULT_URI` | Ouvrir <http://localhost:8080>, voir [la fiche 7](formations/07-lien-signe.md#la-signature-couvre-toute-ladresse) |
| Une page 429 | Plus de 20 envois en une heure | Vider le compteur, voir [plus haut](#tous-les-visiteurs-ont-la-même-adresse-ip) |
| `database "app_test" does not exist` pendant les tests | La base de test n'est pas créée | Les deux commandes de [base-de-donnees.md](base-de-donnees.md#deux-bases-dans-le-même-postgresql) |
| `Connection refused` sur le port 65432 ou 61025 | `php bin/console` lancé sur votre machine | `symfony console`, ou la commande dans le conteneur |
| Une classe introuvable après une mise à jour | Un volume anonyme périmé | `docker compose up -d --build --wait -V` |

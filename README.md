# Symfony Junior Nv3 : prise de rendez-vous

Huitième niveau du parcours de formation Symfony, et troisième du palier Junior. Le site propose des créneaux. On en réserve un avec son nom et son adresse email. Un email confirme le rendez-vous, un autre le rappelle la veille, et un lien permet de l'annuler.

Le but n'est pas l'agenda, mais **le travail en arrière-plan**. La page n'envoie aucun email : elle écrit un message dans une file, et répond. Un autre programme, le **worker**, lit la file et envoie les emails. Arrêtez le serveur d'email : on peut toujours réserver. Si le serveur revient en moins de 17 minutes environ, l'email part tout seul ; après, il attend une commande ([fiche 6](docs/formations/06-pannes-et-nouvelles-tentatives.md#la-file-des-échecs)).

Ce dépôt se lit : le code d'un côté, la documentation de l'autre. Commencez par [le guide de formation](docs/formations/index.md).

## Prérequis

- Avoir suivi le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-nv2), ou connaître les routes, Twig, Doctrine, les formulaires et les tests de Symfony : ils ne sont pas réexpliqués ici.
- Docker avec Docker Compose. C'est tout ce qu'il faut pour la première façon de démarrer.
- Pour la seconde façon : PHP 8.5.12 ou plus avec les extensions `intl` et `pdo_pgsql`, Composer et la [Symfony CLI](https://symfony.com/download). Docker reste nécessaire pour la base et le serveur d'email.

## Démarrage avec Docker

**L'ordre compte** : le worker lit une table que la migration crée. Démarrez-le en dernier.

```bash
docker compose up -d --build --wait database app mailer
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
docker compose up -d --wait worker
```

1. Construire l'image, puis démarrer la base, le site et Mailpit. `--wait` attend qu'ils soient prêts.
2. Créer les tables : les rendez-vous et la file des messages.
3. Charger six rendez-vous de démonstration, dont un annulé. **Cette commande vide d'abord la table des rendez-vous.**
4. Démarrer le worker, qui envoie les emails. `--wait` attend qu'il lise la file : sans les tables, la commande échoue.

Les commandes 2 et 3 demandent une confirmation : répondez `yes`.

Ouvrez ensuite ces deux adresses. Elles ne sont accessibles que depuis votre machine :

| Adresse | Ce qu'on y voit |
|---|---|
| <http://localhost:8080> | Le site |
| <http://localhost:8026> | **Mailpit**, qui reçoit tous les emails. Aucun ne part vers une vraie boîte |

Réservez un créneau avec une adresse en `@example.com` : l'email de confirmation arrive dans Mailpit. Gardez `localhost` dans l'adresse du site : avec `127.0.0.1`, les liens des emails sont refusés, voir [la fiche 7](docs/formations/07-lien-signe.md#la-signature-couvre-toute-ladresse).

Les tests utilisent une base à part, `app_test`, à créer une fois :

```bash
docker compose exec app php bin/console doctrine:database:create --env=test
docker compose exec app php bin/console doctrine:migrations:migrate --env=test
docker compose exec app php bin/phpunit
```

**Après un changement de code, redémarrez le worker.** Le site relit les fichiers à chaque page, pas lui :

```bash
docker compose restart worker
```

Pour tout arrêter :

```bash
docker compose down
```

Les rendez-vous et les messages en file sont gardés. Les emails reçus par Mailpit sont perdus. La fois suivante, `docker compose up -d --wait` suffit : les tables existent déjà.

`docker compose down -v` supprime aussi la base : il faut alors reprendre les quatre commandes du début. Si `composer.lock` a changé, voir [docker.md](docs/docker.md#après-un-changement-de-composerlock).

## Démarrage avec la Symfony CLI

Ici, PHP tourne sur votre machine. Docker ne sert qu'à la base et à Mailpit. Si vous avez démarré le site avec Docker, arrêtez-le d'abord avec `docker compose down`. Sinon, le worker de Docker continue de tourner : il lit la même file que le vôtre, et envoie une partie des emails avec des liens vers `http://localhost:8080`. L'essai a été fait : sur quatre réservations, deux liens menaient au mauvais site.

```bash
composer install
docker compose up -d --wait database mailer
symfony console doctrine:migrations:migrate
symfony console doctrine:fixtures:load
symfony serve -d
```

Le site répond sur <https://127.0.0.1:8000>. Cette adresse est en HTTPS : si votre navigateur se méfie du certificat, suivez [la documentation de la Symfony CLI](https://symfony.com/doc/8.2/setup/symfony_cli.html).

Puis, **une fois le serveur démarré**, lancez le worker dans un second terminal :

```bash
symfony console messenger:consume async -v
```

Il occupe ce terminal. `Ctrl+C` l'arrête.

L'ordre compte ici aussi. Les liens des emails utilisent l'adresse `DEFAULT_URI`. Quand le serveur tourne, la Symfony CLI donne la bonne valeur aux commandes, `https://127.0.0.1:8000/`. Un worker lancé avant lui prend celle de [.env](.env), `http://localhost:8080` : ses liens mènent au mauvais endroit. Dans ce cas, arrêtez le worker et relancez-le. Cette commande montre la valeur du moment :

```bash
symfony var:export --multiline
```

Relancez aussi le worker après un redémarrage de Mailpit : Docker lui donne un autre port.

Les tests :

```bash
symfony console doctrine:database:create --env=test --if-not-exists
symfony console doctrine:migrations:migrate --env=test
symfony php bin/phpunit
```

Et pour tout arrêter, après `Ctrl+C` dans le terminal du worker :

```bash
symfony server:stop
docker compose down
```

Écrivez toujours `symfony console` et `symfony php`, jamais `php bin/console` ni `php bin/phpunit` seuls, dès qu'une commande utilise la base ou les emails. La Symfony CLI trouve les ports que Docker a choisis. Sans elle, les adresses viennent de [.env](.env), dont les ports sont [volontairement inutilisés](docs/docker.md#les-ports-inutilisés-de-env) : la commande échoue. Ne la « réparez » pas en écrivant `5432` ou `1025` : ces ports appartiennent souvent à un autre projet.

## Ce que fait le site

| Adresse | Méthode | Résultat |
|---|---|---|
| `/` | `GET` | Les créneaux libres des 14 prochains jours |
| `/reserver/{slot}` | `GET`, `POST` | Le formulaire de réservation |
| `/reservation-enregistree` | `GET` | La page affichée après une réservation |
| `/annuler/{id}` | `GET`, `POST` | La question, puis l'annulation. Demande une adresse signée |
| `/rendez-vous-annule` | `GET` | La page affichée après une annulation |

| Email | Quand il est envoyé |
|---|---|
| Confirmation | Après la réservation |
| Rappel | 24 heures avant. Il n'est pas prévu si on réserve plus tard que cela |
| Annulation | Après l'annulation |

## Les contrôles de qualité

```bash
symfony php bin/phpunit
php bin/console cache:warmup
vendor/bin/phpstan analyse --memory-limit=512M
vendor/bin/php-cs-fixer check
```

Dans l'ordre : lancer les tests, mettre à jour le cache que PHPStan lit, chercher des erreurs dans le code sans l'exécuter, vérifier la mise en forme. Les commandes écrites sans `symfony` n'utilisent ni la base ni les emails.

La couverture demande l'extension `pcov`, présente dans l'image Docker :

```bash
docker compose exec app php bin/phpunit --coverage-clover var/coverage/clover.xml
docker compose exec app php tests/verifier-couverture.php var/coverage/clover.xml 90
```

Deux scripts contrôlent le site démarré avec Docker, worker compris :

```bash
bash tests/verifier-postgresql.sh http://localhost:8080 http://localhost:8026
bash tests/verifier-panne.sh http://localhost:8080 http://localhost:8026
```

Le premier réserve et annule. Le second coupe le serveur d'email, puis le worker, et vérifie qu'aucun email n'est perdu. Il efface les emails déjà reçus par Mailpit. Voir [la fiche 8](docs/formations/08-tester-sans-attendre.md#ce-que-le-test-en-mémoire-ne-prouve-pas).

## Limites connues

Elles sont assumées à ce niveau.

**Les rendez-vous :**

- **L'adresse email n'est pas vérifiée.** On peut réserver avec l'adresse d'un autre. C'est pourquoi le nom saisi n'est dans aucun email : voir [la fiche 5](docs/formations/05-ecrire-un-email.md#jamais-le-nom-saisi).
- **Un seul praticien**, donc un seul rendez-vous par créneau.
- **Les jours fériés sont ouverts** à la réservation.
- **On ne déplace pas un rendez-vous** : on l'annule, puis on réserve de nouveau.

**Les emails :**

- **Un email peut arriver deux fois**, si le worker est coupé juste après l'envoi. Voir [la fiche 6](docs/formations/06-pannes-et-nouvelles-tentatives.md#un-email-peut-partir-deux-fois).
- **Après une panne, un email peut arriver plusieurs minutes après le retour du serveur.** Après environ 17 minutes d'essais, il attend une commande manuelle.
- **Après une annulation, le rappel reste en file.** Il est ignoré au moment de l'envoi.
- **Les emails partent lentement** : cinq tout de suite, puis un toutes les 2 secondes.
- **La file est dans la même base que le site.** Si la base s'arrête, tout s'arrête. En échange, un rendez-vous et ses messages sont enregistrés ensemble : voir [la fiche 2](docs/formations/02-message-et-transaction.md).

**La limite de 20 réservations par heure :**

- **Elle compte les envois par adresse IP.** Des personnes derrière le même réseau, une entreprise par exemple, partagent la même limite. Avec Docker, tous les visiteurs la partagent.
- **Elle suppose un seul serveur web.** Voir [la fiche 3](docs/formations/03-creneaux-et-concurrence.md#la-limite-de-20-réservations-par-heure).

**Les essais :**

- **Seul Chromium a été essayé.** Firefox, Safari, un vrai téléphone et un lecteur d'écran restent à essayer.
- **Aucun vrai serveur d'email n'a été essayé.** On ne sait pas comment Gmail ou Outlook affichent ces emails, ni s'ils les classent en indésirables.

**L'image Docker de ce dépôt sert uniquement au développement.** Elle ne doit être ni mise en ligne ni publiée : le mode debug est actif, le site tourne avec l'utilisateur `root`, et `APP_SECRET`, qui signe les liens d'annulation, est une valeur publique. Les raisons sont dans [docs/docker.md](docs/docker.md#une-image-de-développement-uniquement).

## Documentation

| Document | Contenu |
|---|---|
| [docs/formations/index.md](docs/formations/index.md) | L'ordre de lecture et le parcours du code |
| [1. Le travail en arrière-plan](docs/formations/01-travail-en-arriere-plan.md) | Message, file, handler et worker |
| [2. Le message et la transaction](docs/formations/02-message-et-transaction.md) | Tout enregistrer, ou rien |
| [3. Les créneaux et la concurrence](docs/formations/03-creneaux-et-concurrence.md) | Deux personnes sur le même créneau |
| [4. Les fuseaux horaires](docs/formations/04-fuseaux-horaires.md) | UTC en base, Paris à l'écran |
| [5. Écrire un email](docs/formations/05-ecrire-un-email.md) | HTML, texte, Mailpit et adresse des liens |
| [6. Les pannes et les nouvelles tentatives](docs/formations/06-pannes-et-nouvelles-tentatives.md) | Réessayer, garder, limiter |
| [7. Le lien signé](docs/formations/07-lien-signe.md) | Annuler sans compte |
| [8. Tester sans attendre](docs/formations/08-tester-sans-attendre.md) | L'horloge, la file et la panne simulées |
| [docs/base-de-donnees.md](docs/base-de-donnees.md) | Les rendez-vous et la file des messages |
| [docs/arborescence.md](docs/arborescence.md) | Chaque dossier et fichier du projet |
| [docs/versions.md](docs/versions.md) | PHP, Symfony et chaque paquet |
| [docs/docker.md](docs/docker.md) | Les quatre conteneurs et leur ordre de démarrage |
| [docs/ci-cd.md](docs/ci-cd.md) | Chaque étape de la CI |

## Navigation dans le parcours

- Niveau précédent : [symfony-junior-nv2](https://github.com/baptistedev-fullstack/symfony-junior-nv2).
- Niveau suivant : [symfony-junior-nv4](https://github.com/baptistedev-fullstack/symfony-junior-nv4) : galerie photo, réception de fichiers sans danger et tâches planifiées.

## Licence

MIT, voir [LICENSE](LICENSE).

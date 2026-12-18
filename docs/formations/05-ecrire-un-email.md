# 5. Écrire un email

## Ce que c'est

**Mailer** est le composant de Symfony qui envoie des emails. On lui donne un destinataire, un objet et un contenu. Il parle ensuite à un serveur d'email avec le protocole **SMTP**.

Un email bien fait contient **deux versions** du même texte : une en HTML, une en texte simple. Le logiciel de messagerie choisit.

## Pourquoi ça existe

Un email n'est pas une page web :

- Beaucoup de messageries ignorent les feuilles de style et tous les scripts.
- Certaines personnes lisent en texte simple, par choix ou avec un lecteur d'écran.
- Une fois parti, on ne peut plus le corriger.
- En développement, une erreur peut écrire à de vraies personnes. Il faut un serveur qui reçoit tout et n'envoie rien : ici, **Mailpit**.

## Où le voir dans ce projet

- [src/Mail/AppointmentMailer.php](../../src/Mail/AppointmentMailer.php) : construit et envoie les trois emails.
- [templates/email/base.html.twig](../../templates/email/base.html.twig) et [templates/email/base.txt.twig](../../templates/email/base.txt.twig) : le cadre des deux versions.
- [templates/email/confirmation.html.twig](../../templates/email/confirmation.html.twig) et [templates/email/confirmation.txt.twig](../../templates/email/confirmation.txt.twig) : un email, deux fois.
- [config/packages/mailer.yaml](../../config/packages/mailer.yaml) : l'expéditeur et le serveur.
- [compose.override.yaml](../../compose.override.yaml) : Mailpit.
- [tests/Mail/EmailTest.php](../../tests/Mail/EmailTest.php) : le contenu de chaque email.

## Comment lire ce code

### `TemplatedEmail`

```php
            $this->mailer->send((new TemplatedEmail())
                ->to($appointment->getEmail())
                ->subject($subject)
                ->htmlTemplate("email/$template.html.twig")
                ->textTemplate("email/$template.txt.twig")
                ->context([
                    // …
                    'slot' => new Slot($appointment->getStartsAt()),
                    'cancel_url' => $this->cancellationLink->for($appointment),
                ]));
```

`htmlTemplate()` et `textTemplate()` donnent les deux gabarits Twig. `context()` donne leurs variables, comme `render()` dans un contrôleur.

L'expéditeur n'est pas ici : `mailer.yaml` le fixe une fois pour tous les emails.

### Les deux versions

Dans la version HTML, les styles sont écrits dans les balises, avec `style="…"`. C'est une mauvaise habitude sur un site, mais le moyen le plus sûr dans un email.

Dans la version texte, l'adresse du lien est écrite en entier, car il n'y a pas de balise `<a>`. Twig regarde l'extension du fichier : il échappe le HTML dans `.html.twig`, et rien dans `.txt.twig`.

### Jamais le nom saisi

Les emails commencent par « Bonjour, », sans nom. Ce n'est pas un oubli.

N'importe qui peut réserver avec **l'adresse d'un autre**, car elle n'est pas vérifiée. Le champ « Nom » accepte un texte libre de 100 caractères. Si l'email disait « Bonjour {nom} », il suffirait d'écrire « Gagnez un prix sur … » dans ce champ. Le cabinet enverrait ce texte à un inconnu, depuis sa propre adresse.

Filtrer les liens ne suffirait pas : une phrase trompeuse n'a pas besoin de lien. Le nom reste donc dans la base. `testNameIsInNoEmail()` contrôle l'objet, les deux versions et les en-têtes des trois emails.

### L'adresse des liens : `DEFAULT_URI`

Dans une page, Symfony connaît l'adresse du site : c'est celle de la requête. Le worker n'a pas de requête. Il prend `DEFAULT_URI`, dans [.env](../../.env) :

```dotenv
DEFAULT_URI=http://localhost:8080
```

Ce doit être **l'adresse réelle du site**, protocole et port compris. Avec une autre valeur, le lien mène ailleurs, ou sa signature est refusée : voir [la fiche 7](07-lien-signe.md#la-signature-couvre-toute-ladresse). Avec la Symfony CLI, le site est sur `https://127.0.0.1:8000` : démarrez le serveur **avant** le worker, comme l'explique [le README](../../README.md#démarrage-avec-la-symfony-cli).

C'est aussi une protection. L'en-tête `Host` d'une requête est écrit par le visiteur. Si les liens en dépendaient, un visiteur pourrait faire partir un email avec un lien vers son propre site. `testLinkUsesDefaultUriNotTheHostHeader()` l'essaie.

### Un seul passage par Messenger

```yaml
    message_bus: false
```

Quand Messenger est installé, Mailer met lui-même chaque email en file. Ici, le handler est déjà en arrière-plan : ce serait un second passage. Et l'email entier, avec l'adresse et le lien, serait écrit dans la base. Cette ligne demande un envoi direct.

### Mailpit, et le port inutilisé

Avec Docker, le site et le worker envoient à `smtp://mailer:1025`. Mailpit garde les emails en mémoire : ils disparaissent quand il s'arrête.

Dans `.env`, `MAILER_DSN` vise un port où rien n'écoute. La valeur `null://null`, souvent proposée, semble plus prudente. Elle est dangereuse ici : elle répond « envoyé » sans rien envoyer. Le message serait retiré de la file, et **l'email perdu sans une erreur**. Avec un port fermé, l'envoi échoue et le message reste en file.

Pendant les tests, c'est l'inverse : rien ne doit partir. `null://null` est donc dans le bloc `when@test` de `mailer.yaml`.

## À essayer

1. Réservez un créneau, puis ouvrez l'email dans Mailpit, sur <http://localhost:8026>. Comparez les onglets **HTML** et **Text**. Cherchez votre nom : il n'y est pas.

2. Changez un texte, et voyez pourquoi il faut redémarrer le worker. Dans `templates/email/confirmation.txt.twig`, remplacez « est enregistré » par « est noté ». Réservez : l'email contient encore l'ancien texte, car le worker a déjà chargé ce gabarit. Redémarrez-le, puis réservez de nouveau :

   ```bash
   docker compose restart worker
   ```

   Cette fois, l'onglet **Text** dit « est noté ». Remettez le gabarit en place :

   ```bash
   git checkout templates/email/confirmation.txt.twig
   docker compose restart worker
   ```

3. Envoyez un email d'essai, sans passer par une réservation :

   ```bash
   docker compose exec app php bin/console mailer:test lea@example.com
   ```

   Il arrive dans Mailpit même si le worker est arrêté : la commande l'envoie elle-même.

4. Lancez les tests du contenu :

   ```bash
   docker compose exec app php bin/phpunit tests/Mail/EmailTest.php
   ```

## Commandes officielles utilisées

```bash
composer require symfony/mailer
symfony console mailer:test lea@example.com
```

Documentation officielle : [Mailer](https://symfony.com/doc/8.2/mailer.html), [les adresses dans une commande](https://symfony.com/doc/8.2/routing.html#generating-urls-in-commands) et [Mailpit](https://mailpit.axllent.org/docs/).

## À retenir

- Deux versions de chaque email : HTML et texte.
- Pas de texte libre d'un visiteur dans un email envoyé à une adresse non vérifiée.
- Le worker ne connaît pas l'adresse du site : `DEFAULT_URI` la lui donne.
- En développement, un envoi impossible doit échouer, pas faire semblant de réussir.

# 7. Le lien signé

## Ce que c'est

Un **lien signé** contient une preuve que le site l'a fabriqué :

```text
http://localhost:8080/annuler/7?_expiration=…&_hash=…
```

`_hash` est la **signature**. Elle est calculée à partir de l'adresse et de `APP_SECRET`, que seul le site connaît. Changez un caractère de l'adresse : la signature ne correspond plus. `_expiration` est l'heure limite, en secondes depuis 1970.

## Pourquoi ça existe

Le site n'a pas de comptes. Comment savoir que la personne qui annule est bien celle qui a réservé ?

Sans signature, l'adresse serait `/annuler/7`. Il suffirait d'essayer `/annuler/8`, `/annuler/9`, pour annuler les rendez-vous des autres. Avec la signature, il faut avoir reçu l'email.

## Où le voir dans ce projet

- [src/Booking/CancellationLink.php](../../src/Booking/CancellationLink.php) : fabrique le lien.
- [src/Controller/CancellationController.php](../../src/Controller/CancellationController.php) : le vérifie.
- [templates/cancellation/confirm.html.twig](../../templates/cancellation/confirm.html.twig) : la question et le bouton.
- [templates/bundles/TwigBundle/Exception/error403.html.twig](../../templates/bundles/TwigBundle/Exception/error403.html.twig) : le lien expiré.
- [tests/Controller/CancellationTest.php](../../tests/Controller/CancellationTest.php) : huit façons de modifier le lien.

## Comment lire ce code

### Signer

```php
        $url = $this->urlGenerator->generate('app_cancellation', ['id' => $appointment->getId()], UrlGeneratorInterface::ABSOLUTE_URL);

        // Un rendez-vous commencé ne s'annule plus.
        return $this->signer->sign($url, $appointment->getStartsAt());
```

Le second argument de `sign()` est l'expiration : ici, le début du rendez-vous. Elle est signée aussi. La repousser à la main rend le lien faux.

Rien n'est enregistré en base. Le site recalcule la signature quand le lien revient, et compare.

### Vérifier

```php
    #[Route('/annuler/{id}', name: 'app_cancellation', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsSignatureValid]
```

L'attribut contrôle la signature avant d'exécuter la méthode, donc avant toute lecture en base :

| Lien | Réponse |
|---|---|
| Valide | 200 |
| Signature absente ou fausse | 404 |
| Expiré | 403 |
| Valide, mais le rendez-vous a été supprimé de la base | 404 |

### Un GET ne change rien

Les messageries et les antivirus **ouvrent les liens tout seuls**, pour les contrôler ou les prévisualiser. Si l'ouverture annulait, des rendez-vous disparaîtraient sans que personne n'ait cliqué.

Le lien n'affiche donc qu'une question. Le bouton envoie un `POST`, et lui seul annule. C'est la règle générale de HTTP : un `GET` lit, un `POST` change.

Le formulaire n'a pas d'attribut `action` : le navigateur l'envoie à l'adresse de la page, signature comprise.

### Pas de jeton CSRF

Le jeton CSRF empêche un autre site d'envoyer un formulaire à votre place. Ici, cet autre site devrait connaître l'adresse signée. S'il la connaît, il a déjà le droit d'annuler. La signature remplace donc le jeton.

### Utiliser le lien deux fois

Le lien reste valable après l'annulation. La page répond alors « Ce rendez-vous est déjà annulé. », en 200. `cancel()` rend `false` : aucun second email ne part.

### La signature couvre toute l'adresse

Le protocole, l'hôte et le port sont signés aussi. `http://localhost:8080` et `http://127.0.0.1:8080` mènent au même site, mais un lien signé pour le premier est refusé par le second, avec un 404.

`DEFAULT_URI` doit donc être l'adresse que les visiteurs utilisent vraiment. Sur un site en ligne, ce serait par exemple `https://rendez-vous.example.com`. Son nom doit alors aussi figurer dans `SYMFONY_TRUSTED_HOSTS` ([docker.md](../docker.md#lhôte-est-contrôlé)).

### Ce que la signature ne protège pas

- **Le lien lui-même.** Qui l'a peut annuler : une personne à qui l'email est transféré, ou qui lit l'écran. La page ne montre donc ni nom ni adresse email, seulement la date.
- **Le contenu.** La signature prouve l'origine, elle ne cache rien. Le numéro et l'expiration se lisent dans l'adresse.
- **`APP_SECRET`.** Qui le connaît fabrique tous les liens. La valeur de [.env.dev](../../.env.dev) est publique : elle ne sert qu'au développement. Changer le secret rend faux tous les liens déjà envoyés.
- **L'en-tête `Referer`.** Un navigateur envoie souvent l'adresse de la page à une image ou à un script chargé depuis un autre site. La page n'en charge aucun aujourd'hui, mais [CancellationController](../../src/Controller/CancellationController.php) ajoute `Referrer-Policy: no-referrer` à ses réponses : une ressource externe ajoutée plus tard ne recevrait pas `_hash`.
- **Les traces.** Une adresse s'écrit facilement dans un journal. FrankenPHP n'écrit pas les adresses visitées par défaut, et [tests/verifier-postgresql.sh](../../tests/verifier-postgresql.sh) vérifie que la signature n'est dans aucun journal.
- **Le Profiler, en développement.** Il garde les adresses visitées dans `var/cache/dev/profiler/`, **liens signés compris**. Ne partagez pas ce dossier. Le Profiler n'existe pas en production.

## À essayer

En développement, une erreur affiche la page technique de Symfony, pas celle des visiteurs.

1. Réservez, puis ouvrez le lien de l'email. Dans un autre onglet, regardez le calendrier : le créneau est toujours pris. Ouvrir le lien n'a rien changé.

2. Dans l'adresse du lien, ajoutez une lettre à la fin : 404, « The URI signature is invalid. » Retirez-la, et remplacez `localhost` par `127.0.0.1` : 404 aussi.

3. Reprenez le bon lien, et cliquez sur « Annuler le rendez-vous ». Le créneau redevient libre, et un second email arrive. Ouvrez encore le lien : « Ce rendez-vous est déjà annulé. »

4. Voyez les pages d'erreur telles qu'un visiteur les verrait : <http://localhost:8080/_error/404> et <http://localhost:8080/_error/403>. Ces adresses n'existent qu'en développement.

5. Ouvrez <http://localhost:8080/_profiler> : la liste des dernières requêtes contient les liens signés que vous venez d'ouvrir. Effacez ces traces :

   ```bash
   docker compose exec app rm -rf var/cache/dev/profiler
   ```

6. Lancez les huit modifications du lien :

   ```bash
   docker compose exec app php bin/phpunit --filter testChangedLinkIsNotFound
   ```

## Commandes officielles utilisées

```bash
symfony console make:controller
symfony php bin/phpunit tests/Controller/CancellationTest.php
```

Documentation officielle : [signer une adresse](https://symfony.com/doc/8.2/routing.html#signing-uris) et [les pages d'erreur en développement](https://symfony.com/doc/8.2/controller/error_pages.html).

## À retenir

- Une signature prouve que le site a fabriqué l'adresse, et que personne ne l'a modifiée.
- Ouvrir un lien ne doit rien changer. Un bouton envoie le `POST`.
- Un lien signé est une clé : il ne doit pas traîner dans un journal.
- La signature couvre aussi l'hôte et le port.

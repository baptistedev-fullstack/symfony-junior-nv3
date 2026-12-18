# CI/CD

## L'essentiel

L'**intégration continue**, ou CI, vérifie automatiquement chaque changement sur une machine propre. Le **déploiement continu**, ou CD, publie ensuite le résultat : ce niveau n'en a pas.

**GitHub Actions** exécute un **workflow** décrit dans [.github/workflows/ci.yml](../.github/workflows/ci.yml). Il contient deux **jobs**, des groupes d'étapes qui tournent en parallèle, chacun sur sa machine : `quality` et `docker`.

Le déclenchement, le service PostgreSQL et le seuil de couverture sont expliqués dans [le document de Junior-Nv1](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/ci-cd.md).

## Ce qui a changé depuis Junior-Nv2

| Job | Changement | Pourquoi |
|---|---|---|
| `quality` | Les étapes d'AssetMapper sont retirées | Ce projet ne l'utilise pas |
| `quality` | La validation du schéma reçoit l'adresse de la vraie file | Voir [plus bas](#la-validation-du-schéma) |
| `docker` | Le worker démarre après les migrations | Il a besoin de leurs tables |
| `docker` | Un second script coupe le serveur d'email et le worker | C'est le sujet de ce niveau |

## Le job `quality`

Il vérifie le code directement sur un **runner**, la machine temporaire prêtée par GitHub.

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Installer PHP | PHP 8.5, `intl`, `pdo_pgsql`, Composer et `pcov` | Version ou extension indisponible |
| Repérer, puis restaurer le cache Composer | Réutilise les paquets déjà téléchargés | Composer n'est pas utilisable |
| Valider composer.json | `composer validate --strict` | Fichier invalide, ou `composer.lock` pas à jour |
| Installer les dépendances | `composer install` | Paquet introuvable |
| Linter la configuration YAML | `lint:yaml config` | Erreur de syntaxe dans `config/` |
| Linter les templates Twig | `lint:twig templates` | Erreur de syntaxe dans un template, emails compris |
| Linter le conteneur | `lint:container` | Une valeur injectée n'a pas le bon type |
| Vérifier le style du code | PHP-CS-Fixer, sans rien modifier | Un fichier est mal mis en forme |
| Chauffer le cache | `cache:warmup` | La configuration est invalide |
| Analyser le code avec PHPStan | PHPStan au niveau 8 | Une erreur de type, sans lancer le code |
| Créer la base de test | `doctrine:database:create --env=test` | PostgreSQL ne répond pas |
| Appliquer les migrations | `doctrine:migrations:migrate --env=test` | SQL refusé par PostgreSQL |
| Valider le schéma contre PostgreSQL | `doctrine:schema:validate --env=test` | L'entité ou la file a changé sans migration |
| Lancer les tests avec la couverture | PHPUnit, avec `pcov` | Un test échoue |
| Vérifier le seuil de couverture | [tests/verifier-couverture.php](../tests/verifier-couverture.php) | Moins de 90 % des lignes de `src/` sont exécutées |
| Auditer les dépendances PHP | `composer audit` | Une faille connue touche un paquet |

### La validation du schéma

```yaml
        env:
          MESSENGER_TRANSPORT_DSN: 'doctrine://default?auto_setup=0'
        run: php bin/console doctrine:schema:validate --env=test
```

En test, la file est en mémoire. Doctrine ne sait donc pas que la table `messenger_messages` est utile, et la signale comme une table en trop. Cette variable lui rend la vraie file, **pour cette étape seulement**. Les tests ne doivent pas la recevoir : ils écriraient dans la vraie file.

## Le job `docker`

Il vérifie que le site et le worker marchent dans les conteneurs décrits par [Dockerfile](../Dockerfile) et [compose.yaml](../compose.yaml).

| Étape | Ce qu'elle fait | Si elle échoue |
|---|---|---|
| Démarrer la base, le site et le serveur d'email | Construit l'image, attend que les trois services soient prêts | Erreur dans le `Dockerfile`, ou base qui ne démarre pas |
| Appliquer les migrations | Crée les tables dans la base `app` | SQL refusé |
| Vérifier le schéma contre PostgreSQL | `doctrine:schema:validate`, puis `doctrine:migrations:up-to-date` | Une migration manque |
| Charger les fixtures dans PostgreSQL | **Vide la table des rendez-vous**, puis en crée six | Une donnée refusée |
| Démarrer le worker | `docker compose up -d --wait worker`, qui attend que son contrôle de santé lise la file | Table `messenger_messages` absente, ou base injoignable |
| Vérifier le site contre PostgreSQL | [tests/verifier-postgresql.sh](../tests/verifier-postgresql.sh) | Le site ou le worker ne fait pas ce qui est attendu |
| Vérifier qu'une panne ne perd aucun email | [tests/verifier-panne.sh](../tests/verifier-panne.sh) | Un email est perdu, envoyé deux fois ou trop lent |
| Préparer la base de test dans le conteneur | Crée `app_test` et ses tables | La base ne répond pas |
| Lancer les tests dans le conteneur | Les mêmes tests, dans l'image | Différence entre l'image et le runner |
| Vérifier que les tests n'ont touché ni la base de l'application, ni le serveur d'email | Six rendez-vous, aucun message en file, aucun email | Les tests ont écrit au mauvais endroit |
| Afficher les journaux en cas d'échec | Seulement si une étape a échoué | Sans effet sur le code |
| Arrêter les conteneurs | Toujours, avec les volumes | Sans effet sur le code |

### Le contrôle du site

```bash
bash tests/verifier-postgresql.sh http://localhost:8080 http://localhost:8026
```

Ce script parle au site avec `curl`, comme un vrai client, et lit les emails dans Mailpit :

| Partie | Ce qui est exigé |
|---|---|
| Réservation | 303, puis le créneau est pris. Une seconde demande reçoit 409 |
| Requêtes refusées | 422 depuis un autre site, ou avec une adresse email invalide |
| Cinq réservations simultanées | Un seul rendez-vous en base, une réponse 303 et quatre 409 |
| Email et annulation | Le lien modifié répond 404. L'ouvrir ne change rien. Le bouton annule, et un second email arrive |
| Journaux | Ni la signature du lien, ni l'adresse du client |

### Le contrôle de la panne

```bash
bash tests/verifier-panne.sh http://localhost:8080 http://localhost:8026
```

| Partie | Ce qui est exigé |
|---|---|
| Serveur d'email arrêté | La réservation répond en moins de 2 secondes |
| Après l'échec | Le message est toujours en base |
| Serveur redémarré | L'email arrive sans aucune commande, en moins de 2 minutes, et une seule fois |
| Worker arrêté, puis redémarré | Il s'arrête proprement, et l'email part à son retour |

**Attention :** ce script arrête de vrais services. Les emails déjà reçus par Mailpit sont perdus.

Les deux scripts s'arrêtent au premier écart, avec la valeur attendue et la valeur reçue. Ils suppriment ensuite ce qu'ils ont créé.

**Ce qu'ils ne prouvent pas** : que les pages marchent dans un navigateur, qu'un vrai serveur d'email accepte les messages, ou qu'une panne de plusieurs heures se passe bien.

## Lire un échec

1. Sur GitHub, ouvrez l'onglet **Actions**, ou le lien **Details** de la pull request.
2. Ouvrez le job en rouge, puis l'étape en rouge : c'est la première qui a échoué.
3. Lisez la fin de son journal, puis remontez jusqu'à la première erreur.
4. Reproduisez la commande sur votre machine.

| Étape en échec | Commande à relancer en local |
|---|---|
| Valider composer.json | `composer validate --strict` |
| Linter la configuration YAML, les templates, le conteneur | `php bin/console lint:yaml config`, `php bin/console lint:twig templates`, `php bin/console lint:container` |
| Vérifier le style du code | `vendor/bin/php-cs-fixer check --diff`, puis `vendor/bin/php-cs-fixer fix` pour corriger |
| Analyser le code avec PHPStan | `php bin/console cache:warmup`, puis `vendor/bin/phpstan analyse --memory-limit=512M` |
| Valider le schéma contre PostgreSQL | `symfony console doctrine:schema:validate` |
| Lancer les tests | `symfony php bin/phpunit`, ou `docker compose exec app php bin/phpunit` |
| Vérifier le seuil de couverture | Les deux commandes de couverture [du README](../README.md#les-contrôles-de-qualité) |
| Auditer les dépendances PHP | `composer audit` |
| Vérifier le site, ou la panne | Les deux commandes `bash` ci-dessus, avec les quatre conteneurs démarrés |

Un audit peut échouer sans changement de votre part : une faille vient d'être publiée.

## Ce qui viendra plus tard

Ce niveau vérifie le code, sans rien publier. La publication d'une image arrive au palier Junior++.

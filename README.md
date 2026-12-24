# Voyanta

Voyanta est une plateforme de réservation de voyages développée avec Symfony.

- **Visiteurs** : ils consultent les destinations et les offres publiées, recherchent et filtrent le catalogue, lisent les avis approuvés, puis créent un compte.
- **Voyageurs** : ils réservent une offre, règlent une ou plusieurs réservations en une seule fois (paiement simulé), annulent selon les règles prévues, gèrent leurs favoris et donnent un avis après leur voyage.
- **Administrateurs** : ils gèrent les destinations, les offres, les réservations, les paiements, les avis et les comptes, et suivent l'activité depuis un tableau de bord.

Le paiement est simulé : aucune donnée bancaire n'est demandée ni enregistrée.

## Technologies

- Symfony 7.4, PHP 8.2 ou plus
- Doctrine ORM et Doctrine Migrations, MySQL ou MariaDB
- Twig et Bootstrap 5
- AssetMapper avec importmap pour les ressources front (Stimulus, Turbo, Chart.js) : ni Node.js ni npm
- PHPUnit, avec DAMA DoctrineTestBundle pour les tests fonctionnels

## Prérequis

- PHP 8.2 ou plus, avec les extensions `ctype`, `iconv` et `pdo_mysql`
- [Composer](https://getcomposer.org/)
- MySQL 8 ou MariaDB 10.4 ou plus (par exemple celui de XAMPP)
- Facultatif : [Symfony CLI](https://symfony.com/download) pour le serveur local

## Installation

```bash
git clone https://github.com/farah-benazouz/VOYANTA.git
cd VOYANTA
composer install
php bin/console importmap:install
```

La connexion à la base se règle dans un fichier `.env.local`, que Git ignore. Il faut le créer à la racine du projet. L'exemple ci-dessous correspond à une installation XAMPP par défaut (utilisateur `root`, sans mot de passe) :

```dotenv
DATABASE_URL="mysql://root:@127.0.0.1:3306/voyanta?serverVersion=10.4.32-MariaDB&charset=utf8mb4"
APP_SECRET=une_chaine_aleatoire_longue
```

Adaptez l'utilisateur, le mot de passe et `serverVersion` à votre serveur, par exemple `serverVersion=8.0.32` pour MySQL 8.

## Base de données

Démarrez MySQL ou MariaDB (dans XAMPP : bouton **Start** de MySQL), puis créez la base :

```bash
php bin/console doctrine:database:create --if-not-exists
```

## Migrations

Le schéma est créé et mis à jour uniquement par les migrations du dossier `migrations/` :

```bash
php bin/console doctrine:migrations:migrate -n
```

Pour faire évoluer le modèle, modifiez les entités, générez une migration avec `php bin/console make:migration`, relisez-la, puis appliquez-la avec la commande ci-dessus.

## Données de démonstration (fixtures)

> **Attention** : le chargement des fixtures **vide toutes les tables** de la base configurée avant d'y insérer les données de démonstration. Ne le lancez jamais sur une base qui contient des données à conserver.

```bash
php bin/console doctrine:fixtures:load
```

Les fixtures créent des destinations, des offres (publiées, brouillon, archivée, complète, passée), des réservations, des paiements, des favoris et des avis. Les dates sont calculées à partir du jour du chargement. Les images de démonstration sont copiées depuis `src/DataFixtures/images/` vers `public/uploads/`.

Pour créer un administrateur sans charger les fixtures :

```bash
php bin/console app:create-admin
```

## Lancer le site

```bash
symfony server:start -d
```

Sans Symfony CLI :

```bash
php -S 127.0.0.1:8000 -t public
```

Le site est ensuite accessible sur http://127.0.0.1:8000. L'espace d'administration se trouve sur `/admin`.

## Comptes de démonstration locaux

Ces comptes n'existent qu'après le chargement des fixtures, sur votre poste. Ils ne doivent jamais être utilisés sur un serveur accessible publiquement.

| Profil | Adresse e-mail | Mot de passe |
|---|---|---|
| Administrateur | `admin@voyanta.test` | `Voyanta@2026` |
| Voyageur | `amira@voyanta.test` | `Voyanta@2026` |
| Voyageur | `youssef@voyanta.test` | `Voyanta@2026` |
| Voyageur | `lina@voyanta.test` | `Voyanta@2026` |

Tous les comptes passent par la même page de connexion (`/connexion`). La redirection après connexion dépend du rôle.

## Tests

Les tests utilisent une base séparée, `voyanta_test` : le suffixe `_test` est ajouté automatiquement en environnement de test. Pour la créer ou la mettre à jour :

```bash
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate -n --env=test
```

Pour lancer les tests :

```bash
php bin/phpunit
```

Chaque test s'exécute dans une transaction annulée à la fin, ce qui laisse la base de test inchangée.

Il y a une exception : le test d'annulations simultanées (`tests/Integration/AnnulationConcurrenteTest.php`). Il lance deux processus PHP qui doivent voir les mêmes données, donc il enregistre réellement ses données, puis les supprime à la fin. MySQL ou MariaDB doit être démarré.

Vérifications à faire avant de proposer une modification :

```bash
php bin/console lint:container
php bin/console lint:twig templates
php bin/console doctrine:schema:validate
php bin/phpunit
composer audit
```

## Documentation

Le dossier `docs/` contient les diagrammes UML au format PlantUML :

- `docs/diagramme-classes.puml` : diagramme de classes des entités ;
- `docs/cas-utilisation.puml` : diagramme de cas d'utilisation.

Ils peuvent être affichés avec l'extension PlantUML de votre éditeur ou sur https://www.plantuml.com/plantuml.

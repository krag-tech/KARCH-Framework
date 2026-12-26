# Karch

[![The Karch website](.github/cover.webp)](https://karch.krag.lk)

**A small, whole PHP framework.** Models, tables, login, uploads and tests, on top of [Sroute](https://sroute.krag.lk). It needs PHP 8.1.

[Documentation](https://karch.krag.lk/docs/) · [Your first app](https://karch.krag.lk/docs/first-app/)

```sh
mkdir shop && cd shop
composer require krag/karch
vendor/bin/karch new

./karch add login
./karch add crud products name:text price:number stock:int
./karch migrate
./karch start
```

Open `/register`, make an account, then open `/products`. You have a list with search, and pages to add, change and delete. The files are in your project, and yours to change.

## Which one?

- An old PHP site to tidy: [Sroute](https://github.com/krag-tech/Sroute)
- A new app of small or medium size: Karch
- Queues, mail, events or many packages: Laravel

## Work on Karch

```sh
composer install
composer test
```

The tests use SQLite. Set `KARCH_DSN`, `KARCH_USER` and `KARCH_PASSWORD` to run the database tests on MySQL or PostgreSQL. **They delete tables, so use an empty database.**

Karch 2 isn't compatible with version 1. See the [upgrade guide](https://karch.krag.lk/docs/upgrade/). Please email security problems to info@krag.lk.

MIT licence. Made by [KRAG](https://krag.lk).

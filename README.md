# Stock Sync

[![tests](https://github.com/LMagosi/stock-sync/actions/workflows/tests.yml/badge.svg)](https://github.com/LMagosi/stock-sync/actions/workflows/tests.yml)

Keeps stock the same in a warehouse and several online shops, so nothing is sold twice.
Plain PHP 8.4 (no framework), mysqli and MariaDB.

This is a sample project with made-up data. It is not a client system.

```mermaid
flowchart LR
    shop[Online shop] -- order --> api[Orders API]
    manager[Manager] -- delivery --> screens[Screens]
    api --> service[StockService]
    screens --> service
    service -- one transaction --> db[(Stock, history, jobs)]
    db --> worker[Worker]
    worker -- new quantity --> shop
```

The reasons for the main design choices are in [docs/decisions.md](docs/decisions.md).

## Start it

On Windows use `copy` instead of `cp`.

```
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php bin/migrate.php
docker compose exec app php bin/demo.php
docker compose exec app php bin/create-user.php you@example.com manager
```

The last command shows a random password once. Open http://localhost:8080 and log in.

## Send an order as a shop

```
docker compose exec app php bin/create-token.php "Shop A"

curl -i http://localhost:8080/api/orders \
  -H "Authorization: Bearer THE_TOKEN" \
  -d '{"order_number":"A-1001","lines":[{"sku":"SW-24","quantity":2}]}'
```

| Answer | Meaning |
|---|---|
| 201 | Saved |
| 200 | This order was already saved. Nothing changed |
| 400, 422 | The body is wrong. The message says why |
| 401 | Missing or wrong token |
| 409 | Not enough stock, or the same order number came with other lines |

Then run `docker compose exec app php bin/worker.php` to send the new stock to the shops. In real use, cron runs it every minute.

`fake-shop` is a pretend shop that fails about one time in three, so retries are easy to see.

## Run the tests

```
docker compose exec app vendor/bin/phpunit
```

The tests use a real MariaDB database of their own (`stock_sync_test`).

## Security

- Every SQL value goes in as a parameter. Every printed value is escaped.
- Forms have a CSRF token. The session id changes at login and logout.
- Passwords are hashed. API tokens are random, and only their hash is saved.
- After 5 wrong passwords in 15 minutes, that email must wait.
- A viewer can look at stock. Only a manager can receive it.

## Missing

- No limit on API calls, and no login limit per network address.
- No HTTPS in this setup.
- No screens for users, tokens or shops. They are made with the scripts in `bin`.

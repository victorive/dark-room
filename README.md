# Darkroom

Generate images and pay exactly what each one costs.

Darkroom shows the price before you submit, charges the final price when the image is done, and charges nothing for
failures. Images are made by the [Pixelforge](https://pixelforge.promptedit.dev/docs) API. Operators get a daily profit
report that reconciles with Pixelforge's own usage data.

![The Studio: live price estimate and generation history](.github/readme/studio.png)

![The admin report, reconciled with Pixelforge's usage](.github/readme/report.png)

## Features

- **Generate:** prompt, size, quality and optional reference images, with a live estimate and the most it can cost.
- **History:** live status (queued, processing, succeeded, failed), estimated vs final price and a timeline for every image.
- **Credits:** buy demo credits, see available / reserved / spent, and get blocked when you can't afford the maximum.
- **Webhooks:** signature-verified, safe against duplicate and out-of-order delivery, with polling as a fallback.
- **Admin:** profit report per day and per user checked against Pixelforge's `GET /v1/usage`, CSV export, and an
  operations page (stuck generations, webhook deliveries, ledger check).

## Stack

Laravel 13 · Vue 3 · Inertia 3 · Tailwind CSS 4 · PostgreSQL 17 · Redis 8 · FrankenPHP in Docker

## Quick start

You need [Docker](https://docs.docker.com/get-docker/) with Compose.

```bash
cp .env.example .env
docker compose up -d --build
```

The first build takes a few minutes. Then open:

| What                                                          | URL                                                  |
| ------------------------------------------------------------- | ---------------------------------------------------- |
| App                                                           | http://localhost:8000 (or `APP_PORT`)                |
| Mailpit (catches all outgoing email, such as password resets) | http://localhost:8025 (or `FORWARD_MAILPIT_UI_PORT`) |

If a port is already taken, change `APP_PORT`, `FORWARD_DB_PORT`, `FORWARD_MAIL_PORT` or
`FORWARD_MAILPIT_UI_PORT` in `.env`, then run `docker compose up -d`.

**Accounts.** On every start the seeder creates these accounts, if they are missing, each with $20 of demo credit:

| Account | Email                | Password   | Role                                                      |
| ------- | -------------------- | ---------- | --------------------------------------------------------- |
| Admin   | `admin@darkroom.com` | `password` | admin, so it sees the **Report** and **Operations** pages |
| User    | `user@darkroom.com`  | `password` | regular member                                            |

The seeder never overwrites an existing password or role, so a promotion (`php artisan users:role`) or a changed
password survives restarts. In production it only runs with `SEED_PASSWORD` set to a password that meets the production
rules; without it, nothing is created. These addresses are on the real `darkroom.com` domain: mail is off by default,
but use a reserved domain if you enable a mailer. Register your own account to see the app as a new user too.

Tip: to stay logged in when the container restarts, put an `APP_KEY` in `.env`
(`docker compose run --rm dev php artisan key:generate --show` prints one).

**Cache.** `CACHE_STORE=redis` uses the bundled Redis. Set it to `database` on a host without Redis, or to `failover` to
keep working from the database when Redis is down.

## Connect Pixelforge

1. Create an API key at [pixelforge.promptedit.dev](https://pixelforge.promptedit.dev) and copy the key (`pf_…`) and its
   signing secret (`whsec_…`).
2. Put them in `.env`:

    ```dotenv
    PIXELFORGE_API_KEY=pf_...
    PIXELFORGE_WEBHOOK_SECRET=whsec_...
    ```

3. Apply the change: `docker compose up -d`
4. **Webhooks (optional locally).** Pixelforge needs a public URL to call. Start a free tunnel and set the key's webhook
   URL to `<tunnel-address>/webhooks/pixelforge`:

    ```bash
    docker compose --profile tunnel up -d tunnel
    docker compose logs tunnel | grep trycloudflare
    ```

    Without a tunnel everything still works: the app polls Pixelforge for generations that have no webhook yet, so
    updates just arrive a minute or so later.

Use a separate key for every environment, because Pixelforge reports usage per key.

## Try it

Pixelforge reacts to keywords in the prompt. Open **Billing**, add credits, then generate with:

| Prompt contains | What happens                                         | Cost        |
| --------------- | ---------------------------------------------------- | ----------- |
| `[succeed]`     | Succeeds                                             | Final price |
| `[fail]`        | Accepted, then fails                                 | Free        |
| `[blocked]`     | Rejected by content policy                           | Free        |
| `[overloaded]`  | Service is busy: retried with back-off, then stopped | Free        |
| `[slow]`        | Takes 60–90 seconds                                  | Final price |
| `[duplicate]`   | Every webhook is delivered twice; charged once       | Final price |

## How billing works

- Credits are an in-app demo balance: buying them takes no payment and funds nothing at Pixelforge.
- Every amount is an exact integer number of picodollars (10⁻¹² USD), never a float. Pixelforge prices have 9 decimals,
  so cost × 1.25 is always whole and nothing is rounded per generation.
- Submitting reserves the **maximum** the generation could cost. When the image is done, the reservation is released and
  the final price (Pixelforge's cost + 25%) is charged. Failures and rejections only release the reservation.
- The database refuses a second charge for the same generation, each webhook event is applied once, and status only
  moves forward, so duplicate or late events can't double-charge or undo a result.
- The admin report compares what users were **charged** with what Pixelforge **billed the operator** for the same
  images, per day (UTC) and per user. It is not a Pixelforge balance.
- `docker compose exec app php artisan ledger:verify` checks every balance, reservation and charge. It also runs daily
  and from the Operations page.

## Development

Everything runs in Docker. Edit files on your machine; checks run in throwaway containers that are rebuilt from your files
each time, so they never see stale code.

```bash
docker compose run --rm --build dev                      # tests, against PostgreSQL
docker compose run --rm --build dev composer ci:check    # formatting, types, static analysis and tests
docker compose up -d --build                             # see your changes in the app
```

Commands for the running app:

```bash
docker compose exec app php artisan ledger:verify
docker compose exec app php artisan users:role <email> admin   # promote or demote a user
docker compose exec app php artisan generations:reconcile
```

The checks report formatting problems but can't rewrite your files. To fix formatting without PHP or Node on your
machine, rebuild the dev image and stream the changed files back:

```bash
docker compose build dev
docker compose run --rm -T dev sh docker/fix.sh | tar -xf -
```

It runs Pint and `vp check --fix` inside a fresh container, prints progress to stderr and writes only the files that
changed over stdout, so the results belong to your user account.

Code layout: `app/Domain` (billing, pricing, generations, reporting), `app/Integrations/Pixelforge` (HTTP client and
webhook signature), `app/Http` (thin controllers, resources), `resources/js` (Vue pages and a small component library).

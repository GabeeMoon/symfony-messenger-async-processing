# Async Order Exports with Symfony Messenger

A small, real Symfony 7 project showing asynchronous processing the way it
breaks in production: a downstream service that fails, a worker that retries
with backoff, a message delivered twice, and a failure queue for what could
not be saved.

Dispatching an export returns immediately. The actual work happens in a
Messenger worker consuming from a Doctrine transport, so the whole flow runs
locally with SQLite and switches to MySQL by changing `DATABASE_URL`.

## What it proves

- **Retry with backoff** — the `async` transport retries up to 3 times
  (500 ms, doubling, capped at 4 s). A job that fails twice succeeds on the
  third attempt, with the attempt count recorded on the job.
- **Failure transport** — after retries are exhausted, the message lands in
  the `failed` Doctrine queue and the job is marked `failed` with the reason.
  From the UI (or `messenger:failed:show`) you can inspect it and requeue the
  job once the downstream is fixed.
- **Idempotent handler** — every message carries an id, and the handler
  records processed ids in a ledger table in the same flush as the business
  effect. The same message delivered twice (at-least-once delivery) applies
  the effect exactly once. A second, different message for an already-done
  job is also a no-op.
- **Honest status** — each job tracks `queued -> processing -> retrying ->
  done/failed`, attempts, effects applied and the last error.

## Architecture

```
Browser UI (public/ui.html)
   |  POST /api/jobs            dispatch message, return 201
   v
Symfony controller  ->  MessageBus  ->  Doctrine transport (messenger_messages)
                                              |
   POST /api/worker/run  ->  messenger:consume async (bounded batch)
                                              |
                              ProcessOrderExportHandler
                                - processed-message ledger check
                                - simulated downstream failure (controllable)
                                - effect + ledger entry, one flush
                                              |
                              retries exhausted -> failed transport
```

The "Run worker" button starts the real `messenger:consume` command for a
bounded batch, the same command a supervisor would run continuously in
production. The downstream failure is simulated with a per-job counter
(`failuresRemaining`) so retry and failure paths are deterministic and
demonstrable — that is the one deliberate fake, and it is labelled as such
in the UI.

## Run it

Requirements: PHP 8.2+ with `pdo_sqlite`, Composer.

```bash
composer install
cp .env.example .env   # adjust APP_SECRET / DATABASE_URL
php bin/console doctrine:schema:create
php bin/console messenger:setup-transports
php -S 127.0.0.1:8098 -t public
# open http://127.0.0.1:8098/ui.html
```

In production you would run the worker as a long-lived process instead of
the button:

```bash
php bin/console messenger:consume async -vv
php bin/console messenger:failed:show
php bin/console messenger:failed:retry
```

MySQL: set `DATABASE_URL` to a MySQL DSN in `.env.local` and run the
migration in `migrations/` plus `messenger:setup-transports`. No code
changes needed.

## Test it

```bash
mkdir -p var
php vendor/bin/phpunit
```

14 tests, 27 assertions: integration tests against a real (SQLite)
database cover the happy path, duplicate delivery, flaky-then-success,
exhausted retries, requeue after failure, unknown job, retry/failure
configuration, and dispatch landing on the Doctrine transport; unit tests
cover the message invariants (positive job id, non-empty message id within
the 64-character ledger key limit) so malformed messages fail at dispatch
time instead of breaking idempotency inside the worker.

## Decisions and limits

- Doctrine transport instead of RabbitMQ/Redis: zero extra infrastructure to
  run the demo, same Messenger semantics. For high throughput, swap the DSN.
- The effect is a counter on the job, standing in for "export file written /
  email sent". The idempotency mechanics around it are the real part.
- Requeue from the UI dispatches a fresh message for the job after fixing the
  simulated downstream; the original failed envelope stays inspectable via
  `messenger:failed:show`.
- No authentication: this is a local demonstration of the processing model,
  not a deployable admin panel.

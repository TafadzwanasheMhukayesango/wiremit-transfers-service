# Wiremit Transfers Service

![CI](https://github.com/TafadzwanasheMhukayesango/wiremit-transfers-service/actions/workflows/ci.yml/badge.svg)

The first version of Wiremit's transfers service, built for the Wiremit Graduate Trainee (Engineering) take home practical by **Tafadzwanashe C Mhukayesango**.

Customers send money in USD to recipients they have saved. Wiremit charges a fee of 3% of the amount, with a minimum fee of USD 2.00. The customer pays the amount plus the fee, and amounts must be between USD 10 and USD 1,000.

**Stack:** PHP 8.3, Slim 4, PostgreSQL 16, PHPUnit, Docker, GitHub Actions

**Status:** every task in the brief is finished. Nothing was left out.

## Where I chose to focus, and why

I work as a full stack developer, building and maintaining websites and business systems for clients, so I was comfortable working on every part of this brief. Ranked from my strongest area to the one I have used least:

1. **Backend (most of my time).** Building PHP backends is the core of my day to day work, so this is where I spent most of my time: strict validation with clear error messages, correct status codes, protection against charging a customer twice when a request is retried, safe handling of simultaneous requests, and 34 API tests that run against a real database.

2. **Web.** Most of the systems I build have a web front end, so I added a page that uses the API to send, view and cancel transfers. I kept it deliberately simple and put the time into the API behind it, because a page is only as reliable as the service it calls.

3. **Data.** I design the databases for the systems I build. In a payments system the data must stay correct even if the code has a bug, so the schema enforces the business rules itself (amount range, minimum fee, `total = amount + fee`, allowed statuses, and the recipient belonging to the customer). The queries handle edge cases such as month boundaries in Harare time and customers with no transfers.

4. **DevOps (the area I have used least).** I usually deploy to shared hosting, so containers and CI pipelines are where I have the least experience. Docker, docker compose and CI all work here, but I kept them simple and made sure I understand every line. This is the area I most want to grow in as this is new to me , but i am a fast learner so i was able to make it work. I would welcome the chance to learn it properly within the team.
## Where to find each task

| Task | What | Where |
|------|------|-------|
| 1 | Database schema, sample data and queries | [`db/schema.sql`](db/schema.sql), [`db/seed.sql`](db/seed.sql), [`db/queries.sql`](db/queries.sql) |
| 2 | Fixed fee calculation and unit tests | [`src/FeeCalculator.php`](src/FeeCalculator.php), [`tests/Unit/`](tests/Unit) |
| 3 | REST API and endpoint tests | [`src/`](src), [`tests/Api/`](tests/Api) |
| 4 | Dockerfile, docker compose, CI | [`Dockerfile`](Dockerfile), [`docker-compose.yml`](docker-compose.yml), [`.github/workflows/ci.yml`](.github/workflows/ci.yml) |
| Extra | Web page | [`public/index.html`](public/index.html) |

## Run it with Docker (recommended)

You only need [Docker Desktop](https://www.docker.com/products/docker-desktop/).

```bash
git clone https://github.com/TafadzwanasheMhukayesango/wiremit-transfers-service.git
cd wiremit-transfers-service

cp .env.example .env          # Windows PowerShell: copy .env.example .env
docker compose up --build
```

Then open **http://localhost:8080** for the web page, or call the API at the same address.

On the first start the database container creates the tables and loads the sample data automatically. To start again from a completely empty database:

```bash
docker compose down -v        # stops everything and deletes the database volume
docker compose up --build
```

## Run the tests

With Docker (runs all 53 unit and API tests against the database container):

```bash
docker compose run --rm tests
```

Without Docker you need PHP 8.3 with `pdo_pgsql`, Composer and a PostgreSQL database called `wiremit_test`:

```bash
composer install
DB_HOST=localhost DB_USER=wiremit DB_PASSWORD=yourpassword composer test
```

The API tests always use the `wiremit_test` database (forced in `phpunit.xml`) and reset it before every test, so they can never touch real data. CI runs the same tests on every push.

## Run the Task 1 queries

```bash
docker compose exec db psql -U wiremit -d wiremit -f /db/queries.sql
```

With the sample data this returns: (a) two transfers stuck in PENDING for more than an hour, (b) this month's totals per customer, highest first, and (c) Nyasha Dube, the only customer who has never sent a transfer.

## API

| Method | Path | What it does | Success | Errors |
|--------|------|--------------|---------|--------|
| GET | `/health` | Checks the API and the database | 200 | 503 if the database is unreachable |
| POST | `/transfers` | Creates a PENDING transfer | 201 | 400 invalid input, 409 reused Idempotency-Key |
| GET | `/transfers/{id}` | Returns one transfer | 200 | 404 |
| PATCH | `/transfers/{id}/cancel` | Cancels a PENDING transfer | 200 | 404, 409 if not PENDING |
| GET | `/customers/{id}/transfers` | A customer's transfers, newest first. Optional `?status=PAID` | 200 | 400 bad status, 404 |

### Examples

```bash
# Create a transfer (the Idempotency-Key header is optional)
curl -X POST http://localhost:8080/transfers \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: 7f3c9a10-order-1" \
  -d '{"customerId": 1, "recipientId": 2, "amount": 150}'
```

```json
{
  "id": 14, "customerId": 1, "recipientId": 2,
  "amount": "150.00", "fee": "4.50", "total": "154.50",
  "status": "PENDING",
  "createdAt": "2026-12-11T10:08:49+00:00", "updatedAt": "2026-12-11T10:08:49+00:00"
}
```

```bash
curl http://localhost:8080/transfers/14
curl -X PATCH http://localhost:8080/transfers/14/cancel
curl "http://localhost:8080/customers/1/transfers?status=PENDING"
```

The same in Windows PowerShell:

```powershell
Invoke-RestMethod -Method Post -Uri http://localhost:8080/transfers -ContentType "application/json" -Body '{"customerId": 1, "recipientId": 2, "amount": 150}'
Invoke-RestMethod -Method Patch -Uri http://localhost:8080/transfers/14/cancel
```

Errors always have the same shape, and invalid input lists every problem at once:

```json
{ "error": "Invalid input.", "details": { "amount": "amount must be between 10.00 and 1000.00 USD." } }
```

## Task 2: what was wrong with the fee function

1. `amount * 0.3` charged 30%, not 3%.
2. `fee == 2` compared instead of assigning, so the USD 2.00 minimum was never applied.
3. `round(fee)` rounded to whole dollars and dropped the cents. (Python also rounds halves to even: `round(2.5)` is `2`.)
4. Floating point maths is not exact for money. The fix works in whole cents (integers) and rounds half a cent up.
5. There were no input checks. Negative, zero, text and 3 decimal amounts are now rejected with a clear error instead of being "corrected", because guessing what a customer meant with their money is riskier than asking again.

## Design decisions and trade offs

- **Three layers.** `App.php` handles HTTP, `TransferService.php` holds the business rules and `TransferRepository.php` holds the SQL. Each can change without touching the others. I chose Slim because it only does routing, so all the logic is plain PHP that is easy to read.
- **Money is exact everywhere.** `NUMERIC(12,2)` in the database, whole cents in PHP, and strings like `"154.50"` in JSON so client apps never turn amounts into inexact floats.
- **The database enforces the rules too.** CHECK constraints for the amount range, minimum fee, `total = amount + fee` and the allowed statuses, plus a two column foreign key that guarantees the recipient belongs to the same customer. Even a bug in the API cannot save an invalid transfer.
- **No cascade deletes.** A customer with transfer history cannot be deleted, because financial records must never disappear silently.
- **Safe under concurrent requests.** Cancelling is one `UPDATE ... WHERE status = 'PENDING'`, so two requests at the same moment cannot both succeed. Idempotency uses `ON CONFLICT DO NOTHING` for the same reason.
- **Real database in tests.** API tests run against PostgreSQL, not mocks, so the constraints and SQL are tested too. The trade off is that the API tests need a database (Docker or CI provides it).
- **Sample data dates are relative to `NOW()`**, so the queries return meaningful results whenever the data is loaded.

## Security measures

- **Prepared statements only** (with emulation off): user input is never part of the SQL text, so SQL injection is not possible.
- **Idempotency-Key header:** if a phone loses its connection and retries, the customer is charged once, not twice. Reusing a key for a different transfer is rejected with 409.
- **No internal details leak:** unexpected errors are logged on the server, and the client only sees a generic message (no stack traces or database errors).
- **The database is not exposed:** in docker compose it has no published port, so only the API can reach it.
- **No secrets in the repository:** settings come from environment variables, `.env` is ignored by git, and `.env.example` only has placeholders.
- **Response headers:** `X-Content-Type-Options: nosniff` and `Cache-Control: no-store` (financial data is never cached). Apache and PHP do not advertise their versions.
- **Web page:** API data is always inserted with `textContent`, never `innerHTML`, so it can never run as code.

## Assumptions

- Monthly totals (query b) include PENDING and PAID transfers, and exclude FAILED and CANCELLED because no money moved. "This month" uses Harare time.
- "Never sent a transfer" (query c) means no transfer of any status.
- An unknown customer gives 400 when creating a transfer (as the brief asks) and 404 on the list endpoint, where the customer is the resource being looked up.
- `amount` can be sent as a JSON number or a string. The status filter ignores letter case.
- There is no login yet, so `customerId` comes from the request body.

## What I would do next

- **Authentication.** In production the customer would come from a login token, never from the request body, and customers could only see their own transfers.
- **Rate limiting** on `POST /transfers`, and pagination on the list endpoint.
- **Encryption at rest** for personal data (names, emails, phone numbers), and a separate database user for the API with only the permissions it needs.
- **An audit log** of every status change (who, when, from what to what).
- **Endpoints for customers and recipients**, and a payment provider integration that moves transfers from PENDING to PAID or FAILED.
- **Database migrations** (instead of one schema file) and running the container as a non root user.

## Project structure

```
db/                  schema.sql, seed.sql, queries.sql, create-test-db.sql
docker/apache.conf   web server config used by the Docker image
public/              index.php (API entry point) and index.html (web page)
src/                 App, TransferService, TransferRepository, FeeCalculator, Money, Database, ApiException
tests/Unit/          fee calculation tests
tests/Api/           endpoint tests against a real database
```

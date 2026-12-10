# Wiremit Transfers Service

The first version of Wiremit's transfers service, built for the Wiremit Graduate Trainee (Engineering) take home practical.

Customers send money in USD to recipients they have saved. Wiremit charges a fee of 3% of the amount, with a minimum fee of USD 2.00. The customer pays the amount plus the fee, and amounts must be between USD 10 and USD 1,000.

**Stack:** PHP 8.3, Slim 4, PostgreSQL 16, PHPUnit, Docker

## Where to find each task

| Task | What | Where |
|------|------|-------|
| 1 | Database schema, sample data and queries | [`db/`](db) |
| 2 | Fixed fee calculation and unit tests | `src/FeeCalculator.php`, `tests/` |
| 3 | REST API and endpoint tests | `src/`, `public/`, `tests/` |
| 4 | Dockerfile, docker compose and CI | `Dockerfile`, `docker-compose.yml`, `.github/` |

Setup and run instructions are added in Task 4.

-- =====================================================================
-- Wiremit transfers service: database schema (PostgreSQL 16)
-- =====================================================================
-- Design choices:
--   * Money is NUMERIC(12,2), an exact decimal type. Floating point types
--     (REAL, DOUBLE PRECISION) cannot store values like 0.10 exactly.
--   * Times are TIMESTAMPTZ, so every moment is stored unambiguously
--     no matter which time zone the server or the client uses.
--   * The business rules are enforced here as well as in the API, so even
--     a bug in the code can never save an invalid transfer.
--   * No ON DELETE CASCADE: deleting a customer who has recipients or
--     transfers is refused. Financial records must never vanish silently.
-- =====================================================================

-- Drop in reverse dependency order so the script can be re-run safely.
DROP TABLE IF EXISTS transfers;
DROP TABLE IF EXISTS recipients;
DROP TABLE IF EXISTS customers;

-- ---------------------------------------------------------------------
-- customers: people who send money
-- ---------------------------------------------------------------------
CREATE TABLE customers (
    id          BIGINT       GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    full_name   VARCHAR(100) NOT NULL CHECK (btrim(full_name) <> ''),
    email       VARCHAR(254) NOT NULL,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

-- One customer per email address, ignoring letter case.
CREATE UNIQUE INDEX customers_email_unique ON customers (LOWER(email));

-- ---------------------------------------------------------------------
-- recipients: saved people a customer sends money to.
-- Each recipient belongs to exactly one customer.
-- ---------------------------------------------------------------------
CREATE TABLE recipients (
    id            BIGINT       GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    customer_id   BIGINT       NOT NULL REFERENCES customers (id),
    full_name     VARCHAR(100) NOT NULL CHECK (btrim(full_name) <> ''),
    -- International format, e.g. +263771234567
    phone_number  VARCHAR(16)  NOT NULL CHECK (phone_number ~ '^\+[1-9][0-9]{7,14}$'),
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT NOW(),

    -- Allows transfers to reference (customer_id, id) as a pair (see below).
    -- Its index also speeds up "all recipients of customer X".
    CONSTRAINT recipients_customer_recipient_unique UNIQUE (customer_id, id)
);

-- ---------------------------------------------------------------------
-- transfers: money a customer sends to one of their recipients
-- ---------------------------------------------------------------------
CREATE TABLE transfers (
    id               BIGINT        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    customer_id      BIGINT        NOT NULL REFERENCES customers (id),
    recipient_id     BIGINT        NOT NULL,
    amount           NUMERIC(12,2) NOT NULL CHECK (amount BETWEEN 10.00 AND 1000.00),
    fee              NUMERIC(12,2) NOT NULL CHECK (fee >= 2.00),
    total            NUMERIC(12,2) NOT NULL,
    status           VARCHAR(10)   NOT NULL DEFAULT 'PENDING'
                     CHECK (status IN ('PENDING', 'PAID', 'FAILED', 'CANCELLED')),
    -- Optional key sent by the client so a retried request (for example
    -- after a network drop) returns the original transfer instead of
    -- charging the customer twice.
    idempotency_key  VARCHAR(64),
    created_at       TIMESTAMPTZ   NOT NULL DEFAULT NOW(),
    updated_at       TIMESTAMPTZ   NOT NULL DEFAULT NOW(),

    -- The customer always pays exactly amount + fee.
    CONSTRAINT transfers_total_check CHECK (total = amount + fee),

    -- The recipient must belong to the SAME customer. A plain foreign key
    -- on recipient_id alone would let customer 1 send to customer 2's recipient.
    CONSTRAINT transfers_recipient_belongs_to_customer
        FOREIGN KEY (customer_id, recipient_id) REFERENCES recipients (customer_id, id),

    -- The same key can only ever create one transfer per customer.
    CONSTRAINT transfers_idempotency_unique UNIQUE (customer_id, idempotency_key)
);

-- A customer's transfers, newest first (API list endpoint and monthly report).
CREATE INDEX transfers_customer_created_idx ON transfers (customer_id, created_at DESC);

-- Partial index: covers only PENDING rows, used to find stuck transfers.
CREATE INDEX transfers_pending_created_idx ON transfers (created_at) WHERE status = 'PENDING';

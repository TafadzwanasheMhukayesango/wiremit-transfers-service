-- =====================================================================
-- Reporting queries
-- =====================================================================

-- Wiremit operates in Harare, so "this month" starts at midnight Harare
-- time on the 1st, not midnight UTC.
SET TIME ZONE 'Africa/Harare';


-- (a) PENDING transfers older than 1 hour, with customer and recipient names.
--     Oldest first, because those have been stuck the longest.
--     The condition is written as "created_at < NOW() - 1 hour" (instead of
--     "NOW() - created_at > 1 hour") so PostgreSQL can use the partial index.
SELECT
    t.id                                     AS transfer_id,
    c.full_name                              AS customer_name,
    r.full_name                              AS recipient_name,
    t.amount,
    t.fee,
    t.total,
    t.created_at,
    date_trunc('minute', NOW() - t.created_at) AS pending_for
FROM transfers t
JOIN customers  c ON c.id = t.customer_id
JOIN recipients r ON r.id = t.recipient_id
WHERE t.status = 'PENDING'
  AND t.created_at < NOW() - INTERVAL '1 hour'
ORDER BY t.created_at;


-- (b) Total amount and total fees per customer for this month, highest first.
--     Assumption: FAILED and CANCELLED transfers are excluded because no
--     money moved and no fee was earned. PENDING and PAID are included.
--     LEFT JOIN keeps customers with no transfers this month (shown as 0.00).
--     The filters sit in the ON clause on purpose: in the WHERE clause they
--     would remove those customers and turn this into an inner join.
SELECT
    c.id                         AS customer_id,
    c.full_name                  AS customer_name,
    COUNT(t.id)                  AS transfer_count,
    COALESCE(SUM(t.amount), 0.00) AS total_amount,
    COALESCE(SUM(t.fee), 0.00)    AS total_fees
FROM customers c
LEFT JOIN transfers t
       ON t.customer_id = c.id
      AND t.status IN ('PENDING', 'PAID')
      AND t.created_at >= date_trunc('month', NOW())
      AND t.created_at <  date_trunc('month', NOW()) + INTERVAL '1 month'
GROUP BY c.id, c.full_name
ORDER BY total_amount DESC, c.full_name;


-- (c) Customers who have never sent a transfer (of any status).
--     NOT EXISTS is used instead of NOT IN, which returns no rows at all
--     if the subquery ever produces a NULL.
SELECT
    c.id,
    c.full_name,
    c.email,
    c.created_at
FROM customers c
WHERE NOT EXISTS (
    SELECT 1
    FROM transfers t
    WHERE t.customer_id = c.id
)
ORDER BY c.id;

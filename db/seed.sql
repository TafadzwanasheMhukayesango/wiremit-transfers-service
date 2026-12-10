-- =====================================================================
-- Sample data. Every name, email and phone number here is made up.
--
-- Dates are relative to NOW() (the moment the data is loaded), so the
-- queries in queries.sql always return meaningful results.
-- Fees follow the rule: 3% of the amount, minimum USD 2.00.
-- =====================================================================

INSERT INTO customers (full_name, email, created_at) VALUES
    ('Tendai Moyo',    'tendai.moyo@example.com',    NOW() - INTERVAL '120 days'),  -- id 1
    ('Rudo Chikwanha', 'rudo.chikwanha@example.com', NOW() - INTERVAL '90 days'),   -- id 2
    ('Farai Ncube',    'farai.ncube@example.com',    NOW() - INTERVAL '60 days'),   -- id 3
    ('Nyasha Dube',    'nyasha.dube@example.com',    NOW() - INTERVAL '5 days');    -- id 4, has never sent a transfer

INSERT INTO recipients (customer_id, full_name, phone_number, created_at) VALUES
    (1, 'Chipo Moyo',         '+263770000101', NOW() - INTERVAL '119 days'),  -- id 1
    (1, 'Tatenda Moyo',       '+263770000102', NOW() - INTERVAL '100 days'),  -- id 2
    (2, 'Blessing Chikwanha', '+263770000201', NOW() - INTERVAL '89 days'),   -- id 3
    (3, 'Kudzai Ncube',       '+263770000301', NOW() - INTERVAL '59 days'),   -- id 4
    (4, 'Tinashe Dube',       '+263770000401', NOW() - INTERVAL '4 days');    -- id 5

INSERT INTO transfers (customer_id, recipient_id, amount, fee, total, status, created_at) VALUES
    -- This month
    (1, 1,  250.00,  7.50,  257.50, 'PAID',      NOW() - INTERVAL '20 hours'),
    (1, 1, 1000.00, 30.00, 1030.00, 'PAID',      NOW() - INTERVAL '8 hours'),
    (1, 2,  100.00,  3.00,  103.00, 'PENDING',   NOW() - INTERVAL '3 hours'),    -- stuck: pending over 1 hour
    (2, 3,  500.00, 15.00,  515.00, 'PAID',      NOW() - INTERVAL '30 hours'),
    (2, 3,   50.00,  2.00,   52.00, 'FAILED',    NOW() - INTERVAL '6 hours'),    -- 3% is 1.50, so the minimum fee applies
    (2, 3,   66.67,  2.00,   68.67, 'PENDING',   NOW() - INTERVAL '10 minutes'), -- pending, but under 1 hour
    (3, 4,  820.00, 24.60,  844.60, 'PENDING',   NOW() - INTERVAL '26 hours'),   -- stuck: pending over 1 hour
    (3, 4,  120.50,  3.62,  124.12, 'CANCELLED', NOW() - INTERVAL '5 hours'),    -- 3.615 rounds half up to 3.62
    (3, 4,   75.00,  2.25,   77.25, 'PAID',      NOW() - INTERVAL '2 hours'),
    -- Previous months
    (1, 2,  300.00,  9.00,  309.00, 'PAID',      NOW() - INTERVAL '45 days'),
    (1, 1,   45.00,  2.00,   47.00, 'CANCELLED', NOW() - INTERVAL '35 days'),
    (2, 3,   10.00,  2.00,   12.00, 'PAID',      NOW() - INTERVAL '40 days'),
    (3, 4,  150.00,  4.50,  154.50, 'FAILED',    NOW() - INTERVAL '70 days');

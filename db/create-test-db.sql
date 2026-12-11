-- Separate, empty database for the API tests (they create their own tables in it).
-- Docker runs this once, when the database container starts for the first time.
CREATE DATABASE wiremit_test;

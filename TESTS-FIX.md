# Fixing the test errors

**Cause:** the tests ran on SQLite (in memory), but 8 of your old migrations use MySQL-only SQL
(`ALTER TABLE ... MODIFY`), so every test stopped at the 6th migration. The meeting update is not involved.

**Fix:** run the tests on MySQL, in a separate test database.

1. Create the test database once (Adminer -> SQL command, or any MySQL client):

       CREATE DATABASE it_ticketing_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

2. Copy `phpunit.xml` and `tests/TestCase.php` from this zip over your project.
3. Run:  `php artisan test`

`tests/TestCase.php` refuses to run if the database name does not end in `_test`, so the tests can never
wipe the real `it_ticketing` database.

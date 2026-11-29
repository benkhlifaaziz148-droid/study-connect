-- Runs once, when the MySQL volume is created for the first time.
-- Separate database for PHPUnit (Doctrine adds the "_test" suffix in the test environment),
-- so the tests never touch the real "app" data.
CREATE DATABASE IF NOT EXISTS `app_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON `app_test`.* TO 'app'@'%';
FLUSH PRIVILEGES;

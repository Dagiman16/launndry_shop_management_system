LAUNDRY SHOP MANAGEMENT SYSTEM USING PHP AND MYSQL
Free source code from SourceCodester

REQUIREMENTS
- PHP 8.1 or newer with the pdo_mysql extension (XAMPP, Laragon or WAMP)
- MySQL 8 or MariaDB 10.5+

INSTALLATION (XAMPP)
1. Copy the "laundry-shop-system" folder to C:\xampp\htdocs\
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open http://localhost/phpmyadmin, click Import and choose database.sql.
   (It creates the laundry_db database with sample services, customers and orders.
    Sample dates are relative to the day you import, so import it again to reset the demo.)
4. If your MySQL user is not root without a password, edit config.php.
5. Open http://localhost/laundry-shop-system/

LOGINS
- Administrator: admin / admin123  (everything, including Services & Prices and Reports)
- Staff:         staff / staff123  (orders, payments, releasing laundry, customers)
Change these passwords before using the system for real.

SETTINGS (config.php)
- CURRENCY        currency symbol
- EXPRESS_RATE    express surcharge (0.50 = +50%)
- REGULAR_HOURS   promised turnaround for regular orders (48)
- EXPRESS_HOURS   promised turnaround for express orders (8)

ORDER FLOW
Received -> Washing -> Drying -> Folding -> Ready for pickup -> Claimed
An order can only be released (claimed) when it is ready and fully paid.
Only orders that have not started washing and have no payment can be cancelled.

AUTOMATED TESTS (optional)
- Business rules:  php tests/logic_test.php            (run on a fresh import)
- Web pages:       php -S localhost:8000   then   python tests/test_app.py http://localhost:8000
                   (also on a fresh import)

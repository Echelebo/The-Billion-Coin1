# TBC User Portal (PHP + MariaDB)

A lightweight PHP 7.2+ user-side portal designed around the supplied SQL schema.

## Included
- Registration and login using `password_hash()` / `password_verify()`
- PDO prepared statements
- CSRF protection on POST forms
- Session ID rotation, secure cookie settings, idle timeout
- Dashboard with the logged-in user's account summary
- Read-only deposits, withdrawals, transactions and active-plan history
- Profile editing and password change
- Responsive layout; no external CSS/JS dependency

## Install
1. Back up your database.
2. Import the supplied `u354619767_tbc009.sql` into MariaDB/MySQL (or use your existing imported database).
3. Upload the contents of this folder to a directory such as `public_html/portal/`.
4. Copy `config.example.php` to `config.php`, then set database host, database name, username and password.
5. Set `base_url` if installed in a subdirectory, for example `/portal`.
6. Visit `/register.php` to create a user account, or `/login.php` for existing users.
7. Ensure HTTPS is enabled. The app marks session cookies Secure automatically when HTTPS is detected.

## Compatibility
The code avoids PHP 8-only syntax and should run on PHP 7.2+. Use a currently supported PHP release (8.1+) in production if your host permits it.

## Security and integration notes
- Registration inserts only the basic fields required by the supplied `users` table. It does not set role, status, balances or verification flags from user input.
- The dashboard only displays records belonging to the authenticated user.
- This starter does not implement deposits, withdrawals, plan purchases, payment callbacks, investment returns, or admin actions. Those require separately reviewed business rules, payment-provider verification, authorization and reconciliation.
- Existing financial figures are displayed as stored; the portal does not validate or guarantee them.
- Protect `config.php` from public access. Prefer storing it above the document root. If that is not possible, deny direct web access using server configuration.
- Add email verification, password-reset delivery, MFA, audit logging and server-side rate limiting before public launch.
- Do not use the SQL dump's sample admin credentials as a production login.

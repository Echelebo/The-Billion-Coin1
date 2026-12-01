# Administration, recovery and payment-verification add-on

## Included
- `admin/login.php`: separate administrator sign-in against the existing `admins` table.
- `admin/index.php`: pending-request overview.
- `admin/recoveries.php`: review, approve or reject recovery claims; approved TBC amount is recorded for audit/display.
- `admin/updates.php`: review submitted transaction hashes and mark verified/rejected.
- `recovery.php` and `updates.php`: authenticated user forms and request-status pages.
- `includes/notifications.php`: sends submission and review emails using PHP `mail()`.
- `assets/logo.png` and `assets/forbanner.jpg`: supplied branding assets.

## Install
1. Back up your database and current website.
2. Upload this project over the existing portal (preserve your real `config.php` credentials).
3. Import `database_admin_workflow.sql` once in the same database. It adds review metadata and an approved TBC amount column; do not run it twice.
4. In `config.php`, set `mail.admin_email` to the admin inbox and `mail.from` to a sender address authorized by your hosting provider. Configure SPF/DKIM and test delivery; PHP `mail()` depends on hosting mail configuration. For production, an authenticated SMTP provider/PHPMailer is preferable.
5. Visit `/admin/login.php`. Sign in using an existing account from the SQL dump's `admins` table. If you do not know its password, reset it through a trusted hosting database/CLI process using `password_hash()`; do not use a public password-reset script.
6. Add a strong unique admin password and protect `/admin/` with HTTPS and hosting-level rate limiting.

## Important behavior
- Recovery approvals record the independently verified TBC amount in `recoveries.approved_tbc_amount`; they do **not** automatically credit `users.balance`. A verified balance adjustment should only be implemented against a documented, auditable source-of-funds/reconciliation process.
- Payment hashes remain pending until an administrator checks the correct chain, token contract, destination, amount, and confirmation state. A hash submission is not proof of receipt.
- No placeholder wallet addresses or fake payment destinations are included. Configure any legitimate receiving addresses from verified wallet infrastructure before displaying payment instructions.
- These pages do not make payment a condition for withdrawing, sending, exchanging, or accessing a user's existing balance.
- Status values: `0` pending, `1` approved/verified, `2` rejected. Older records with status `1` are displayed as previously approved/verified; they have no new review metadata unless subsequently reviewed.

## Email
The app attempts to notify the admin when a user submits a recovery/payment-hash request, and the user plus admin when an administrator records a decision. A successful `mail()` return only means the local mail transport accepted the message; it does not guarantee inbox delivery. Check server mail logs and spam folders.


<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/notifications.php';

/* =========================================
   PROCESS PAYMENT VERIFICATION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    admin_post_guard();

    $id       = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $note     = trim($_POST['admin_note'] ?? '');

    if (!in_array($decision, ['approve', 'reject'], true)) {
        flash('error', 'Invalid decision.');
        header('Location: updates.php');
        exit;
    }

    try {

        $pdo->beginTransaction();

        $q = $pdo->prepare("
            SELECT
                p.*,
                u.name AS account_name,
                u.email AS account_email
            FROM updates p
            JOIN users u ON u.id = p.user_id
            WHERE p.id = ?
            FOR UPDATE
        ");

        $q->execute([$id]);
        $p = $q->fetch();

        if (!$p || (int)$p['status'] !== 0) {
            throw new RuntimeException(
                'Request not found or already reviewed.'
            );
        }

        $status = $decision === 'approve' ? 1 : 2;

        $u = $pdo->prepare("
            UPDATE updates
            SET
                status = ?,
                admin_verify = ?,
                admin_note = ?,
                reviewed_by = ?,
                reviewed_at = NOW(),
                updated_at = NOW()
            WHERE id = ? AND status = 0
        ");

        $u->execute([
            $status,
            $status === 1 ? 1 : 0,
            $note,
            (int)$admin['id'],
            $id
        ]);

        if ($u->rowCount() !== 1) {
            throw new RuntimeException(
                'Request changed; refresh and try again.'
            );
        }

        $pdo->commit();

        /* USER NOTIFICATION */

        $subject = $decision === 'approve'
            ? 'Payment hash verified'
            : 'Payment verification update';

        $body = "Hello {$p['account_name']},\n\n";

        $body .= "Your submitted payment hash for request #{$id} has been ";

        $body .= $decision === 'approve'
            ? 'verified by an administrator.'
            : 'not verified / rejected.';

        $body .= "\nAdmin note: {$note}";

        $body .= "\n\nA submitted hash by itself is not proof of payment; retain your transaction receipt.";

        notify_email(
            $p['account_email'],
            $subject,
            $body
        );

        /* ADMIN NOTIFICATION */

        notify_admin(
            'Payment verification decision recorded',
            "Admin {$admin['email']} reviewed update #{$id} for user {$p['user_id']}. Decision: {$decision}. Hash: {$p['paymenthash']}. Note: {$note}"
        );

        flash(
            'success',
            'Payment verification reviewed. Notification emails were attempted.'
        );

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash('error', $e->getMessage());
    }

    header('Location: updates.php');
    exit;
}

/* =========================================
   FETCH PAYMENT VERIFICATION REQUESTS
========================================= */

$rows = $pdo->query("
    SELECT
        p.*,
        u.name,
        u.email,
        u.username
    FROM updates p
    LEFT JOIN users u ON u.id = p.user_id
    ORDER BY
        (p.status = 0) DESC,
        p.created_at DESC
    LIMIT 300
")->fetchAll();

/* =========================================
   SUMMARY COUNTS
========================================= */

$pendingCount  = 0;
$verifiedCount = 0;
$rejectedCount = 0;

foreach ($rows as $item) {

    if ((int)$item['status'] === 0) {
        $pendingCount++;
    } elseif ((int)$item['status'] === 1) {
        $verifiedCount++;
    } else {
        $rejectedCount++;
    }
}

admin_header('Payment verifications');
?>

<style>
.payment-page {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.payment-heading {
    margin-bottom: 24px;
}

.payment-heading h2 {
    margin: 0 0 8px;
    font-size: 25px;
}

.payment-heading p {
    margin: 0;
    line-height: 1.6;
    opacity: .75;
}

.payment-notice {
    padding: 15px 18px;
    border: 1px solid rgba(128,128,128,.2);
    border-radius: 12px;
    margin-bottom: 22px;
    line-height: 1.6;
    font-size: 13px;
}

.payment-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 24px;
}

.payment-stat {
    padding: 18px;
    border: 1px solid rgba(128,128,128,.2);
    border-radius: 12px;
    min-width: 0;
    box-sizing: border-box;
}

.payment-stat span {
    display: block;
    font-size: 13px;
    opacity: .75;
    margin-bottom: 8px;
}

.payment-stat strong {
    display: block;
    font-size: 25px;
}

.payment-list {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.payment-card {
    border: 1px solid rgba(128,128,128,.2);
    border-radius: 13px;
    padding: 20px;
    min-width: 0;
    box-sizing: border-box;
    background: var(--panel-bg, transparent);
}

.payment-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding-bottom: 15px;
    border-bottom: 1px solid rgba(128,128,128,.15);
    margin-bottom: 16px;
}

.payment-card-header h3 {
    margin: 0;
    font-size: 17px;
}

.payment-card-header small {
    display: block;
    margin-top: 5px;
    opacity: .7;
}

.payment-status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 700;
}

.payment-status.pending {
    background: #fff3cd;
    color: #856404;
}

.payment-status.verified {
    background: #d4edda;
    color: #155724;
}

.payment-status.rejected {
    background: #f8d7da;
    color: #721c24;
}

.payment-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.payment-detail {
    min-width: 0;
}

.payment-detail.full {
    grid-column: 1 / -1;
}

.payment-detail label {
    display: block;
    font-size: 12px;
    opacity: .7;
    margin-bottom: 6px;
}

.payment-detail strong,
.payment-detail p {
    display: block;
    margin: 0;
    font-size: 14px;
    line-height: 1.6;
    overflow-wrap: anywhere;
    word-break: break-word;
}

.payment-hash {
    padding: 12px;
    background: rgba(128,128,128,.08);
    border-radius: 8px;
    font-family: monospace;
    font-size: 13px !important;
    line-height: 1.7 !important;
    overflow-wrap: anywhere;
    word-break: break-all;
    user-select: text;
}

.payment-review {
    border-top: 1px solid rgba(128,128,128,.15);
    padding-top: 18px;
}

.payment-review h4 {
    margin: 0 0 15px;
    font-size: 15px;
}

.payment-review label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin: 12px 0 7px;
}

.payment-review textarea {
    display: block;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    resize: vertical;
}

.payment-actions {
    display: flex;
    gap: 10px;
    margin-top: 16px;
    flex-wrap: wrap;
}

.payment-actions button {
    min-width: 130px;
}

.payment-reviewed {
    font-size: 13px;
    opacity: .75;
    margin-top: 15px;
}

.payment-empty {
    padding: 35px 20px;
    text-align: center;
    opacity: .7;
}

@media(max-width: 700px) {

    .payment-stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .payment-stat {
        padding: 14px;
    }

    .payment-stat strong {
        font-size: 21px;
    }

    .payment-card {
        padding: 15px;
    }

    .payment-details {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .payment-detail.full {
        grid-column: auto;
    }

    .payment-actions {
        flex-direction: column;
    }

    .payment-actions button {
        width: 100%;
    }
}
</style>

<div class="payment-page">

    <!-- PAGE HEADING -->

    <div class="payment-heading">
        <h2>Payment hash submissions</h2>

        <p>
            Review submitted payment hashes and verify transactions
            against the appropriate blockchain network.
        </p>
    </div>

    <!-- INFORMATION NOTICE -->

    <div class="payment-notice">
        <strong>Verification reminder:</strong>
        Confirm the correct blockchain network, token contract,
        destination address, amount, transaction confirmations
        and transaction result before approving a submission.
        A submitted hash alone is not proof of payment.
    </div>

    <!-- SUMMARY CARDS -->

    <div class="payment-stats">

        <div class="payment-stat">
            <span>Pending submissions</span>
            <strong><?= $pendingCount ?></strong>
        </div>

        <div class="payment-stat">
            <span>Verified submissions</span>
            <strong><?= $verifiedCount ?></strong>
        </div>

        <div class="payment-stat">
            <span>Rejected submissions</span>
            <strong><?= $rejectedCount ?></strong>
        </div>

    </div>

    <!-- PAYMENT REQUESTS -->

    <div class="payment-list">

        <?php if (!$rows): ?>

            <div class="admin-panel payment-empty">
                <h3>No payment submissions</h3>
                <p>There are currently no payment hashes to review.</p>
            </div>

        <?php else: ?>

            <?php foreach ($rows as $p): ?>

                <?php

                    $status = (int)$p['status'];

                    $statusLabel = $status === 0
                        ? 'Pending'
                        : ($status === 1 ? 'Verified' : 'Rejected');

                    $statusClass = $status === 0
                        ? 'pending'
                        : ($status === 1 ? 'verified' : 'rejected');

                ?>

                <article class="payment-card">

                    <!-- CARD HEADER -->

                    <div class="payment-card-header">

                        <div>
                            <h3>
                                Payment Request #<?= (int)$p['id'] ?>
                            </h3>

                            <small>
                                Submitted <?= e($p['created_at']) ?>
                            </small>
                        </div>

                        <span class="payment-status <?= $statusClass ?>">
                            <?= $statusLabel ?>
                        </span>

                    </div>

                    <!-- SUBMISSION DETAILS -->

                    <div class="payment-details">

                        <div class="payment-detail">
                            <label>Account ID</label>
                            <strong>#<?= (int)$p['user_id'] ?></strong>
                        </div>

                        <div class="payment-detail">
                            <label>Username</label>
                            <strong><?= e($p['username'] ?? 'N/A') ?></strong>
                        </div>

                        <div class="payment-detail">
                            <label>Account name</label>
                            <strong><?= e($p['name'] ?? 'N/A') ?></strong>
                        </div>

                        <div class="payment-detail">
                            <label>Email address</label>
                            <strong><?= e($p['email'] ?? 'N/A') ?></strong>
                        </div>

                        <div class="payment-detail full">
                            <label>Submitted payment hash</label>

                            <p class="payment-hash"><?= e($p['paymenthash'] ?? '') ?></p>
                        </div>

                        <div class="payment-detail full">
                            <label>Wallet address / Destination</label>
                            <strong><?= e($p['wallet'] ?? 'Not provided') ?></strong>
                        </div>

                        <?php if (!empty($p['admin_note'])): ?>

                            <div class="payment-detail full">
                                <label>Administrator note</label>
                                <p><?= nl2br(e($p['admin_note'])) ?></p>
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- REVIEW FORM -->

                    <?php if ($status === 0): ?>

                        <div class="payment-review">

                            <h4>Review payment submission</h4>

                            <form method="post">

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= e(csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$p['id'] ?>"
                                >

                                <label>Administrator note</label>

                                <textarea
                                    name="admin_note"
                                    rows="3"
                                    placeholder="Enter verification comments or reason for rejection..."
                                ></textarea>

                                <div class="payment-actions">

                                    <button
                                        class="admin-btn success"
                                        type="submit"
                                        name="decision"
                                        value="approve"
                                        onclick="return confirm('Have you independently verified this transaction on the correct blockchain network?');"
                                    >
                                        Verify payment
                                    </button>

                                    <button
                                        class="admin-btn danger"
                                        type="submit"
                                        name="decision"
                                        value="reject"
                                        onclick="return confirm('Are you sure you want to reject this payment submission?');"
                                    >
                                        Reject submission
                                    </button>

                                </div>

                            </form>

                        </div>

                    <?php else: ?>

                        <div class="payment-reviewed">
                            Reviewed:
                            <?= e($p['reviewed_at'] ?? $p['updated_at']) ?>
                        </div>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</div>

<?php admin_footer(); ?>

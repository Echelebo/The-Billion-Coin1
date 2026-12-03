
<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/../includes/notifications.php';

/* =========================================
   PROCESS RECOVERY REVIEW
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    admin_post_guard();

    $id       = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $amount   = trim($_POST['approved_tbc_amount'] ?? '');
    $note     = trim($_POST['admin_note'] ?? '');

    if (!in_array($decision, ['approve', 'reject'], true)) {
        flash('error', 'Invalid decision.');
        header('Location: recoveries.php');
        exit;
    }

    if ($decision === 'approve' &&
        (!is_numeric($amount) || (float)$amount <= 0 || !is_finite((float)$amount))) {

        flash('error', 'Enter the independently verified TBC amount.');
        header('Location: recoveries.php');
        exit;
    }

    try {

        $pdo->beginTransaction();

        $q = $pdo->prepare("
            SELECT
                r.*,
                u.name AS account_name,
                u.email AS account_email
            FROM recoveries r
            JOIN users u ON u.id = r.user_id
            WHERE r.id = ?
            FOR UPDATE
        ");

        $q->execute([$id]);
        $r = $q->fetch();

        if (!$r || (int)$r['status'] !== 0) {
            throw new RuntimeException('Request not found or already reviewed.');
        }

        $status = $decision === 'approve' ? 1 : 2;

        // Update the recovery request status and review details.
        // The approved amount is credited to users.balance below,
        // rather than being written to recoveries.approved_tbc_amount.
        $u = $pdo->prepare("
            UPDATE recoveries
            SET
                status = ?,
                admin_note = ?,
                reviewed_by = ?,
                reviewed_at = NOW(),
                updated_at = NOW()
            WHERE id = ? AND status = 0
        ");

        $u->execute([
            $status,
            $note,
            (int)$admin['id'],
            $id
        ]);

        if ($u->rowCount() !== 1) {
            throw new RuntimeException('Request changed; refresh and try again.');
        }

        // Credit the user's balance only when the request is approved.
        // This is inside the same transaction to prevent partial updates.
        if ($decision === 'approve') {
            $credit = $pdo->prepare("
                UPDATE users
                SET balance = COALESCE(balance, 0) + ?
                WHERE id = ?
            ");

            $credit->execute([
                $amount,
                (int)$r['user_id']
            ]);

            if ($credit->rowCount() !== 1) {
                throw new RuntimeException('Could not credit the user balance.');
            }
        }

        $pdo->commit();

        /* Notifications */

        $subject = $decision === 'approve'
            ? 'Recovery request approved'
            : 'Recovery request update';

        $body = "Hello {$r['account_name']},\n\n";

        $body .= "Your recovery request #{$id} has been ";

        $body .= $decision === 'approve'
            ? "approved after review. Verified amount recorded: {$amount} TBC."
            : "declined.";

        $body .= "\nAdministrator note: {$note}";

        $body .= "\n\nThis notice records the review outcome;";

        notify_email($r['account_email'], $subject, $body);

        notify_admin(
            'Recovery decision recorded',
            "Admin {$admin['email']} reviewed recovery #{$id} for user {$r['user_id']}. Decision: {$decision}. Verified TBC amount: " .
            ($decision === 'approve' ? $amount : 'not applicable') .
            ". Note: {$note}"
        );

        flash('success', 'Recovery request reviewed. Notification emails were attempted.');

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash('error', $e->getMessage());
    }

    header('Location: recoveries.php');
    exit;
}

/* =========================================
   FETCH RECOVERY REQUESTS
========================================= */

$q = $pdo->query("
    SELECT
        r.*,
        u.username
    FROM recoveries r
    LEFT JOIN users u ON u.id = r.user_id
    ORDER BY
        (r.status = 0) DESC,
        r.created_at DESC
    LIMIT 300
");

$rows = $q->fetchAll();

$pendingCount  = 0;
$approvedCount = 0;
$rejectedCount = 0;

foreach ($rows as $item) {
    if ((int)$item['status'] === 0) {
        $pendingCount++;
    } elseif ((int)$item['status'] === 1) {
        $approvedCount++;
    } else {
        $rejectedCount++;
    }
}

admin_header('Recovery requests');
?>

<style>
.recovery-page {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.recovery-heading {
    margin-bottom: 24px;
}

.recovery-heading h2 {
    margin: 0 0 8px;
    font-size: 25px;
}

.recovery-heading p {
    margin: 0;
    line-height: 1.6;
    opacity: .75;
}

.recovery-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 24px;
}

.recovery-stat {
    padding: 18px;
    border: 1px solid rgba(128,128,128,.2);
    border-radius: 12px;
    min-width: 0;
}

.recovery-stat span {
    display: block;
    font-size: 13px;
    opacity: .75;
    margin-bottom: 8px;
}

.recovery-stat strong {
    display: block;
    font-size: 25px;
}

.recovery-list {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.recovery-card {
    border: 1px solid rgba(128,128,128,.2);
    border-radius: 13px;
    padding: 20px;
    min-width: 0;
    box-sizing: border-box;
    background: var(--panel-bg, transparent);
}

.recovery-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding-bottom: 15px;
    border-bottom: 1px solid rgba(128,128,128,.15);
    margin-bottom: 16px;
}

.recovery-card-header h3 {
    margin: 0;
    font-size: 17px;
}

.recovery-card-header small {
    display: block;
    margin-top: 5px;
    opacity: .7;
}

.recovery-status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 700;
}

.recovery-status.pending {
    background: #fff3cd;
    color: #856404;
}

.recovery-status.approved {
    background: #d4edda;
    color: #155724;
}

.recovery-status.rejected {
    background: #f8d7da;
    color: #721c24;
}

.recovery-details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.recovery-detail {
    min-width: 0;
}

.recovery-detail.full {
    grid-column: 1 / -1;
}

.recovery-detail label {
    display: block;
    font-size: 12px;
    opacity: .7;
    margin-bottom: 6px;
}

.recovery-detail strong,
.recovery-detail p {
    display: block;
    margin: 0;
    font-size: 14px;
    line-height: 1.6;
    overflow-wrap: anywhere;
    word-break: break-word;
}

.recovery-review {
    border-top: 1px solid rgba(128,128,128,.15);
    padding-top: 18px;
}

.recovery-review h4 {
    margin: 0 0 15px;
    font-size: 15px;
}

.recovery-review label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin: 12px 0 7px;
}

.recovery-review input,
.recovery-review textarea {
    display: block;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.recovery-review textarea {
    resize: vertical;
}

.recovery-actions {
    display: flex;
    gap: 10px;
    margin-top: 16px;
    flex-wrap: wrap;
}

.recovery-actions button {
    min-width: 120px;
}

.recovery-reviewed {
    font-size: 13px;
    opacity: .75;
    margin-top: 15px;
}

.recovery-empty {
    padding: 35px 20px;
    text-align: center;
    opacity: .7;
}

@media(max-width: 700px) {
    .recovery-stats {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .recovery-stat {
        padding: 14px;
    }

    .recovery-stat strong {
        font-size: 21px;
    }

    .recovery-card {
        padding: 15px;
    }

    .recovery-details {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .recovery-detail.full {
        grid-column: auto;
    }

    .recovery-actions {
        flex-direction: column;
    }

    .recovery-actions button {
        width: 100%;
    }
}
</style>

<div class="recovery-page">

    <div class="recovery-heading">
        <h2>Recovery requests</h2>
        <p>
            Review submitted recovery requests, verify supporting information
            and record your decision.
        </p>
    </div>

    <!-- SUMMARY -->

    <div class="recovery-stats">

        <div class="recovery-stat">
            <span>Pending requests</span>
            <strong><?= $pendingCount ?></strong>
        </div>

        <div class="recovery-stat">
            <span>Approved requests</span>
            <strong><?= $approvedCount ?></strong>
        </div>

        <div class="recovery-stat">
            <span>Rejected requests</span>
            <strong><?= $rejectedCount ?></strong>
        </div>

    </div>

    <!-- REQUESTS -->

    <div class="recovery-list">

        <?php if (!$rows): ?>

            <div class="admin-panel recovery-empty">
                <h3>No recovery requests</h3>
                <p>There are currently no requests to display.</p>
            </div>

        <?php else: ?>

            <?php foreach ($rows as $r): ?>

                <?php
                    $status = (int)$r['status'];

                    $statusLabel = $status === 0
                        ? 'Pending'
                        : ($status === 1 ? 'Approved' : 'Rejected');

                    $statusClass = $status === 0
                        ? 'pending'
                        : ($status === 1 ? 'approved' : 'rejected');
                ?>

                <article class="recovery-card">

                    <div class="recovery-card-header">

                        <div>
                            <h3>Recovery Request #<?= (int)$r['id'] ?></h3>

                            <small>
                                Submitted <?= e($r['created_at']) ?>
                            </small>
                        </div>

                        <span class="recovery-status <?= $statusClass ?>">
                            <?= $statusLabel ?>
                        </span>

                    </div>

                    <!-- CLAIMANT INFORMATION -->

                    <div class="recovery-details">

                        <div class="recovery-detail">
                            <label>Account ID</label>
                            <strong>#<?= (int)$r['user_id'] ?></strong>
                        </div>

                        <div class="recovery-detail">
                            <label>Username</label>
                            <strong><?= e($r['username'] ?? 'N/A') ?></strong>
                        </div>

                        <div class="recovery-detail">
                            <label>Claimant name</label>
                            <strong><?= e($r['name']) ?></strong>
                        </div>

                        <div class="recovery-detail">
                            <label>Email address</label>
                            <strong><?= e($r['email']) ?></strong>
                        </div>

                        <div class="recovery-detail">
                            <label>Requested currency</label>
                            <strong><?= e($r['selectedcurrency']) ?></strong>
                        </div>

                        <div class="recovery-detail">
                            <label>Proposed balance</label>
                            <strong><?= e($r['proposedbal']) ?></strong>
                        </div>

                        <div class="recovery-detail full">
                            <label>Support information / Evidence</label>
                            <p><?= nl2br(e($r['supportinfo'])) ?></p>
                        </div>

                        <?php if (!empty($r['approved_tbc_amount'])): ?>

                            <div class="recovery-detail">
                                <label>Verified TBC amount</label>
                                <strong><?= e($r['approved_tbc_amount']) ?> TBC</strong>
                            </div>

                        <?php endif; ?>

                        <?php if (!empty($r['admin_note'])): ?>

                            <div class="recovery-detail full">
                                <label>Administrator note</label>
                                <p><?= nl2br(e($r['admin_note'])) ?></p>
                            </div>

                        <?php endif; ?>

                    </div>

                    <!-- REVIEW FORM -->

                    <?php if ($status === 0): ?>

                        <div class="recovery-review">

                            <h4>Review this request</h4>

                            <form method="post">

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= e(csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$r['id'] ?>"
                                >

                                <label>Independently verified TBC amount</label>

                                <input
                                    name="approved_tbc_amount"
                                    type="number"
                                    min="0.00000001"
                                    step="any"
                                    placeholder="Enter verified TBC amount"
                                    required
                                >

                                <label>Administrator note</label>

                                <textarea
                                    name="admin_note"
                                    rows="3"
                                    placeholder="Enter review comments or reason for rejection..."
                                ></textarea>

                                <div class="recovery-actions">

                                    <button
                                        class="admin-btn success"
                                        type="submit"
                                        name="decision"
                                        value="approve"
                                        onclick="return confirm('Approve this recovery request? Confirm that the amount has been independently verified.');"
                                    >
                                        Approve request
                                    </button>

                                    <button
                                        class="admin-btn danger"
                                        type="submit"
                                        name="decision"
                                        value="reject"
                                        onclick="return confirm('Are you sure you want to reject this request?');"
                                    >
                                        Reject request
                                    </button>

                                </div>

                            </form>

                        </div>

                    <?php else: ?>

                        <div class="recovery-reviewed">
                            Reviewed:
                            <?= e($r['reviewed_at'] ?? $r['updated_at']) ?>
                        </div>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</div>

<?php admin_footer(); ?>

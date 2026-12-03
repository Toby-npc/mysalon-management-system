<?php
require "admin_layout.php";


// ==========================================================
// SAVE: mark a pending payment as paid
// ==========================================================

if (is_post() && post_str("action") === "mark_paid") {
    $n = db_run(
        "UPDATE payments SET payment_status = 'paid' WHERE payment_id = ? AND payment_status = 'pending'",
        "i", [(int)post_str("payment_id")]
    );
    if ($n === false) {
        flash("error", "Unable to update the payment.");
    } elseif ($n === 0) {
        flash("error", "That payment is not pending any more.");
    } else {
        flash("success", "Payment marked as paid.");
    }
    redirect_back();
}


// ==========================================================
// FILTERS
// ==========================================================

$from = valid_date(get_str("from_date")) ? get_str("from_date") : "";
$to   = valid_date(get_str("to_date"))   ? get_str("to_date")   : "";

$dateError = "";
if ($from !== "" && $to !== "" && $from > $to) {
    $dateError = "From date cannot be later than To date.";
    $from = $to = "";
}

// every distinct status that really exists in the table (no guessing)
$statusList = array_column(db_rows("SELECT DISTINCT payment_status FROM payments ORDER BY payment_status"), "payment_status");
$status     = in_array(get_str("status"), $statusList, true) ? get_str("status") : "";

$dateSql = "";
$dTypes  = "";
$dParams = [];
if ($from !== "") {
    $dateSql  .= " AND payment_date >= ?";
    $dTypes   .= "s";
    $dParams[] = $from;
}
if ($to !== "") {
    $dateSql  .= " AND payment_date < DATE_ADD(?, INTERVAL 1 DAY)";
    $dTypes   .= "s";
    $dParams[] = $to;
}

// summary follows the date range only
$sum = db_row("
    SELECT COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN amount END), 0) AS income,
           COALESCE(SUM(payment_status = 'paid'), 0)    AS paid_count,
           COALESCE(SUM(payment_status = 'pending'), 0) AS pending_count
    FROM payments
    WHERE 1 = 1 $dateSql",
    $dTypes, $dParams
) ?? ["income" => 0, "paid_count" => 0, "pending_count" => 0];

// the list follows date range + status
$listSql    = $dateSql;
$lTypes     = $dTypes;
$lParams    = $dParams;
if ($status !== "") {
    $listSql  .= " AND payment_status = ?";
    $lTypes   .= "s";
    $lParams[] = $status;
}

$total = (int)(db_row("SELECT COUNT(*) AS n FROM payments WHERE 1 = 1 $listSql", $lTypes, $lParams)["n"] ?? 0);
$pg    = paginate($total);

$payments = db_rows("
    SELECT payments.payment_id, payments.amount, payments.payment_method, payments.payment_status, payments.payment_date,
           bookings.booking_id, bookings.booking_date, bookings.booking_time,
           users.name AS customer_name, services.service_name
    FROM payments
    JOIN bookings ON bookings.booking_id = payments.booking_id
    JOIN users    ON users.user_id = bookings.customer_id
    JOIN services ON services.service_id = bookings.service_id
    WHERE 1 = 1 $listSql
    ORDER BY payments.payment_date DESC, payments.payment_id DESC
    LIMIT ? OFFSET ?",
    $lTypes . "ii", array_merge($lParams, [$pg["per"], $pg["offset"]])
);

if ($from !== "" && $to !== "") {
    $period = fmt_date($from) . " to " . fmt_date($to);
} elseif ($from !== "") {
    $period = "From " . fmt_date($from);
} elseif ($to !== "") {
    $period = "Until " . fmt_date($to);
} else {
    $period = "All time";
}

if ($dateError !== "") {
    flash("error", $dateError);
}

admin_header("Payments", "Customer payments and salon income", "payments");
?>

<form method="get" class="admin-filter">
    <div class="form-group">
        <label for="from_date">From</label>
        <input type="date" id="from_date" name="from_date" value="<?= e($from) ?>">
    </div>
    <div class="form-group">
        <label for="to_date">To</label>
        <input type="date" id="to_date" name="to_date" value="<?= e($to) ?>">
    </div>
    <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">Any status</option>
            <?php foreach ($statusList as $s): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? "selected" : "" ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="button">Apply</button>
    <a href="admin_payments.php" class="button">Reset</a>
</form>

<p class="admin-count">Summary for: <?= e($period) ?></p>
<div class="admin-stats">
    <div class="admin-stat"><strong><?= e(money($sum["income"])) ?></strong><span>Total income</span></div>
    <div class="admin-stat"><strong><?= (int)$sum["paid_count"] ?></strong><span>Paid</span></div>
    <div class="admin-stat<?= (int)$sum["pending_count"] > 0 ? " is-alert" : "" ?>">
        <strong><?= (int)$sum["pending_count"] ?></strong><span>Pending</span>
    </div>
</div>

<p class="admin-count"><?= $total ?> transaction(s) found</p>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>#</th><th>Paid on</th><th>Customer</th><th>Service</th><th>Appointment</th>
                <th>Method</th><th class="num">Amount</th><th>Status</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($payments): ?>
            <?php foreach ($payments as $p): ?>
                <tr>
                    <td>#<?= (int)$p["payment_id"] ?></td>
                    <td><?= e(fmt_date($p["payment_date"])) ?><small><?= e(fmt_time($p["payment_date"])) ?></small></td>
                    <td><?= e($p["customer_name"]) ?></td>
                    <td><?= e($p["service_name"]) ?></td>
                    <td><?= e(fmt_date($p["booking_date"])) ?><small><?= e(fmt_time($p["booking_time"])) ?></small></td>
                    <td><?= e($p["payment_method"]) ?></td>
                    <td class="num"><?= e(money($p["amount"])) ?></td>
                    <td><?= badge($p["payment_status"]) ?></td>
                    <td class="actions">
                        <?php if ($p["payment_status"] === "pending"): ?>
                            <form method="post" data-confirm="Mark this payment as paid?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_paid">
                                <input type="hidden" name="payment_id" value="<?= (int)$p["payment_id"] ?>">
                                <button type="submit" class="button">Mark paid</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="9" class="admin-empty">No payments for the selected filters.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pagination_render($pg); ?>

<?php admin_footer(); ?>

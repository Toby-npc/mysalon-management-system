<?php
require "admin_layout.php";

// ---------- one query for all the numbers ----------
$stats = db_row("
    SELECT
        CURDATE() AS today,
        (SELECT COUNT(*) FROM bookings
          WHERE booking_date = CURDATE() AND status <> 'cancelled')            AS today_count,
        (SELECT COUNT(*) FROM bookings
          WHERE staff_id IS NULL AND booking_date >= CURDATE()
            AND status IN ('pending', 'confirmed'))                            AS needs_staff,
        (SELECT COUNT(*) FROM bookings
          WHERE status = 'pending' AND booking_date >= CURDATE())              AS pending_bookings,
        (SELECT COUNT(*) FROM payments WHERE payment_status = 'pending')       AS pending_payments,
        (SELECT COUNT(*) FROM inventory WHERE quantity <= minimum_stock)       AS low_stock,
        (SELECT COALESCE(SUM(amount), 0) FROM payments
          WHERE payment_status = 'paid'
            AND payment_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
            AND payment_date <  DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01')) AS month_income
") ?? [
    "today" => date("Y-m-d"), "today_count" => 0, "needs_staff" => 0, "pending_bookings" => 0,
    "pending_payments" => 0, "low_stock" => 0, "month_income" => 0,
];

$today = db_rows("
    SELECT b.booking_id, b.booking_time, b.status,
           c.name AS customer_name, s.service_name, st.name AS staff_name
    FROM bookings b
    JOIN users c ON c.user_id = b.customer_id
    JOIN services s ON s.service_id = b.service_id
    LEFT JOIN users st ON st.user_id = b.staff_id
    WHERE b.booking_date = CURDATE() AND b.status <> 'cancelled'
    ORDER BY b.booking_time ASC
");

$lowItems = db_rows("
    SELECT item_name, quantity, unit, minimum_stock
    FROM inventory
    WHERE quantity <= minimum_stock
    ORDER BY quantity ASC, item_name ASC
    LIMIT 5
");

// label, number, link, highlight-when-above-zero?
$tiles = [
    ["Appointments today",     $stats["today_count"],      "admin.php?date=" . $stats["today"], false],
    ["Need a staff member",    $stats["needs_staff"],      "admin.php?assigned=none",           true],
    ["Waiting for confirmation", $stats["pending_bookings"], "admin.php?status=pending",        true],
    ["Unpaid (pending) payments", $stats["pending_payments"], "admin_payments.php?status=pending", true],
    ["Low-stock items",        $stats["low_stock"],        "admin_inventory.php?stock=low",     true],
];

admin_header("Dashboard", "What needs your attention today", "dashboard");
?>

<div class="admin-stats">
    <?php foreach ($tiles as [$label, $count, $link, $alert]): ?>
        <a class="admin-stat<?= ($alert && (int)$count > 0) ? " is-alert" : "" ?>" href="<?= e($link) ?>">
            <strong><?= (int)$count ?></strong>
            <span><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
    <a class="admin-stat" href="admin_payments.php">
        <strong><?= e(money($stats["month_income"])) ?></strong>
        <span>Income this month</span>
    </a>
</div>

<h3 class="admin-block-title">Today's appointments</h3>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr><th>Time</th><th>Customer</th><th>Service</th><th>Staff</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php if ($today): ?>
            <?php foreach ($today as $r): ?>
                <tr>
                    <td><?= e(fmt_time($r["booking_time"])) ?></td>
                    <td><?= e($r["customer_name"]) ?></td>
                    <td><?= e($r["service_name"]) ?></td>
                    <td><?= $r["staff_name"] ? e($r["staff_name"]) : "<em>Not assigned</em>" ?></td>
                    <td><?= badge($r["status"]) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="5" class="admin-empty">No appointments today.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($lowItems): ?>
    <h3 class="admin-block-title">Running low</h3>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Item</th><th class="num">In stock</th><th class="num">Minimum</th></tr></thead>
            <tbody>
            <?php foreach ($lowItems as $i): ?>
                <tr>
                    <td><?= e($i["item_name"]) ?></td>
                    <td class="num"><?= (int)$i["quantity"] ?> <?= e($i["unit"]) ?></td>
                    <td class="num"><?= (int)$i["minimum_stock"] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php admin_footer(); ?>

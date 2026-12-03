<?php
require "admin_layout.php";

// Staff submit their own availability; this page is the admin's read-only overview.

$date    = valid_date(get_str("date")) ? get_str("date") : "";
$staffId = ctype_digit(get_str("staff_id")) ? (int)get_str("staff_id") : 0;

$view = get_str("view");
if (!in_array($view, ["upcoming", "past", "all"], true)) {
    $view = "upcoming";
}

$staffList = db_rows("SELECT user_id, name FROM users WHERE role = 'staff' ORDER BY name ASC");

$where  = ["u.role = 'staff'"];
$types  = "";
$params = [];

if ($date !== "") {
    $where[]  = "a.available_date = ?";
    $types   .= "s";
    $params[] = $date;
} elseif ($view === "upcoming") {
    $where[] = "a.available_date >= CURDATE()";
} elseif ($view === "past") {
    $where[] = "a.available_date < CURDATE()";
}
if ($staffId > 0) {
    $where[]  = "u.user_id = ?";
    $types   .= "i";
    $params[] = $staffId;
}
$whereSql = implode(" AND ", $where);

$from = "FROM staff_availability a JOIN users u ON u.user_id = a.staff_id";

$total = (int)(db_row("SELECT COUNT(*) AS n $from WHERE $whereSql", $types, $params)["n"] ?? 0);
$pg    = paginate($total);
$dir   = ($date !== "" || $view === "upcoming") ? "ASC" : "DESC";

$rows = db_rows("
    SELECT a.availability_id, a.available_date, a.start_time, a.end_time, a.status,
           u.name AS staff_name, u.email AS staff_email,
           (SELECT COUNT(*) FROM bookings b
             WHERE b.staff_id = a.staff_id AND b.booking_date = a.available_date
               AND b.booking_time >= a.start_time AND b.booking_time <= a.end_time
               AND b.status <> 'cancelled') AS booked
    $from
    WHERE $whereSql
    ORDER BY a.available_date $dir, a.start_time ASC, u.name ASC
    LIMIT ? OFFSET ?",
    $types . "ii", array_merge($params, [$pg["per"], $pg["offset"]])
);

admin_header("Schedule", "Staff availability and working hours", "schedule");
?>

<form method="get" class="admin-filter">
    <div class="form-group">
        <label for="view">Show</label>
        <select id="view" name="view">
            <option value="upcoming" <?= $view === "upcoming" ? "selected" : "" ?>>Upcoming</option>
            <option value="past"     <?= $view === "past"     ? "selected" : "" ?>>Past</option>
            <option value="all"      <?= $view === "all"      ? "selected" : "" ?>>All dates</option>
        </select>
    </div>
    <div class="form-group">
        <label for="date">Date</label>
        <input type="date" id="date" name="date" value="<?= e($date) ?>">
    </div>
    <div class="form-group">
        <label for="staff_id">Staff</label>
        <select id="staff_id" name="staff_id">
            <option value="">All staff</option>
            <?php foreach ($staffList as $s): ?>
                <option value="<?= (int)$s["user_id"] ?>" <?= $staffId === (int)$s["user_id"] ? "selected" : "" ?>><?= e($s["name"]) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="button">Apply</button>
    <a href="admin_schedule.php" class="button">Reset</a>
</form>

<p class="admin-count"><?= $total ?> availability slot(s) found</p>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr><th>Date</th><th>Staff</th><th>Start</th><th>End</th><th>Status</th><th class="num">Booked</th></tr>
        </thead>
        <tbody>
        <?php if ($rows): ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(fmt_date($r["available_date"])) ?></td>
                    <td><?= e($r["staff_name"]) ?><small><?= e($r["staff_email"]) ?></small></td>
                    <td><?= e(fmt_time($r["start_time"])) ?></td>
                    <td><?= e(fmt_time($r["end_time"])) ?></td>
                    <td><?= badge($r["status"]) ?></td>
                    <td class="num"><?= (int)$r["booked"] ?></td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="6" class="admin-empty">No staff schedule found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pagination_render($pg); ?>

<?php admin_footer(); ?>

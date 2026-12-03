<?php
require "admin_layout.php";


// ==========================================================
// SAVE: change status and/or assigned staff
// ==========================================================

function update_booking(int $id, string $newStatus, string $staffRaw): string
{
    $b = db_row("SELECT booking_date, booking_time, status, staff_id FROM bookings WHERE booking_id = ?", "i", [$id]);
    if (!$b) {
        return "Appointment not found.";
    }

    $current = $b["status"];
    $allowed = BOOKING_NEXT[$current] ?? [];
    if (!$allowed) {
        return "This appointment is already " . $current . " and can no longer be changed.";
    }
    if ($newStatus !== $current && !in_array($newStatus, $allowed, true)) {
        return "That status change is not allowed.";
    }

    $currentStaff = $b["staff_id"] === null ? null : (int)$b["staff_id"];

    if ($newStatus === "cancelled") {
        $newStaff = $currentStaff;                       // keep the record as it was
    } elseif ($staffRaw === "") {
        $newStaff = null;
    } elseif (ctype_digit($staffRaw)) {
        $newStaff = (int)$staffRaw;
    } else {
        return "Invalid staff selected.";
    }

    // Only re-check availability when the staff member actually changes
    if ($newStaff !== null && $newStaff !== $currentStaff) {
        $available = db_row("
            SELECT a.availability_id
            FROM staff_availability a
            JOIN users u ON u.user_id = a.staff_id
            WHERE a.staff_id = ? AND u.role = 'staff'
              AND a.available_date = ? AND a.status = 'available'
              AND a.start_time <= ? AND a.end_time >= ?
            LIMIT 1",
            "isss", [$newStaff, $b["booking_date"], $b["booking_time"], $b["booking_time"]]
        );
        if (!$available) {
            return "That staff member is not available at this date and time.";
        }

        $clash = db_row("
            SELECT booking_id FROM bookings
            WHERE staff_id = ? AND booking_date = ? AND booking_time = ?
              AND status <> 'cancelled' AND booking_id <> ?
            LIMIT 1",
            "issi", [$newStaff, $b["booking_date"], $b["booking_time"], $id]
        );
        if ($clash) {
            return "That staff member already has another appointment at this time.";
        }
    }

    $ok = db_run("UPDATE bookings SET status = ?, staff_id = ? WHERE booking_id = ?", "sii", [$newStatus, $newStaff, $id]);
    return $ok === false ? "Unable to save the changes." : "";
}

if (is_post() && post_str("action") === "update") {
    $err = update_booking((int)post_str("booking_id"), post_str("status"), post_str("staff_id"));
    if ($err === "") {
        flash("success", "Appointment updated.");
    } else {
        flash("error", $err);
    }
    redirect_back();
}


// ==========================================================
// FILTERS
// ==========================================================

$search     = get_str("search");
$status     = in_array(get_str("status"), BOOKING_STATUSES, true) ? get_str("status") : "";
$date       = valid_date(get_str("date")) ? get_str("date") : "";
$unassigned = get_str("assigned") === "none";

// Default: upcoming. A search or a finished status looks at ALL history.
$view = get_str("view");
if (!in_array($view, ["upcoming", "past", "all"], true)) {
    $view = ($search !== "" || in_array($status, ["completed", "cancelled"], true)) ? "all" : "upcoming";
}

$where  = ["1 = 1"];
$types  = "";
$params = [];

if ($date !== "") {
    $where[] = "b.booking_date = ?";
    $types  .= "s";
    $params[] = $date;
} elseif ($view === "upcoming") {
    $where[] = "b.booking_date >= CURDATE()";
} elseif ($view === "past") {
    $where[] = "b.booking_date < CURDATE()";
}
if ($status !== "") {
    $where[] = "b.status = ?";
    $types  .= "s";
    $params[] = $status;
}
if ($unassigned) {
    $where[] = "b.staff_id IS NULL AND b.status IN ('pending', 'confirmed')";
}
if ($search !== "") {
    $where[] = "(CAST(b.booking_id AS CHAR) LIKE ? OR CAST(b.customer_id AS CHAR) LIKE ?
                 OR c.name LIKE ? OR c.email LIKE ? OR s.service_name LIKE ? OR st.name LIKE ?
                 OR b.status LIKE ?
                 OR (SELECT p.payment_status FROM payments p WHERE p.booking_id = b.booking_id
                     ORDER BY p.payment_id DESC LIMIT 1) LIKE ?)";
    for ($i = 0; $i < 8; $i++) {
        $types   .= "s";
        $params[] = "%" . $search . "%";
    }
}
$whereSql = implode(" AND ", $where);

$from = "FROM bookings b
         JOIN users c ON c.user_id = b.customer_id
         JOIN services s ON s.service_id = b.service_id
         LEFT JOIN users st ON st.user_id = b.staff_id";

$total = (int)(db_row("SELECT COUNT(*) AS n $from WHERE $whereSql", $types, $params)["n"] ?? 0);
$pg    = paginate($total);

$dir = ($date !== "" || $view === "upcoming") ? "ASC" : "DESC";

$rows = db_rows("
    SELECT b.booking_id, b.customer_id, b.booking_date, b.booking_time, b.status, b.staff_id,
           c.name AS customer_name, c.email AS customer_email,
           s.service_name, s.price, s.discount_percent, s.promotion_status,
           st.name AS staff_name,
           (SELECT p.payment_status FROM payments p WHERE p.booking_id = b.booking_id
             ORDER BY p.payment_id DESC LIMIT 1) AS payment_status,
           (SELECT p.amount FROM payments p WHERE p.booking_id = b.booking_id AND p.payment_status = 'paid'
             ORDER BY p.payment_id DESC LIMIT 1) AS paid_amount
    $from
    WHERE $whereSql
    ORDER BY b.booking_date $dir, b.booking_time $dir, b.booking_id $dir
    LIMIT ? OFFSET ?",
    $types . "ii", array_merge($params, [$pg["per"], $pg["offset"]])
);


// ==========================================================
// WHO CAN TAKE EACH OPEN APPOINTMENT (2 queries for the whole page)
// ==========================================================

function staff_options(array $rows): array
{
    $open  = array_filter($rows, fn($r) => in_array($r["status"], ["pending", "confirmed"], true));
    $dates = array_values(array_unique(array_column($open, "booking_date")));
    if (!$dates) {
        return [];
    }
    $in = implode(",", array_fill(0, count($dates), "?"));
    $t  = str_repeat("s", count($dates));

    $slots = db_rows("
        SELECT u.user_id, u.name, a.available_date, a.start_time, a.end_time
        FROM staff_availability a
        JOIN users u ON u.user_id = a.staff_id
        WHERE u.role = 'staff' AND a.status = 'available' AND a.available_date IN ($in)",
        $t, $dates
    );
    $taken = db_rows("
        SELECT booking_id, staff_id, booking_date, booking_time
        FROM bookings
        WHERE staff_id IS NOT NULL AND status <> 'cancelled' AND booking_date IN ($in)",
        $t, $dates
    );
    $busy = [];
    foreach ($taken as $x) {
        $busy[$x["staff_id"] . "|" . $x["booking_date"] . "|" . $x["booking_time"]][] = (int)$x["booking_id"];
    }

    $out = [];
    foreach ($open as $r) {
        $names = [];
        foreach ($slots as $sl) {
            if ($sl["available_date"] !== $r["booking_date"]) { continue; }
            if ($sl["start_time"] > $r["booking_time"] || $sl["end_time"] < $r["booking_time"]) { continue; }
            $key    = $sl["user_id"] . "|" . $r["booking_date"] . "|" . $r["booking_time"];
            $others = array_diff($busy[$key] ?? [], [(int)$r["booking_id"]]);
            if ($others) { continue; }
            $names[$sl["user_id"]] = $sl["name"];
        }
        // never lose the currently assigned person from the list
        if ($r["staff_id"] !== null && !isset($names[$r["staff_id"]])) {
            $names[$r["staff_id"]] = $r["staff_name"] . " (not marked available)";
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        $opts = [["", "Not assigned"]];
        foreach ($names as $id => $name) {
            $opts[] = [(string)$id, $name];
        }
        $out[$r["booking_id"]] = $opts;
    }
    return $out;
}

$staffOptions = staff_options($rows);


// ==========================================================
// PAGE
// ==========================================================

admin_header("Appointments", "Review bookings, assign staff and update their status", "appointments");
?>

<form method="get" class="admin-filter">
    <div class="form-group admin-grow">
        <label for="search">Search</label>
        <input type="search" id="search" name="search" value="<?= e($search) ?>"
               placeholder="Name, email, service, staff, booking # or customer #">
    </div>
    <div class="form-group">
        <label for="view">Show</label>
        <select id="view" name="view">
            <option value="upcoming" <?= $view === "upcoming" ? "selected" : "" ?>>Upcoming</option>
            <option value="past"     <?= $view === "past"     ? "selected" : "" ?>>Past</option>
            <option value="all"      <?= $view === "all"      ? "selected" : "" ?>>All dates</option>
        </select>
    </div>
    <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">Any status</option>
            <?php foreach (BOOKING_STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? "selected" : "" ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="date">Date</label>
        <input type="date" id="date" name="date" value="<?= e($date) ?>">
    </div>
    <div class="form-group">
        <label for="assigned">Staff</label>
        <select id="assigned" name="assigned">
            <option value="">Any</option>
            <option value="none" <?= $unassigned ? "selected" : "" ?>>Needs staff</option>
        </select>
    </div>
    <button type="submit" class="button">Apply</button>
    <a href="admin.php" class="button">Reset</a>
</form>

<p class="admin-count"><?= $total ?> appointment(s) found</p>

<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>#</th><th>Customer</th><th>Service</th><th>Date &amp; time</th><th>Staff</th>
                <th class="num">Price</th><th>Booking</th><th>Payment</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($rows): ?>
            <?php foreach ($rows as $r):
                $promoOn = $r["promotion_status"] === "active" && (float)$r["discount_percent"] > 0;
                $due     = final_price($r["price"], $r["discount_percent"], $r["promotion_status"]);
                $isPaid  = $r["payment_status"] === "paid" && $r["paid_amount"] !== null;
                $nextSteps = BOOKING_NEXT[$r["status"]] ?? [];
                $final   = !$nextSteps;
            ?>
                <tr>
                    <td>#<?= (int)$r["booking_id"] ?></td>
                    <td><?= e($r["customer_name"]) ?>
                        <small>#<?= (int)$r["customer_id"] ?> &middot; <?= e($r["customer_email"]) ?></small></td>
                    <td><?= e($r["service_name"]) ?></td>
                    <td><?= e(fmt_date($r["booking_date"])) ?>
                        <small><?= e(fmt_time($r["booking_time"])) ?></small></td>
                    <td><?= $r["staff_name"] ? e($r["staff_name"]) : "<em>Not assigned</em>" ?></td>
                    <td class="num">
                        <?php if ($isPaid): ?>
                            <?= e(money($r["paid_amount"])) ?><small>paid</small>
                        <?php else: ?>
                            <?php if ($promoOn): ?><span class="strike"><?= e(money($r["price"])) ?></span><?php endif; ?>
                            <?= e(money($due)) ?><small>due</small>
                        <?php endif; ?>
                    </td>
                    <td><?= badge($r["status"]) ?></td>
                    <td><?= badge($r["payment_status"] ?: "not paid") ?></td>
                    <td class="actions">
                        <?php if ($final): ?>
                            <small>Closed</small>
                        <?php else:
                            $statusOpts = [[$r["status"], ucfirst($r["status"])]];
                            foreach ($nextSteps as $next) {
                                $statusOpts[] = [$next, ucfirst($next)];
                            }
                            $record = [
                                "booking_id" => (int)$r["booking_id"],
                                "status"     => $r["status"],
                                "staff_id"   => $r["staff_id"] === null ? "" : (string)$r["staff_id"],
                                "service"    => $r["service_name"],
                                "customer"   => $r["customer_name"],
                                "when"       => fmt_date($r["booking_date"]) . " at " . fmt_time($r["booking_time"]),
                                "_options"   => [
                                    "status"   => $statusOpts,
                                    "staff_id" => $staffOptions[$r["booking_id"]] ?? [["", "Not assigned"]],
                                ],
                            ];
                        ?>
                            <button type="button" class="button" data-modal="bookingModal"
                                    data-title="Manage appointment" data-record="<?= rec_attr($record) ?>">Manage</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="9" class="admin-empty">No appointments match these filters.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pagination_render($pg); ?>

<dialog class="admin-modal" id="bookingModal">
    <form method="post" data-confirm="Cancel this appointment? This cannot be undone."
          data-confirm-field="status" data-confirm-value="cancelled">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="booking_id">
        <div class="admin-modal-head">
            <h3 data-modal-title>Manage appointment</h3>
            <button type="button" class="admin-modal-x" data-modal-close aria-label="Close">&times;</button>
        </div>
        <p class="admin-modal-sub">
            <strong data-show="service"></strong> for <span data-show="customer"></span><br>
            <span data-show="when"></span>
        </p>
        <div class="form-group">
            <label for="bm_status">Status</label>
            <select id="bm_status" name="status"></select>
        </div>
        <div class="form-group">
            <label for="bm_staff">Assigned staff</label>
            <select id="bm_staff" name="staff_id"></select>
            <span class="admin-hint">Only staff who are available and free at this time are listed.</span>
        </div>
        <div class="admin-modal-actions">
            <button type="submit" class="button confirm-button">Save changes</button>
            <button type="button" class="button" data-modal-close>Cancel</button>
        </div>
    </form>
</dialog>

<?php admin_footer(); ?>

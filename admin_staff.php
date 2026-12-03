<?php
require "admin_layout.php";

$reopen = handle_account_post("staff", "Staff");

$search = get_str("search");
$where  = "u.role = 'staff'";
$types  = "";
$params = [];
if ($search !== "") {
    $where   .= " AND (u.name LIKE ? OR u.email LIKE ? OR CAST(u.user_id AS CHAR) LIKE ?)";
    $types    = "sss";
    $params   = ["%" . $search . "%", "%" . $search . "%", "%" . $search . "%"];
}

$staff = db_rows("
    SELECT u.user_id, u.name, u.email, u.created_at,
           (SELECT COUNT(*) FROM bookings b
             WHERE b.staff_id = u.user_id AND b.booking_date >= CURDATE()
               AND b.status IN ('pending', 'confirmed')) AS upcoming
    FROM users u
    WHERE $where
    ORDER BY u.name ASC",
    $types, $params
);

admin_header(
    "Staff",
    "Create and manage staff accounts",
    "staff",
    '<button type="button" class="button confirm-button" data-modal="addModal" data-title="Add staff member">+ Add staff</button>'
);
?>

<form method="get" class="admin-filter">
    <div class="form-group admin-grow">
        <label for="search">Search</label>
        <input type="search" id="search" name="search" value="<?= e($search) ?>" placeholder="Name, email or staff #">
    </div>
    <button type="submit" class="button">Apply</button>
    <a href="admin_staff.php" class="button">Reset</a>
</form>

<p class="admin-count"><?= count($staff) ?> staff member(s) found</p>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr><th>#</th><th>Name</th><th>Email</th><th class="num">Upcoming appointments</th><th>Account created</th><th></th></tr>
        </thead>
        <tbody>
        <?php if ($staff): ?>
            <?php foreach ($staff as $s):
                $record = ["user_id" => (int)$s["user_id"], "name" => $s["name"], "email" => $s["email"]];
            ?>
                <tr>
                    <td>#<?= (int)$s["user_id"] ?></td>
                    <td><?= e($s["name"]) ?></td>
                    <td><?= e($s["email"]) ?></td>
                    <td class="num"><?= (int)$s["upcoming"] ?></td>
                    <td><?= e(fmt_date($s["created_at"])) ?></td>
                    <td class="actions">
                        <button type="button" class="button" data-modal="editModal"
                                data-title="Edit staff member" data-record="<?= rec_attr($record) ?>">Edit</button>
                        <button type="button" class="button" data-modal="passwordModal"
                                data-title="Reset password" data-record="<?= rec_attr($record) ?>">Reset password</button>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="6" class="admin-empty">No staff accounts found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php render_account_modals("Staff member", true); ?>

<?php admin_footer($reopen); ?>

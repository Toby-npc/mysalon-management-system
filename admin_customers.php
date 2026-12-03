<?php
require "admin_layout.php";

$reopen = handle_account_post("customer", "Customer");

$search = get_str("search");
$where  = "u.role = 'customer'";
$types  = "";
$params = [];
if ($search !== "") {
    $where   .= " AND (u.name LIKE ? OR u.email LIKE ? OR CAST(u.user_id AS CHAR) LIKE ?)";
    $types    = "sss";
    $params   = ["%" . $search . "%", "%" . $search . "%", "%" . $search . "%"];
}

$total = (int)(db_row("SELECT COUNT(*) AS n FROM users u WHERE $where", $types, $params)["n"] ?? 0);
$pg    = paginate($total);

$customers = db_rows("
    SELECT u.user_id, u.name, u.email, u.created_at,
           (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.user_id) AS total_bookings
    FROM users u
    WHERE $where
    ORDER BY u.created_at DESC, u.user_id DESC
    LIMIT ? OFFSET ?",
    $types . "ii", array_merge($params, [$pg["per"], $pg["offset"]])
);

admin_header("Customers", "Registered MySalon customers", "customers");
?>

<form method="get" class="admin-filter">
    <div class="form-group admin-grow">
        <label for="search">Search</label>
        <input type="search" id="search" name="search" value="<?= e($search) ?>" placeholder="Name, email or customer #">
    </div>
    <button type="submit" class="button">Apply</button>
    <a href="admin_customers.php" class="button">Reset</a>
</form>

<p class="admin-count"><?= $total ?> customer(s) found</p>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr><th>#</th><th>Name</th><th>Email</th><th class="num">Bookings</th><th>Registered</th><th></th></tr>
        </thead>
        <tbody>
        <?php if ($customers): ?>
            <?php foreach ($customers as $c):
                $record = ["user_id" => (int)$c["user_id"], "name" => $c["name"], "email" => $c["email"]];
            ?>
                <tr>
                    <td>#<?= (int)$c["user_id"] ?></td>
                    <td><?= e($c["name"]) ?></td>
                    <td><?= e($c["email"]) ?></td>
                    <td class="num">
                        <?php if ((int)$c["total_bookings"] > 0): ?>
                            <a href="admin.php?view=all&amp;search=<?= urlencode($c["email"]) ?>"><?= (int)$c["total_bookings"] ?></a>
                        <?php else: ?>0<?php endif; ?>
                    </td>
                    <td><?= e(fmt_date($c["created_at"])) ?></td>
                    <td class="actions">
                        <button type="button" class="button" data-modal="editModal"
                                data-title="Edit customer" data-record="<?= rec_attr($record) ?>">Edit</button>
                        <button type="button" class="button" data-modal="passwordModal"
                                data-title="Reset password" data-record="<?= rec_attr($record) ?>">Reset password</button>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="6" class="admin-empty">No customer accounts found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php pagination_render($pg); ?>

<?php render_account_modals("Customer", false); ?>

<?php admin_footer($reopen); ?>

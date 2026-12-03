<?php
require "admin_layout.php";


// ==========================================================
// VALIDATE + SAVE (add and edit share the same rules)
// ==========================================================

function service_input(): array
{
    $discount = post_str("discount_percent");
    return [
        "id"          => (int)post_str("service_id"),
        "name"        => post_str("service_name"),
        "description" => post_str("description"),
        "price"       => post_str("price"),
        "status"      => post_str("status"),
        "discount"    => $discount === "" ? "0" : $discount,
        "promo"       => post_str("promotion_status"),
    ];
}

function service_error(array $s, bool $isEdit): string
{
    if ($s["name"] === "" || $s["price"] === "") {
        return "Please enter a service name and a price.";
    }
    if (!is_numeric($s["price"]) || $s["price"] < 0) {
        return "Please enter a valid price.";
    }
    if (!is_numeric($s["discount"]) || $s["discount"] < 0 || $s["discount"] > 100) {
        return "Discount must be between 0% and 100%.";
    }
    if (!in_array($s["status"], ["available", "unavailable"], true)) {
        return "Invalid service status.";
    }
    if (!in_array($s["promo"], ["active", "inactive"], true)) {
        return "Invalid promotion status.";
    }
    if ($isEdit && $s["id"] < 1) {
        return "Service not found.";
    }
    return "";
}

$reopen = null;

if (is_post() && in_array(post_str("action"), ["add", "edit"], true)) {
    $action = post_str("action");
    $s      = service_input();
    $err    = service_error($s, $action === "edit");

    if ($err === "") {
        $price    = (float)$s["price"];
        $discount = (float)$s["discount"];

        if ($action === "add") {
            $ok = db_run(
                "INSERT INTO services (service_name, description, price, status, discount_percent, promotion_status)
                 VALUES (?, ?, ?, ?, ?, ?)",
                "ssdsds",
                [$s["name"], $s["description"], $price, $s["status"], $discount, $s["promo"]]
            );
        } else {
            $ok = db_run(
                "UPDATE services
                 SET service_name = ?, description = ?, price = ?, status = ?, discount_percent = ?, promotion_status = ?
                 WHERE service_id = ?",
                "ssdsdsi",
                [$s["name"], $s["description"], $price, $s["status"], $discount, $s["promo"], $s["id"]]
            );
        }
        if ($ok !== false) {
            flash("success", $action === "add" ? "Service added." : "Service updated.");
            redirect_back();
        }
        $err = "Unable to save the service.";
    }
    flash("error", $err);
    $reopen = reopen_state("formModal", $action);
}


// ==========================================================
// LIST
// ==========================================================

$services = db_rows("
    SELECT service_id, service_name, description, price, status, discount_percent, promotion_status
    FROM services
    ORDER BY status ASC, service_name ASC
");

admin_header(
    "Services",
    "Salon services, prices and promotions",
    "services",
    '<button type="button" class="button confirm-button" data-modal="formModal" data-action="add" data-title="Add service">+ Add service</button>'
);
?>

<p class="admin-count"><?= count($services) ?> service(s). To stop offering a service, set it to Unavailable.</p>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr>
                <th>Service</th><th class="num">Price</th><th class="num">Discount</th>
                <th>Promotion</th><th class="num">Price now</th><th>Availability</th><th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($services): ?>
            <?php foreach ($services as $s):
                $promoOn = $s["promotion_status"] === "active" && (float)$s["discount_percent"] > 0;
                $now     = final_price($s["price"], $s["discount_percent"], $s["promotion_status"]);
                $record  = [
                    "service_id"       => (int)$s["service_id"],
                    "service_name"     => $s["service_name"],
                    "description"      => $s["description"] ?? "",
                    "price"            => $s["price"],
                    "status"           => $s["status"],
                    "discount_percent" => $s["discount_percent"],
                    "promotion_status" => $s["promotion_status"],
                ];
            ?>
                <tr>
                    <td class="wrap"><?= e($s["service_name"]) ?>
                        <?php if (!empty($s["description"])): ?><small><?= e($s["description"]) ?></small><?php endif; ?></td>
                    <td class="num"><?= e(money($s["price"])) ?></td>
                    <td class="num"><?= e(rtrim(rtrim(number_format((float)$s["discount_percent"], 2), "0"), ".")) ?>%</td>
                    <td><?= badge($s["promotion_status"]) ?></td>
                    <td class="num">
                        <?php if ($promoOn): ?><span class="strike"><?= e(money($s["price"])) ?></span><?php endif; ?>
                        <?= e(money($now)) ?>
                    </td>
                    <td><?= badge($s["status"]) ?></td>
                    <td class="actions">
                        <button type="button" class="button" data-modal="formModal" data-action="edit"
                                data-title="Edit service" data-record="<?= rec_attr($record) ?>">Edit</button>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="7" class="admin-empty">No services yet. Use "Add service" to create one.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<dialog class="admin-modal" id="formModal">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="service_id">
        <div class="admin-modal-head">
            <h3 data-modal-title>Add service</h3>
            <button type="button" class="admin-modal-x" data-modal-close aria-label="Close">&times;</button>
        </div>

        <div class="form-group">
            <label for="sv_name">Service name</label>
            <input type="text" id="sv_name" name="service_name" placeholder="Example: Hair Treatment" required>
        </div>
        <div class="form-group">
            <label for="sv_desc">Description</label>
            <textarea id="sv_desc" name="description" rows="3"></textarea>
        </div>
        <div class="admin-modal-row">
            <div class="form-group">
                <label for="sv_price">Original price (<?= e(ADMIN_CURRENCY) ?>)</label>
                <input type="number" id="sv_price" name="price" min="0" step="0.01" placeholder="0.00" required>
            </div>
            <div class="form-group">
                <label for="sv_status">Availability</label>
                <select id="sv_status" name="status">
                    <option value="available">Available</option>
                    <option value="unavailable">Unavailable</option>
                </select>
            </div>
        </div>
        <div class="admin-modal-row">
            <div class="form-group">
                <label for="sv_discount">Discount (%)</label>
                <input type="number" id="sv_discount" name="discount_percent" min="0" max="100" step="0.01" value="0" required>
            </div>
            <div class="form-group">
                <label for="sv_promo">Promotion</label>
                <select id="sv_promo" name="promotion_status">
                    <option value="inactive">Inactive</option>
                    <option value="active">Active</option>
                </select>
            </div>
        </div>
        <span class="admin-hint">The discount only applies to customers while the promotion is Active.</span>

        <div class="admin-modal-actions">
            <button type="submit" class="button confirm-button">Save service</button>
            <button type="button" class="button" data-modal-close>Cancel</button>
        </div>
    </form>
</dialog>

<?php admin_footer($reopen); ?>

<?php
require "admin_layout.php";


// ==========================================================
// VALIDATE + SAVE / DELETE
// ==========================================================

function whole_number(string $v): bool
{
    return $v !== "" && ctype_digit($v);
}

$reopen = null;

if (is_post()) {
    $action = post_str("action");

    if ($action === "add" || $action === "edit") {
        $id   = (int)post_str("item_id");
        $name = post_str("item_name");
        $qty  = post_str("quantity");
        $unit = post_str("unit");
        $min  = post_str("minimum_stock");

        if ($name === "" || $unit === "" || $qty === "" || $min === "") {
            $err = "Please complete all inventory information.";
        } elseif (!whole_number($qty) || !whole_number($min)) {
            $err = "Quantity and minimum stock must be whole numbers (0 or higher).";
        } elseif ($action === "edit" && $id < 1) {
            $err = "Item not found.";
        } else {
            if ($action === "add") {
                $ok = db_run(
                    "INSERT INTO inventory (item_name, quantity, unit, minimum_stock) VALUES (?, ?, ?, ?)",
                    "sisi", [$name, (int)$qty, $unit, (int)$min]
                );
            } else {
                $ok = db_run(
                    "UPDATE inventory SET item_name = ?, quantity = ?, unit = ?, minimum_stock = ? WHERE item_id = ?",
                    "sisii", [$name, (int)$qty, $unit, (int)$min, $id]
                );
            }
            if ($ok !== false) {
                flash("success", $action === "add" ? "Item added." : "Item updated.");
                redirect_back();
            }
            $err = "Unable to save the item.";
        }
        flash("error", $err);
        $reopen = reopen_state("formModal", $action);

    } elseif ($action === "delete") {
        $ok = db_run("DELETE FROM inventory WHERE item_id = ?", "i", [(int)post_str("item_id")]);
        flash($ok === false ? "error" : "success", $ok === false ? "Unable to delete this item." : "Item deleted.");
        redirect_back();
    }
}


// ==========================================================
// FILTERS + LIST
// ==========================================================

$search  = get_str("search");
$lowOnly = get_str("stock") === "low";

$where  = ["1 = 1"];
$types  = "";
$params = [];
if ($search !== "") {
    $where[]  = "(item_name LIKE ? OR unit LIKE ?)";
    $types   .= "ss";
    $params[] = "%" . $search . "%";
    $params[] = "%" . $search . "%";
}
if ($lowOnly) {
    $where[] = "quantity <= minimum_stock";
}
$whereSql = implode(" AND ", $where);

$items = db_rows("
    SELECT item_id, item_name, quantity, unit, minimum_stock
    FROM inventory
    WHERE $whereSql
    ORDER BY (quantity <= minimum_stock) DESC, item_name ASC",
    $types, $params
);

$lowCount = (int)(db_row("SELECT COUNT(*) AS n FROM inventory WHERE quantity <= minimum_stock")["n"] ?? 0);

admin_header(
    "Inventory",
    "Salon products and stock levels",
    "inventory",
    '<button type="button" class="button confirm-button" data-modal="formModal" data-action="add" data-title="Add item">+ Add item</button>'
);
?>

<form method="get" class="admin-filter">
    <div class="form-group admin-grow">
        <label for="search">Search</label>
        <input type="search" id="search" name="search" value="<?= e($search) ?>" placeholder="Item name or unit">
    </div>
    <div class="form-group">
        <label for="stock">Show</label>
        <select id="stock" name="stock">
            <option value="">All items</option>
            <option value="low" <?= $lowOnly ? "selected" : "" ?>>Low stock only</option>
        </select>
    </div>
    <button type="submit" class="button">Apply</button>
    <a href="admin_inventory.php" class="button">Reset</a>
</form>

<p class="admin-count"><?= count($items) ?> item(s) shown &middot; <?= $lowCount ?> low on stock</p>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead>
            <tr><th>Item</th><th class="num">In stock</th><th class="num">Minimum</th><th>Stock level</th><th></th></tr>
        </thead>
        <tbody>
        <?php if ($items): ?>
            <?php foreach ($items as $i):
                $low    = (int)$i["quantity"] <= (int)$i["minimum_stock"];
                $record = [
                    "item_id"       => (int)$i["item_id"],
                    "item_name"     => $i["item_name"],
                    "quantity"      => (int)$i["quantity"],
                    "unit"          => $i["unit"],
                    "minimum_stock" => (int)$i["minimum_stock"],
                ];
            ?>
                <tr>
                    <td><?= e($i["item_name"]) ?></td>
                    <td class="num"><?= (int)$i["quantity"] ?> <?= e($i["unit"]) ?></td>
                    <td class="num"><?= (int)$i["minimum_stock"] ?></td>
                    <td><?= $low ? badge("Low stock", "low") : badge("OK", "ok") ?></td>
                    <td class="actions">
                        <button type="button" class="button" data-modal="formModal" data-action="edit"
                                data-title="Edit item" data-record="<?= rec_attr($record) ?>">Edit</button>
                        <form method="post" data-confirm="Delete <?= e($i["item_name"]) ?>? This cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="item_id" value="<?= (int)$i["item_id"] ?>">
                            <button type="submit" class="button danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="5" class="admin-empty">No inventory items found.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<dialog class="admin-modal" id="formModal">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="item_id">
        <div class="admin-modal-head">
            <h3 data-modal-title>Add item</h3>
            <button type="button" class="admin-modal-x" data-modal-close aria-label="Close">&times;</button>
        </div>
        <div class="form-group">
            <label for="iv_name">Item name</label>
            <input type="text" id="iv_name" name="item_name" placeholder="Example: Shampoo" required>
        </div>
        <div class="admin-modal-row">
            <div class="form-group">
                <label for="iv_qty">Quantity in stock</label>
                <input type="number" id="iv_qty" name="quantity" min="0" step="1" value="0" required>
            </div>
            <div class="form-group">
                <label for="iv_unit">Unit</label>
                <input type="text" id="iv_unit" name="unit" placeholder="Example: bottles" required>
            </div>
        </div>
        <div class="form-group">
            <label for="iv_min">Minimum stock</label>
            <input type="number" id="iv_min" name="minimum_stock" min="0" step="1" value="5" required>
            <span class="admin-hint">The item is flagged "Low stock" when the quantity reaches this number.</span>
        </div>
        <div class="admin-modal-actions">
            <button type="submit" class="button confirm-button">Save item</button>
            <button type="button" class="button" data-modal-close>Cancel</button>
        </div>
    </form>
</dialog>

<?php admin_footer($reopen); ?>

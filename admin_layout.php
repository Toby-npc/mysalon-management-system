<?php
/**
 * admin_layout.php  -  shared code for EVERY MySalon admin page.
 *
 * Each admin page starts with:   require "admin_layout.php";
 * and renders with:              admin_header(...);  ...content...  admin_footer();
 *
 * Login check, menu, CSRF, flash messages, formatting and DB helpers live
 * ONLY here, so a change is made once instead of in 8 files.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/db.php";          // gives us $conn


// ==========================================================
// SETTINGS (change here, applies to the whole admin area)
// ==========================================================

const ADMIN_CURRENCY = "$";                // use "RM" if you want ringgit
const ADMIN_PER_PAGE = 25;                 // rows per page in long lists

// Menu: key => [label, file].  Add a page here and it appears everywhere.
const ADMIN_MENU = [
    "dashboard"    => ["Dashboard",    "admin_dashboard.php"],
    "appointments" => ["Appointments", "admin.php"],
    "schedule"     => ["Schedule",     "admin_schedule.php"],
    "payments"     => ["Payments",     "admin_payments.php"],
    "services"     => ["Services",     "admin_services.php"],
    "inventory"    => ["Inventory",    "admin_inventory.php"],
    "customers"    => ["Customers",    "admin_customers.php"],
    "staff"        => ["Staff",        "admin_staff.php"],
];

const BOOKING_STATUSES = ["pending", "confirmed", "completed", "cancelled"];

// Which status changes the admin may make (completed / cancelled are final)
const BOOKING_NEXT = [
    "pending"   => ["confirmed", "cancelled"],
    "confirmed" => ["completed", "cancelled"],
    "completed" => [],
    "cancelled" => [],
];


// ==========================================================
// ACCESS: admin only
// ==========================================================

function admin_require(): void
{
    if (empty($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
        header("Location: login.php");
        exit();
    }
}


// ==========================================================
// SMALL HELPERS
// ==========================================================

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function is_post(): bool
{
    return ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
}

function get_str(string $key): string
{
    $v = $_GET[$key] ?? "";
    return is_string($v) ? trim($v) : "";
}

function post_str(string $key): string
{
    $v = $_POST[$key] ?? "";
    return is_string($v) ? trim($v) : "";
}

function valid_date(string $d): bool
{
    $x = DateTime::createFromFormat("Y-m-d", $d);
    return $x && $x->format("Y-m-d") === $d;
}

function redirect(string $url): void
{
    header("Location: " . $url);
    exit();
}

/** Reload the current page (keeps filters) - used after every successful save. */
function redirect_back(): void
{
    $qs = $_SERVER["QUERY_STRING"] ?? "";
    redirect(basename($_SERVER["PHP_SELF"]) . ($qs !== "" ? "?" . $qs : ""));
}


// ==========================================================
// FORMATTING (one format everywhere)
// ==========================================================

function fmt_date($d): string
{
    return $d ? date("d M Y", strtotime($d)) : "-";
}

function fmt_time($t): string
{
    return $t ? date("h:i A", strtotime($t)) : "-";
}

function money($n): string
{
    return ADMIN_CURRENCY . number_format((float)$n, 2);
}

/** Price after an ACTIVE promotion. Same rule on every page. */
function final_price($price, $discount, $promoStatus): float
{
    $p = (float)$price;
    if ($promoStatus === "active" && (float)$discount > 0) {
        $p = round($p - $p * ((float)$discount / 100), 2);
    }
    return $p;
}

/** Coloured status pill. Colours come from admin.css (.badge-xxx). */
function badge($text, string $class = ""): string
{
    $text = ($text === null || $text === "") ? "-" : (string)$text;
    $cls  = preg_replace("/[^a-z]/", "", strtolower($class !== "" ? $class : $text));
    return '<span class="badge badge-' . $cls . '">' . e(ucfirst($text)) . '</span>';
}

/** JSON for a data-record="" attribute (read by admin.js to fill the modal). */
function rec_attr(array $record): string
{
    return e(json_encode($record, JSON_UNESCAPED_UNICODE));
}


// ==========================================================
// FLASH MESSAGES (one style, one place)
// ==========================================================

function flash(string $type, string $message): void
{
    $_SESSION["flash"][] = ["type" => $type, "message" => $message];
}

function flash_render(): void
{
    foreach ($_SESSION["flash"] ?? [] as $f) {
        $cls = $f["type"] === "error" ? "admin-flash-error" : "admin-flash-success";
        echo '<div class="admin-flash ' . $cls . '" role="status">' . e($f["message"]) . '</div>';
    }
    unset($_SESSION["flash"]);
}


// ==========================================================
// CSRF (every POST form must output csrf_field())
// ==========================================================

function csrf_token(): string
{
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf"];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function post_guard(): void
{
    if (!is_post()) {
        return;
    }
    $sent = $_POST["csrf"] ?? "";
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        flash("error", "Your session expired. Please try again.");
        redirect_back();
    }
}


// ==========================================================
// DATABASE HELPERS (prepared statements, never crash the page)
// ==========================================================

/** Run a prepared statement. Returns the statement, or false on error. */
function db_query(string $sql, string $types = "", array $params = [])
{
    global $conn;
    static $reported = false;

    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException($conn->error);
        }
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) {
            $msg = $stmt->error;
            $stmt->close();
            throw new RuntimeException($msg);
        }
        return $stmt;
    } catch (Throwable $ex) {
        error_log("MySalon admin DB error: " . $ex->getMessage());
        if (!$reported) {
            $reported = true;
            flash("error", "A database error occurred. Details were written to the server log.");
        }
        return false;
    }
}

/** SELECT many rows -> array of associative arrays. */
function db_rows(string $sql, string $types = "", array $params = []): array
{
    $stmt = db_query($sql, $types, $params);
    if (!$stmt) {
        return [];
    }
    $result = $stmt->get_result();
    $rows   = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

/** SELECT one row (or null). */
function db_row(string $sql, string $types = "", array $params = []): ?array
{
    $rows = db_rows($sql, $types, $params);
    return $rows[0] ?? null;
}

/** INSERT / UPDATE / DELETE. Returns affected rows, or false on error. */
function db_run(string $sql, string $types = "", array $params = [])
{
    $stmt = db_query($sql, $types, $params);
    if (!$stmt) {
        return false;
    }
    $n = $stmt->affected_rows;
    $stmt->close();
    return $n;
}


// ==========================================================
// PAGINATION
// ==========================================================

function paginate(int $total, int $perPage = ADMIN_PER_PAGE): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min(max(1, (int)($_GET["page"] ?? 1)), $pages);
    return [
        "page"   => $page,
        "pages"  => $pages,
        "per"    => $perPage,
        "offset" => ($page - 1) * $perPage,
        "total"  => $total,
    ];
}

function pagination_render(array $pg): void
{
    if ($pg["pages"] <= 1) {
        return;
    }
    $q = $_GET;
    echo '<div class="admin-pager" role="navigation" aria-label="Pages">';
    if ($pg["page"] > 1) {
        $q["page"] = $pg["page"] - 1;
        echo '<a class="button" href="?' . e(http_build_query($q)) . '">Previous</a>';
    }
    echo '<span>Page ' . $pg["page"] . ' of ' . $pg["pages"] . ' (' . $pg["total"] . ' total)</span>';
    if ($pg["page"] < $pg["pages"]) {
        $q["page"] = $pg["page"] + 1;
        echo '<a class="button" href="?' . e(http_build_query($q)) . '">Next</a>';
    }
    echo '</div>';
}


// ==========================================================
// PAGE FRAME: header + footer
// ==========================================================

/**
 * @param string $title     browser title + page heading
 * @param string $subtitle  one line under the heading
 * @param string $active    key from ADMIN_MENU (highlights the tab)
 * @param string $actions   HTML for the main button(s) at the top right
 */
function admin_header(string $title, string $subtitle, string $active, string $actions = ""): void
{
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> - MySalon Admin</title>
    <link rel="stylesheet" href="MySalon(CSS).css">
    <link rel="stylesheet" href="admin.css">
</head>
<body>

<nav>
    <div class="mysalon-brand">
        <div class="mysalon-logo-trigger">
            <a href="admin_dashboard.php" aria-label="MySalon Admin dashboard">
                <img src="asset/Salon3.png" alt="MySalon Logo">
            </a>
        </div>
        <div class="logo">MySalon Admin</div>
    </div>
    <ul>
        <li><span>Hi, <?= e($_SESSION["name"] ?? "Admin") ?></span></li>
        <li class="nav-cta"><a href="logout.php">Logout</a></li>
    </ul>
</nav>

<div class="admin-tabs" role="navigation" aria-label="Admin sections">
    <?php foreach (ADMIN_MENU as $key => [$label, $file]): ?>
        <a href="<?= e($file) ?>"<?= $key === $active ? ' class="active" aria-current="page"' : "" ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<section class="admin-main">

    <div class="admin-head">
        <div class="section-title">
            <h2><?= e($title) ?></h2>
            <p><?= e($subtitle) ?></p>
        </div>
        <?php if ($actions !== ""): ?>
            <div class="admin-head-actions"><?= $actions ?></div>
        <?php endif; ?>
    </div>

    <?php flash_render(); ?>
<?php
}

/** $reopen: see reopen_state() - re-opens a modal after a validation error. */
function admin_footer(?array $reopen = null): void
{
    ?>
</section>

<footer>
    <p>&copy; 2026 MySalon Management System. All rights reserved.</p>
</footer>

<?php if ($reopen): ?>
<script type="application/json" id="admin-reopen"><?= json_encode($reopen, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
<script src="admin.js"></script>
</body>
</html>
<?php
}

/** After a failed save, keep what the admin typed and re-open the same modal. */
function reopen_state(string $modalId, string $action): array
{
    $skip = ["csrf", "password", "new_password"];
    return [
        "modal"  => $modalId,
        "action" => $action,
        "record" => array_diff_key($_POST, array_flip($skip)),
    ];
}


// ==========================================================
// USER ACCOUNT HELPERS (shared by Customers and Staff pages)
// ==========================================================

function user_check(string $name, string $email, int $ignoreId = 0): string
{
    if ($name === "" || $email === "") {
        return "Please enter a name and an email address.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return "Please enter a valid email address.";
    }
    $dup = db_row("SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1", "si", [$email, $ignoreId]);
    return $dup ? "That email address is already registered." : "";
}

function user_password_check(string $password): string
{
    return strlen($password) < 6 ? "Password must be at least 6 characters." : "";
}

function user_create(string $role, string $name, string $email, string $password): string
{
    $err = user_check($name, $email) ?: user_password_check($password);
    if ($err !== "") {
        return $err;
    }
    $ok = db_run(
        "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)",
        "ssss",
        [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]
    );
    return $ok === false ? "Unable to create the account." : "";
}

function user_update(string $role, int $id, string $name, string $email): string
{
    if (!db_row("SELECT user_id FROM users WHERE user_id = ? AND role = ?", "is", [$id, $role])) {
        return "Account not found.";
    }
    $err = user_check($name, $email, $id);
    if ($err !== "") {
        return $err;
    }
    $ok = db_run("UPDATE users SET name = ?, email = ? WHERE user_id = ? AND role = ?", "ssis", [$name, $email, $id, $role]);
    return $ok === false ? "Unable to update the account." : "";
}

function user_set_password(string $role, int $id, string $password): string
{
    if (!db_row("SELECT user_id FROM users WHERE user_id = ? AND role = ?", "is", [$id, $role])) {
        return "Account not found.";
    }
    $err = user_password_check($password);
    if ($err !== "") {
        return $err;
    }
    $ok = db_run(
        "UPDATE users SET password = ? WHERE user_id = ? AND role = ?",
        "sis",
        [password_hash($password, PASSWORD_DEFAULT), $id, $role]
    );
    return $ok === false ? "Unable to reset the password." : "";
}

/**
 * Handles add / edit / password POSTs for the Customers and Staff pages.
 * Redirects on success; returns reopen-state (or null) otherwise.
 */
function handle_account_post(string $role, string $label): ?array
{
    if (!is_post()) {
        return null;
    }
    $action = post_str("action");
    $id     = (int)post_str("user_id");

    if ($action === "add" && $role === "staff") {
        $err  = user_create($role, post_str("name"), post_str("email"), (string)($_POST["password"] ?? ""));
        $done = "$label account created.";
    } elseif ($action === "edit") {
        $err  = user_update($role, $id, post_str("name"), post_str("email"));
        $done = "$label updated.";
    } elseif ($action === "password") {
        $err  = user_set_password($role, $id, (string)($_POST["new_password"] ?? ""));
        $done = "Password reset for the selected account.";
    } else {
        return null;
    }

    if ($err === "") {
        flash("success", $done);
        redirect_back();
    }
    flash("error", $err);
    $state = reopen_state($action . "Modal", $action);
    if ($action === "password") {
        $u = db_row("SELECT name FROM users WHERE user_id = ?", "i", [$id]);
        $state["record"]["name"] = $u["name"] ?? "";
    }
    return $state;
}

/** The three dialogs used by the account pages (add is staff only). */
function render_account_modals(string $label, bool $withAdd): void
{
    if ($withAdd): ?>
    <dialog class="admin-modal" id="addModal">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <div class="admin-modal-head">
                <h3 data-modal-title>Add <?= e(strtolower($label)) ?></h3>
                <button type="button" class="admin-modal-x" data-modal-close aria-label="Close">&times;</button>
            </div>
            <div class="form-group"><label for="add_name">Name</label>
                <input type="text" id="add_name" name="name" required></div>
            <div class="form-group"><label for="add_email">Email</label>
                <input type="email" id="add_email" name="email" required></div>
            <div class="form-group"><label for="add_password">Temporary password</label>
                <input type="password" id="add_password" name="password" minlength="6" placeholder="Minimum 6 characters" required></div>
            <div class="admin-modal-actions">
                <button type="submit" class="button confirm-button">Create account</button>
                <button type="button" class="button" data-modal-close>Cancel</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>

    <dialog class="admin-modal" id="editModal">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="user_id">
            <div class="admin-modal-head">
                <h3 data-modal-title>Edit <?= e(strtolower($label)) ?></h3>
                <button type="button" class="admin-modal-x" data-modal-close aria-label="Close">&times;</button>
            </div>
            <div class="form-group"><label for="edit_name">Name</label>
                <input type="text" id="edit_name" name="name" required></div>
            <div class="form-group"><label for="edit_email">Email</label>
                <input type="email" id="edit_email" name="email" required></div>
            <div class="admin-modal-actions">
                <button type="submit" class="button confirm-button">Save changes</button>
                <button type="button" class="button" data-modal-close>Cancel</button>
            </div>
        </form>
    </dialog>

    <dialog class="admin-modal" id="passwordModal">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <input type="hidden" name="user_id">
            <div class="admin-modal-head">
                <h3 data-modal-title>Reset password</h3>
                <button type="button" class="admin-modal-x" data-modal-close aria-label="Close">&times;</button>
            </div>
            <p class="admin-modal-sub">Set a new password for <strong data-show="name"></strong>.</p>
            <div class="form-group"><label for="pw_new">New password</label>
                <input type="password" id="pw_new" name="new_password" minlength="6" placeholder="Minimum 6 characters" required></div>
            <div class="admin-modal-actions">
                <button type="submit" class="button confirm-button">Reset password</button>
                <button type="button" class="button" data-modal-close>Cancel</button>
            </div>
        </form>
    </dialog>
<?php
}


// ==========================================================
// Runs on every admin page automatically
// ==========================================================

admin_require();
post_guard();

<?php

$pageTitle = "Manage Inventory | ResQ Lanka";
$pageCSS = "../../css/inventory.css";
$activePage = "inventory";

require_once __DIR__ . "/../../config/session.php";

requireRole(["district_admin", "super_admin"]);

require_once __DIR__ . "/../../models/InventoryItem.php";

function invE($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, "UTF-8");
}

$role = $_SESSION["role"];

$district = $role === "district_admin"
    ? trim((string) ($_SESSION["district"] ?? ""))
    : trim((string) ($_GET["district"] ?? ""));

$districts = require __DIR__ . "/../../config/districts.php";

$model = new InventoryItem();

$db = (new Database())->connect();

if ($role === "district_admin" && $district === "") {
    http_response_code(403);
    exit("No district assigned.");
}

$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $act = $_POST["request_action"] ?? "";
        $db->beginTransaction();

        if ($act === "create") {
            $itemId = (int) ($_POST["item_id"] ?? 0);
            $quantity = filter_var($_POST["requested_quantity"] ?? "", FILTER_VALIDATE_FLOAT);
            $reason = trim($_POST["reason"] ?? "");
            if ($quantity === false || !is_finite($quantity) || $quantity <= 0 || $reason === "") {
                throw new RuntimeException("Enter a positive quantity and a reason.");
            }
            $st = $db->prepare("SELECT * FROM inventory_items WHERE item_id = ? AND is_archived = 0 FOR UPDATE");
            $st->execute([$itemId]);
            $item = $st->fetch();
            if (!$item || ($role !== "super_admin" && $item["district"] !== $district)) {
                throw new RuntimeException("Item unavailable or unauthorized.");
            }
            $st = $db->prepare("INSERT INTO inventory_replacement_requests
                (item_id, district, requested_quantity, reason, requested_by)
                VALUES (?, ?, ?, ?, ?)");
            $st->execute([$itemId, $item["district"], $quantity, $reason, (int) $_SESSION["user_id"]]);
        } elseif ($act === "review" && $role === "super_admin") {
            $id = (int) ($_POST["request_id"] ?? 0);
            $status = $_POST["status"] ?? "";
            $st = $db->prepare("SELECT * FROM inventory_replacement_requests WHERE request_id = ? FOR UPDATE");
            $st->execute([$id]);
            $request = $st->fetch();
            $allowed = ["Pending" => ["Approved", "Rejected"], "Approved" => ["Fulfilled"]];
            if (!$request || !in_array($status, $allowed[$request["status"]] ?? [], true)) {
                throw new RuntimeException("Invalid request status transition.");
            }
            if ($status === "Fulfilled") {
                $st = $db->prepare("SELECT * FROM inventory_items WHERE item_id = ? AND is_archived = 0 FOR UPDATE");
                $st->execute([$request["item_id"]]);
                $item = $st->fetch();
                $quantity = (float) $request["requested_quantity"];
                if (!$item || $item["district"] !== $request["district"] || !is_finite($quantity) || $quantity <= 0) {
                    throw new RuntimeException("Cannot replenish this item.");
                }
                if (!empty($item["expiry_date"]) && $item["expiry_date"] < date("Y-m-d")) {
                    throw new RuntimeException("Update the expired item's expiry date before replenishing.");
                }
                $before = (float) $item["quantity"];
                $st = $db->prepare("UPDATE inventory_items SET quantity = quantity + ? WHERE item_id = ?");
                $st->execute([$quantity, $item["item_id"]]);
                $st = $db->prepare("SELECT quantity FROM inventory_items WHERE item_id = ?");
                $st->execute([$item["item_id"]]);
                $after = (float) $st->fetchColumn();
                $st = $db->prepare("INSERT INTO inventory_movements
                    (item_id, movement_type, quantity, quantity_before, quantity_after, notes, performed_by)
                    VALUES (?, 'stock_in', ?, ?, ?, ?, ?)");
                $st->execute([$item["item_id"], $after - $before, $before, $after, "Replenishment request #" . $id, (int) $_SESSION["user_id"]]);
            }
            $st = $db->prepare("UPDATE inventory_replacement_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?");
            $st->execute([$status, (int) $_SESSION["user_id"], $id]);
        } else {
            throw new RuntimeException("Invalid request action.");
        }
        $db->commit();
        header("Location: replacement_requests.php");
        exit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = $e instanceof PDOException ? "Unable to save the request." : $e->getMessage();
    }
}

$items = $model->search($district);

$sql = "
    SELECT
        r.*,
        i.item_name,
        i.unit
    FROM inventory_replacement_requests r
    JOIN inventory_items i
        ON i.item_id = r.item_id
";

if ($district !== "") {
    $sql .= " WHERE r.district = :district";
}

$sql .= " ORDER BY r.created_at DESC";

$st = $db->prepare($sql);

$st->execute(
    $district !== ""
        ? ["district" => $district]
        : []
);

$requests = $st->fetchAll();

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";

?>

<div class="app-layout">

    <?php if ($role === "district_admin"): ?>
        <?php include __DIR__ . "/../layouts/district_admin_sidebar.php"; ?>
    <?php else: ?>
        <?php include __DIR__ . "/../layouts/super_admin_sidebar.php"; ?>
    <?php endif; ?>

    <main class="inventory-page">

        <section class="inventory-hero">

            <div>

                <span class="eyebrow">
                    RESTOCKING
                </span>

                <h2>
                    Replenishment Requests
                </h2>

                <p>
                    Request and track replacement stock for relief supplies.
                </p>

            </div>

            <a
                class="secondary-btn"
                href="inventory_list.php"
            >
                Back to Inventory
            </a>

        </section>

        <?php if ($error !== ""): ?>
            <div class="notice error"><?= invE($error) ?></div>
        <?php endif; ?>
        <section class="movement-grid">

            <form
                class="form-card compact"
                method="post"
            >

                <input
                    type="hidden"
                    name="request_action"
                    value="create"
                >

                <h3>
                    New Request
                </h3>

                <label>
                    Item

                    <select
                        name="item_id"
                        required
                    >

                        <option value="">
                            Select item
                        </option>

                        <?php foreach ($items as $i): ?>

                            <option value="<?= (int) $i["item_id"] ?>">
                                <?= invE($i["item_name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <label>
                    Requested Quantity

                    <input
                        type="number"
                        min="0.01"
                        step="0.01"
                        name="requested_quantity"
                        required
                    >

                </label>

                <label>
                    Reason

                    <textarea
                        name="reason"
                        rows="4"
                        required
                    ></textarea>

                </label>

                <button class="primary-btn">
                    Submit Request
                </button>

            </form>

            <section class="history-card">

                <h3>
                    Requests
                </h3>

                <div class="table-wrap">

                    <table>

                        <thead>

                            <tr>
                                <th>Item</th>
                                <th>District</th>
                                <th>Quantity</th>
                                <th>Reason</th>
                                <th>Status</th>

                                <?php if ($role === "super_admin"): ?>
                                    <th>Action</th>
                                <?php endif; ?>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($requests as $r): ?>

                                <tr>

                                    <td>
                                        <?= invE($r["item_name"]) ?>
                                    </td>

                                    <td>
                                        <?= invE($r["district"]) ?>
                                    </td>

                                    <td>
                                        <?= invE(
                                            $r["requested_quantity"]
                                            . " "
                                            . $r["unit"]
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= invE($r["reason"]) ?>
                                    </td>

                                    <td>

                                        <span class="status-pill">
                                            <?= invE($r["status"]) ?>
                                        </span>

                                    </td>

                                    <?php if ($role === "super_admin"): ?>

                                        <td>

                                            <form
                                                method="post"
                                                class="review-form"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="request_action"
                                                    value="review"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="request_id"
                                                    value="<?= (int) $r["request_id"] ?>"
                                                >

                                                <select name="status">
                                                    <?php foreach ((["Pending" => ["Approved", "Rejected"], "Approved" => ["Fulfilled"]][$r["status"]] ?? []) as $next): ?>
                                                        <option><?= invE($next) ?></option>
                                                    <?php endforeach; ?>
                                                </select>

                                                <button <?= in_array($r["status"], ["Pending", "Approved"], true) ? "" : "disabled" ?>>
                                                    Update
                                                </button>

                                            </form>

                                        </td>

                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (!$requests): ?>

                                <tr>

                                    <td
                                        colspan="6"
                                        class="empty"
                                    >
                                        No replenishment requests yet.
                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </section>

    </main>

</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

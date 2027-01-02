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
    : (is_string($_GET["district"] ?? null) ? trim($_GET["district"]) : "");

$districts = require __DIR__ . "/../../config/districts.php";

$model = new InventoryItem();

if ($role === "district_admin" && $district === "") {
    http_response_code(403);
    exit("No district assigned.");
}
$category = is_string($_GET["category"] ?? null) ? trim($_GET["category"]) : "";
$status = is_string($_GET["status"] ?? null) ? $_GET["status"] : "";
if (!in_array($status, ["", "stock", "low", "expired"], true)) {
    http_response_code(400);
    exit("Invalid stock status.");
}
$categories = $model->categories($district !== "" ? $district : null);
$items = $model->search($district, "", $category, $status);
$stats = ["total_items" => count($items), "low_stock" => 0, "expired" => 0, "in_stock" => 0];
foreach ($items as $item) {
    $key = ["Low stock" => "low_stock", "Expired" => "expired", "In stock" => "in_stock"][$item["item_status"]] ?? null;
    if ($key !== null) {
        $stats[$key]++;
    }
}
$filters = ["district" => $district, "category" => $category, "status" => $status];
$generated = date("Y-m-d H:i", time());

function reportCsvCell($value): string
{
    $value = (string) $value;
    return preg_match('/^[\\x00-\\x20]*[=+@-]|^[\\t\\r\\n]/', $value) ? "'" . $value : $value;
}

if (($_GET["export"] ?? "") === "csv") {
    header("Content-Type: text/csv; charset=UTF-8");
    header('Content-Disposition: attachment; filename="ResQLanka_Inventory_' . date("Y-m-d") . '.csv"');
    header("Cache-Control: no-store");
    $out = fopen("php://output", "w");
    fwrite($out, "\\xEF\\xBB\\xBF");
    fputcsv($out, ["Item", "Category", "District", "Quantity", "Unit", "Expiry", "Status"], ",", '"', "");
    foreach ($items as $item) {
        fputcsv($out, array_map("reportCsvCell", [
            $item["item_name"], $item["category"], $item["district"],
            $item["quantity"], $item["unit"], $item["expiry_date"], $item["item_status"]
        ]), ",", '"', "");
    }
    fclose($out);
    exit;
}

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";

?>

<div class="app-layout">

    <?php if ($role === "district_admin"): ?>
        <?php include __DIR__ . "/../layouts/district_admin_sidebar.php"; ?>
    <?php else: ?>
        <?php include __DIR__ . "/../layouts/super_admin_sidebar.php"; ?>
    <?php endif; ?>

    <main class="inventory-page inventory-report">

        <section class="inventory-hero">

            <div>

                <span class="eyebrow">
                    INVENTORY REPORT
                </span>

                <h2>
                    Inventory Overview
                </h2>

                <p>
                    Current stock position<?= $district !== ""
                        ? " for " . invE($district) . " District"
                        : " across Sri Lanka" ?>.
                </p>

            </div>

            <div class="hero-actions">
                <a class="primary-btn" href="?<?= invE(http_build_query($filters + ["export" => "csv"])) ?>">Download CSV</a>

                <button
                    class="secondary-btn"
                    onclick="window.print()"
                >
                    <i class="fa-solid fa-print"></i>
                    Print / Save as PDF
                </button>

                <a
                    class="secondary-btn"
                    href="inventory_list.php"
                >
                    Back
                </a>

            </div>

        </section>

        <form class="inventory-filters report-filters" method="get">
            <?php if ($role === "super_admin"): ?>
                <select name="district" aria-label="District">
                    <option value="">All districts</option>
                    <?php foreach ($districts as $d): ?>
                        <option value="<?= invE($d) ?>" <?= $district === $d ? "selected" : "" ?>><?= invE($d) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <select name="category" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= invE($c) ?>" <?= $category === $c ? "selected" : "" ?>><?= invE($c) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" aria-label="Stock status">
                <?php foreach (["" => "All active items", "stock" => "In stock", "low" => "Low stock", "expired" => "Expired"] as $key => $label): ?>
                    <option value="<?= invE($key) ?>" <?= $status === $key ? "selected" : "" ?>><?= invE($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button>Generate Report</button>
        </form>
        <p>ResQ Lanka | Generated: <?= invE($generated) ?> | Category: <?= invE($category ?: "All") ?> | Status: <?= invE(["" => "All active items", "stock" => "In stock", "low" => "Low stock", "expired" => "Expired"][$status]) ?></p>
        <section class="inventory-stats">

            <article>

                <div class="stat-icon blue">
                    <i class="fa-solid fa-box"></i>
                </div>

                <strong>
                    <?= (int) $stats["total_items"] ?>
                </strong>

                <span>
                    Items
                </span>

            </article>

            <article>

                <div class="stat-icon green">
                    <i class="fa-solid fa-cubes"></i>
                </div>

                <strong>
                    <?= (int) $stats["in_stock"] ?>
                </strong>

                <span>
                    In Stock
                </span>

            </article>

            <article>

                <div class="stat-icon orange">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>

                <strong>
                    <?= (int) $stats["low_stock"] ?>
                </strong>

                <span>
                    Low Stock
                </span>

            </article>

            <article>

                <div class="stat-icon purple">
                    <i class="fa-solid fa-calendar-xmark"></i>
                </div>

                <strong>
                    <?= (int) $stats["expired"] ?>
                </strong>

                <span>
                    Expired
                </span>

            </article>

        </section>

        <section class="inventory-table-card">

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>
                            <th>Item</th>
                            <th>Category</th>
                            <th>District</th>
                            <th>Quantity</th>
                            <th>Unit</th>
                            <th>Expiry</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($items as $i): ?>

                            <tr>

                                <td>
                                    <?= invE($i["item_name"]) ?>
                                </td>

                                <td>
                                    <?= invE($i["category"]) ?>
                                </td>

                                <td>
                                    <?= invE($i["district"]) ?>
                                </td>

                                <td>
                                    <?= invE($i["quantity"]) ?>
                                </td>

                                <td>
                                    <?= invE($i["unit"]) ?>
                                </td>

                                <td>
                                    <?= invE(
                                        $i["expiry_date"]
                                        ?: "—"
                                    ) ?>
                                </td>

                                <td>
                                    <?= invE($i["item_status"]) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php if (!$items): ?><tr><td colspan="7" class="empty">No matching inventory items.</td></tr><?php endif; ?>
                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

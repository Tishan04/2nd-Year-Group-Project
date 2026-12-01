<?php

$pageTitle = "Manage International Volunteering | ResQ Lanka";
$pageCSS = "../../css/inventory.css";
$activePage = "international";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/csrf.php";
require_once __DIR__ . "/../../models/InternationalProgram.php";

requireRole("super_admin");

$model = new InternationalProgram();
$programs = $model->all();
$message = $_SESSION["international_message"] ?? "";
$error = $_SESSION["international_error"] ?? "";
unset($_SESSION["international_message"], $_SESSION["international_error"]);

function programE($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>

<div class="app-layout">
    <?php include __DIR__ . "/../layouts/super_admin_sidebar.php"; ?>
    <main class="inventory-page">
        <section class="inventory-hero">
            <div>
                <span class="eyebrow">GLOBAL OPPORTUNITIES</span>
                <h2>Manage International Programmes</h2>
                <p>Create, edit and close international volunteer opportunities.</p>
            </div>
            <div class="hero-actions"><a class="secondary-btn" href="review_applications.php">Applications</a>
            <a class="primary-btn" href="program_form.php">
                <i class="fa-solid fa-plus"></i> Add Programme
            </a></div>
        </section>

        <?php if ($message): ?><div class="notice"><?= programE($message) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="notice error"><?= programE($error) ?></div><?php endif; ?>

        <section class="inventory-table-card">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Programme</th><th>Country</th><th>Deadline</th><th>Eligibility</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($programs as $program): ?>
                            <tr>
                                <td><strong><?= programE($program["title"]) ?></strong><small><?= programE($program["category"]) ?></small></td>
                                <td><?= programE($program["country"]) ?></td>
                                <td><?= programE($program["application_deadline"]) ?></td>
                                <td><?= programE($program["minimum_tier"]) ?> / <?= (int) $program["minimum_points"] ?> points</td>
                                <td><span class="status-pill <?= $program["status"] === "Closed" ? "expired" : ($program["application_deadline"] < date("Y-m-d") ? "low-stock" : "in-stock") ?>">
                                    <?= $program["status"] === "Closed" ? "Closed" : ($program["application_deadline"] < date("Y-m-d") ? "Deadline passed" : "Open") ?>
                                </span></td>
                                <td><div class="row-actions">
                                    <a href="program_form.php?id=<?= (int) $program["program_id"] ?>" title="Edit programme"><i class="fa-solid fa-pen"></i></a>
                                    <?php if ($program["status"] === "Open"): ?>
                                        <form method="post" action="../../controllers/InternationalProgramController.php" onsubmit="return confirm('Close this programme?');">
                                            <input type="hidden" name="csrf_token" value="<?= programE(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="close">
                                            <input type="hidden" name="program_id" value="<?= (int) $program["program_id"] ?>">
                                            <button type="submit" title="Close programme"><i class="fa-solid fa-lock"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$programs): ?><tr><td colspan="6" class="empty">No programmes added yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

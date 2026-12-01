<?php

$pageTitle = "Upload Application | ResQ Lanka";
$pageCSS = "../../css/inventory.css";
$activePage = "international";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/csrf.php";
require_once __DIR__ . "/../../models/InternationalProgram.php";

requireRole("registered_user");
$model = new InternationalProgram();
$id = (int) ($_GET["id"] ?? 0);
$program = $model->find($id);
$userId = (int) $_SESSION["user_id"];
$applied = array_column($model->applications($userId), "status", "program_id");

if (!$program || isset($applied[$id]) || $model->eligibility($program, $model->volunteerDetails($userId))) {
    http_response_code(403);
    exit("You cannot apply for this programme.");
}

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>
<div class="app-layout">
    <?php include __DIR__ . "/../layouts/sidebar.php"; ?>
    <main class="inventory-page">
        <section class="form-card">
            <div class="form-heading">
                <div>
                    <span class="eyebrow">INTERNATIONAL VOLUNTEERING</span>
                    <h2>Upload Application</h2>
                    <p><?= htmlspecialchars($program["title"], ENT_QUOTES, "UTF-8") ?></p>
                </div>
                <a class="secondary-btn" href="international_programs.php">Back</a>
            </div>
            <form class="inventory-form" method="post" enctype="multipart/form-data" action="../../controllers/InternationalApplicationController.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, "UTF-8") ?>">
                <input type="hidden" name="action" value="submit">
                <input type="hidden" name="program_id" value="<?= $id ?>">
                <label>Completed Application (PDF, maximum 5 MB)
                    <input type="file" name="application_file" accept=".pdf,application/pdf" required>
                </label>
                <div class="form-actions">
                    <button class="primary-btn" type="submit">Submit Application</button>
                    <a class="secondary-btn" href="international_programs.php">Cancel</a>
                </div>
            </form>
        </section>
    </main>
</div>
<?php include __DIR__ . "/../layouts/footer.php"; ?>

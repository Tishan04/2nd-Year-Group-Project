<?php

$pageTitle = "International Programme | ResQ Lanka";
$pageCSS = "../../css/inventory.css";
$activePage = "international";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/csrf.php";
require_once __DIR__ . "/../../models/InternationalProgram.php";

requireRole("super_admin");

$id = (int) ($_GET["id"] ?? 0);
$model = new InternationalProgram();
$program = $id > 0 ? $model->find($id) : [];
if ($program === null) {
    http_response_code(404);
    exit("Programme not found.");
}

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
        <section class="form-card">
            <div class="form-heading">
                <div>
                    <span class="eyebrow">GLOBAL OPPORTUNITIES</span>
                    <h2><?= $id > 0 ? "Edit Programme" : "Add Programme" ?></h2>
                    <p>Enter the international volunteer programme details.</p>
                </div>
                <a class="secondary-btn" href="manage_programs.php"><i class="fa-solid fa-arrow-left"></i> Back</a>
            </div>
            <form class="inventory-form" method="post" action="../../controllers/InternationalProgramController.php">
                <input type="hidden" name="csrf_token" value="<?= programE(csrfToken()) ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="program_id" value="<?= $id ?>">
                <label>Programme Title
                    <input name="title" maxlength="150" required value="<?= programE($program["title"] ?? "") ?>">
                </label>
                <div class="form-grid">
                    <label>Country
                        <input name="country" maxlength="100" required value="<?= programE($program["country"] ?? "") ?>">
                    </label>
                    <label>Location
                        <input name="location" maxlength="150" required value="<?= programE($program["location"] ?? "") ?>">
                    </label>
                </div>
                <div class="form-grid">
                    <label>Category
                        <input name="category" maxlength="100" required value="<?= programE($program["category"] ?? "") ?>">
                    </label>
                    <label>Duration
                        <input name="duration" maxlength="50" required placeholder="6 Weeks" value="<?= programE($program["duration"] ?? "") ?>">
                    </label>
                </div>
                <label>Description
                    <textarea name="description" rows="5" maxlength="10000" required><?= programE($program["description"] ?? "") ?></textarea>
                </label>
                <label>Application Deadline
                    <input type="date" name="application_deadline" <?= $id === 0 ? 'min="' . date("Y-m-d") . '"' : "" ?> required value="<?= programE($program["application_deadline"] ?? "") ?>">
                </label>
                <div class="form-grid">
                    <label>Minimum Points
                        <input type="number" name="minimum_points" min="0" max="2147483647" step="1" required value="<?= programE($program["minimum_points"] ?? 0) ?>">
                    </label>
                    <label>Minimum Tier
                        <select name="minimum_tier" required>
                            <?php foreach (["Bronze", "Silver", "Gold", "Platinum"] as $tier): ?>
                                <option <?= ($program["minimum_tier"] ?? "Bronze") === $tier ? "selected" : "" ?>><?= $tier ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <div class="form-actions">
                    <button class="primary-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save Programme</button>
                    <a class="secondary-btn" href="manage_programs.php">Cancel</a>
                </div>
            </form>
        </section>
    </main>
</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

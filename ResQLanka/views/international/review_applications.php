<?php

$pageTitle = "Review Applications | ResQ Lanka";
$pageCSS = "../../css/inventory.css";
$activePage = "international";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/csrf.php";
require_once __DIR__ . "/../../models/InternationalApplication.php";

requireRole("super_admin");
$model = new InternationalApplication();
$applications = $model->reviewList();
$message = $_SESSION["application_message"] ?? "";
unset($_SESSION["application_message"]);

function appE($value): string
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
                <span class="eyebrow">INTERNATIONAL VOLUNTEERING</span>
                <h2>Review Applications</h2>
                <p>View submitted forms and update application status.</p>
            </div>
            <a class="secondary-btn" href="manage_programs.php">Back</a>
        </section>
        <?php if ($message): ?><div class="notice"><?= appE($message) ?></div><?php endif; ?>
        <section class="inventory-table-card">
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Volunteer</th><th>Programme</th><th>Submitted</th><th>Form</th><th>Status</th><th>Review</th></tr></thead>
                    <tbody>
                        <?php foreach ($applications as $app): ?>
                            <tr>
                                <td><strong><?= appE($app["first_name"] . " " . $app["last_name"]) ?></strong><small><?= appE($app["email"]) ?></small></td>
                                <td><?= appE($app["title"]) ?></td>
                                <td><?= appE($app["submitted_at"]) ?></td>
                                <td><a class="secondary-btn" href="view_application.php?id=<?= (int) $app["application_id"] ?>">Download</a></td>
                                <td><span class="status-pill"><?= appE($app["status"]) ?></span></td>
                                <td>
                                    <?php if (in_array($app["status"], ["Submitted", "Pending"], true)): ?>
                                        <form class="inventory-form" method="post" action="../../controllers/InternationalApplicationController.php">
                                            <input type="hidden" name="csrf_token" value="<?= appE(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="review">
                                            <input type="hidden" name="application_id" value="<?= (int) $app["application_id"] ?>">
                                            <select name="status" aria-label="Application status">
                                                <option>Pending</option><option>Accepted</option><option>Rejected</option>
                                            </select>
                                            <textarea name="review_notes" maxlength="2000" placeholder="Review notes" aria-label="Review notes"><?= appE($app["review_notes"]) ?></textarea>
                                            <button class="primary-btn" type="submit">Save</button>
                                        </form>
                                    <?php else: ?>
                                        <?= appE($app["review_notes"]) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$applications): ?><tr><td colspan="6" class="empty">No applications submitted yet.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
<?php include __DIR__ . "/../layouts/footer.php"; ?>

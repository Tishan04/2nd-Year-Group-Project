
<?php

$pageTitle = "Points History | ResQ Lanka";
$pageCSS = "../../css/points_history.css";
$activePage = "";

require_once __DIR__ . "/../../config/session.php";
requireRole("registered_user");

require_once __DIR__ . "/../../models/VolunteerApplication.php";

$userId = (int) $_SESSION["user_id"];

$applicationModel = new VolunteerApplication();
$pointsHistory = $applicationModel->getPointsHistoryForVolunteer($userId);

function escapeValue($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";

?>

<div class="app-layout">

    <?php include __DIR__ . "/../layouts/sidebar.php"; ?>

    <main class="dashboard-content points-history-content">

        <section class="points-history-heading">
            <span class="section-label">VOLUNTEER REWARDS</span>

            <h2>
                <i class="fa-solid fa-clock-rotate-left"></i>
                Points History
            </h2>

            <p>
                View the points you have earned from completed assignments.
            </p>
        </section>

        <section class="points-history-panel">

            <div class="points-history-panel-heading">
                <h3>Earned Points</h3>

                <span>
                    <?= count($pointsHistory) ?> record(s)
                </span>
            </div>

            <?php if (empty($pointsHistory)): ?>

                <div class="points-empty-state">
                    <i class="fa-solid fa-star"></i>

                    <h3>No Points History Yet</h3>

                    <p>
                        Points earned from completed assignments
                        will appear here.
                    </p>
                </div>

            <?php else: ?>

                <div class="points-table-wrapper">

                    <table class="points-history-table">

                        <thead>
                            <tr>
                                <th>Assignment</th>
                                <th>Points Earned</th>
                                <th>Date Awarded</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($pointsHistory as $history): ?>

                                <tr>
                                    <td>
                                        <?= escapeValue($history["assignment_title"]) ?>
                                    </td>

                                    <td>
                                        <span class="points-earned">
                                            +<?= escapeValue($history["points_awarded"]) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= escapeValue(
                                            date(
                                                "d M Y",
                                                strtotime($history["awarded_at"])
                                            )
                                        ) ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

            <a href="../dashboard/user_dashboard.php"
               class="back-dashboard-link">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Dashboard
            </a>

        </section>

    </main>

</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

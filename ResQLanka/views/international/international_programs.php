<?php
$pageTitle = "International Volunteering | ResQ Lanka";
$pageCSS = "../../css/international_volunteering.css";
$activePage = "international";

require_once __DIR__ . "/../../config/session.php";
requireRole("registered_user");
require_once __DIR__ . "/../../models/InternationalProgram.php";

$model = new InternationalProgram();
$programs = $model->openPrograms();
$volunteer = $model->volunteerDetails((int) $_SESSION["user_id"]);
$applications = $model->applications((int) $_SESSION["user_id"]);
$applied = array_column($applications, "status", "program_id");
$message = $_SESSION["application_message"] ?? "";
unset($_SESSION["application_message"]);
$countries = array_unique(array_column($programs, "country"));
$categories = array_unique(array_column($programs, "category"));
sort($countries);
sort($categories);

$upcoming = 0;
foreach ($programs as $program) {
    if ($program["application_deadline"] <= date("Y-m-d", strtotime("+7 days"))) {
        $upcoming++;
    }
}

function programE($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>

<div class="app-layout">
    <?php include __DIR__ . "/../layouts/sidebar.php"; ?>

    <main class="international-content">
        <section class="international-panel">
            <div class="international-heading">
                <div>
                    <span class="section-label">GLOBAL OPPORTUNITIES</span>
                    <h2>International Volunteering</h2>
                    <p>Explore available volunteer opportunities abroad and submit your application.</p>
                    <?php if ($volunteer): ?>
                        <p>Your points: <strong><?= (int) $volunteer["points"] ?></strong> &nbsp; | &nbsp; Your tier: <strong><?= programE($volunteer["tier"]) ?></strong></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($message): ?><p class="program-empty"><?= programE($message) ?></p><?php endif; ?>
            <section class="international-stats">
                <article class="international-stat stat-blue">
                    <div class="international-stat-icon"><i class="fa-solid fa-earth-asia"></i></div>
                    <div><strong><?= count($programs) ?></strong><span>Open opportunities</span></div>
                </article>
                <article class="international-stat stat-green">
                    <div class="international-stat-icon"><i class="fa-solid fa-location-dot"></i></div>
                    <div><strong><?= count($countries) ?></strong><span>Countries available</span></div>
                </article>
                <article class="international-stat stat-orange">
                    <div class="international-stat-icon"><i class="fa-regular fa-clipboard"></i></div>
                    <div><strong><?= count($applications) ?></strong><span>Applications submitted</span></div>
                </article>
                <article class="international-stat stat-purple">
                    <div class="international-stat-icon"><i class="fa-regular fa-calendar-days"></i></div>
                    <div><strong><?= $upcoming ?></strong><span>Deadlines within 7 days</span></div>
                </article>
            </section>

            <section class="international-filters">
                <div class="opportunity-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" id="program-search" aria-label="Search opportunities" placeholder="Search opportunities">
                </div>

                <select id="country-filter" aria-label="Country filter">
                    <option value="">All Countries</option>
                    <?php foreach ($countries as $country): ?>
                        <option value="<?= programE($country) ?>"><?= programE($country) ?></option>
                    <?php endforeach; ?>
                </select>

                <select id="category-filter" aria-label="Program filter">
                    <option value="">All Programs</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= programE($category) ?>"><?= programE($category) ?></option>
                    <?php endforeach; ?>
                </select>

                <select id="program-sort" class="sort-select" aria-label="Sort opportunities">
                    <option value="deadline">Sort: Deadline</option>
                    <option value="country">Sort: Country</option>
                    <option value="points">Sort: Points</option>
                </select>
            </section>

            <div class="international-grid">
                <section class="opportunities-list" id="program-list">
                    <?php foreach ($programs as $program): ?>
                        <?php $reasons = $model->eligibility($program, $volunteer); ?>
                        <article class="opportunity-card opportunity-blue"
                            data-country="<?= programE($program["country"]) ?>"
                            data-category="<?= programE($program["category"]) ?>"
                            data-deadline="<?= programE($program["application_deadline"]) ?>"
                            data-points="<?= (int) $program["minimum_points"] ?>">
                            <div class="opportunity-icon blue-icon"><i class="fa-solid fa-earth-asia"></i></div>
                            <div class="opportunity-details">
                                <span class="open-badge">OPEN</span>
                                <h3><?= programE($program["title"]) ?></h3>
                                <div class="opportunity-meta">
                                    <span><i class="fa-solid fa-location-dot"></i> <?= programE($program["location"]) ?>, <?= programE($program["country"]) ?></span>
                                    <span><i class="fa-regular fa-clock"></i> <?= programE($program["duration"]) ?></span>
                                    <span><i class="fa-regular fa-calendar"></i> <?= date("j M Y", strtotime($program["application_deadline"])) ?></span>
                                    <span><i class="fa-solid fa-ranking-star"></i> <?= (int) $program["minimum_points"] ?> Points / <?= programE($program["minimum_tier"]) ?></span>
                                    <span><?= programE($program["category"]) ?></span>
                                </div>
                                <p><?= programE($program["description"]) ?></p>
                                <p class="eligibility-status <?= $reasons ? "not-eligible" : "eligible" ?>">
                                    <?= $reasons ? "Not eligible" : "Eligible" ?>
                                </p>
                                <?php foreach ($reasons as $reason): ?>
                                    <p><?= programE($reason) ?></p>
                                <?php endforeach; ?>
                            </div>
                            <div class="opportunity-actions">
                                <?php if (isset($applied[$program["program_id"]])): ?>
                                    <span class="secondary-action"><?= programE($applied[$program["program_id"]]) ?></span>
                                <?php elseif (!$reasons): ?>
                                    <a class="primary-action" href="download_form.php?id=<?= (int) $program["program_id"] ?>">Download Form</a>
                                    <a class="secondary-action" href="upload_form.php?id=<?= (int) $program["program_id"] ?>">Upload Form</a>
                                <?php else: ?>
                                    <button class="secondary-action" disabled>Not Eligible</button>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    <p class="program-empty" id="program-empty" <?= $programs ? "hidden" : "" ?>>No matching opportunities available.</p>
                </section>

                <aside class="international-side-column">
                    <section class="guide-card">
                        <div class="side-card-heading">
                            <div class="side-heading-icon"><i class="fa-regular fa-hourglass-half"></i></div>
                            <h3>Application Guide</h3>
                        </div>
                        <div class="guide-step"><span>1</span><p>Download the form</p></div>
                        <div class="guide-step"><span>2</span><p>Complete your details</p></div>
                        <div class="guide-step"><span>3</span><p>Upload the application</p></div>
                        <div class="guide-step"><span>4</span><p>Wait for confirmation</p></div>
                    </section>

                    <section class="status-card">
                        <div class="side-card-heading">
                            <div class="side-heading-icon status-heading-icon"><i class="fa-regular fa-circle-check"></i></div>
                            <h3>My Application Status</h3>
                        </div>
                        <?php foreach ($applications as $application): ?>
                            <div class="application-status <?= programE(strtolower($application["status"])) ?>-status">
                                <strong><?= programE($application["title"]) ?></strong>
                                <span>Status: <b><?= programE($application["status"]) ?></b></span>
                                <?php if ($application["review_notes"]): ?><span><?= programE($application["review_notes"]) ?></span><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$applications): ?>
                            <div class="application-status"><span>No applications submitted yet.</span></div>
                        <?php endif; ?>
                    </section>
                </aside>
            </div>
        </section>
    </main>
</div>

<script src="../../js/international_programs.js"></script>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

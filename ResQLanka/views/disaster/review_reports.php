<?php
$pageTitle = "Review Disaster Reports | ResQ Lanka";
$pageCSS = "../../css/review_reports.css";
$activePage = "disaster_reports";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/csrf.php";

requireRole(["district_admin", "super_admin"]);

$role = $_SESSION["role"] ?? null;
$isSuperAdmin = $role === "super_admin";
$userId = $_SESSION["user_id"] ?? null;

if (!$userId || !in_array($role, ["district_admin", "super_admin"], true)) {
    header("Location: ../auth/login.php");
    exit;
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$db = new Database();
$conn = $db->connect();
$districts = require __DIR__ . "/../../config/districts.php";

$adminDistrict = $_SESSION["district"] ?? null;
if ($role === "district_admin" && !$adminDistrict) {
    $uStmt = $conn->prepare("SELECT district FROM users WHERE user_id = ?");
    $uStmt->execute([$userId]);
    $adminDistrict = $uStmt->fetchColumn();
    $_SESSION["district"] = $adminDistrict;
}

$statusFilter = $_GET["status"] ?? "Pending";
$severityFilter = $_GET["severity"] ?? "All";
$searchQuery = trim($_GET["search"] ?? "");
$districtFilter = ($role === "super_admin") ? ($_GET["district"] ?? "All") : $adminDistrict;

$sql = "
    SELECT 
        r.*,
        CONCAT(submitter.first_name, ' ', submitter.last_name) AS submitter_name,
        CONCAT(reviewer.first_name, ' ', reviewer.last_name) AS reviewer_name
    FROM disaster_reports r
    LEFT JOIN users submitter ON r.user_id = submitter.user_id
    LEFT JOIN users reviewer ON r.reviewed_by = reviewer.user_id
    WHERE 1=1
";
$params = [];

if ($role === "district_admin") {
    $sql .= " AND r.district = ?";
    $params[] = $adminDistrict;
} elseif ($role === "super_admin" && $districtFilter !== "All") {
    $sql .= " AND r.district = ?";
    $params[] = $districtFilter;
}

if (in_array($statusFilter, ["Pending", "Accepted", "Rejected"], true)) {
    $sql .= " AND r.status = ?";
    $params[] = $statusFilter;
}

if (in_array($severityFilter, ["Low", "Medium", "High", "Critical"], true)) {
    $sql .= " AND r.severity = ?";
    $params[] = $severityFilter;
}

if ($searchQuery !== "") {
    $sql .= " AND (r.title LIKE ? OR r.description LIKE ? OR r.exact_location LIKE ?)";
    $term = "%" . $searchQuery . "%";
    array_push($params, $term, $term, $term);
}

$sql .= " ORDER BY FIELD(r.status, 'Pending', 'Accepted', 'Rejected'), r.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countSql = "SELECT status, COUNT(*) as total FROM disaster_reports" . ($role === "district_admin" ? " WHERE district = ?" : "") . " GROUP BY status";
$countStmt = $conn->prepare($countSql);
$countStmt->execute($role === "district_admin" ? [$adminDistrict] : []);
$counts = ["Pending" => 0, "Accepted" => 0, "Rejected" => 0];
foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $counts[$row["status"]] = (int)$row["total"];
}

$flashSuccess = $_SESSION["flash_success"] ?? null;
$flashError = $_SESSION["flash_error"] ?? null;
unset($_SESSION["flash_success"], $_SESSION["flash_error"]);

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>

<div class="app-layout">
    <?php
        if ($isSuperAdmin) {
            include __DIR__ . "/../layouts/super_admin_sidebar.php";
        } else {
            include __DIR__ . "/../layouts/district_admin_sidebar.php";
        }
    ?>

    <main class="assignments-content">
    
        <section class="review-header-banner">
            <div>
                <div class="role-pill">
                    <i class="fa-solid fa-shield-halved"></i>
                    <?= $role === "super_admin" ? "Super Admin — National Oversight" : escape($adminDistrict) . " District Admin" ?>
                </div>
                <h2>Citizen Disaster Reports</h2>
                <p>
                    <?= $role === "super_admin"
                        ? "Monitor, verify, and escalate citizen disaster reports across all 25 districts."
                        : "Verify incoming disaster reports routed to " . escape($adminDistrict) . " District and publish verified emergencies." ?>
                </p>
            </div>
            <?php if ($isSuperAdmin): ?>
                <a href="../dashboard/district_dashboard.php" class="btn-new-report">
            <?php else: ?>
                <a href="../dashboard/super_dashboard.php" class="btn-new-report">
            <?php endif; ?>
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </section>

        <?php if ($flashSuccess): ?>
            <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= escape($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError): ?>
            <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= escape($flashError) ?></div>
        <?php endif; ?>

        <!-- KPI Stat Strip -->
        <section class="review-stats-grid">
            <div class="r-stat-card stat-pending">
                <div class="r-stat-icon"><i class="fa-solid fa-hourglass-half"></i></div>
                <div>
                    <strong><?= $counts["Pending"] ?></strong>
                    <span>Pending Review</span>
                </div>
            </div>
            <div class="r-stat-card stat-accepted">
                <div class="r-stat-icon"><i class="fa-solid fa-circle-check"></i></div>
                <div>
                    <strong><?= $counts["Accepted"] ?></strong>
                    <span>Verified &amp; Accepted</span>
                </div>
            </div>
            <div class="r-stat-card stat-rejected">
                <div class="r-stat-icon"><i class="fa-solid fa-circle-xmark"></i></div>
                <div>
                    <strong><?= $counts["Rejected"] ?></strong>
                    <span>Rejected / Duplicate</span>
                </div>
            </div>
            <div class="r-stat-card stat-total">
                <div class="r-stat-icon"><i class="fa-solid fa-box-archive"></i></div>
                <div>
                    <strong><?= array_sum($counts) ?></strong>
                    <span>Historical Total</span>
                </div>
            </div>
        </section>

        <!-- Filter & Status Bar -->
        <section class="review-filter-bar">
            <div class="status-tabs">
                <?php foreach (["Pending", "Accepted", "Rejected", "All"] as $tab): ?>
                    <a href="?status=<?= $tab ?>&severity=<?= escape($severityFilter) ?>&district=<?= escape($districtFilter) ?>&search=<?= urlencode($searchQuery) ?>"
                       class="status-tab <?= $statusFilter === $tab ? 'active' : '' ?>">
                        <?= $tab ?>
                        <?php if (isset($counts[$tab])): ?>
                            <span class="tab-count"><?= $counts[$tab] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="GET" class="filter-inputs">
                <input type="hidden" name="status" value="<?= escape($statusFilter) ?>">

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" name="search" value="<?= escape($searchQuery) ?>" placeholder="Search title, area...">
                </div>

                <select name="severity" onchange="this.form.submit()">
                    <option value="All">All Severities</option>
                    <?php foreach (["Critical", "High", "Medium", "Low"] as $sev): ?>
                        <option value="<?= $sev ?>" <?= $severityFilter === $sev ? "selected" : "" ?>><?= $sev ?></option>
                    <?php endforeach; ?>
                </select>

                <?php if ($role === "super_admin"): ?>
                    <select name="district" onchange="this.form.submit()">
                        <option value="All">All Districts</option>
                        <?php foreach ($districts as $dist): ?>
                            <option value="<?= escape($dist) ?>" <?= $districtFilter === $dist ? "selected" : "" ?>><?= escape($dist) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </form>
        </section>

        <!-- Reports Feed -->
        <section class="reports-feed">
            <?php if (empty($reports)): ?>
                <div class="empty-state-card">
                    <i class="fa-regular fa-folder-open"></i>
                    <h3>No disaster reports found</h3>
                    <p>There are no reports matching the current filter criteria.</p>
                </div>
            <?php else: ?>
                <?php foreach ($reports as $rep):
                    $sevClass = strtolower($rep["severity"]);
                    $statusClass = strtolower($rep["status"]);
                    $evidence = json_decode($rep["evidence_files"] ?? "[]", true) ?: [];
                ?>
                    <article class="report-review-card border-sev-<?= escape($sevClass) ?>">
                        <div class="card-top">
                            <div class="badges-group">
                                <span class="sev-badge sev-<?= escape($sevClass) ?>"><?= escape($rep["severity"]) ?></span>
                                <span class="type-pill"><i class="fa-solid fa-bolt"></i> <?= escape($rep["disaster_type"]) ?></span>
                                <span class="district-pill"><i class="fa-solid fa-map-pin"></i> <?= escape($rep["district"]) ?></span>
                                <span class="report-id-tag">#REP-<?= str_pad((string)$rep["report_id"], 4, "0", STR_PAD_LEFT) ?></span>
                            </div>
                            <span class="mod-status mod-<?= escape($statusClass) ?>">
                                <?= escape($rep["status"]) ?>
                            </span>
                        </div>

                        <h3 class="report-title"><?= escape($rep["title"]) ?></h3>

                        <div class="location-line">
                            <span><i class="fa-solid fa-location-dot"></i> <strong><?= escape($rep["ds_division"]) ?> DS</strong> — <?= escape($rep["exact_location"]) ?></span>
                            <?php if (!empty($rep["landmark"])): ?>
                                <span class="muted">• Near <?= escape($rep["landmark"]) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($rep["latitude"]) && !empty($rep["longitude"])): ?>
                                <a href="https://www.google.com/maps?q=<?= escape($rep["latitude"]) ?>,<?= escape($rep["longitude"]) ?>" target="_blank" class="gps-link">
                                    <i class="fa-solid fa-satellite-dish"></i> View GPS Coordinates
                                </a>
                            <?php endif; ?>
                        </div>

                        <p class="report-description"><?= nl2br(escape($rep["description"])) ?></p>

                        
                        <div class="meta-strip">
                            <div>
                                <small>INCIDENT TIME</small>
                                <strong><?= escape($rep["incident_date"]) ?> at <?= escape(substr($rep["incident_time"], 0, 5)) ?></strong>
                            </div>
                            <div>
                                <small>REPORTED BY</small>
                                <strong>
                                    <?= escape($rep["contact_name"] ?: ($rep["submitter_name"] ?: "Unregistered Citizen")) ?>
                                    <span class="user-type-tag"><?= $rep["user_id"] ? "Registered" : "Guest" ?></span>
                                </strong>
                            </div>
                            <div>
                                <small>CONTACT PHONE</small>
                                <strong><a href="tel:<?= escape($rep["contact_phone"]) ?>"><?= escape($rep["contact_phone"]) ?></a></strong>
                            </div>
                            <div>
                                <small>AFFECTED / NEEDS</small>
                                <strong>
                                    <?= $rep["affected_people"] !== null ? (int)$rep["affected_people"] . " people" : "Unknown" ?>
                                    <?= !empty($rep["immediate_needs"]) ? " • " . escape($rep["immediate_needs"]) : "" ?>
                                </strong>
                            </div>
                        </div>

                       
                        <?php if (!empty($evidence)): ?>
                            <div class="evidence-bar">
                                <span><i class="fa-solid fa-camera"></i> Evidence (<?= count($evidence) ?>):</span>
                                <?php foreach ($evidence as $idx => $filePath): ?>
                                    <a href="../../<?= escape($filePath) ?>" target="_blank" class="evidence-chip">
                                        Attachment <?= $idx + 1 ?> <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        
                        <?php if ($rep["status"] === "Pending"): ?>
                            <form action="../../controllers/DisasterReportController.php?action=review" method="POST" class="decision-form">
                                <input type="hidden" name="csrf_token" value="<?= escape($_SESSION["csrf_token"] ?? "") ?>">
                                <input type="hidden" name="report_id" value="<?= (int)$rep["report_id"] ?>">

                                <div class="decision-input-row">
                                    <input type="text" name="decision_reason" placeholder="Required: Enter verification notes, field check summary, or rejection reason..." required>
                                </div>

                                <div class="decision-controls-row">
                                    <label class="convert-checkbox">
                                        <input type="checkbox" name="convert_official" value="1" checked>
                                        <span>Convert &amp; publish as an <strong>Official Active Disaster</strong> on acceptance</span>
                                    </label>

                                    <div class="decision-buttons">
                                        <button type="submit" name="decision" value="Rejected" class="btn-reject">
                                            <i class="fa-solid fa-xmark"></i> Reject Report
                                        </button>
                                        <button type="submit" name="decision" value="Accepted" class="btn-accept">
                                            <i class="fa-solid fa-check"></i> Accept Report
                                        </button>
                                    </div>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="audit-trail-box audit-<?= escape($statusClass) ?>">
                                <div class="audit-header">
                                    <span>
                                        <i class="fa-solid fa-user-shield"></i>
                                        <strong><?= escape($rep["status"]) ?></strong> by
                                        <strong><?= escape($rep["reviewer_name"] ?? "Admin #" . $rep["reviewed_by"]) ?></strong>
                                        on <?= escape(date("M d, Y h:i A", strtotime($rep["reviewed_at"]))) ?>
                                    </span>
                                    <?php if (!empty($rep["converted_disaster_id"])): ?>
                                        <a href="active_disasters.php" class="official-badge">
                                            <i class="fa-solid fa-tower-broadcast"></i> Official Disaster #<?= (int)$rep["converted_disaster_id"] ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <p class="audit-reason"><strong>Reason:</strong> <?= escape($rep["decision_reason"]) ?></p>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </main>
</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>
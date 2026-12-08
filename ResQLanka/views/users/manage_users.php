<?php
require_once __DIR__ . "/../../config/session.php";
requireRole(["district_admin"]);

require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../models/VolunteerApplication.php";

$pageTitle = "Manage Volunteers | ResQ Lanka";
$pageCSS = "../../css/manage_volunteers.css";
$activePage = "volunteers";

// Always submit actions and return to the real Manage Users page.
// Use the current PHP page URL instead of a hardcoded project path.
$manageUsersUrl = $_SERVER["SCRIPT_NAME"];

$district = trim($_SESSION["district"] ?? "");
$adminId = (int)($_SESSION["user_id"] ?? 0);

$database = new Database();
$conn = $database->connect();
$applicationModel = new VolunteerApplication();

function escape($value): string
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["csrf_token"];

$message = "";
$messageType = "success";


if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $postedToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($csrfToken, $postedToken)) {

        $message = "Your session verification failed. Please refresh the page and try again.";
        $messageType = "error";

    } elseif ($district === "") {

        $message = "Your district could not be identified from your login session.";
        $messageType = "error";

    } else {

        $action = $_POST["action"] ?? "";

        $applicationId = filter_var(
            $_POST["application_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$applicationId || $applicationId < 1) {

            $message = "Invalid application selected.";
            $messageType = "error";

        } else {

            try {

                if ($action === "review_application") {

                    $decision = $_POST["decision"] ?? "";

                    if (!in_array($decision, ["approve", "reject"], true)) {
                        throw new RuntimeException("Invalid review decision.");
                    }

                    $newStatus = ($decision === "approve")
                        ? "Approved"
                        : "Rejected";

                    // Use the model to review the application.
                    $applicationModel->reviewApplication(
                        $applicationId,
                        $newStatus,
                        $district
                    );

                    $message = ($decision === "approve")
                        ? "Application approved successfully. The volunteer is now Assigned."
                        : "Application declined successfully.";

                } elseif ($action === "mark_completed") {

                    // Use the model to complete the application.
                    $applicationModel->markApplicationCompleted(
                        $applicationId,
                        $district
                    );

                    $message = "Assignment marked as completed successfully. The completed assignment count has increased.";

                } else {

                    throw new RuntimeException("Unknown action.");

                }
            } catch (PDOException $e) {

                error_log("Volunteer management database error: " . $e->getMessage());

                $message = "A database error occurred. Please try again.";
                $messageType = "error";

            } catch (RuntimeException $e) {

                $message = $e->getMessage();
                $messageType = "error";

            } catch (Throwable $e) {

                error_log("Volunteer management error: " . $e->getMessage());

                $message = "Unable to update the application. Please try again.";
                $messageType = "error";

            }
        }
    }
}


/* Keep POST requests from being repeated when the page is refreshed. */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $_SESSION["volunteer_page_message"] = $message;
    $_SESSION["volunteer_page_message_type"] = $messageType;
    header("Location: " . $manageUsersUrl);
    exit();
}

if (isset($_SESSION["volunteer_page_message"])) {
    $message = $_SESSION["volunteer_page_message"];
    $messageType = $_SESSION["volunteer_page_message_type"] ?? "success";
    unset($_SESSION["volunteer_page_message"], $_SESSION["volunteer_page_message_type"]);
}

$volunteers = [];
$recentApplications = [];
$approvedApplications = [];

$totalVolunteers = 0;
$availableCount = 0;
$assignedCount = 0;
$pendingApplicationCount = 0;
$loadError = "";

if ($district === "") {
    $loadError = "Your district is missing from your login session. Please sign in again or contact the system administrator.";
} else {
    try {
        
        $volunteerSql = "
            SELECT
                u.user_id,
                u.first_name,
                u.last_name,
                CONCAT(u.first_name, ' ', u.last_name) AS volunteer_name,
                u.email,
                u.phone,
                u.address,
                u.district,
                u.occupation,
                u.status AS account_status,

                COALESCE(
                    (
                        SELECT app1.skills_experience
                        FROM volunteer_application app1
                        WHERE app1.user_id = u.user_id
                        ORDER BY app1.applied_at DESC, app1.application_id DESC
                        LIMIT 1
                    ),
                    NULLIF(u.occupation, ''),
                    'Not provided'
                ) AS skills,

                COALESCE(
                    (
                        SELECT app2.availability
                        FROM volunteer_application app2
                        WHERE app2.user_id = u.user_id
                        ORDER BY app2.applied_at DESC, app2.application_id DESC
                        LIMIT 1
                    ),
                    'Not provided'
                ) AS availability,

                (
                    SELECT COUNT(*)
                    FROM volunteer_application completed_app
                    WHERE completed_app.user_id = u.user_id
                      AND completed_app.status = 'Completed'
                ) AS completed_assignments,

                (
                    SELECT COUNT(*)
                    FROM volunteer_application pending_app
                    WHERE pending_app.user_id = u.user_id
                      AND pending_app.status = 'Pending'
                ) AS pending_count,

                (
                    SELECT COUNT(*)
                    FROM volunteer_application active_app
                    WHERE active_app.user_id = u.user_id
                      AND active_app.status IN ('Approved', 'In Progress')
                ) AS active_count

            FROM users u
            WHERE u.role = 'registered_user'
              AND u.status = 'active'
              AND LOWER(TRIM(u.district)) = LOWER(TRIM(:district))
            ORDER BY u.first_name ASC, u.last_name ASC
        ";

        $volunteerStmt = $conn->prepare($volunteerSql);
        $volunteerStmt->execute([":district" => $district]);
        $volunteers = $volunteerStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($volunteers as &$volunteer) {
            $pending = (int)$volunteer["pending_count"];
            $active = (int)$volunteer["active_count"];

            $pendingApplicationCount += $pending;

            if ($active > 0) {
                $volunteer["volunteer_status"] = "Assigned";
                $volunteer["status_class"] = "assigned-status";
                $assignedCount++;
            } elseif ($pending > 0) {
                $volunteer["volunteer_status"] = "Pending Review";
                $volunteer["status_class"] = "pending-status";
            } else {
                $volunteer["volunteer_status"] = "Available";
                $volunteer["status_class"] = "available-status";
                $availableCount++;
            }
        }
        unset($volunteer);

        $totalVolunteers = count($volunteers);

        
        $applicationsSql = "
            SELECT
                app.application_id,
                app.user_id,
                app.assignment_id,
                app.contact_number,
                app.availability,
                app.can_travel,
                app.comfortable_with_fuel,
                app.skills_experience,
                app.additional_note,
                app.agreed_to_terms,
                app.status AS application_status,
                app.applied_at,

                u.first_name,
                u.last_name,
                u.email,
                u.phone AS user_phone,
                u.address,
                u.district,

                d.title AS disaster_name,
                va.title AS assignment_title,
                va.assignment_category,
                va.description AS assignment_description,
                va.location AS assignment_location,
                va.start_date,
                va.end_date,
                va.severity,
                va.volunteer_requirements,
                va.additional_info

            FROM volunteer_application app
            INNER JOIN users u
                ON app.user_id = u.user_id
            INNER JOIN volunteer_assignment va
                ON app.assignment_id = va.assignment_id
            INNER JOIN disaster d
                ON d.disaster_id = va.disaster_id    
            WHERE LOWER(TRIM(d.district)) = LOWER(TRIM(:district))
              AND u.role = 'registered_user'
            ORDER BY app.applied_at DESC, app.application_id DESC
        ";

        $applicationsStmt = $conn->prepare($applicationsSql);
        $applicationsStmt->execute([":district" => $district]);
        // The first table displays every application in this district.
        $recentApplications = $applicationsStmt->fetchAll(PDO::FETCH_ASSOC);

        // The second table displays only approved applications and those
        // that have subsequently been marked as completed.
        $approvedApplications = [];
        foreach ($recentApplications as $application) {
            if (in_array($application["application_status"], ["Approved", "Completed"], true)) {
                $approvedApplications[] = $application;
            }
        }

    } catch (PDOException $e) {
        $loadError = "Database error: " . $e->getMessage();
    }
}

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>

<div class="app-layout">

    <?php include __DIR__ . "/../layouts/district_admin_sidebar.php"; ?>

    <main class="main-content">

        <section class="page-heading">
            <div>
                <h2>Manage Volunteers</h2>
                <p>View and manage volunteers in your district</p>
            </div>

            <div class="district-badge">
                <i class="fa-solid fa-location-dot"></i>
                District <?= escape($district !== "" ? $district : "Not set") ?>
            </div>
        </section>

        <?php if ($message !== ""): ?>
            <div class="message <?= $messageType === "error" ? "error-message" : "success-message" ?>">
                <i class="fa-solid <?= $messageType === "error" ? "fa-circle-exclamation" : "fa-circle-check" ?>"></i>
                <span><?= escape($message) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($loadError !== ""): ?>
            <div class="message error-message">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?= escape($loadError) ?></span>
            </div>
        <?php endif; ?>

        <section class="stats-grid">

            <article class="stat-card blue">
                <div class="stat-icon"><i class="fa-solid fa-globe"></i></div>
                <div class="stat-info">
                    <span class="stat-number"><?= escape($totalVolunteers) ?></span>
                    <span class="stat-label">Total Volunteers</span>
                </div>
            </article>

            <article class="stat-card green">
                <div class="stat-icon"><i class="fa-regular fa-circle-check"></i></div>
                <div class="stat-info">
                    <span class="stat-number"><?= escape($availableCount) ?></span>
                    <span class="stat-label">Available Volunteers</span>
                </div>
            </article>

            <article class="stat-card orange">
                <div class="stat-icon"><i class="fa-regular fa-clipboard"></i></div>
                <div class="stat-info">
                    <span class="stat-number"><?= escape($assignedCount) ?></span>
                    <span class="stat-label">Assigned to Tasks</span>
                </div>
            </article>

            <article class="stat-card red">
                <div class="stat-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <div class="stat-info">
                    <span class="stat-number"><?= escape($pendingApplicationCount) ?></span>
                    <span class="stat-label">Pending Applications</span>
                </div>
            </article>

        </section>

        <section class="filter-section">
            <button type="button" class="filter-button active" data-filter="all">
                <span></span>All Volunteers
            </button>
            <button type="button" class="filter-button available" data-filter="available">
                <span></span>Available
            </button>
            <button type="button" class="filter-button assigned" data-filter="assigned">
                <span></span>Assigned
            </button>
            <button type="button" class="filter-button pending" data-filter="pending">
                <span></span>Pending
            </button>
        </section>

        <section class="directory-card">

            <div class="section-title">
                <h3>Volunteer Directory <span>(<?= escape($totalVolunteers) ?>)</span></h3>
            </div>

            <div class="table-wrapper">
                <table class="volunteer-table">
                    <thead>
                        <tr>
                            <th>Volunteer Name</th>
                            <th>Location</th>
                            <th>Skills / Occupation</th>
                            <th>Availability</th>
                            <th>Status</th>
                            <th>Completed Assignments</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (!empty($volunteers)): ?>
                        <?php foreach ($volunteers as $volunteer): ?>
                            <?php
                            $filterStatus = "available";
                            if ($volunteer["volunteer_status"] === "Assigned") {
                                $filterStatus = "assigned";
                            } elseif ($volunteer["volunteer_status"] === "Pending Review") {
                                $filterStatus = "pending";
                            }
                            ?>
                            <tr data-volunteer-status="<?= escape($filterStatus) ?>">
                                <td>
                                    <strong><?= escape($volunteer["volunteer_name"]) ?></strong>
                                    <small><?= escape($volunteer["email"]) ?></small>
                                </td>

                                <td>
                                    <span class="location">
                                        <i class="fa-solid fa-location-dot"></i>
                                        <?= escape($volunteer["address"] ?: $volunteer["district"]) ?>
                                    </span>
                                </td>

                                <td class="skills-cell"><?= escape($volunteer["skills"]) ?></td>
                                <td><?= escape($volunteer["availability"]) ?></td>

                                <td>
                                    <span class="status <?= escape($volunteer["status_class"]) ?>">
                                        <span></span><?= escape($volunteer["volunteer_status"]) ?>
                                    </span>
                                </td>

                                <td class="completed-count">
                                    <?= escape((int)$volunteer["completed_assignments"]) ?>
                                </td>

                                <td>
                                    <div class="action-buttons">
                                        <button
                                            type="button"
                                            class="view-button"
                                            data-volunteer="<?= escape(json_encode($volunteer, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>"
                                            onclick="openVolunteerDetails(this)"
                                        >
                                            View Details
                                        </button>


                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-state">
                                No active registered users were found in <?= escape($district) ?>.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="applications-card">
            <div class="section-title">
                <h3>Recent Volunteer Applications</h3>
            </div>

            <div class="application-search">
                <label for="disasterApplicationSearch">Search by Disaster Name</label>
                <input
                    type="search"
                    id="disasterApplicationSearch"
                    class="application-search-input"
                    placeholder="Enter a disaster name..."
                    autocomplete="off"
                >
            </div>

            <div class="applications-table-wrapper">
                <table class="applications-table" id="allApplicationsTable">
                    <thead>
                        <tr>
                            <th>Applicant Name</th>
                            <th>Location</th>
                            <th>Submitted</th>
                            <th>Preferred Role</th>
                            <th>Disaster Name</th>
                            <th>Assignment Name</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (!empty($recentApplications)): ?>
                        <?php foreach ($recentApplications as $application): ?>
                            <?php
                                $appStatus = $application["application_status"];
                                $appStatusClass = "application-" . strtolower(str_replace(" ", "-", $appStatus));
                                $disasterSearchValue = strtolower(trim($application["disaster_name"] ?? ""));
                            ?>
                            <tr
                                class="application-row"
                                data-disaster-name="<?= escape($disasterSearchValue) ?>"
                            >
                                <td>
                                    <strong><?= escape(trim($application["first_name"] . " " . $application["last_name"])) ?></strong>
                                </td>
                                <td>
                                    <span class="location">
                                        <i class="fa-solid fa-location-dot"></i>
                                        <?= escape($application["address"] ?: $application["district"]) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="submitted">
                                        <i class="fa-regular fa-clock"></i>
                                        <?= escape(date("M j, Y g:i A", strtotime($application["applied_at"]))) ?>
                                    </span>
                                </td>
                                <td><?= escape($application["assignment_category"]) ?></td>
                                <td><?= escape($application["disaster_name"]) ?></td>
                                <td><?= escape($application["assignment_title"]) ?></td>
                                <td>
                                    <span class="application-status <?= escape($appStatusClass) ?>">
                                        <?= escape($appStatus) ?>
                                    </span>
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="review-button"
                                        data-application="<?= escape(json_encode($application, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>"
                                        onclick="openApplicationReview(this)"
                                    >
                                        <?= $appStatus === "Pending" ? "Review" : "View" ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="noDisasterSearchResults" class="empty-state" hidden>
                            <td colspan="8">No applications match that disaster name.</td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="empty-state">There are no volunteer applications in this district yet.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="applications-card approved-applications-card">
            <div class="section-title">
                <h3>Approved Volunteer Applications</h3>
            </div>

            <div class="application-search">
                <label for="approvedVolunteerSearch">Search by Volunteer Name</label>
                <input
                    type="search"
                    id="approvedVolunteerSearch"
                    class="application-search-input"
                    placeholder="Enter a volunteer name..."
                    autocomplete="off"
                >
            </div>

            <div class="applications-table-wrapper">
                <table class="applications-table" id="approvedApplicationsTable">
                    <thead>
                        <tr>
                            <th>Applicant Name</th>
                            <th>Location</th>
                            <th>Submitted</th>
                            <th>Preferred Role</th>
                            <th>Disaster Name</th>
                            <th>Assignment Name</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (!empty($approvedApplications)): ?>
                        <?php foreach ($approvedApplications as $application): ?>
                            <?php
                                $appStatus = $application["application_status"];
                                $appStatusClass = "application-" . strtolower(str_replace(" ", "-", $appStatus));
                                $volunteerSearchValue = strtolower(trim($application["first_name"] . " " . $application["last_name"]));
                            ?>
                            <tr
                                class="approved-application-row"
                                data-volunteer-name="<?= escape($volunteerSearchValue) ?>"
                            >
                                <td>
                                    <strong><?= escape(trim($application["first_name"] . " " . $application["last_name"])) ?></strong>
                                </td>
                                <td>
                                    <span class="location">
                                        <i class="fa-solid fa-location-dot"></i>
                                        <?= escape($application["address"] ?: $application["district"]) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="submitted">
                                        <i class="fa-regular fa-clock"></i>
                                        <?= escape(date("M j, Y g:i A", strtotime($application["applied_at"]))) ?>
                                    </span>
                                </td>
                                <td><?= escape($application["assignment_category"]) ?></td>
                                <td><?= escape($application["disaster_name"]) ?></td>
                                <td><?= escape($application["assignment_title"]) ?></td>
                                <td>
                                    <span class="application-status <?= escape($appStatusClass) ?>">
                                        <?= escape($appStatus) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($appStatus === "Approved"): ?>
                                        <form
                                            method="POST"
                                            action="<?= escape($manageUsersUrl) ?>"
                                            class="inline-form"
                                            onsubmit="return confirm('Mark this specific application as completed?');"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                                            <input type="hidden" name="action" value="mark_completed">
                                            <input type="hidden" name="application_id" value="<?= escape($application["application_id"]) ?>">
                                            <button type="submit" class="complete-button">
                                                <i class="fa-regular fa-circle-check"></i>
                                                Mark as Completed
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="application-status application-completed">
                                            <i class="fa-solid fa-circle-check"></i>
                                            Completed
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="noVolunteerSearchResults" class="empty-state" hidden>
                            <td colspan="8">No approved applications match that volunteer name.</td>
                        </tr>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="empty-state">There are no approved or completed applications in this district yet.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    </main>
</div>

<!-- Volunteer details modal -->
<div class="modal-overlay" id="volunteerModal" onclick="closeModalOnBackdrop(event, 'volunteerModal')">
    <section class="management-modal" role="dialog" aria-modal="true" aria-labelledby="volunteerModalTitle">
        <div class="modal-header">
            <div>
                <span>VOLUNTEER INFORMATION</span>
                <h3 id="volunteerModalTitle">Volunteer Details</h3>
            </div>
            <button type="button" class="modal-close" onclick="closeModal('volunteerModal')" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <div class="details-grid">
                <div><span>Full Name</span><strong id="detailName">-</strong></div>
                <div><span>Email</span><strong id="detailEmail">-</strong></div>
                <div><span>Contact Number</span><strong id="detailPhone">-</strong></div>
                <div><span>District</span><strong id="detailDistrict">-</strong></div>
                <div><span>Address</span><strong id="detailAddress">-</strong></div>
                <div><span>Occupation / Skills</span><strong id="detailSkills">-</strong></div>
                <div><span>Availability</span><strong id="detailAvailability">-</strong></div>
                <div><span>Volunteer Status</span><strong id="detailStatus">-</strong></div>
                <div><span>Completed Assignments</span><strong id="detailCompleted">0</strong></div>
            </div>
        </div>
    </section>
</div>

<!-- Application review modal -->
<div class="modal-overlay" id="applicationModal" onclick="closeModalOnBackdrop(event, 'applicationModal')">
    <section class="management-modal application-modal" role="dialog" aria-modal="true" aria-labelledby="applicationModalTitle">
        <div class="modal-header">
            <div>
                <span>VOLUNTEER APPLICATION</span>
                <h3 id="applicationModalTitle">Application Details</h3>
            </div>
            <button type="button" class="modal-close" onclick="closeModal('applicationModal')" aria-label="Close">&times;</button>
        </div>

        <div class="modal-body">
            <div class="details-grid">
                <div><span>Applicant</span><strong id="applicantName">-</strong></div>
                <div><span>Contact Number</span><strong id="applicantPhone">-</strong></div>
                <div><span>Email</span><strong id="applicantEmail">-</strong></div>
                <div><span>Location</span><strong id="applicantLocation">-</strong></div>
                <div><span>Assignment</span><strong id="appAssignment">-</strong></div>
                <div><span>Preferred Role</span><strong id="appRole">-</strong></div>
                <div><span>Availability</span><strong id="appAvailability">-</strong></div>
                <div><span>Can Travel?</span><strong id="appTravel">-</strong><span id="appTravelSuitability" class="travel-match-badge"></span></div>
                <div><span>Comfortable with Fuel?</span><strong id="appFuel">-</strong></div>
                <div><span>Application Date</span><strong id="appDate">-</strong></div>
                <div class="full-width"><span>Skills and Experience</span><p id="appSkills">-</p></div>
                <div class="full-width"><span>Additional Note</span><p id="appNote">-</p></div>
                <div class="full-width"><span>Assignment Location</span><p id="appAssignmentLocation">-</p></div>
                <div class="full-width"><span>Assignment Description</span><p id="appDescription">-</p></div>
                <div class="full-width"><span>Volunteer Requirements</span><p id="appRequirements">-</p></div>
            </div>

            <div class="review-actions" id="reviewActions">
                <form method="POST" action="<?= escape($manageUsersUrl) ?>" class="review-decision-form" onsubmit="return confirm('Approve this volunteer application?');">
                    <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="review_application">
                    <input type="hidden" name="application_id" id="reviewApplicationId" value="">
                    <input type="hidden" name="decision" value="approve">
                    <button type="submit" class="approve-button">
                        <i class="fa-solid fa-check"></i> Approve Application
                    </button>
                </form>

                <form method="POST" action="<?= escape($manageUsersUrl) ?>" class="review-decision-form" onsubmit="return confirm('Decline this volunteer application?');">
                    <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="review_application">
                    <input type="hidden" name="application_id" id="declineApplicationId" value="">
                    <input type="hidden" name="decision" value="reject">
                    <button type="submit" class="decline-button">
                        <i class="fa-solid fa-xmark"></i> Decline Application
                    </button>
                </form>
            </div>

            <p class="already-reviewed" id="alreadyReviewed" hidden>
                This application has already been reviewed. No further decision is available.
            </p>
        </div>
    </section>
</div>

<script>
function setText(id, value) {
    document.getElementById(id).textContent =
        value === null || value === undefined || value === "" ? "-" : value;
}

function openVolunteerDetails(button) {
    const volunteer = JSON.parse(button.dataset.volunteer);

    setText("volunteerModalTitle", volunteer.volunteer_name);
    setText("detailName", volunteer.volunteer_name);
    setText("detailEmail", volunteer.email);
    setText("detailPhone", volunteer.phone);
    setText("detailDistrict", volunteer.district);
    setText("detailAddress", volunteer.address);
    setText("detailSkills", volunteer.skills);
    setText("detailAvailability", volunteer.availability);
    setText("detailStatus", volunteer.volunteer_status);
    setText("detailCompleted", volunteer.completed_assignments);

    document.getElementById("volunteerModal").classList.add("show");
}

function openApplicationReview(button) {
    const app = JSON.parse(button.dataset.application);
    const fullName = [app.first_name, app.last_name].filter(Boolean).join(" ");

    setText("applicationModalTitle", "Application from " + fullName);
    setText("applicantName", fullName);
    setText("applicantPhone", app.contact_number || app.user_phone);
    setText("applicantEmail", app.email);
    setText("applicantLocation", app.address || app.district);
    setText("appAssignment", app.assignment_title);
    setText("appRole", app.assignment_category);
    setText("appAvailability", app.availability);
    setText("appTravel", app.can_travel);
    const requirements = String(app.volunteer_requirements || "")
      .split(",")
      .map(item => item.trim());
    const travelRequired = requirements.includes(
    "Able to travel to location"
    );
    const travelAnswer = String(app.can_travel || "")
      .trim()
      .toLowerCase();
    const travelResult = document.getElementById("appTravelSuitability");
    if (!travelRequired) {
      travelResult.textContent = "Not Required";
      travelResult.className = "travel-match-badge not-required";

    } else if (travelAnswer === "yes") {
      travelResult.textContent = "Suitable";
      travelResult.className = "travel-match-badge suitable";

    } else {
      travelResult.textContent = "Not Suitable";
      travelResult.className = "travel-match-badge not-suitable";
    }
    setText("appFuel", app.comfortable_with_fuel);
    setText("appDate", app.applied_at);
    setText("appSkills", app.skills_experience);
    setText("appNote", app.additional_note);
    setText("appAssignmentLocation", app.assignment_location);
    setText("appDescription", app.assignment_description);
    setText("appRequirements", app.volunteer_requirements);

    document.getElementById("reviewApplicationId").value = app.application_id;
    document.getElementById("declineApplicationId").value = app.application_id;

    const isPending = app.application_status === "Pending";
    document.getElementById("reviewActions").hidden = !isPending;
    document.getElementById("alreadyReviewed").hidden = isPending;

    document.getElementById("applicationModal").classList.add("show");
}

function closeModal(id) {
    document.getElementById(id).classList.remove("show");
}

function closeModalOnBackdrop(event, id) {
    if (event.target.id === id) {
        closeModal(id);
    }
}

document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        closeModal("volunteerModal");
        closeModal("applicationModal");
    }
});

/* Search the first application table by disaster name. */
const disasterSearchInput = document.getElementById("disasterApplicationSearch");
if (disasterSearchInput) {
    disasterSearchInput.addEventListener("input", function() {
        const searchTerm = this.value.trim().toLowerCase();
        const rows = document.querySelectorAll("#allApplicationsTable .application-row");
        let visibleCount = 0;

        rows.forEach(function(row) {
            const disasterName = row.dataset.disasterName || "";
            const matches = disasterName.includes(searchTerm);
            row.hidden = !matches;
            if (matches) visibleCount++;
        });

        const noResultsRow = document.getElementById("noDisasterSearchResults");
        if (noResultsRow) {
            noResultsRow.hidden = visibleCount !== 0;
        }
    });
}

/* Search the second application table by volunteer name. */
const approvedVolunteerSearchInput = document.getElementById("approvedVolunteerSearch");
if (approvedVolunteerSearchInput) {
    approvedVolunteerSearchInput.addEventListener("input", function() {
        const searchTerm = this.value.trim().toLowerCase();
        const rows = document.querySelectorAll("#approvedApplicationsTable .approved-application-row");
        let visibleCount = 0;

        rows.forEach(function(row) {
            const volunteerName = row.dataset.volunteerName || "";
            const matches = volunteerName.includes(searchTerm);
            row.hidden = !matches;
            if (matches) visibleCount++;
        });

        const noResultsRow = document.getElementById("noVolunteerSearchResults");
        if (noResultsRow) {
            noResultsRow.hidden = visibleCount !== 0;
        }
    });
}

/* Filter the volunteer directory by the computed volunteer status. */
document.querySelectorAll(".filter-button").forEach(function(button) {
    button.addEventListener("click", function() {
        document.querySelectorAll(".filter-button").forEach(function(item) {
            item.classList.remove("active");
        });

        button.classList.add("active");

        const filter = button.dataset.filter;

        document.querySelectorAll(".volunteer-table tbody tr[data-volunteer-status]").forEach(function(row) {
            row.hidden = filter !== "all" && row.dataset.volunteerStatus !== filter;
        });
    });
});
</script>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

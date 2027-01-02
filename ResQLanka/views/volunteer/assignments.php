
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$fullName = $_SESSION["name"] ?? "Volunteer";
$tier = $_SESSION["tier"] ?? "Bronze";
$points = $_SESSION["points"] ?? 0;
$userId = $_SESSION["user_id"] ?? null;

function escape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/**
 * Convert a duration into hours.
 *
 * Full Day = 24 hours
 * 7-8 Hours = 7.5 hours
 * 2 Hours = 2 hours
 */
function durationToHours($duration)
{
    if (empty($duration)) {
        return 0;
    }

    $duration = strtolower(trim((string)$duration));

    if ($duration === "full day") {
        return 24;
    }

    preg_match_all('/\d+(?:\.\d+)?/', $duration, $matches);

    $numbers = $matches[0] ?? [];

    if (count($numbers) >= 2) {
        return ((float)$numbers[0] + (float)$numbers[1]) / 2;
    }

    if (count($numbers) === 1) {
        return (float)$numbers[0];
    }

    return 0;
}

require_once "../../config/database.php";

$database = new Database();
$conn = $database->connect();

$applications = [];

$pendingCount = 0;
$approvedCount = 0;
$completedCount = 0;
$totalHours = 0;

$pageError = null;

try {

    /*
     * Load applications belonging ONLY to the logged-in volunteer.
     *
     * Soft-deleted assignments are still included here so that
     * existing application history remains visible to the volunteer.
     *
     * Certificate information is loaded using LEFT JOIN.
     */

    $sql = "
        SELECT

            va.assignment_id,
            va.disaster_id,
            va.title AS assignment_title,
            va.assignment_category,
            va.description AS assignment_description,
            va.location AS assignment_location,
            va.start_date,
            va.end_date,
            va.severity,
            va.duration,
            va.volunteers_needed,
            va.volunteer_requirements,
            va.additional_info,
            va.status AS assignment_status,

            app.application_id,
            app.user_id,
            app.contact_number,
            app.availability,
            app.can_travel,
            app.comfortable_with_fuel,
            app.skills_experience,
            app.additional_note,
            app.agreed_to_terms,
            app.status AS application_status,
            app.applied_at,
            app.completed_at,

            cert.certificate_id,
            cert.certificate_number,
            cert.issued_at AS certificate_issued_at,

            d.title AS disaster_title,
            d.disaster_type,
            d.description AS disaster_description,
            d.location AS disaster_location,
            d.priority AS disaster_priority,
            d.status AS disaster_status

        FROM VOLUNTEER_APPLICATION app

        INNER JOIN VOLUNTEER_ASSIGNMENT va
            ON app.assignment_id = va.assignment_id

        INNER JOIN DISASTER d
            ON va.disaster_id = d.disaster_id

        LEFT JOIN volunteer_certificates cert
            ON cert.application_id = app.application_id
            AND cert.user_id = app.user_id

        WHERE app.user_id = :user_id

        ORDER BY

            CASE
                WHEN LOWER(TRIM(app.status)) = 'pending' THEN 1
                WHEN LOWER(TRIM(app.status)) = 'approved' THEN 2
                WHEN LOWER(TRIM(app.status)) = 'in progress' THEN 3
                WHEN LOWER(TRIM(app.status)) = 'completed' THEN 4
                WHEN LOWER(TRIM(app.status)) = 'rejected' THEN 5
                WHEN LOWER(TRIM(app.status)) = 'cancelled' THEN 6
                ELSE 7
            END,

            va.start_date ASC
    ";

    $stmt = $conn->prepare($sql);

    $stmt->execute([
        ":user_id" => $userId
    ]);

    $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /*
     * CALCULATE SUMMARY BOXES
     */

    foreach ($applications as $application) {

        $status = strtolower(
            trim($application["application_status"] ?? "")
        );

        if ($status === "pending") {
            $pendingCount++;
        }

        if ($status === "approved") {
            $approvedCount++;
        }

        if ($status === "completed") {

            $completedCount++;

            $totalHours += durationToHours(
                $application["duration"] ?? ""
            );
        }
    }

} catch (PDOException $e) {

    error_log("Volunteer Assignments Error: " . $e->getMessage());

    $applications = [];

    $pageError = "Unable to load your volunteer applications. Please try again later.";
}

$firstName = explode(" ", trim($fullName))[0];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Volunteer Assignments | ResQ Lanka</title>

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="../../css/assignments.css"
    >

</head>

<body>

<div class="page-background"></div>

<?php include "../layouts/header.php"; ?>

<?php include "../layouts/navbar.php"; ?>

<div class="app-layout">

    <?php include "../layouts/sidebar.php"; ?>

    <main class="main-content">

        <!-- PAGE HEADING -->

        <section class="page-heading">

            <div>

                <span class="section-label">
                    VOLUNTEER ACTIVITY
                </span>

                <h2>
                    Volunteer Assignments
                </h2>

                <p>
                    View and manage all the disaster response
                    activities you have applied for.
                </p>

            </div>

        </section>


        <!-- SUMMARY BOXES -->

        <section class="stats-grid">

            <!-- PENDING -->

            <article class="stat-card stat-blue">

                <div class="stat-top">

                    <div class="stat-icon">
                        <i class="fa-regular fa-clock"></i>
                    </div>

                    <span class="stat-trend">
                        Pending
                    </span>

                </div>

                <div class="stat-number">
                    <?= escape($pendingCount) ?>
                </div>

                <h3>
                    Pending Applications
                </h3>

            </article>


            <!-- APPROVED -->

            <article class="stat-card stat-green">

                <div class="stat-top">

                    <div class="stat-icon">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>

                    <span class="stat-trend">
                        Approved
                    </span>

                </div>

                <div class="stat-number">
                    <?= escape($approvedCount) ?>
                </div>

                <h3>
                    Approved Applications
                </h3>

            </article>


            <!-- COMPLETED -->

            <article class="stat-card stat-orange">

                <div class="stat-top">

                    <div class="stat-icon">
                        <i class="fa-solid fa-stopwatch"></i>
                    </div>

                    <span class="stat-trend">
                        Completed
                    </span>

                </div>

                <div class="stat-number">
                    <?= escape($completedCount) ?>
                </div>

                <h3>
                    Completed Assignments
                </h3>

            </article>


            <!-- TOTAL COMPLETED HOURS -->

            <article class="stat-card stat-purple">

                <div class="stat-top">

                    <div class="stat-icon">
                        <i class="fa-solid fa-hourglass-half"></i>
                    </div>

                    <span class="stat-trend">
                        Total
                    </span>

                </div>

                <div class="stat-number">
                    <?= escape(number_format($totalHours, 1)) ?>
                </div>

                <h3>
                    Total Completed Hours
                </h3>

            </article>

        </section>


        <!-- APPLICATION STATUS FILTERS -->

        <section class="filter-bar">

            <div class="filter-tabs">

                <button
                    class="filter-tab active"
                    data-filter="all"
                    type="button"
                >
                    All
                </button>

                <button
                    class="filter-tab"
                    data-filter="pending"
                    type="button"
                >
                    Pending
                </button>

                <button
                    class="filter-tab"
                    data-filter="approved"
                    type="button"
                >
                    Approved
                </button>

                <button
                    class="filter-tab"
                    data-filter="completed"
                    type="button"
                >
                    Completed
                </button>

                <button
                    class="filter-tab"
                    data-filter="rejected"
                    type="button"
                >
                    Rejected
                </button>

                <button
                    class="filter-tab"
                    data-filter="cancelled"
                    type="button"
                >
                    Cancelled
                </button>

            </div>

        </section>


        <!-- APPLICATION CARDS -->

        <section class="assignment-list">

            <?php if ($pageError !== null): ?>

                <div class="empty-state">

                    <div class="empty-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>

                    <h3>
                        Unable to Load Applications
                    </h3>

                    <p>
                        <?= escape($pageError) ?>
                    </p>

                </div>

            <?php elseif (empty($applications)): ?>

                <div class="empty-state">

                    <div class="empty-icon">
                        <i class="fa-regular fa-file-lines"></i>
                    </div>

                    <h3>
                        No Volunteer Applications Yet
                    </h3>

                    <p>
                        You have not applied for any volunteer
                        assignments yet.
                    </p>

                    <a
                        href="../disaster/active_disasters.php"
                        class="browse-button"
                    >

                        <i class="fa-solid fa-magnifying-glass"></i>

                        Browse Active Disasters

                    </a>

                </div>

            <?php else: ?>

                <?php foreach ($applications as $application): ?>

                    <?php

                    /*
                     * APPLICATION STATUS
                     */

                    $applicationStatus = strtolower(
                        trim($application["application_status"] ?? "pending")
                    );

                    $statusClass = "upcoming";
                    $statusText = "PENDING";
                    $filterStatus = "pending";

                    switch ($applicationStatus) {

                        case "pending":

                            $statusClass = "upcoming";
                            $statusText = "PENDING";
                            $filterStatus = "pending";

                            break;

                        case "approved":

                            $statusClass = "upcoming";
                            $statusText = "APPROVED";
                            $filterStatus = "approved";

                            break;

                        case "in progress":

                            $statusClass = "in-progress";
                            $statusText = "IN PROGRESS";
                            $filterStatus = "in-progress";

                            break;

                        case "completed":

                            $statusClass = "completed";
                            $statusText = "COMPLETED";
                            $filterStatus = "completed";

                            break;

                        case "rejected":

                            $statusClass = "cancelled";
                            $statusText = "REJECTED";
                            $filterStatus = "rejected";

                            break;

                        case "cancelled":

                            $statusClass = "cancelled";
                            $statusText = "CANCELLED";
                            $filterStatus = "cancelled";

                            break;

                        default:

                            $statusClass = "upcoming";
                            $statusText = strtoupper(
                                $application["application_status"] ?? "PENDING"
                            );

                            $filterStatus = "other";

                            break;
                    }


                    /*
                     * ASSIGNMENT DATES
                     */

                    $startDate = !empty($application["start_date"])
                        ? date("d M Y", strtotime($application["start_date"]))
                        : "Not specified";

                    $endDate = !empty($application["end_date"])
                        ? date("d M Y", strtotime($application["end_date"]))
                        : "Not specified";


                    /*
                     * APPLICATION DATE
                     */

                    $appliedDate = !empty($application["applied_at"])
                        ? date("d M Y", strtotime($application["applied_at"]))
                        : "Not available";


                    /*
                     * ASSIGNMENT ICON
                     */

                    $category = strtolower(
                        $application["assignment_category"] ?? ""
                    );

                    if (strpos($category, "medical") !== false) {

                        $icon = "fa-solid fa-kit-medical";

                    } elseif (
                        strpos($category, "food") !== false ||
                        strpos($category, "distribution") !== false
                    ) {

                        $icon = "fa-solid fa-box-open";

                    } elseif (strpos($category, "clean") !== false) {

                        $icon = "fa-solid fa-broom";

                    } elseif (strpos($category, "relief") !== false) {

                        $icon = "fa-solid fa-people-carry-box";

                    } elseif (strpos($category, "rescue") !== false) {

                        $icon = "fa-solid fa-life-ring";

                    } else {

                        $icon = "fa-solid fa-people-group";

                    }

                    ?>


                    <article
                        class="assignment-card <?= escape($statusClass) ?>"
                        data-status="<?= escape($filterStatus) ?>"
                    >

                        <!-- ASSIGNMENT ICON -->

                        <div class="assignment-icon">

                            <i class="<?= escape($icon) ?>"></i>

                        </div>


                        <!-- MAIN INFORMATION -->

                        <div class="assignment-main">

                            <div class="assignment-title-row">

                                <span
                                    class="status-badge <?= escape($statusClass) ?>"
                                >
                                    <?= escape($statusText) ?>
                                </span>

                                <span class="application-badge">
                                    Applied
                                </span>

                            </div>


                            <h3>
                                <?= escape($application["assignment_title"]) ?>
                            </h3>


                            <div class="assignment-meta">

                                <span>

                                    <i class="fa-solid fa-location-dot"></i>

                                    <?= escape($application["assignment_location"]) ?>

                                </span>


                                <span>

                                    <i class="fa-regular fa-calendar"></i>

                                    <?= escape($startDate) ?>

                                    <?php if ($startDate !== $endDate): ?>

                                        - <?= escape($endDate) ?>

                                    <?php endif; ?>

                                </span>


                                <span>

                                    <i class="fa-solid fa-users"></i>

                                    <?= escape($application["volunteers_needed"]) ?>

                                    Volunteers Needed

                                </span>


                                <?php if (!empty($application["duration"])): ?>

                                    <span>

                                        <i class="fa-regular fa-clock"></i>

                                        <?= escape($application["duration"]) ?>

                                    </span>

                                <?php endif; ?>

                            </div>


                            <div class="assignment-extra">

                                <span>

                                    <strong>Disaster:</strong>

                                    <?= escape($application["disaster_title"]) ?>

                                </span>


                                <span>

                                    <strong>Applied:</strong>

                                    <?= escape($appliedDate) ?>

                                </span>

                            </div>

                        </div>


                        <!-- RIGHT SIDE -->

                        <div class="assignment-right">

                            <div class="severity">

                                <span>
                                    Severity
                                </span>

                                <strong>
                                    <?= escape($application["severity"]) ?>
                                </strong>

                            </div>


                            <!-- VIEW DETAILS BUTTON -->

                            <button
                                type="button"
                                class="view-button view-details-button"
                                data-application="<?= escape(json_encode(
                                    $application,
                                    JSON_HEX_TAG |
                                    JSON_HEX_APOS |
                                    JSON_HEX_AMP |
                                    JSON_HEX_QUOT
                                )) ?>"
                            >

                                View Details

                                <i class="fa-solid fa-chevron-right"></i>

                            </button>


                            <!-- DOWNLOAD CERTIFICATE BUTTON -->

                            <?php if (
                                strtolower(trim($application["application_status"] ?? "")) === "completed"
                                && !empty($application["certificate_id"])
                            ): ?>

                                <a
                                    href="../certificates/download_certificate.php?certificate_id=<?= escape($application["certificate_id"]) ?>"
                                    class="view-button certificate-button"
                                >

                                    <i class="fa-solid fa-download"></i>

                                    Download Certificate

                                </a>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>


                <!-- MESSAGE WHEN A FILTER HAS NO RESULTS -->

                <div
                    class="empty-state filter-empty-state"
                    id="filterEmptyState"
                    style="display: none;"
                >

                    <div class="empty-icon">
                        <i class="fa-regular fa-folder-open"></i>
                    </div>

                    <h3>
                        No Applications Found
                    </h3>

                    <p>
                        There are no applications under this status.
                    </p>

                </div>

            <?php endif; ?>

        </section>


        <!-- ASSIGNMENT DETAILS MODAL -->

        <div
            class="assignment-modal-overlay"
            id="assignmentModal"
            aria-hidden="true"
        >

            <div
                class="assignment-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="modalAssignmentTitle"
            >

                <!-- MODAL HEADER -->

                <div class="assignment-modal-header">

                    <div>

                        <span class="section-label">
                            VOLUNTEER APPLICATION
                        </span>

                        <h2 id="modalAssignmentTitle">
                            Assignment Details
                        </h2>

                    </div>

                    <button
                        type="button"
                        class="modal-close-button"
                        id="closeAssignmentModal"
                        aria-label="Close"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>

                </div>


                <!-- MODAL BODY -->

                <div class="assignment-modal-body">


                    <!-- ASSIGNMENT INFORMATION -->

                    <section class="modal-detail-section">

                        <h3>
                            <i class="fa-solid fa-clipboard-list"></i>
                            Assignment Information
                        </h3>

                        <div class="modal-detail-grid">

                            <div class="modal-detail-item">
                                <span>Assignment Title</span>
                                <strong id="modalTitle"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Assignment Category</span>
                                <strong id="modalCategory"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Disaster</span>
                                <strong id="modalDisaster"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Location</span>
                                <strong id="modalLocation"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Start Date</span>
                                <strong id="modalStartDate"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>End Date</span>
                                <strong id="modalEndDate"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Severity</span>
                                <strong id="modalSeverity"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Duration</span>
                                <strong id="modalDuration"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Volunteers Needed</span>
                                <strong id="modalVolunteers"></strong>
                            </div>

                        </div>


                        <div class="modal-detail-item full-width">

                            <span>Description</span>

                            <p id="modalDescription"></p>

                        </div>


                        <div class="modal-detail-item full-width">

                            <span>Volunteer Requirements</span>

                            <p id="modalRequirements"></p>

                        </div>


                        <div class="modal-detail-item full-width">

                            <span>Additional Information</span>

                            <p id="modalAdditionalInfo"></p>

                        </div>

                    </section>


                    <!-- APPLICATION INFORMATION -->

                    <section class="modal-detail-section">

                        <h3>
                            <i class="fa-solid fa-user-check"></i>
                            Your Application Information
                        </h3>

                        <div class="modal-detail-grid">

                            <div class="modal-detail-item">
                                <span>Application Status</span>
                                <strong id="modalApplicationStatus"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Applied Date</span>
                                <strong id="modalAppliedDate"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Contact Number</span>
                                <strong id="modalContact"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Availability</span>
                                <strong id="modalAvailability"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Can Travel</span>
                                <strong id="modalCanTravel"></strong>
                            </div>

                            <div class="modal-detail-item">
                                <span>Comfortable With Fuel Conditions</span>
                                <strong id="modalFuel"></strong>
                            </div>

                        </div>


                        <div class="modal-detail-item full-width">

                            <span>Skills and Experience</span>

                            <p id="modalSkills"></p>

                        </div>


                        <div class="modal-detail-item full-width">

                            <span>Additional Note</span>

                            <p id="modalNote"></p>

                        </div>

                    </section>

                </div>


                <!-- MODAL FOOTER -->

                <div class="assignment-modal-footer">

                    <button
                        type="button"
                        class="modal-done-button"
                        id="closeAssignmentModalBottom"
                    >
                        Close
                    </button>

                </div>

            </div>

        </div>


        <!-- COMMUNITY SECTION -->

        <section class="community-strip">

            <div class="community-message">

                <div class="community-main-icon">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>

                <div>

                    <h3>
                        Every Action Counts.
                    </h3>

                    <p>
                        Prepared communities save lives.
                    </p>

                </div>

            </div>


            <div class="community-actions">

                <div class="community-item">

                    <i class="fa-solid fa-suitcase-rolling"></i>

                    <span>
                        Be Prepared
                    </span>

                </div>


                <div class="community-divider"></div>


                <div class="community-item">

                    <i class="fa-solid fa-users"></i>

                    <span>
                        Help Others
                    </span>

                </div>


                <div class="community-divider"></div>


                <div class="community-item">

                    <i class="fa-solid fa-hand-holding-heart"></i>

                    <span>
                        Save Lives
                    </span>

                </div>

            </div>

        </section>

    </main>

</div>

<?php include "../layouts/footer.php"; ?>


<!-- APPLICATION FILTERS AND DETAILS MODAL JAVASCRIPT -->

<script>

// ========================================
// APPLICATION FILTERS
// ========================================

const filterTabs = document.querySelectorAll(".filter-tab");

const assignmentCards = document.querySelectorAll(".assignment-card");

const filterEmptyState = document.getElementById("filterEmptyState");


filterTabs.forEach(function(tab) {

    tab.addEventListener("click", function() {

        filterTabs.forEach(function(item) {
            item.classList.remove("active");
        });

        tab.classList.add("active");

        const filter = tab.getAttribute("data-filter");

        let visibleCount = 0;

        assignmentCards.forEach(function(card) {

            const status = card.getAttribute("data-status");

            const shouldShow = (
                filter === "all" ||
                status === filter
            );

            if (shouldShow) {

                card.style.display = "";
                visibleCount++;

            } else {

                card.style.display = "none";

            }

        });

        if (filterEmptyState) {

            filterEmptyState.style.display =
                visibleCount === 0 ? "block" : "none";

        }

    });

});


// ========================================
// ASSIGNMENT DETAILS MODAL
// ========================================

const assignmentModal = document.getElementById("assignmentModal");

const closeAssignmentModal = document.getElementById("closeAssignmentModal");

const closeAssignmentModalBottom = document.getElementById("closeAssignmentModalBottom");

const viewDetailsButtons = document.querySelectorAll(".view-details-button");


// Display values safely as text.

function setModalValue(elementId, value) {

    const element = document.getElementById(elementId);

    if (!element) {
        return;
    }

    element.textContent =
        value !== null &&
        value !== undefined &&
        String(value).trim() !== ""
            ? value
            : "Not provided";

}


// Format dates for display.

function formatModalDate(dateValue) {

    if (!dateValue) {
        return "Not specified";
    }

    const normalizedValue = String(dateValue).replace(" ", "T");

    const date = new Date(normalizedValue);

    if (isNaN(date.getTime())) {
        return dateValue;
    }

    return date.toLocaleDateString("en-GB", {
        day: "2-digit",
        month: "short",
        year: "numeric"
    });

}


// Open popup when a View Details button is clicked.

viewDetailsButtons.forEach(function(button) {

    button.addEventListener("click", function() {

        try {

            const application = JSON.parse(
                button.dataset.application
            );


            // ========================================
            // ASSIGNMENT INFORMATION
            // ========================================

            setModalValue(
                "modalAssignmentTitle",
                application.assignment_title
            );

            setModalValue(
                "modalTitle",
                application.assignment_title
            );

            setModalValue(
                "modalCategory",
                application.assignment_category
            );

            setModalValue(
                "modalDisaster",
                application.disaster_title
            );

            setModalValue(
                "modalLocation",
                application.assignment_location
            );

            setModalValue(
                "modalStartDate",
                formatModalDate(application.start_date)
            );

            setModalValue(
                "modalEndDate",
                formatModalDate(application.end_date)
            );

            setModalValue(
                "modalSeverity",
                application.severity
            );

            setModalValue(
                "modalDuration",
                application.duration
            );

            setModalValue(
                "modalVolunteers",
                application.volunteers_needed
            );

            setModalValue(
                "modalDescription",
                application.assignment_description
            );

            setModalValue(
                "modalRequirements",
                application.volunteer_requirements
            );

            setModalValue(
                "modalAdditionalInfo",
                application.additional_info
            );


            // ========================================
            // APPLICATION INFORMATION
            // ========================================

            setModalValue(
                "modalApplicationStatus",
                application.application_status
            );

            setModalValue(
                "modalAppliedDate",
                formatModalDate(application.applied_at)
            );

            setModalValue(
                "modalContact",
                application.contact_number
            );

            setModalValue(
                "modalAvailability",
                application.availability
            );

            setModalValue(
                "modalCanTravel",
                application.can_travel
            );

            setModalValue(
                "modalFuel",
                application.comfortable_with_fuel
            );

            setModalValue(
                "modalSkills",
                application.skills_experience
            );

            setModalValue(
                "modalNote",
                application.additional_note
            );


            // SHOW MODAL

            assignmentModal.classList.add("show");

            assignmentModal.setAttribute("aria-hidden", "false");

            document.body.classList.add("modal-open");

        } catch (error) {

            console.error(
                "Unable to display assignment details:",
                error
            );

            alert(
                "Unable to display assignment details. Please try again."
            );

        }

    });

});


// ========================================
// CLOSE MODAL
// ========================================

function hideAssignmentModal() {

    assignmentModal.classList.remove("show");

    assignmentModal.setAttribute("aria-hidden", "true");

    document.body.classList.remove("modal-open");

}


// Close using the top close button.

if (closeAssignmentModal) {

    closeAssignmentModal.addEventListener(
        "click",
        hideAssignmentModal
    );

}


// Close using the bottom close button.

if (closeAssignmentModalBottom) {

    closeAssignmentModalBottom.addEventListener(
        "click",
        hideAssignmentModal
    );

}


// Close when clicking outside the popup.

if (assignmentModal) {

    assignmentModal.addEventListener("click", function(event) {

        if (event.target === assignmentModal) {
            hideAssignmentModal();
        }

    });

}


// Close popup using Escape key.

document.addEventListener("keydown", function(event) {

    if (
        event.key === "Escape" &&
        assignmentModal &&
        assignmentModal.classList.contains("show")
    ) {

        hideAssignmentModal();

    }

});

</script>

</body>

</html>

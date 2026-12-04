
<?php

require_once "../../config/session.php";
require_once "../../config/database.php";
require_once "../../controllers/VolunteerAssignmentController.php";

// Only district administrators can access this page.
requireRole("district_admin");

$database = new Database();
$conn = $database->connect();

$assignmentController = new VolunteerAssignmentController();

$district = $_SESSION["district"] ?? "";

$successMessage = "";
$errorMessage = "";

/* =========================================================
   ESCAPE FUNCTION
========================================================= */

function escape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =========================================================
   HANDLE UPDATE AND DELETE REQUESTS
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Update the complete assignment.
    if (isset($_POST["update_assignment"])) {

        $result = $assignmentController->updateAssignment($_POST);

        if ($result["success"]) {
            $successMessage = $result["message"];
        } else {
            $errorMessage = $result["message"];
        }
    }

    // Soft-delete the assignment.
    elseif (isset($_POST["delete_assignment"])) {

        $result = $assignmentController->deleteAssignment($_POST);

        if ($result["success"]) {
            $successMessage = $result["message"];
        } else {
            $errorMessage = $result["message"];
        }
    }
}

/* =========================================================
   GET ACTIVE ASSIGNMENTS FOR THIS DISTRICT ONLY
========================================================= */

$assignments = [];

$sql = "
    SELECT
        va.assignment_id,
        va.disaster_id,
        va.title,
        va.assignment_category,
        va.description,
        va.location,
        va.start_date,
        va.end_date,
        va.application_deadline,
        va.severity,
        va.duration,
        va.volunteers_needed,
        va.volunteer_requirements,
        va.additional_info,
        va.created_at,

        d.title AS disaster_title,
        d.disaster_type,

        CASE
            WHEN CURDATE() < va.start_date
                THEN 'Upcoming'

            WHEN CURDATE() > va.end_date
                THEN 'Completed'

            ELSE 'Ongoing'
        END AS current_status

    FROM VOLUNTEER_ASSIGNMENT va

    INNER JOIN DISASTER d
        ON va.disaster_id = d.disaster_id

    WHERE d.district = :district
      AND va.deleted_at IS NULL

    ORDER BY va.created_at DESC
";

try {

    $stmt = $conn->prepare($sql);

    $stmt->execute([
        ":district" => $district
    ]);

    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log("Assignment loading error: " . $e->getMessage());

    $errorMessage = "Unable to load volunteer assignments.";
}

?>



<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Volunteer Assignments | ResQ Lanka
    </title>


    <!-- FONT AWESOME -->

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
    >


    <!-- POPPINS -->

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet"
    >


    <!-- PAGE CSS -->

    <link
        rel="stylesheet"
        href="../../css/assignment_details.css"
    >

</head>


<body>


<?php include "../layouts/header.php"; ?>


<?php include "../layouts/navbar.php"; ?>


<div class="app-layout">


    <?php include "../layouts/district_admin_sidebar.php"; ?>


    <main class="main-content">


        <!-- =====================================================
             PAGE HEADING
        ====================================================== -->

        <div class="page-heading">

            <div>

                <div class="breadcrumb">

                    <span>
                        Manage Disasters
                    </span>

                    <i class="fa-solid fa-chevron-right"></i>

                    <strong>
                        Volunteer Assignments
                    </strong>

                </div>


                <h2>
                    Volunteer Assignments
                </h2>


                <p>
                    View and manage all volunteer assignments
                    created for disaster response.
                </p>

            </div>


            <!-- CREATE ASSIGNMENT -->

            <a
                href="volunteer_assignments.php"
                class="create-button"
            >

                <i class="fa-solid fa-plus"></i>

                Create Assignment

            </a>

            <!-- ASSIGNMENT HISTORY -->
            <a
                href="assignment_history.php"
                class="create-button"
                style="margin-left: 10px;"
            >
                <i class="fa-solid fa-clock-rotate-left"></i>
                Assignment History
            </a>

        </div>



        <!-- =====================================================
             SUCCESS MESSAGE
        ====================================================== -->

        <?php if (!empty($successMessage)): ?>

            <div class="message success-message">

                <i class="fa-solid fa-circle-check"></i>

                <span>
                    <?= escape($successMessage) ?>
                </span>

            </div>

        <?php endif; ?>



        <!-- =====================================================
             ERROR MESSAGE
        ====================================================== -->

        <?php if (!empty($errorMessage)): ?>

            <div class="message error-message">

                <i class="fa-solid fa-circle-exclamation"></i>

                <span>
                    <?= escape($errorMessage) ?>
                </span>

            </div>

        <?php endif; ?>



        <!-- =====================================================
             ASSIGNMENT TABLE
        ====================================================== -->

        <section class="assignment-card">


            <!-- CARD HEADER -->

            <div class="card-header">

                <div>

                    <h3>
                        All Volunteer Assignments
                    </h3>

                    <p>
                        All assignments are displayed together.
                    </p>

                </div>


                <div class="assignment-count">

                    <i class="fa-solid fa-clipboard-list"></i>

                    <span>
                        <?= count($assignments) ?>
                    </span>

                    Assignments

                </div>

            </div>



            <div class="table-wrapper">

                <table class="assignment-table">


                    <thead>

                        <tr>

                            <th>
                                Volunteer Assignment
                            </th>

                            <th>
                                Location
                            </th>

                            <th>
                                No. of Volunteers
                            </th>

                            <th>
                                Status
                            </th>

                            <th>
                                Priority
                            </th>

                            <th>
                                Actions
                            </th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php if (!empty($assignments)): ?>


                        <?php foreach ($assignments as $assignment): ?>


                            <tr>


                                <!-- =================================================
                                     ASSIGNMENT
                                ================================================== -->

                                <td>

                                    <div class="assignment-title">

                                        <div class="assignment-icon">

                                            <i class="fa-solid fa-people-group"></i>

                                        </div>


                                        <div>

                                            <strong>

                                                <?= escape(
                                                    $assignment["title"]
                                                ) ?>

                                            </strong>


                                            <span>

                                                <?= escape(
                                                    $assignment["assignment_category"]
                                                ) ?>

                                            </span>

                                        </div>

                                    </div>

                                </td>



                                <!-- =================================================
                                     LOCATION
                                ================================================== -->

                                <td>

                                    <div class="location-cell">

                                        <i class="fa-solid fa-location-dot"></i>

                                        <span>

                                            <?= escape(
                                                $assignment["location"]
                                            ) ?>

                                        </span>

                                    </div>

                                </td>



                                <!-- =================================================
                                     NUMBER OF VOLUNTEERS
                                ================================================== -->

                                <td>

                                    <div class="volunteer-number">

                                        <i class="fa-solid fa-user-group"></i>

                                        <strong>

                                            <?= escape(
                                                $assignment["volunteers_needed"]
                                            ) ?>

                                        </strong>

                                    </div>

                                </td>



                                <!-- =================================================
                                     STATUS
                                ================================================== -->

                                <td>

                                    <?php

                                    $status = strtolower(
                                        trim(
                                            $assignment["current_status"]
                                        )
                                    );

                                    ?>


                                    <?php if ($status === "completed"): ?>

                                        <span
                                            class="status-badge completed"
                                        >

                                            <i class="fa-solid fa-circle-check"></i>

                                            Completed

                                        </span>


                                    <?php elseif ($status === "upcoming"): ?>

                                        <span
                                            class="status-badge upcoming"
                                        >

                                            <i class="fa-solid fa-circle-xmark"></i>

                                            Upcoming

                                        </span>


                                    <?php else: ?>

                                        <span
                                            class="status-badge ongoing"
                                        >

                                            <i class="fa-solid fa-circle"></i>

                                            Ongoing

                                        </span>

                                    <?php endif; ?>

                                </td>



                                <!-- =================================================
                                     PRIORITY
                                ================================================== -->

                                <td>

                                    <?php

                                    $priority = strtolower(
                                        trim(
                                            $assignment["severity"]
                                        )
                                    );

                                    ?>


                                    <?php if ($priority === "high"): ?>

                                        <span
                                            class="priority-badge high"
                                        >
                                            High
                                        </span>


                                    <?php elseif ($priority === "medium"): ?>

                                        <span
                                            class="priority-badge medium"
                                        >
                                            Medium
                                        </span>


                                    <?php elseif ($priority === "low"): ?>

                                        <span
                                            class="priority-badge low"
                                        >
                                            Low
                                        </span>


                                    <?php else: ?>

                                        <span
                                            class="priority-badge default"
                                        >

                                            <?= escape(
                                                $assignment["severity"]
                                            ) ?>

                                        </span>

                                    <?php endif; ?>

                                </td>



                                <!-- =================================================
                                     ACTION BUTTONS
                                ================================================== -->

                                <td>

                                    <div class="action-buttons">


                                        <!-- VIEW -->

                                        <button
                                            type="button"
                                            class="view-button"
                                            onclick="showDetails(

                                                <?= htmlspecialchars(
                                                    json_encode(
                                                        $assignment,
                                                        JSON_HEX_TAG |
                                                        JSON_HEX_APOS |
                                                        JSON_HEX_QUOT |
                                                        JSON_HEX_AMP
                                                    ),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>

                                            )"
                                        >

                                            <i class="fa-regular fa-eye"></i>

                                            View

                                        </button>



                                                                                 <!-- EDIT -->

                                         <button
                                             type="button"
                                             class="edit-button"
                                             onclick='openEditModal(<?= htmlspecialchars(
                                                 json_encode(
                                                     $assignment,
                                                     JSON_HEX_TAG |
                                                     JSON_HEX_APOS |
                                                     JSON_HEX_QUOT |
                                                     JSON_HEX_AMP
                                                 ),
                                                 ENT_QUOTES,
                                                 "UTF-8"
                                             ) ?>)'
                                         >
                                             <i class="fa-regular fa-pen-to-square"></i>
                                             Edit
                                         </button>



<!-- DELETE -->

                                        <form
                                            method="POST"
                                            action=""
                                            class="delete-form"
                                            onsubmit="
                                                return confirm(
                                                    'Are you sure you want to delete this volunteer assignment?'
                                                );
                                            "
                                        >

                                            <input
                                                type="hidden"
                                                name="assignment_id"
                                                value="<?= escape(
                                                    $assignment["assignment_id"]
                                                ) ?>"
                                            >


                                            <button
                                                type="submit"
                                                name="delete_assignment"
                                                class="delete-button"
                                            >

                                                <i class="fa-regular fa-trash-can"></i>

                                                Delete

                                            </button>

                                        </form>


                                    </div>

                                </td>


                            </tr>


                        <?php endforeach; ?>


                    <?php else: ?>


                        <tr>

                            <td
                                colspan="6"
                                class="empty-state"
                            >

                                <div>

                                    <i class="fa-regular fa-folder-open"></i>

                                    <h3>
                                        No Volunteer Assignments
                                    </h3>

                                    <p>
                                        There are currently no volunteer
                                        assignments in the system.
                                    </p>

                                    <a
                                        href="volunteer_assignments.php"
                                        class="empty-create-button"
                                    >

                                        <i class="fa-solid fa-plus"></i>

                                        Create Assignment

                                    </a>

                                </div>

                            </td>

                        </tr>


                    <?php endif; ?>


                    </tbody>

                </table>

            </div>

        </section>


    </main>

</div>



<!-- ============================================================
     VIEW DETAILS MODAL
============================================================= -->

<div
    id="detailsModal"
    class="modal-overlay"
    onclick="closeDetails(event)"
>


    <div
        class="details-modal"
        onclick="event.stopPropagation()"
    >


        <div class="modal-header">

            <div>

                <span>
                    VOLUNTEER ASSIGNMENT
                </span>

                <h3 id="modalTitle">
                    Assignment Details
                </h3>

            </div>


            <button
                type="button"
                class="modal-close"
                onclick="closeDetails()"
            >

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>



        <div class="modal-body">


            <div class="detail-grid">


                <div class="detail-item">

                    <span>
                        Related Disaster
                    </span>

                    <strong id="modalDisaster">
                        -
                    </strong>

                </div>


                <div class="detail-item">

                    <span>
                        Assignment Category
                    </span>

                    <strong id="modalCategory">
                        -
                    </strong>

                </div>


                <div class="detail-item">

                    <span>
                        Location
                    </span>

                    <strong id="modalLocation">
                        -
                    </strong>

                </div>


                <div class="detail-item">

                    <span>
                        Volunteers Needed
                    </span>

                    <strong id="modalVolunteers">
                        -
                    </strong>

                </div>


                <div class="detail-item">

                    <span>
                        Start Date
                    </span>

                    <strong id="modalStart">
                        -
                    </strong>

                </div>


                <div class="detail-item">

                    <span>
                        End Date
                    </span>

                    <strong id="modalEnd">
                        -
                    </strong>

                </div>


                <div class="detail-item">

                    <span>
                        Duration
                    </span>

                    <strong id="modalDuration">
                        -
                    </strong>

                </div>


                <div class="detail-item">

                    <span>
                        Priority
                    </span>

                    <strong id="modalSeverity">
                        -
                    </strong>

                </div>


                <div class="detail-item full-width">

                    <span>
                        Application Deadline
                    </span>

                    <strong id="modalApplicationDeadline">
                        -
                    </strong>

                </div>


                <div class="detail-item full-width">

                    <span>
                        Description
                    </span>

                    <p id="modalDescription">
                        -
                    </p>

                </div>


                <div class="detail-item full-width">

                    <span>
                        Volunteer Requirements
                    </span>

                    <p id="modalRequirements">
                        -
                    </p>

                </div>


                <div class="detail-item full-width">

                    <span>
                        Additional Information
                    </span>

                    <p id="modalAdditional">
                        -
                    </p>

                </div>


            </div>

        </div>

    </div>

</div>



<!-- ============================================================
     EDIT ASSIGNMENT MODAL
============================================================= -->

<div
    id="editModal"
    class="modal-overlay"
    onclick="closeEditModal(event)"
>
    <div
        class="edit-modal"
        onclick="event.stopPropagation()"
    >
        <div class="modal-header edit-modal-header">
            <div>
                <span>EDIT ASSIGNMENT</span>
                <h3>Update Assignment Details</h3>
            </div>

            <button
                type="button"
                class="modal-close"
                onclick="closeEditModal()"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="edit-modal-body">
            <div class="edit-assignment-info">
                <i class="fa-solid fa-people-group"></i>
                <div>
                    <span>Volunteer Assignment</span>
                    <strong id="editAssignmentTitle">-</strong>
                </div>
            </div>

            <form method="POST" action="" class="edit-form">
                <input type="hidden" name="assignment_id" id="editAssignmentId">
                <input type="hidden" name="update_assignment" value="1">

                <div class="edit-form-group">
                    <label for="editTitle">Assignment Title</label>
                    <input type="text" name="title" id="editTitle" required maxlength="255">
                </div>

                <div class="edit-form-group">
                    <label for="editCategory">Assignment Category</label>
                    <input type="text" name="assignment_category" id="editCategory" required>
                </div>

                <div class="edit-form-group">
                    <label for="editDescription">Description</label>
                    <textarea name="description" id="editDescription" rows="3"></textarea>
                </div>

                <div class="edit-form-group">
                    <label for="editLocation">Location</label>
                    <input type="text" name="location" id="editLocation" required>
                </div>

                <div class="edit-form-group">
                    <label for="editStartDate">Start Date</label>
                    <input type="date" name="start_date" id="editStartDate" required>
                </div>

                <div class="edit-form-group">
                    <label for="editEndDate">End Date</label>
                    <input type="date" name="end_date" id="editEndDate" required>
                </div>

                <div class="edit-form-group">
                    <label for="editDeadline">Application Deadline</label>
                    <input type="date" name="application_deadline" id="editDeadline" required>
                </div>

                <div class="edit-form-group">
                    <label for="editSeverity">Severity</label>
                    <input type="text" name="severity" id="editSeverity" required>
                </div>

                <div class="edit-form-group">
                    <label for="editDuration">Duration</label>
                    <input type="text" name="duration" id="editDuration">
                </div>

                <div class="edit-form-group">
                    <label for="editVolunteers">Number of Volunteers Needed</label>
                    <input type="number" name="volunteers_needed" id="editVolunteers" min="1" step="1" required>
                </div>

                <div class="edit-form-group">
                    <label for="editRequirements">Volunteer Requirements</label>
                    <textarea name="volunteer_requirements" id="editRequirements" rows="3"></textarea>
                </div>

                <div class="edit-form-group">
                    <label for="editAdditionalInfo">Additional Information</label>
                    <textarea name="additional_info" id="editAdditionalInfo" rows="3"></textarea>
                </div>

                <div class="edit-modal-actions">
                    <button
                        type="button"
                        class="cancel-edit-button"
                        onclick="closeEditModal()"
                    >
                        Cancel
                    </button>

                    <button type="submit" class="update-button">
                        <i class="fa-solid fa-check"></i>
                        Update Assignment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>



<!-- ============================================================
     JAVASCRIPT
============================================================= -->

<script>


/* =========================================================
   VIEW DETAILS
========================================================= */

function showDetails(assignment)
{

    document.getElementById("modalTitle").textContent =
        assignment.title || "-";


    document.getElementById("modalDisaster").textContent =
        assignment.disaster_title || "-";


    document.getElementById("modalCategory").textContent =
        assignment.assignment_category || "-";


    document.getElementById("modalLocation").textContent =
        assignment.location || "-";


    document.getElementById("modalVolunteers").textContent =
        assignment.volunteers_needed || "-";


    document.getElementById("modalStart").textContent =
        assignment.start_date || "-";


    document.getElementById("modalEnd").textContent =
        assignment.end_date || "-";


    document.getElementById("modalDuration").textContent =
        assignment.duration || "-";


    document.getElementById("modalSeverity").textContent =
        assignment.severity || "-";


    document.getElementById("modalApplicationDeadline").textContent =
        assignment.application_deadline || "-";


    document.getElementById("modalDescription").textContent =
        assignment.description || "-";


    document.getElementById("modalRequirements").textContent =
        assignment.volunteer_requirements || "-";


    document.getElementById("modalAdditional").textContent =
        assignment.additional_info || "-";


    document.getElementById("detailsModal")
        .classList.add("show");

}



/* =========================================================
   CLOSE DETAILS MODAL
========================================================= */

function closeDetails(event)
{

    if (
        !event ||
        event.target.id === "detailsModal"
    ) {

        document.getElementById("detailsModal")
            .classList.remove("show");

    }

}



/* =========================================================
   OPEN EDIT MODAL
========================================================= */

function openEditModal(assignment)
{
    document.getElementById("editAssignmentId").value =
        assignment.assignment_id || "";

    document.getElementById("editAssignmentTitle").textContent =
        assignment.title || "-";

    document.getElementById("editTitle").value =
        assignment.title || "";

    document.getElementById("editCategory").value =
        assignment.assignment_category || "";

    document.getElementById("editDescription").value =
        assignment.description || "";

    document.getElementById("editLocation").value =
        assignment.location || "";

    document.getElementById("editStartDate").value =
        String(assignment.start_date || "").substring(0, 10);

    document.getElementById("editEndDate").value =
        String(assignment.end_date || "").substring(0, 10);

    document.getElementById("editDeadline").value =
        String(assignment.application_deadline || "").substring(0, 10);

    document.getElementById("editSeverity").value =
        assignment.severity || "";

    document.getElementById("editDuration").value =
        assignment.duration || "";

    document.getElementById("editVolunteers").value =
        assignment.volunteers_needed || "";

    document.getElementById("editRequirements").value =
        assignment.volunteer_requirements || "";

    document.getElementById("editAdditionalInfo").value =
        assignment.additional_info || "";

    document.getElementById("editModal")
        .classList.add("show");

    document.getElementById("editTitle").focus();
}



/* =========================================================
   CLOSE EDIT MODAL
========================================================= */

function closeEditModal(event)
{

    if (
        !event ||
        event.target.id === "editModal"
    ) {

        document.getElementById("editModal")
            .classList.remove("show");

    }

}



/* =========================================================
   ESCAPE KEY
========================================================= */

document.addEventListener(
    "keydown",
    function(event)
    {

        if (event.key === "Escape") {

            document.getElementById("detailsModal")
                .classList.remove("show");


            document.getElementById("editModal")
                .classList.remove("show");

        }

    }
);

</script>



<?php include "../layouts/footer.php"; ?>


</body>

</html>
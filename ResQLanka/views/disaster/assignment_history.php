
<?php

require_once "../../config/session.php";
require_once "../../controllers/VolunteerAssignmentController.php";

// Only district administrators can access this page.
requireRole("district_admin");

$assignmentController = new VolunteerAssignmentController();

$successMessage = "";
$errorMessage = "";
$historyRecords = [];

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
   LOAD ASSIGNMENT HISTORY FOR THIS DISTRICT
========================================================= */

try {

    $historyRecords = $assignmentController->getHistoryForDistrict();

} catch (Throwable $e) {

    error_log("Assignment history error: " . $e->getMessage());

    $errorMessage = "Unable to load assignment history.";
}

/* =========================================================
   FIELDS STORED IN THE PREVIOUS DATA SNAPSHOT
========================================================= */

$historyFields = [
    "title" => "Assignment Title",
    "assignment_category" => "Assignment Category",
    "description" => "Description",
    "location" => "Location",
    "start_date" => "Start Date",
    "end_date" => "End Date",
    "application_deadline" => "Application Deadline",
    "severity" => "Severity",
    "duration" => "Duration",
    "volunteers_needed" => "Volunteers Needed",
    "volunteer_requirements" => "Volunteer Requirements",
    "additional_info" => "Additional Information"
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Assignment History | ResQ Lanka</title>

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

    <!-- EXISTING ASSIGNMENT PAGE CSS -->
    <link
        rel="stylesheet"
        href="../../css/assignment_details.css"
    >

    <!-- ASSIGNMENT HISTORY PAGE CSS -->
    <link
        rel="stylesheet"
        href="../../css/assignment_history.css"
    >

</head>

<body>

    <?php include "../layouts/header.php"; ?>

    <?php include "../layouts/navbar.php"; ?>

    <div class="app-layout">

        <?php include "../layouts/district_admin_sidebar.php"; ?>

        <main class="main-content">

            <!-- PAGE HEADING -->
            <div class="page-heading">

                <div>

                    <div class="breadcrumb">

                        <span>Manage Disasters</span>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Volunteer Assignments</span>

                        <i class="fa-solid fa-chevron-right"></i>

                        <strong>Assignment History</strong>

                    </div>

                    <h2>Assignment History</h2>

                    <p>
                        View previous assignment information and
                        changes made by district administrators.
                    </p>

                </div>

                <a
                    href="assignment_details.php"
                    class="history-back-button"
                >
                    <i class="fa-solid fa-arrow-left"></i>
                    Back to Assignments
                </a>

            </div>

            <!-- ERROR MESSAGE -->
            <?php if ($errorMessage !== ""): ?>

                <div class="message error-message">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <span><?= escape($errorMessage) ?></span>

                </div>

            <?php endif; ?>

            <!-- HISTORY TABLE -->
            <section class="assignment-card">

                <div class="card-header">

                    <div>

                        <h3>Assignment Change Records</h3>

                        <p>
                            Previous assignment details saved before
                            an assignment was updated or deleted.
                        </p>

                    </div>

                    <div class="assignment-count">

                        <i class="fa-solid fa-clock-rotate-left"></i>

                        <span><?= count($historyRecords) ?></span>

                        History Records

                    </div>

                </div>

                <div class="table-wrapper">

                    <table class="assignment-table history-table">

                        <thead>

                            <tr>

                                <th>Assignment</th>

                                <th>Action</th>

                                <th>Admin ID</th>

                                <th>Previous Assignment Details</th>

                                <th>Date and Time</th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!empty($historyRecords)): ?>

                            <?php foreach ($historyRecords as $record): ?>

                                <?php

                                $previousData = json_decode(
                                    $record["previous_data"] ?? "",
                                    true
                                );

                                if (!is_array($previousData)) {
                                    $previousData = [];
                                }

                                $assignmentTitle =
                                    $previousData["title"]
                                    ?? $record["current_assignment_title"]
                                    ?? "Assignment #" . $record["assignment_id"];

                                $actionType = strtolower(
                                    trim($record["action_type"] ?? "")
                                );

                                $formattedDate = "-";

                                if (!empty($record["changed_at"])) {

                                    $timestamp = strtotime(
                                        $record["changed_at"]
                                    );

                                    if ($timestamp !== false) {
                                        $formattedDate = date(
                                            "d M Y, h:i A",
                                            $timestamp
                                        );
                                    }
                                }

                                ?>

                                <tr>

                                    <!-- ASSIGNMENT -->
                                    <td>

                                        <div class="assignment-title">

                                            <div class="assignment-icon">

                                                <i class="fa-solid fa-people-group"></i>

                                            </div>

                                            <div>

                                                <strong>
                                                    <?= escape($assignmentTitle) ?>
                                                </strong>

                                                <span>
                                                    Assignment ID:
                                                    <?= escape($record["assignment_id"]) ?>
                                                </span>

                                            </div>

                                        </div>

                                    </td>

                                    <!-- ACTION -->
                                    <td>

                                        <span class="history-action <?= $actionType === "deleted" ? "deleted" : "" ?>">

                                            <?= escape(
                                                ucfirst($actionType)
                                            ) ?>

                                        </span>

                                    </td>

                                    <!-- ADMIN ID -->
                                    <td>

                                        <?= escape($record["admin_id"]) ?>

                                    </td>

                                    <!-- PREVIOUS DATA -->
                                    <td>

                                        <div class="history-snapshot">

                                            <?php if (!empty($previousData)): ?>

                                                <?php foreach ($historyFields as $field => $label): ?>

                                                    <?php if (array_key_exists($field, $previousData)): ?>

                                                        <?php

                                                        $value = $previousData[$field];

                                                        if (is_array($value)) {
                                                            $value = implode(", ", $value);
                                                        } elseif (is_bool($value)) {
                                                            $value = $value ? "Yes" : "No";
                                                        }

                                                        ?>

                                                        <p>

                                                            <strong>
                                                                <?= escape($label) ?>:
                                                            </strong>

                                                            <?= escape(
                                                                $value === "" || $value === null
                                                                    ? "-"
                                                                    : $value
                                                            ) ?>

                                                        </p>

                                                    <?php endif; ?>

                                                <?php endforeach; ?>

                                            <?php else: ?>

                                                <p>
                                                    Previous assignment details
                                                    are not available.
                                                </p>

                                            <?php endif; ?>

                                        </div>

                                    </td>

                                    <!-- DATE -->
                                    <td>

                                        <div class="history-date">

                                            <i class="fa-regular fa-calendar"></i>

                                            <?= escape($formattedDate) ?>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="5">

                                    <div class="history-empty">

                                        <i class="fa-regular fa-folder-open"></i>

                                        <h3>No Assignment History</h3>

                                        <p>
                                            No assignment changes or deletions
                                            have been recorded for this district yet.
                                        </p>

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

</body>
</html>

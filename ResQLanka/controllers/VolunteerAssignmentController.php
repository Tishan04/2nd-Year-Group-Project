
<?php

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../models/VolunteerAssignment.php";

class VolunteerAssignmentController
{
    private VolunteerAssignment $assignmentModel;

    public function __construct()
    {
        $this->assignmentModel = new VolunteerAssignment();
    }

    /**
     * Get ongoing disasters belonging to the logged-in district.
     */
    public function getDisastersForDistrict(): array
    {
        requireRole("district_admin");

        $district = $_SESSION["district"] ?? "";

        if ($district === "") {
            return [];
        }

        return $this->assignmentModel->getDisastersForDistrict($district);
    }

    /**
     * Create a volunteer assignment.
     */
    public function createAssignment(array $postData): array
    {
        requireRole("district_admin");

        $district = $_SESSION["district"] ?? "";
        $createdBy = $_SESSION["user_id"] ?? null;

        if ($district === "" || !$createdBy) {
            return [
                "success" => false,
                "message" => "Your district administrator session could not be verified."
            ];
        }

        $disasterId = filter_var(
            $postData["disaster_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $title = trim($postData["title"] ?? "");
        $category = trim($postData["assignment_category"] ?? "");
        $description = trim($postData["description"] ?? "");
        $location = trim($postData["location"] ?? "");
        $startDate = trim($postData["start_date"] ?? "");
        $endDate = trim($postData["end_date"] ?? "");
        $applicationDeadline = trim($postData["application_deadline"] ?? "");
        $severity = trim($postData["severity"] ?? "");
        $duration = trim($postData["duration"] ?? "");

        $volunteersNeeded = filter_var(
            $postData["volunteers_needed"] ?? null,
            FILTER_VALIDATE_INT
        );

        $additionalInfo = trim($postData["additional_info"] ?? "");

        $requirements = $postData["volunteer_requirements"] ?? [];

        if (!is_array($requirements)) {
            $requirements = [];
        }

        $requirements = array_map("trim", $requirements);
        $requirements = array_filter($requirements);
        $requirementsText = implode(", ", $requirements);

        if (
            !$disasterId ||
            $title === "" ||
            $category === "" ||
            $description === "" ||
            $location === "" ||
            $startDate === "" ||
            $endDate === "" ||
            $applicationDeadline === "" ||
            $severity === "" ||
            $duration === "" ||
            !$volunteersNeeded ||
            $volunteersNeeded < 1 ||
            $requirementsText === ""
        ) {
            return [
                "success" => false,
                "message" => "Please complete all required fields."
            ];
        }

        try {
            $start = new DateTime($startDate);
            $end = new DateTime($endDate);
            $deadline = new DateTime($applicationDeadline);
            $today = new DateTime("today");

            if ($end < $start) {
                return [
                    "success" => false,
                    "message" => "The end date cannot be before the start date."
                ];
            }

            if ($deadline < $today) {
                return [
                    "success" => false,
                    "message" => "The application deadline cannot be in the past."
                ];
            }

            if ($deadline > $end) {
                return [
                    "success" => false,
                    "message" => "The application deadline cannot be after the end date."
                ];
            }
        } catch (Exception $e) {
            return [
                "success" => false,
                "message" => "Please enter valid dates."
            ];
        }

        // Confirm that the selected disaster belongs to this district.
        $districtDisasters = $this->assignmentModel
            ->getDisastersForDistrict($district);

        $belongsToDistrict = false;

        foreach ($districtDisasters as $disaster) {
            if ((int) $disaster["disaster_id"] === (int) $disasterId) {
                $belongsToDistrict = true;
                break;
            }
        }

        if (!$belongsToDistrict) {
            return [
                "success" => false,
                "message" => "You cannot create an assignment for this disaster."
            ];
        }

        $assignmentData = [
            "disaster_id" => $disasterId,
            "title" => $title,
            "assignment_category" => $category,
            "description" => $description,
            "location" => $location,
            "start_date" => $startDate,
            "end_date" => $endDate,
            "application_deadline" => $applicationDeadline,
            "severity" => $severity,
            "duration" => $duration,
            "volunteers_needed" => $volunteersNeeded,
            "volunteer_requirements" => $requirementsText,
            "additional_info" => $additionalInfo,
            "created_by" => $createdBy
        ];

        try {
            $assignmentId = $this->assignmentModel->create($assignmentData);

            if (!$assignmentId) {
                return [
                    "success" => false,
                    "message" => "The assignment could not be created."
                ];
            }

            return [
                "success" => true,
                "message" => "Volunteer assignment created successfully.",
                "assignment_id" => $assignmentId
            ];

        } catch (Throwable $e) {
            error_log("Volunteer assignment error: " . $e->getMessage());

            return [
                "success" => false,
                "message" => "An error occurred while creating the assignment."
            ];
        }
    }

    /**
     * Update an existing assignment belonging to the logged-in district.
     */
    public function updateAssignment(array $postData): array
    {
        requireRole("district_admin");

        $district = $_SESSION["district"] ?? "";
        $adminId = $_SESSION["user_id"] ?? null;

        if ($district === "" || !$adminId) {
            return [
                "success" => false,
                "message" => "Your district administrator session could not be verified."
            ];
        }

        $assignmentId = filter_var(
            $postData["assignment_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$assignmentId || $assignmentId < 1) {
            return [
                "success" => false,
                "message" => "Invalid assignment ID."
            ];
        }

        // Confirm that this assignment belongs to the administrator's district.
        $existingAssignment = $this->assignmentModel->findForDistrict(
            $assignmentId,
            $district
        );

        if (!$existingAssignment) {
            return [
                "success" => false,
                "message" => "Assignment not found in your district."
            ];
        }

        $title = trim($postData["title"] ?? "");
        $category = trim($postData["assignment_category"] ?? "");
        $description = trim($postData["description"] ?? "");
        $location = trim($postData["location"] ?? "");
        $startDate = trim($postData["start_date"] ?? "");
        $endDate = trim($postData["end_date"] ?? "");
        $applicationDeadline = trim($postData["application_deadline"] ?? "");
        $severity = trim($postData["severity"] ?? "");
        $duration = trim($postData["duration"] ?? "");

        $volunteersNeeded = filter_var(
            $postData["volunteers_needed"] ?? null,
            FILTER_VALIDATE_INT
        );

        $additionalInfo = trim($postData["additional_info"] ?? "");

        // Accept requirements submitted as an array or comma-separated text.
        $requirements = $postData["volunteer_requirements"] ?? [];

        if (is_array($requirements)) {
            $requirements = array_map("trim", $requirements);
            $requirements = array_filter($requirements);
            $requirementsText = implode(", ", $requirements);
        } else {
            $requirementsText = trim($requirements);
        }

        if (
            $title === "" ||
            $category === "" ||
            $description === "" ||
            $location === "" ||
            $startDate === "" ||
            $endDate === "" ||
            $applicationDeadline === "" ||
            $severity === "" ||
            $duration === "" ||
            !$volunteersNeeded ||
            $volunteersNeeded < 1 ||
            $requirementsText === ""
        ) {
            return [
                "success" => false,
                "message" => "Please complete all required fields."
            ];
        }

        // Validate dates.
        try {
            $start = new DateTime($startDate);
            $end = new DateTime($endDate);
            $deadline = new DateTime($applicationDeadline);
            $today = new DateTime("today");

            if ($end < $start) {
                return [
                    "success" => false,
                    "message" => "The end date cannot be before the start date."
                ];
            }

            if ($deadline < $today) {
                return [
                    "success" => false,
                    "message" => "The application deadline cannot be in the past."
                ];
            }

            if ($deadline > $end) {
                return [
                    "success" => false,
                    "message" => "The application deadline cannot be after the end date."
                ];
            }
        } catch (Exception $e) {
            return [
                "success" => false,
                "message" => "Please enter valid dates."
            ];
        }

        $assignmentData = [
            "title" => $title,
            "assignment_category" => $category,
            "description" => $description,
            "location" => $location,
            "start_date" => $startDate,
            "end_date" => $endDate,
            "application_deadline" => $applicationDeadline,
            "severity" => $severity,
            "duration" => $duration,
            "volunteers_needed" => $volunteersNeeded,
            "volunteer_requirements" => $requirementsText,
            "additional_info" => $additionalInfo
        ];

        try {
            $updated = $this->assignmentModel->updateForDistrict(
                $assignmentId,
                $district,
                (int) $adminId,
                $assignmentData
            );

            if (!$updated) {
                return [
                    "success" => false,
                    "message" => "The assignment could not be updated."
                ];
            }

            return [
                "success" => true,
                "message" => "Volunteer assignment updated successfully."
            ];

        } catch (Throwable $e) {
            error_log("Assignment update error: " . $e->getMessage());

            return [
                "success" => false,
                "message" => "An error occurred while updating the assignment."
            ];
        }
    }

    /**
     * Soft-delete an assignment belonging to the logged-in district.
     */
    public function deleteAssignment(array $postData): array
    {
        requireRole("district_admin");

        $district = $_SESSION["district"] ?? "";
        $adminId = $_SESSION["user_id"] ?? null;

        if ($district === "" || !$adminId) {
            return [
                "success" => false,
                "message" => "Your district administrator session could not be verified."
            ];
        }

        $assignmentId = filter_var(
            $postData["assignment_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$assignmentId || $assignmentId < 1) {
            return [
                "success" => false,
                "message" => "Invalid assignment ID."
            ];
        }

        try {
            $deleted = $this->assignmentModel->softDeleteForDistrict(
                $assignmentId,
                $district,
                (int) $adminId
            );

            if (!$deleted) {
                return [
                    "success" => false,
                    "message" => "The assignment could not be deleted."
                ];
            }

            return [
                "success" => true,
                "message" => "Volunteer assignment deleted successfully."
            ];

        } catch (RuntimeException $e) {
            return [
                "success" => false,
                "message" => $e->getMessage()
            ];

        } catch (Throwable $e) {
            error_log("Assignment deletion error: " . $e->getMessage());

            return [
                "success" => false,
                "message" => "An error occurred while deleting the assignment."
            ];
        }
    }

    /**
     * Get assignment history for the logged-in district.
     */
    public function getHistoryForDistrict(): array
    {
        requireRole("district_admin");

        $district = $_SESSION["district"] ?? "";

        if ($district === "") {
            return [];
        }

        return $this->assignmentModel->getHistoryForDistrict($district);
    }
}

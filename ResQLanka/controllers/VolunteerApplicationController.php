
<?php

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../models/VolunteerApplication.php";

class VolunteerApplicationController
{
    private VolunteerApplication $applicationModel;

    public function __construct()
    {
        $this->applicationModel = new VolunteerApplication();
    }

    /**
     * Get assignment details for the application page.
     */
    public function getAssignment(int $assignmentId): ?array
    {
        requireRole("registered_user");

        if ($assignmentId <= 0) {
            return null;
        }

        return $this->applicationModel->findAssignment($assignmentId);
    }

    /**
     * Submit a volunteer application.
     */
    public function submitApplication(array $postData): array
    {
        requireRole("registered_user");

        $userId = (int) ($_SESSION["user_id"] ?? 0);

        if ($userId <= 0) {
            return [
                "success" => false,
                "message" => "Please log in before submitting an application."
            ];
        }

        // Read application form values.
        $assignmentId = filter_var(
            $postData["assignment_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $contactNumber = trim($postData["contact_number"] ?? "");
        $availability = trim($postData["availability"] ?? "");
        $canTravel = trim($postData["can_travel"] ?? "");
        $comfortableWithFuel = trim(
            $postData["comfortable_with_fuel"] ?? ""
        );

        $additionalNote = trim($postData["additional_note"] ?? "");

        $agreedToTerms = $postData["agreed_to_terms"] ?? null;

        // Convert selected skills into a string for the model.
        $skills = $postData["skills_experience"] ?? [];

        if (!is_array($skills)) {
            $skills = [];
        }

        $skills = array_map("trim", $skills);
        $skills = array_filter($skills);

        $skillsText = implode(", ", $skills);

        // Prepare data for the model.
        $applicationData = [
            "assignment_id" => $assignmentId,
            "contact_number" => $contactNumber,
            "availability" => $availability,
            "can_travel" => $canTravel,
            "comfortable_with_fuel" => $comfortableWithFuel,
            "skills_experience" => $skillsText,
            "additional_note" => $additionalNote,
            "agreed_to_terms" => $agreedToTerms
        ];

        try {

            // The model checks:
            // - Whether the assignment is open.
            // - Whether the application deadline has passed.
            // - Whether the volunteer has already applied.
            // - Whether all required fields are valid.
            $applicationId = $this->applicationModel->apply(
                $userId,
                $applicationData
            );

            return [
                "success" => true,
                "message" => "Your volunteer application was submitted successfully.",
                "application_id" => $applicationId
            ];

        } catch (InvalidArgumentException $e) {

            return [
                "success" => false,
                "message" => $e->getMessage()
            ];

        } catch (Throwable $e) {

            error_log("Volunteer application error: " . $e->getMessage());

            return [
                "success" => false,
                "message" => "An error occurred while submitting your application. Please try again."
            ];
        }
    }
}


<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/UserTier.php";

class VolunteerApplication
{
    private PDO $conn;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->connect();
    }

    /*
     * Check whether a volunteer has already applied
     * for a particular assignment.
     */
    public function hasAlreadyApplied(
        int $userId,
        int $assignmentId
    ): bool {
        $sql = "
            SELECT application_id
            FROM volunteer_application
            WHERE user_id = :user_id
              AND assignment_id = :assignment_id
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "user_id" => $userId,
            "assignment_id" => $assignmentId
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC) !== false;
    }

    /*
     * Compatibility method for pages/controllers that use hasApplied().
     */
    public function hasApplied(
        int $userId,
        int $assignmentId
    ): bool {
        return $this->hasAlreadyApplied($userId, $assignmentId);
    }

    /*
     * Get an assignment that is still accepting applications.
     * Also checks the linked disaster status.
     */
    public function getOpenAssignment(int $assignmentId): ?array
    {
        $sql = "
            SELECT
                a.*,
                d.title AS disaster_title,
                d.district AS disaster_district,
                d.status AS disaster_status
            FROM volunteer_assignment a
            INNER JOIN disaster d
                ON d.disaster_id = a.disaster_id
            WHERE a.assignment_id = :assignment_id
              AND a.deleted_at IS NULL
              AND LOWER(TRIM(a.status))
                    NOT IN ('completed', 'cancelled')
              AND LOWER(TRIM(d.status))
                    NOT IN ('completed', 'resolved', 'cancelled')
              AND a.application_deadline >= CURDATE()
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "assignment_id" => $assignmentId
        ]);

        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

        return $assignment ?: null;
    }

/*
 * Find one assignment using its assignment ID.
 * This is used when displaying the volunteer application form.
 */
    
/*
 * Find one assignment using its assignment ID.
 * This is used when displaying the volunteer application form.
 */
    public function findAssignment(int $assignmentId): ?array
   {
    $sql = "
        SELECT
            a.*,

            a.title AS assignment_title,
            a.location AS assignment_location,
            a.description AS assignment_description,
            a.duration AS assignment_duration,

            d.title AS disaster_title,
            d.location AS disaster_location,
            d.district AS disaster_district,
            d.status AS disaster_status

        FROM volunteer_assignment a

        INNER JOIN disaster d
            ON d.disaster_id = a.disaster_id

        WHERE a.assignment_id = :assignment_id
          AND a.deleted_at IS NULL

        LIMIT 1
    ";

    $stmt = $this->conn->prepare($sql);

    $stmt->execute([
        "assignment_id" => $assignmentId
    ]);

    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    return $assignment ?: null;
   }



    /*
     * Submit a volunteer application.
     * The user ID must come from the login session.
     */
    public function apply(int $userId, array $data): int
    {
        if ($userId <= 0) {
            throw new RuntimeException(
                "Please log in before applying."
            );
        }

        $assignmentId = (int) ($data["assignment_id"] ?? 0);

        if ($assignmentId <= 0) {
            throw new RuntimeException("Invalid assignment.");
        }

        $requiredFields = [
            "contact_number",
            "availability",
            "can_travel",
            "comfortable_with_fuel",
            "skills_experience"
        ];

        $values = [];

        foreach ($requiredFields as $field) {
            $value = $data[$field] ?? "";

            if (!is_scalar($value) || trim((string) $value) === "") {
                throw new RuntimeException(
                    "Please complete all required application fields."
                );
            }

            $values[$field] = trim((string) $value);
        }

        if (
            !in_array($values["can_travel"], ["Yes", "No"], true)
        ) {
            throw new RuntimeException(
                "Invalid travel selection."
            );
        }

        if (
            !in_array(
                $values["comfortable_with_fuel"],
                ["Yes", "No"],
                true
            )
        ) {
            throw new RuntimeException(
                "Invalid fuel selection."
            );
        }

        $agreedToTerms = $data["agreed_to_terms"] ?? 0;

        if (!in_array($agreedToTerms, [1, "1", true, "on"], true)) {
            throw new RuntimeException(
                "You must agree to the application terms."
            );
        }

        $additionalNote = $data["additional_note"] ?? "";

        if (!is_scalar($additionalNote)) {
            throw new RuntimeException(
                "Invalid additional information."
            );
        }

        $additionalNote = trim((string) $additionalNote);

        try {
            $this->conn->beginTransaction();

            /*
             * Lock the assignment while checking its status,
             * deadline and duplicate applications.
             */
            $assignmentSql = "
                SELECT
                    a.assignment_id,
                    a.status AS assignment_status,
                    a.application_deadline,
                    a.deleted_at,
                    d.status AS disaster_status
                FROM volunteer_assignment a
                INNER JOIN disaster d
                    ON d.disaster_id = a.disaster_id
                WHERE a.assignment_id = :assignment_id
                FOR UPDATE
            ";

            $assignmentStmt = $this->conn->prepare($assignmentSql);

            $assignmentStmt->execute([
                "assignment_id" => $assignmentId
            ]);

            $assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);

            if (!$assignment || !empty($assignment["deleted_at"])) {
                throw new RuntimeException(
                    "This assignment is no longer available."
                );
            }

            $assignmentStatus = strtolower(
                trim($assignment["assignment_status"])
            );

            $disasterStatus = strtolower(
                trim($assignment["disaster_status"])
            );

            if (
                in_array(
                    $assignmentStatus,
                    ["completed", "cancelled"],
                    true
                )
            ) {
                throw new RuntimeException(
                    "Applications are closed for this assignment."
                );
            }

            if (
                in_array(
                    $disasterStatus,
                    ["completed", "resolved", "cancelled"],
                    true
                )
            ) {
                throw new RuntimeException(
                    "Applications are closed for this disaster."
                );
            }

            if (
                $assignment["application_deadline"] < date("Y-m-d")
            ) {
                throw new RuntimeException(
                    "The application deadline has passed."
                );
            }

            /*
             * Prevent duplicate applications.
             */
            if ($this->hasAlreadyApplied($userId, $assignmentId)) {
                throw new RuntimeException(
                    "You have already applied for this assignment."
                );
            }

            /*
             * Insert the application with Pending status.
             */
            $insertSql = "
                INSERT INTO volunteer_application (
                    assignment_id,
                    user_id,
                    contact_number,
                    availability,
                    can_travel,
                    comfortable_with_fuel,
                    skills_experience,
                    additional_note,
                    agreed_to_terms,
                    status
                )
                VALUES (
                    :assignment_id,
                    :user_id,
                    :contact_number,
                    :availability,
                    :can_travel,
                    :comfortable_with_fuel,
                    :skills_experience,
                    :additional_note,
                    1,
                    'Pending'
                )
            ";

            $insertStmt = $this->conn->prepare($insertSql);

            $insertStmt->execute([
                "assignment_id" => $assignmentId,
                "user_id" => $userId,
                "contact_number" => $values["contact_number"],
                "availability" => $values["availability"],
                "can_travel" => $values["can_travel"],
                "comfortable_with_fuel" =>
                    $values["comfortable_with_fuel"],
                "skills_experience" =>
                    $values["skills_experience"],
                "additional_note" =>
                    $additionalNote !== "" ? $additionalNote : null
            ]);

            $applicationId = (int) $this->conn->lastInsertId();

            $this->conn->commit();

            return $applicationId;

        } catch (Throwable $e) {

            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            throw $e;
        }
    }

    /*
     * Compatibility method for existing code that calls create().
     */
    public function create(array $data): int
    {
        $userId = (int) ($data["user_id"] ?? 0);

        return $this->apply($userId, $data);
    }

    /*
     * Get all applications submitted by one volunteer.
     */
    public function getApplicationsForVolunteer(int $userId): array
    {
        $sql = "
            SELECT
                app.*,
                a.title AS assignment_title,
                a.assignment_category,
                a.location AS assignment_location,
                a.start_date,
                a.end_date,
                a.status AS assignment_status,
                cert.certificate_id,
                cert.certificate_number,
                cert.issued_at AS certificate_issued_at
            FROM volunteer_application app
            INNER JOIN volunteer_assignment a
                ON a.assignment_id = app.assignment_id
            LEFT JOIN volunteer_certificates cert
                ON cert.application_id = app.application_id
               AND cert.user_id = app.user_id
               AND cert.assignment_id = app.assignment_id
            WHERE app.user_id = :user_id
            ORDER BY app.applied_at DESC
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "user_id" => $userId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /*
     * Compatibility method for existing code that calls
     * getApplicationsByUser().
     */
    public function getApplicationsByUser(int $userId): array
    {
        return $this->getApplicationsForVolunteer($userId);
    }

    /*
     * Get applications belonging to a district.
     * District access is checked through the disaster record.
     */
    public function getApplicationsForDistrict(string $district): array
    {
        if (trim($district) === "") {
            throw new RuntimeException(
                "District information is missing."
            );
        }

        $sql = "
            SELECT
                app.*,
                u.first_name,
                u.last_name,
                u.email,
                u.phone,
                a.title AS assignment_title,
                a.assignment_category,
                a.location AS assignment_location,
                a.volunteers_needed,
                d.district
            FROM volunteer_application app
            INNER JOIN users u
                ON u.user_id = app.user_id
            INNER JOIN volunteer_assignment a
                ON a.assignment_id = app.assignment_id
            INNER JOIN disaster d
                ON d.disaster_id = a.disaster_id
            WHERE LOWER(TRIM(d.district)) =
                  LOWER(TRIM(:district))
            ORDER BY app.applied_at DESC
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "district" => $district
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /*
     * Find one application using its ID.
     */
    public function find(int $applicationId): ?array
    {
        $sql = "
            SELECT
                app.*,
                u.first_name,
                u.last_name,
                u.email,
                u.phone,
                a.title AS assignment_title,
                a.assignment_category,
                a.volunteers_needed,
                a.volunteer_requirements,
                a.location AS assignment_location,
                d.district AS disaster_district
            FROM volunteer_application app
            INNER JOIN users u
                ON u.user_id = app.user_id
            INNER JOIN volunteer_assignment a
                ON a.assignment_id = app.assignment_id
            INNER JOIN disaster d
                ON d.disaster_id = a.disaster_id
            WHERE app.application_id = :application_id
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "application_id" => $applicationId
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        return $application ?: null;
    }

    /*
     * Find one application belonging to a specific district.
     * Use this method when displaying application details to admins.
     */
    public function findForDistrict(
        int $applicationId,
        string $district
    ): ?array {
        $sql = "
            SELECT
                app.*,
                u.first_name,
                u.last_name,
                u.email,
                u.phone,
                a.title AS assignment_title,
                a.assignment_category,
                a.volunteers_needed,
                a.volunteer_requirements,
                a.location AS assignment_location,
                d.district AS disaster_district
            FROM volunteer_application app
            INNER JOIN users u
                ON u.user_id = app.user_id
            INNER JOIN volunteer_assignment a
                ON a.assignment_id = app.assignment_id
            INNER JOIN disaster d
                ON d.disaster_id = a.disaster_id
            WHERE app.application_id = :application_id
              AND LOWER(TRIM(d.district)) =
                  LOWER(TRIM(:district))
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "application_id" => $applicationId,
            "district" => $district
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        return $application ?: null;
    }

    /*
     * Count volunteers already approved or in progress
     * for one assignment.
     */
    public function countApprovedForAssignment(
        int $assignmentId
    ): int {
        $sql = "
            SELECT COUNT(*)
            FROM volunteer_application
            WHERE assignment_id = :assignment_id
              AND status IN ('Approved', 'In Progress')
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "assignment_id" => $assignmentId
        ]);

        return (int) $stmt->fetchColumn();
    }

    /*
     * Approve or reject an application.
     * Only a district administrator managing the relevant
     * disaster district should call this method.
     */
    public function reviewApplication(
        int $applicationId,
        string $decision,
        string $district
    ): bool {
        if (
            !in_array($decision, ["Approved", "Rejected"], true)
        ) {
            throw new RuntimeException(
                "Invalid application decision."
            );
        }

        if (trim($district) === "") {
            throw new RuntimeException(
                "District information is missing."
            );
        }

        try {
            $this->conn->beginTransaction();

            /*
             * Find the assignment and verify its district.
             */
            $lookupSql = "
                SELECT
                    app.assignment_id
                FROM volunteer_application app
                INNER JOIN volunteer_assignment a
                    ON a.assignment_id = app.assignment_id
                INNER JOIN disaster d
                    ON d.disaster_id = a.disaster_id
                WHERE app.application_id = :application_id
                  AND LOWER(TRIM(d.district)) =
                      LOWER(TRIM(:district))
                LIMIT 1
            ";

            $lookupStmt = $this->conn->prepare($lookupSql);

            $lookupStmt->execute([
                "application_id" => $applicationId,
                "district" => $district
            ]);

            $lookup = $lookupStmt->fetch(PDO::FETCH_ASSOC);

            if (!$lookup) {
                throw new RuntimeException(
                    "Application not found in your district."
                );
            }

            $assignmentId = (int) $lookup["assignment_id"];

            /*
             * Lock the assignment row to prevent two administrators
             * from exceeding its volunteer capacity simultaneously.
             */
            $lockAssignmentSql = "
                SELECT
                   a.volunteers_needed,
                   a.status AS assignment_status,
                   a.application_deadline,
                   d.status AS disaster_status
                FROM volunteer_assignment a
                INNER JOIN disaster d
                ON d.disaster_id = a.disaster_id
                WHERE a.assignment_id = :assignment_id
                FOR UPDATE
            ";

            $lockAssignmentStmt =
                $this->conn->prepare($lockAssignmentSql);

            $lockAssignmentStmt->execute([
                "assignment_id" => $assignmentId
            ]);

            $assignment = $lockAssignmentStmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$assignment) {
                throw new RuntimeException(
                    "Assignment not found."
                );
            }

            if ($decision === "Approved") {

                $assignmentStatus = strtolower(
                trim($assignment["assignment_status"])
                );

                $disasterStatus = strtolower(
                trim($assignment["disaster_status"])
                );

                if (
                   in_array(
                   $assignmentStatus,
                   ["completed", "cancelled"],
                   true
                   )
               
                ) {
                 throw new RuntimeException(
                 "This assignment is no longer accepting volunteers."
                  );
                }

                if (
                  in_array(
                  $disasterStatus,
                  ["completed", "resolved", "cancelled"],
                  true
                  )
                ) {
                   throw new RuntimeException(
                   "This disaster is no longer active."
                   );
                }

                if ($assignment["application_deadline"] < date("Y-m-d")) {
                   throw new RuntimeException(
                     "The application deadline has passed."
                    );
                }
            }


            /*
             * Lock and check the application.
             */
            $applicationSql = "
                SELECT application_id, status
                FROM volunteer_application
                WHERE application_id = :application_id
                  AND assignment_id = :assignment_id
                FOR UPDATE
            ";

            $applicationStmt =
                $this->conn->prepare($applicationSql);

            $applicationStmt->execute([
                "application_id" => $applicationId,
                "assignment_id" => $assignmentId
            ]);

            $application = $applicationStmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$application) {
                throw new RuntimeException(
                    "Application not found."
                );
            }

            if ($application["status"] !== "Pending") {
                throw new RuntimeException(
                    "This application has already been reviewed."
                );
            }

            /*
             * Check capacity before approving.
             */
            if ($decision === "Approved") {

                $acceptedCount = $this->countApprovedForAssignment(
                    $assignmentId
                );

                $capacity = (int) $assignment["volunteers_needed"];

                if ($acceptedCount >= $capacity) {
                    throw new RuntimeException(
                        "This assignment has reached its volunteer capacity."
                    );
                }
            }

            /*
             * Update application status.
             */
            $updateSql = "
                UPDATE volunteer_application
                SET status = :new_status
                WHERE application_id = :application_id
                  AND status = 'Pending'
            ";

            $updateStmt = $this->conn->prepare($updateSql);

            $updateStmt->execute([
                "new_status" => $decision,
                "application_id" => $applicationId
            ]);

            if ($updateStmt->rowCount() !== 1) {
                throw new RuntimeException(
                    "The application could not be updated."
                );
            }

            $this->conn->commit();

            return true;

        } catch (Throwable $e) {

            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            throw $e;
        }
    }

    /*
     * Mark one approved/in-progress application as completed.
     * The district is checked through the linked disaster.
     */
    public function markApplicationCompleted(
        int $applicationId,
        string $district
    ): bool {
        if ($applicationId <= 0) {
            throw new RuntimeException("Invalid application selected.");
        }

        if (trim($district) === "") {
            throw new RuntimeException("District information is missing.");
        }

        try {
            $this->conn->beginTransaction();

            /*
             * Find the application and verify its district.
             */
            $lookupSql = "
                SELECT
                    app.assignment_id,
                    app.user_id,
                    a.assignment_category
                FROM volunteer_application app
                INNER JOIN volunteer_assignment a
                    ON a.assignment_id = app.assignment_id
                INNER JOIN disaster d
                    ON d.disaster_id = a.disaster_id
                WHERE app.application_id = :application_id
                  AND LOWER(TRIM(d.district)) = LOWER(TRIM(:district))
                LIMIT 1
            ";

            $lookupStmt = $this->conn->prepare($lookupSql);
            $lookupStmt->execute([
                "application_id" => $applicationId,
                "district" => $district
            ]);

            $lookup = $lookupStmt->fetch(PDO::FETCH_ASSOC);

            if (!$lookup) {
                throw new RuntimeException(
                    "Application not found in your district."
                );
            }

            if ($lookup["user_id"] === null) {
                throw new RuntimeException(
                    "Cannot award points because the volunteer user ID is missing."
                );
            }

            $assignmentId = (int) $lookup["assignment_id"];
            $userId = (int) $lookup["user_id"];

            $assignmentCategory = strtolower(
                trim((string) $lookup["assignment_category"])
            );

            /*
             * Points awarded according to assignment category.
             */
            $pointsByCategory = [
                "rescue" => 100,
                "medical assistance" => 100,
                "relief distribution" => 75,
                "food distribution" => 75,
                "clean-up" => 75,
                "shelter support" => 50,
                "other" => 50
            ];

            if (!isset($pointsByCategory[$assignmentCategory])) {
                throw new RuntimeException(
                    "Invalid assignment category. Points cannot be awarded."
                );
            }

            $pointsToAward = $pointsByCategory[$assignmentCategory];

            if ($userId <= 0) {
                throw new RuntimeException("Invalid volunteer user ID.");
            }

            /*
             * Lock the assignment row.
             */
            $lockAssignmentSql = "
                SELECT assignment_id
                FROM volunteer_assignment
                WHERE assignment_id = :assignment_id
                FOR UPDATE
            ";

            $lockAssignmentStmt = $this->conn->prepare($lockAssignmentSql);
            $lockAssignmentStmt->execute([
                "assignment_id" => $assignmentId
            ]);

            if (!$lockAssignmentStmt->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException("Assignment not found.");
            }

            /*
             * Lock the application and verify its current status.
             */
            $applicationSql = "
                SELECT application_id, user_id, status
                FROM volunteer_application
                WHERE application_id = :application_id
                  AND assignment_id = :assignment_id
                FOR UPDATE
            ";

            $applicationStmt = $this->conn->prepare($applicationSql);
            $applicationStmt->execute([
                "application_id" => $applicationId,
                "assignment_id" => $assignmentId
            ]);

            $application = $applicationStmt->fetch(PDO::FETCH_ASSOC);

            if (!$application) {
                throw new RuntimeException("Application not found.");
            }

            if ($application["status"] !== "Approved") {
                if ($application["status"] === "Completed") {
                    throw new RuntimeException(
                        "This application has already been marked as completed."
                    );
                }

                throw new RuntimeException(
                    "Only approved applications can be marked as completed."
                );
            }

            if (
                $application["user_id"] === null ||
                (int) $application["user_id"] !== $userId
            ) {
                throw new RuntimeException(
                    "The volunteer information does not match the application."
                );
            }

            /*
             * Check whether this volunteer already received
             * points for this assignment.
             */
            $duplicateSql = "
                SELECT history_id
                FROM volunteer_points_history
                WHERE user_id = :user_id
                  AND assignment_id = :assignment_id
                LIMIT 1
            ";

            $duplicateStmt = $this->conn->prepare($duplicateSql);
            $duplicateStmt->execute([
                "user_id" => $userId,
                "assignment_id" => $assignmentId
            ]);

            if ($duplicateStmt->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException(
                    "This volunteer has already received points for this assignment."
                );
            }

            /*
             * Mark the application as completed and save
             * the actual completion date.
             */
            $updateSql = "
                UPDATE volunteer_application
                SET
                    status = 'Completed',
                    completed_at = CURRENT_TIMESTAMP
                WHERE application_id = :application_id
                  AND assignment_id = :assignment_id
                  AND status = 'Approved'
            ";

            $updateStmt = $this->conn->prepare($updateSql);
            $updateStmt->execute([
                "application_id" => $applicationId,
                "assignment_id" => $assignmentId
            ]);

            if ($updateStmt->rowCount() !== 1) {
                throw new RuntimeException(
                    "The application could not be marked as completed."
                );
            }

            /*
             * Generate a certificate number for this application.
             */

            $completionYear = date("Y");
            $certificateNumber =
                "RL-CERT-" .
                $completionYear .
                "-" .
                str_pad(
                    (string) $applicationId,
                    8,
                    "0",
                    STR_PAD_LEFT
                );

            /*
             * Create the certificate record.
             * issued_at is populated automatically by MySQL.
             */
            $certificateSql = "
                INSERT INTO volunteer_certificates (
                    certificate_number,
                    application_id,
                    user_id,
                    assignment_id
                )
                VALUES (
                    :certificate_number,
                    :application_id,
                    :user_id,
                    :assignment_id
                )
            ";

            $certificateStmt = $this->conn->prepare($certificateSql);
            $certificateStmt->execute([
                "certificate_number" => $certificateNumber,
                "application_id" => $applicationId,
                "user_id" => $userId,
                "assignment_id" => $assignmentId
            ]);

            /*
             * Award points according to the assignment category.
             */
            $pointsSql = "
                UPDATE users
                SET points = points + :points
                WHERE user_id = :user_id
            ";

            $pointsStmt = $this->conn->prepare($pointsSql);
            $pointsStmt->execute([
                "points" => $pointsToAward,
                "user_id" => $userId
            ]);

            if ($pointsStmt->rowCount() !== 1) {
                throw new RuntimeException(
                    "Volunteer points could not be updated."
                );
            }

            /*
             * Record the points transaction.
             */
            $historySql = "
                INSERT INTO volunteer_points_history (
                    user_id,
                    assignment_id,
                    application_id,
                    points_awarded
                )
                VALUES (
                    :user_id,
                    :assignment_id,
                    :application_id,
                    :points_awarded
                )
            ";

            $historyStmt = $this->conn->prepare($historySql);
            $historyStmt->execute([
                "user_id" => $userId,
                "assignment_id" => $assignmentId,
                "application_id" => $applicationId,
                "points_awarded" => $pointsToAward
            ]);

            /*
             * Update the volunteer's tier after awarding points.
             */
            $tierModel = new UserTier($this->conn);
            $tierModel->updateTierForUser($userId);

            /*
             * Commit all operations together.
             */
            $this->conn->commit();

            return true;

        } catch (Throwable $e) {

            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            throw $e;
        }
    }


    /*
     * Count completed applications for one volunteer.
     * This can be used to display their completed assignment count.
     */
    public function countCompletedForVolunteer(int $userId): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM volunteer_application
            WHERE user_id = :user_id
              AND status = 'Completed'
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "user_id" => $userId
        ]);

        return (int) $stmt->fetchColumn();
    }

    /*
     * Get the number of active assignments for a volunteer.
     * A volunteer is Available when this count is zero.
     */
    public function countActiveForVolunteer(int $userId): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM volunteer_application
            WHERE user_id = :user_id
              AND status IN ('Approved', 'In Progress')
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "user_id" => $userId
        ]);

        return (int) $stmt->fetchColumn();
    }


/*
 * Get points history for one volunteer.
 * Newest points award appears first.
 */
    public function getPointsHistoryForVolunteer(int $userId): array
    {
        if ($userId <= 0) {
        throw new RuntimeException("Invalid volunteer ID.");
        }

        $sql = "
         SELECT
            ph.history_id,
            ph.user_id,
            ph.assignment_id,
            ph.application_id,
            ph.points_awarded,
            ph.awarded_at,
            a.title AS assignment_title
         FROM volunteer_points_history ph
         INNER JOIN volunteer_assignment a
            ON a.assignment_id = ph.assignment_id
         WHERE ph.user_id = :user_id
         ORDER BY ph.awarded_at DESC, ph.history_id DESC
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
         "user_id" => $userId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

}

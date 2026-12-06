
<?php

require_once __DIR__ . "/../config/database.php";

class VolunteerAssignment
{
    private PDO $conn;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->connect();
    }

    /**
     * Get ongoing disasters belonging to a district.
     */
    public function getDisastersForDistrict(string $district): array
    {
        $sql = "
            SELECT
                disaster_id,
                title,
                disaster_type,
                description,
                location,
                district,
                priority,
                status
            FROM disaster
            WHERE LOWER(TRIM(district)) = LOWER(TRIM(:district))
              AND status = 'Ongoing'
            ORDER BY created_at DESC
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            "district" => $district
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find an assignment using its ID.
     */
    public function find(int $assignmentId): ?array
    {
        $sql = "
            SELECT
                va.*,
                d.title AS disaster_title,
                d.district AS disaster_district,
                d.status AS disaster_status
            FROM volunteer_assignment va
            INNER JOIN disaster d
                ON d.disaster_id = va.disaster_id
            WHERE va.assignment_id = :assignment_id
            AND va.deleted_at IS NULL
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            "assignment_id" => $assignmentId
        ]);

        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

        return $assignment ?: null;
    }

    /**
     * Create a new volunteer assignment.
     */
    public function create(array $data): int
    {
        $sql = "
            INSERT INTO volunteer_assignment (
                disaster_id,
                title,
                assignment_category,
                description,
                location,
                start_date,
                end_date,
                application_deadline,
                severity,
                duration,
                volunteers_needed,
                volunteer_requirements,
                additional_info,
                status,
                created_by
            )
            VALUES (
                :disaster_id,
                :title,
                :assignment_category,
                :description,
                :location,
                :start_date,
                :end_date,
                :application_deadline,
                :severity,
                :duration,
                :volunteers_needed,
                :volunteer_requirements,
                :additional_info,
                'Ongoing',
                :created_by
            )
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "disaster_id" => $data["disaster_id"],
            "title" => $data["title"],
            "assignment_category" => $data["assignment_category"],
            "description" => $data["description"],
            "location" => $data["location"],
            "start_date" => $data["start_date"],
            "end_date" => $data["end_date"],
            "application_deadline" => $data["application_deadline"],
            "severity" => $data["severity"],
            "duration" => $data["duration"],
            "volunteers_needed" => $data["volunteers_needed"],
            "volunteer_requirements" => $data["volunteer_requirements"],
            "additional_info" => $data["additional_info"] ?? null,
            "created_by" => $data["created_by"]
        ]);

        return (int) $this->conn->lastInsertId();
    }

    /**
     * Get active assignments belonging to a district.
     * Soft-deleted assignments are excluded.
     */
    public function getAssignmentsForDistrict(string $district): array
    {
        $sql = "
            SELECT
                va.*,
                d.title AS disaster_title,
                d.district AS disaster_district,
                d.status AS disaster_status
            FROM volunteer_assignment va
            INNER JOIN disaster d
                ON d.disaster_id = va.disaster_id
            WHERE LOWER(TRIM(d.district)) = LOWER(TRIM(:district))
              AND va.deleted_at IS NULL
            ORDER BY va.created_at DESC
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            "district" => $district
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find an active assignment belonging to a district.
     */
    public function findForDistrict(
        int $assignmentId,
        string $district
    ): ?array {
        $sql = "
            SELECT va.*, d.district AS disaster_district
            FROM volunteer_assignment va
            INNER JOIN disaster d
                ON d.disaster_id = va.disaster_id
            WHERE va.assignment_id = :assignment_id
              AND LOWER(TRIM(d.district)) = LOWER(TRIM(:district))
              AND va.deleted_at IS NULL
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            "assignment_id" => $assignmentId,
            "district" => $district
        ]);

        $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

        return $assignment ?: null;
    }

    /**
     * Save the previous assignment details in the history table.
     */
    private function saveHistory(
        int $assignmentId,
        int $adminId,
        string $action,
        array $previousData
    ): void {
        $sql = "
            INSERT INTO volunteer_assignment_history (
                assignment_id,
                admin_id,
                action_type,
                previous_data
            )
            VALUES (
                :assignment_id,
                :admin_id,
                :action_type,
                :previous_data
            )
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "assignment_id" => $assignmentId,
            "admin_id" => $adminId,
            "action_type" => $action,
            "previous_data" => json_encode(
                $previousData,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            )
        ]);
    }

    /**
     * Update all assignment fields.
     * The old details are saved before updating.
     */
    public function updateForDistrict(
        int $assignmentId,
        string $district,
        int $adminId,
        array $data
    ): bool {
        try {
            $this->conn->beginTransaction();

            // Lock and verify the assignment belongs to this district.
            $selectSql = "
                SELECT va.*
                FROM volunteer_assignment va
                INNER JOIN disaster d
                    ON d.disaster_id = va.disaster_id
                WHERE va.assignment_id = :assignment_id
                  AND LOWER(TRIM(d.district)) = LOWER(TRIM(:district))
                  AND va.deleted_at IS NULL
                FOR UPDATE
            ";

            $selectStmt = $this->conn->prepare($selectSql);
            $selectStmt->execute([
                "assignment_id" => $assignmentId,
                "district" => $district
            ]);

            $previousData = $selectStmt->fetch(PDO::FETCH_ASSOC);

            if (!$previousData) {
                throw new RuntimeException(
                    "Assignment not found in your district."
                );
            }

            // Record the old details before changing them.
            $this->saveHistory(
                $assignmentId,
                $adminId,
                "Edited",
                $previousData
            );

            $updateSql = "
                UPDATE volunteer_assignment
                SET
                    title = :title,
                    assignment_category = :assignment_category,
                    description = :description,
                    location = :location,
                    start_date = :start_date,
                    end_date = :end_date,
                    application_deadline = :application_deadline,
                    severity = :severity,
                    duration = :duration,
                    volunteers_needed = :volunteers_needed,
                    volunteer_requirements = :volunteer_requirements,
                    additional_info = :additional_info,
                    updated_at = CURRENT_TIMESTAMP
                WHERE assignment_id = :assignment_id
                  AND deleted_at IS NULL
            ";

            $updateStmt = $this->conn->prepare($updateSql);

            $updateStmt->execute([
                "title" => $data["title"],
                "assignment_category" => $data["assignment_category"],
                "description" => $data["description"],
                "location" => $data["location"],
                "start_date" => $data["start_date"],
                "end_date" => $data["end_date"],
                "application_deadline" => $data["application_deadline"],
                "severity" => $data["severity"],
                "duration" => $data["duration"],
                "volunteers_needed" => $data["volunteers_needed"],
                "volunteer_requirements" => $data["volunteer_requirements"],
                "additional_info" => $data["additional_info"] ?? null,
                "assignment_id" => $assignmentId
            ]);

            $this->conn->commit();

            return true;

        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Soft-delete an assignment.
     *
     * Deletion is blocked if an Approved or In Progress
     * application exists.
     *
     * Pending applications are changed to Cancelled.
     * Other application records are preserved.
     */
    public function softDeleteForDistrict(
        int $assignmentId,
        string $district,
        int $adminId
    ): bool {
        try {
            $this->conn->beginTransaction();

            // Lock and verify the assignment belongs to this district.
            $selectSql = "
                SELECT va.*
                FROM volunteer_assignment va
                INNER JOIN disaster d
                    ON d.disaster_id = va.disaster_id
                WHERE va.assignment_id = :assignment_id
                  AND LOWER(TRIM(d.district)) = LOWER(TRIM(:district))
                  AND va.deleted_at IS NULL
                FOR UPDATE
            ";

            $selectStmt = $this->conn->prepare($selectSql);
            $selectStmt->execute([
                "assignment_id" => $assignmentId,
                "district" => $district
            ]);

            $previousData = $selectStmt->fetch(PDO::FETCH_ASSOC);

            if (!$previousData) {
                throw new RuntimeException(
                    "Assignment not found in your district."
                );
            }

            // Do not delete if a volunteer has already been assigned.
            $checkSql = "
                SELECT COUNT(*)
                FROM volunteer_application
                WHERE assignment_id = :assignment_id
                  AND status IN ('Approved', 'In Progress')
            ";

            $checkStmt = $this->conn->prepare($checkSql);
            $checkStmt->execute([
                "assignment_id" => $assignmentId
            ]);

            $activeApplications = (int) $checkStmt->fetchColumn();

            if ($activeApplications > 0) {
                throw new RuntimeException(
                    "This assignment cannot be deleted because it has Approved or In Progress volunteer applications."
                );
            }

            // Save the assignment details before soft deletion.
            $this->saveHistory(
                $assignmentId,
                $adminId,
                "Deleted",
                $previousData
            );

            // Cancel only Pending applications.
            $cancelSql = "
                UPDATE volunteer_application
                SET status = 'Cancelled'
                WHERE assignment_id = :assignment_id
                  AND status = 'Pending'
            ";

            $cancelStmt = $this->conn->prepare($cancelSql);
            $cancelStmt->execute([
                "assignment_id" => $assignmentId
            ]);

            // Keep the assignment record in the database.
            $deleteSql = "
                UPDATE volunteer_assignment
                SET deleted_at = CURRENT_TIMESTAMP,
                    updated_at = CURRENT_TIMESTAMP
                WHERE assignment_id = :assignment_id
                  AND deleted_at IS NULL
            ";

            $deleteStmt = $this->conn->prepare($deleteSql);
            $deleteStmt->execute([
                "assignment_id" => $assignmentId
            ]);

            $this->conn->commit();

            return true;

        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Get assignment history belonging to a district.
     * This includes history for soft-deleted assignments.
     */
    public function getHistoryForDistrict(string $district): array
    {
        $sql = "
            SELECT
                h.history_id,
                h.assignment_id,
                h.admin_id,
                h.action_type,
                h.previous_data,
                h.changed_at,
                va.title AS current_assignment_title,
                d.district
            FROM volunteer_assignment_history h
            INNER JOIN volunteer_assignment va
                ON va.assignment_id = h.assignment_id
            INNER JOIN disaster d
                ON d.disaster_id = va.disaster_id
            WHERE LOWER(TRIM(d.district)) = LOWER(TRIM(:district))
            ORDER BY h.changed_at DESC
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            "district" => $district
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

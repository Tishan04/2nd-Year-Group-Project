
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

        return $stmt->fetchAll();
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
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "assignment_id" => $assignmentId
        ]);

        $assignment = $stmt->fetch();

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
     * Get assignments belonging to a particular district.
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
            ORDER BY va.created_at DESC
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "district" => $district
        ]);

        return $stmt->fetchAll();
    }
}

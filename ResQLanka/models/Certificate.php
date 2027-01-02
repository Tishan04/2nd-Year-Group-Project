
<?php

require_once __DIR__ . "/../config/database.php";

class Certificate
{
    private PDO $conn;

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->connect();
    }

    /**
     * Get all completed certificates belonging to a volunteer.
     */
    public function getCertificatesByUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        $sql = "
            SELECT
                cert.certificate_id,
                cert.certificate_number,
                cert.issued_at,
                app.completed_at,
                va.assignment_id,
                va.title AS assignment_title

            FROM volunteer_certificates cert

            INNER JOIN volunteer_application app
                ON app.application_id = cert.application_id

            INNER JOIN volunteer_assignment va
                ON va.assignment_id = cert.assignment_id

            WHERE cert.user_id = :user_id
              AND app.status = 'Completed'

            ORDER BY cert.issued_at DESC
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "user_id" => $userId
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get one certificate belonging to a specific volunteer.
     */
    public function getCertificateForUser(
        int $certificateId,
        int $userId
    ): ?array {

        if ($certificateId <= 0 || $userId <= 0) {
            return null;
        }

        $sql = "
            SELECT
                cert.certificate_id,
                cert.certificate_number,
                cert.issued_at,
                cert.application_id,
                cert.assignment_id,

                app.completed_at,
                app.status AS application_status,

                u.first_name,
                u.last_name,

                va.title AS assignment_title

            FROM volunteer_certificates cert

            INNER JOIN volunteer_application app
                ON app.application_id = cert.application_id

            INNER JOIN users u
                ON u.user_id = cert.user_id

            INNER JOIN volunteer_assignment va
                ON va.assignment_id = cert.assignment_id

            WHERE cert.certificate_id = :certificate_id
              AND cert.user_id = :user_id
              AND app.status = 'Completed'

            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);

        $stmt->execute([
            "certificate_id" => $certificateId,
            "user_id" => $userId
        ]);

        $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

        return $certificate ?: null;
    }
}

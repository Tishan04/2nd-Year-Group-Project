<?php

require_once __DIR__ . "/InternationalProgram.php";

class InternationalApplication extends InternationalProgram
{
    private PDO $db;

    public function __construct()
    {
        parent::__construct();
        $this->db = (new Database())->connect();
    }

    public function submit(int $programId, int $userId, string $file): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT * FROM international_programs WHERE program_id = ? FOR UPDATE");
            $stmt->execute([$programId]);
            $program = $stmt->fetch();
            $stmt = $this->db->prepare("SELECT points, tier FROM users WHERE user_id = ? AND role = 'registered_user' AND status = 'active' FOR UPDATE");
            $stmt->execute([$userId]);
            $volunteer = $stmt->fetch() ?: null;

            if (!$program || $this->eligibility($program, $volunteer)) {
                throw new RuntimeException("You cannot apply for this programme.");
            }

            $stmt = $this->db->prepare("SELECT application_id FROM international_applications WHERE program_id = ? AND user_id = ?");
            $stmt->execute([$programId, $userId]);
            if ($stmt->fetch()) {
                throw new RuntimeException("You have already applied.");
            }

            $stmt = $this->db->prepare("INSERT INTO international_applications (program_id, user_id, application_file) VALUES (?, ?, ?)");
            $stmt->execute([$programId, $userId, $file]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function reviewList(): array
    {
        return $this->db->query(
            "SELECT a.*, p.title, u.first_name, u.last_name, u.email
             FROM international_applications a
             JOIN international_programs p ON p.program_id = a.program_id
             JOIN users u ON u.user_id = a.user_id
             ORDER BY a.submitted_at DESC"
        )->fetchAll();
    }

    public function application(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM international_applications WHERE application_id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function review(int $id, string $status, string $notes, int $adminId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE international_applications SET status = ?, review_notes = ?, reviewed_by = ?, reviewed_at = NOW()
             WHERE application_id = ? AND status IN ('Submitted', 'Pending')"
        );
        $stmt->execute([$status, $notes, $adminId, $id]);
        return $stmt->rowCount() > 0;
    }
}

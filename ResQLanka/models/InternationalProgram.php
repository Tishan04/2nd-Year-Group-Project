<?php

require_once __DIR__ . "/../config/database.php";

class InternationalProgram
{
    private PDO $conn;

    public function __construct()
    {
        $this->conn = (new Database())->connect();
    }

    public function all(): array
    {
        return $this->conn->query(
            "SELECT * FROM international_programs ORDER BY created_at DESC, program_id DESC"
        )->fetchAll();
    }

    public function openPrograms(): array
    {
        return $this->conn->query(
            "SELECT * FROM international_programs
             WHERE status = 'Open' AND application_deadline >= CURDATE()
             ORDER BY application_deadline, program_id"
        )->fetchAll();
    }

    public function applications(int $userId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT a.status, a.program_id, a.review_notes, p.title FROM international_applications a
             JOIN international_programs p ON p.program_id = a.program_id
             WHERE a.user_id = ? ORDER BY a.submitted_at DESC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function volunteerDetails(int $userId): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT points, tier FROM users
             WHERE user_id = ? AND role = 'registered_user' AND status = 'active'"
        );
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public function eligibility(array $program, ?array $volunteer): array
    {
        if (!$volunteer) {
            return ["An active volunteer account is required."];
        }

        $tiers = ["Bronze" => 0, "Silver" => 1, "Gold" => 2, "Platinum" => 3];
        $reasons = [];

        if ($program["status"] !== "Open" || $program["application_deadline"] < date("Y-m-d")) {
            $reasons[] = "Applications are closed.";
        }

        if ((int) $volunteer["points"] < (int) $program["minimum_points"]) {
            $reasons[] = "You need " . ((int) $program["minimum_points"] - (int) $volunteer["points"]) . " more points.";
        }

        $currentTier = $tiers[$volunteer["tier"]] ?? -1;
        $requiredTier = $tiers[$program["minimum_tier"]] ?? 4;
        if ($currentTier < $requiredTier) {
            $reasons[] = $program["minimum_tier"] . " tier or above is required.";
        }

        return $reasons;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->conn->prepare("SELECT * FROM international_programs WHERE program_id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function save(array $data, int $id, int $userId): void
    {
        if ($id > 0) {
            $sql = "UPDATE international_programs SET title = :title, country = :country,
                    location = :location, category = :category, duration = :duration,
                    description = :description, application_deadline = :application_deadline,
                    minimum_points = :minimum_points, minimum_tier = :minimum_tier
                    WHERE program_id = :id";
            $data["id"] = $id;
        } else {
            $sql = "INSERT INTO international_programs
                    (title, country, location, category, duration, description,
                    application_deadline, minimum_points, minimum_tier, created_by)
                    VALUES (:title, :country, :location, :category, :duration, :description,
                    :application_deadline, :minimum_points, :minimum_tier, :created_by)";
            $data["created_by"] = $userId;
        }

        $this->conn->prepare($sql)->execute($data);
    }

    public function close(int $id): void
    {
        $stmt = $this->conn->prepare(
            "UPDATE international_programs SET status = 'Closed', closed_at = NOW()
             WHERE program_id = ? AND status = 'Open'"
        );
        $stmt->execute([$id]);
    }
}

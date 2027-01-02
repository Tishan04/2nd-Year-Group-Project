
<?php

require_once __DIR__ . "/../config/database.php";

class UserTier
{
    private PDO $conn;

    public function __construct(?PDO $conn = null)
    {
        if ($conn !== null) {
            $this->conn = $conn;
        } else {
            $database = new Database();
            $this->conn = $database->connect();
        }
    }

    /*
     * Determine the volunteer tier according to total points.
     */
    public function getTierForPoints(int $points): string
    {
        if ($points >= 3000) {
            return "Platinum";
        }

        if ($points >= 1500) {
            return "Gold";
        }

        if ($points >= 500) {
            return "Silver";
        }

        return "Bronze";
    }

    /*
     * Update the tier of one volunteer.
     */
    public function updateTierForUser(int $userId): bool
    {
        if ($userId <= 0) {
            throw new RuntimeException("Invalid volunteer ID.");
        }

        // Retrieve points only for registered volunteers.
        $sql = "
            SELECT points
            FROM users
            WHERE user_id = :user_id
              AND role = 'registered_user'
            LIMIT 1
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            "user_id" => $userId
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new RuntimeException("Volunteer not found.");
        }

        $points = (int) $user["points"];
        $tier = $this->getTierForPoints($points);

        // Update the volunteer's tier.
        $updateSql = "
            UPDATE users
            SET tier = :tier
            WHERE user_id = :user_id
              AND role = 'registered_user'
        ";

        $updateStmt = $this->conn->prepare($updateSql);

        return $updateStmt->execute([
            "tier" => $tier,
            "user_id" => $userId
        ]);
    }

    /*
     * Recalculate tiers for all existing volunteers.
     */
    public function updateAllUsersTiers(): int
    {
        $sql = "
            UPDATE users
            SET tier = CASE
                WHEN points >= 3000 THEN 'Platinum'
                WHEN points >= 1500 THEN 'Gold'
                WHEN points >= 500 THEN 'Silver'
                ELSE 'Bronze'
            END
            WHERE role = 'registered_user'
        ";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute();

        return $stmt->rowCount();
    }
}

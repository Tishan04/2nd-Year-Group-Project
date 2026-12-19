
<?php

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../models/UserTier.php";

class TierController
{
    private UserTier $tierModel;

    public function __construct()
    {
        $this->tierModel = new UserTier();
    }

    /*
     * Recalculate the tier of the logged-in volunteer.
     */
    public function updateMyTier(): bool
    {
        requireRole("registered_user");

        $userId = (int) ($_SESSION["user_id"] ?? 0);

        if ($userId <= 0) {
            throw new RuntimeException("Volunteer session is invalid.");
        }

        $updated = $this->tierModel->updateTierForUser($userId);

        if ($updated) {
            // Refresh the session values from the database.
            $database = new Database();
            $conn = $database->connect();

            $stmt = $conn->prepare("
                SELECT points, tier
                FROM users
                WHERE user_id = :user_id
                LIMIT 1
            ");

            $stmt->execute(["user_id" => $userId]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                $_SESSION["points"] = (int) $user["points"];
                $_SESSION["tier"] = $user["tier"];
            }
        }

        return $updated;
    }

    /*
     * Recalculate tiers for existing volunteers.
     * Only a super administrator can perform this operation.
     */
    public function updateAllVolunteerTiers(): int
    {
        requireRole("super_admin");

        return $this->tierModel->updateAllUsersTiers();
    }
}


<?php

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../models/Certificate.php";

class CertificateController
{
    private Certificate $certificateModel;

    public function __construct()
    {
        $this->certificateModel = new Certificate();
    }

    /**
     * Get all certificates belonging to the logged-in volunteer.
     */
    public function getMyCertificates(): array
    {
        requireRole("registered_user");

        $userId = (int) ($_SESSION["user_id"] ?? 0);

        if ($userId <= 0) {
            return [];
        }

        return $this->certificateModel->getCertificatesByUser(
            $userId
        );
    }

    /**
     * Get one certificate belonging to the logged-in volunteer.
     */
    public function getMyCertificate(int $certificateId): ?array
    {
        requireRole("registered_user");

        $userId = (int) ($_SESSION["user_id"] ?? 0);

        if ($userId <= 0 || $certificateId <= 0) {
            return null;
        }

        return $this->certificateModel->getCertificateForUser(
            $certificateId,
            $userId
        );
    }
}

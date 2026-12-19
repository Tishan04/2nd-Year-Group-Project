
<?php
require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../controllers/CertificateController.php";

requireRole("registered_user");

$pageTitle = "My Certificates";
$pageCSS = "../../css/my_certificates.css";
$activePage = "dashboard";

$certificateController = new CertificateController();
$certificates = $certificateController->getMyCertificates();

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>

<div class="app-layout">

    <?php include __DIR__ . "/../layouts/sidebar.php"; ?>

    <main class="main-content">
        <div class="certificates-container">

            <div class="certificates-header">
                <h1>My Certificates</h1>
                <p>
                    View and download certificates for your completed
                    volunteer assignments.
                </p>
            </div>

            <?php if (empty($certificates)): ?>

                <div class="empty-certificates">
                    <i class="fa-solid fa-certificate"></i>
                    <h2>No Certificates Yet</h2>
                    <p>
                        Certificates will appear here after your volunteer
                        assignments have been marked as completed.
                    </p>
                </div>

            <?php else: ?>

                <div class="certificates-list">

                    <?php foreach ($certificates as $certificate): ?>

                        <div class="certificate-card">

                            <div class="certificate-icon">
                                <i class="fa-solid fa-award"></i>
                            </div>

                            <div class="certificate-details">
                                <h2>
                                    <?= htmlspecialchars(
                                        $certificate["assignment_title"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </h2>

                                <p>
                                    Certificate No:
                                    <strong>
                                        <?= htmlspecialchars(
                                            $certificate["certificate_number"],
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </strong>
                                </p>

                                <p>
                                    Completion Date:
                                    <?= !empty($certificate["completed_at"])
                                        ? htmlspecialchars(
                                            date(
                                                "d M Y",
                                                strtotime($certificate["completed_at"])
                                            ),
                                            ENT_QUOTES,
                                            "UTF-8"
                                        )
                                        : "Not available" ?>
                                </p>
                            </div>

                            <div class="certificate-action">
                                <a
                                    href="download_certificate.php?certificate_id=<?= (int) $certificate["certificate_id"] ?>"
                                    class="download-certificate-btn"
                                >
                                    <i class="fa-solid fa-download"></i>
                                    Download
                                </a>
                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>
    </main>

</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>

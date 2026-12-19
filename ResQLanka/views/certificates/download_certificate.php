
<?php

// Start session.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check logged-in user.
$userId = $_SESSION["user_id"] ?? null;

if (!$userId) {
    http_response_code(401);
    exit("Please log in to download your certificate.");
}

// Validate certificate ID.
$certificateId = filter_input(
    INPUT_GET,
    "certificate_id",
    FILTER_VALIDATE_INT
);

if (!$certificateId || $certificateId <= 0) {
    http_response_code(400);
    exit("Invalid certificate request.");
}

// Database connection.
require_once __DIR__ . "/../../config/database.php";

try {

    $database = new Database();
    $conn = $database->connect();

    /*
     * Retrieve certificate information.
     *
     * IMPORTANT:
     * The certificate must belong to the logged-in user.
     * The application must have Completed status.
     */
    $sql = "
        SELECT
            cert.certificate_id,
            cert.certificate_number,
            cert.issued_at,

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

    $stmt = $conn->prepare($sql);

    $stmt->execute([
        ":certificate_id" => $certificateId,
        ":user_id" => $userId
    ]);

    $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

    // Check whether the certificate exists and belongs to this user.
    if (!$certificate) {
        http_response_code(404);
        exit("Certificate not found or you do not have permission to access it.");
    }

    /*
     * Load Dompdf.
     * Your group leader will add this dependency.
     */
    $autoloadPath = __DIR__ . "/../../vendor/autoload.php";

    if (!file_exists($autoloadPath)) {
        http_response_code(503);
        exit("The PDF certificate service is not installed yet. Please try again later.");
    }

    require_once $autoloadPath;

    if (!class_exists(\Dompdf\Dompdf::class)) {
        http_response_code(503);
        exit("The PDF certificate service is unavailable.");
    }

    // Prepare certificate details safely.
    $volunteerName = htmlspecialchars(
        $certificate["first_name"] . " " . $certificate["last_name"],
        ENT_QUOTES,
        "UTF-8"
    );

    $assignmentTitle = htmlspecialchars(
        $certificate["assignment_title"],
        ENT_QUOTES,
        "UTF-8"
    );

    $certificateNumber = htmlspecialchars(
        $certificate["certificate_number"],
        ENT_QUOTES,
        "UTF-8"
    );

    $completionDate = !empty($certificate["completed_at"])
        ? date("F j, Y", strtotime($certificate["completed_at"]))
        : "Not available";

    /*
     * Load ResQ Lanka logo.
     * Expected location: project_root/images/logo.png
     */
    $logoPath = realpath(__DIR__ . "/../../images/logo.png");

    $logoHtml = "";

    if ($logoPath && file_exists($logoPath)) {

        $logoPath = str_replace("\\", "/", $logoPath);

        $logoHtml = '
            <img
                src="file://' . $logoPath . '"
                class="logo"
                alt="ResQ Lanka Logo"
            >
        ';
    }

    // Certificate HTML and CSS.
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">

        <style>

            @page {
                margin: 35px;
            }

            body {
                font-family: DejaVu Sans, sans-serif;
                background-color: #ffffff;
                color: #263238;
                text-align: center;
            }

            .certificate {
                border: 8px double #1b6b52;
                padding: 35px;
                min-height: 650px;
            }

            .logo {
                width: 100px;
                height: auto;
                margin-bottom: 15px;
            }

            .organization {
                color: #1b6b52;
                font-size: 25px;
                font-weight: bold;
            }

            .heading {
                font-size: 34px;
                color: #1b6b52;
                margin-top: 35px;
                margin-bottom: 10px;
            }

            .subtitle {
                font-size: 15px;
                color: #666666;
            }

            .volunteer-name {
                font-size: 29px;
                font-weight: bold;
                color: #263238;
                margin: 30px 0;
            }

            .assignment {
                font-size: 21px;
                font-weight: bold;
                color: #1b6b52;
                margin: 15px 0;
            }

            .details {
                font-size: 13px;
                line-height: 2;
                margin-top: 30px;
            }

            .certificate-number {
                font-size: 12px;
                margin-top: 35px;
                color: #555555;
            }

            .footer {
                margin-top: 45px;
                font-size: 12px;
                color: #666666;
            }

        </style>
    </head>

    <body>

        <div class="certificate">

            ' . $logoHtml . '

            <div class="organization">
                ResQ Lanka
            </div>

            <div class="heading">
                Certificate of Appreciation
            </div>

            <div class="subtitle">
                This certificate is proudly presented to
            </div>

            <div class="volunteer-name">
                ' . $volunteerName . '
            </div>

            <div class="subtitle">
                In recognition of your valuable contribution and
                successful completion of the volunteer programme
            </div>

            <div class="assignment">
                ' . $assignmentTitle . '
            </div>

            <div class="details">
                <strong>Completion Date:</strong>
                ' . htmlspecialchars($completionDate, ENT_QUOTES, "UTF-8") . '
            </div>

            <div class="certificate-number">
                <strong>Certificate Number:</strong>
                ' . $certificateNumber . '
            </div>

            <div class="footer">
                Thank you for supporting ResQ Lanka and your community.
            </div>

        </div>

    </body>
    </html>
    ';

    // Configure Dompdf.
    $options = new \Dompdf\Options();

    $options->set("isRemoteEnabled", false);

    $dompdf = new \Dompdf\Dompdf($options);

    // Generate PDF.
    $dompdf->loadHtml($html);

    $dompdf->setPaper("A4", "landscape");

    $dompdf->render();

    // Download PDF.
    $filename = "ResQ_Lanka_Certificate_" .
        $certificateNumber . ".pdf";

    $dompdf->stream($filename, [
        "Attachment" => true
    ]);

    exit;

} catch (Throwable $e) {

    error_log(
        "Certificate download error: " . $e->getMessage()
    );

    http_response_code(500);

    exit("Unable to generate the certificate. Please try again later.");
}

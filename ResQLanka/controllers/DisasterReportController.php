<?php
require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/csrf.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: ../views/disaster/report_disaster.php");
    exit;
}

if (!isset($_POST["csrf_token"]) || $_POST["csrf_token"] !== ($_SESSION["csrf_token"] ?? "")) {
    die("Invalid CSRF token.");
}

$db = new Database();
$conn = $db->connect();
$action = $_GET["action"] ?? "";

// =========================================================
// 1. SUBMIT CITIZEN / PUBLIC DISASTER REPORT
// =========================================================
if ($action === "submit") {
    $userId = $_SESSION["user_id"] ?? null;
    $disasterType = trim($_POST["disaster_type"] ?? "");
    $title = trim($_POST["title"] ?? "");
    $incidentDate = $_POST["incident_date"] ?? "";
    $incidentTime = $_POST["incident_time"] ?? "";
    $severity = $_POST["severity"] ?? "";
    $description = trim($_POST["description"] ?? "");
    $district = trim($_POST["district"] ?? "");
    $dsDivision = trim($_POST["ds_division"] ?? "");
    $exactLocation = trim($_POST["exact_location"] ?? "");
    $landmark = trim($_POST["landmark"] ?? "") ?: null;
    $lat = is_numeric($_POST["latitude"] ?? "") ? $_POST["latitude"] : null;
    $lng = is_numeric($_POST["longitude"] ?? "") ? $_POST["longitude"] : null;
    $affected = is_numeric($_POST["affected_people"] ?? "") ? (int)$_POST["affected_people"] : null;
    $needs = trim($_POST["immediate_needs"] ?? "") ?: null;
    $contactName = trim($_POST["contact_name"] ?? "") ?: null;
    $contactPhone = trim($_POST["contact_phone"] ?? "");
    $contactEmail = trim($_POST["contact_email"] ?? "") ?: null;

    if (!$disasterType || !$title || !$incidentDate || !$incidentTime || !$severity || !$description || !$district || !$dsDivision || !$exactLocation || !$contactPhone) {
        $_SESSION["flash_error"] = "Please complete all required fields.";
        header("Location: ../views/disaster/report_disaster.php");
        exit;
    }

    // Secure Evidence Upload (MIME-checked + randomized names)
    $uploadedPaths = [];
    if (!empty($_FILES["evidence"]["name"][0])) {
        $uploadDir = __DIR__ . "/../uploads/evidence/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $allowedMimes = [
            "image/jpeg"      => "jpg",
            "image/png"       => "png",
            "image/webp"      => "webp",
            "video/mp4"       => "mp4",
            "video/quicktime" => "mov"
        ];
        $maxSize = 10 * 1024 * 1024; // 10 MB
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($_FILES["evidence"]["tmp_name"] as $i => $tmpName) {
            if ($_FILES["evidence"]["error"][$i] !== UPLOAD_ERR_OK) continue;
            if ($_FILES["evidence"]["size"][$i] > $maxSize) continue;

            $mime = $finfo->file($tmpName);
            if (!isset($allowedMimes[$mime])) continue;

            $filename = bin2hex(random_bytes(16)) . "." . $allowedMimes[$mime];
            if (move_uploaded_file($tmpName, $uploadDir . $filename)) {
                $uploadedPaths[] = "uploads/evidence/" . $filename;
            }
        }
    }

    $stmt = $conn->prepare("
        INSERT INTO disaster_reports (
            user_id, disaster_type, title, incident_date, incident_time, severity, description,
            district, ds_division, exact_location, landmark, latitude, longitude,
            affected_people, immediate_needs, contact_name, contact_phone, contact_email, evidence_files
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $userId, $disasterType, $title, $incidentDate, $incidentTime, $severity, $description,
        $district, $dsDivision, $exactLocation, $landmark, $lat, $lng,
        $affected, $needs, $contactName, $contactPhone, $contactEmail,
        !empty($uploadedPaths) ? json_encode($uploadedPaths) : null
    ]);

    $_SESSION["flash_success"] = "Report submitted successfully and routed to the {$district} District Admin.";
    header("Location: ../views/disaster/report_disaster.php");
    exit;
}

// =========================================================
// 2. ADMIN REVIEW: ACCEPT / REJECT & CONVERT TO DISASTER + HISTORY
// =========================================================
if ($action === "review") {
    $role = $_SESSION["role"] ?? null;
    $reviewerId = $_SESSION["user_id"] ?? null;

    if (!$reviewerId || !in_array($role, ["district_admin", "super_admin"], true)) {
        die("Unauthorized access.");
    }

    $reportId = (int)($_POST["report_id"] ?? 0);
    $decision = $_POST["decision"] ?? "";
    $reason = trim($_POST["decision_reason"] ?? "");
    $convertOfficial = isset($_POST["convert_official"]) && $_POST["convert_official"] === "1";

    if (!$reportId || !in_array($decision, ["Accepted", "Rejected"], true) || $reason === "") {
        $_SESSION["flash_error"] = "A valid decision and reason are required.";
        header("Location: ../views/disaster/review_reports.php");
        exit;
    }

    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare("SELECT * FROM disaster_reports WHERE report_id = ? FOR UPDATE");
        $stmt->execute([$reportId]);
        $report = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$report) {
            throw new Exception("Report not found.");
        }

    
        if ($role === "district_admin") {
            $adminDistrict = $_SESSION["district"] ?? null;
            if (!$adminDistrict) {
                $dStmt = $conn->prepare("SELECT district FROM users WHERE user_id = ?");
                $dStmt->execute([$reviewerId]);
                $adminDistrict = $dStmt->fetchColumn();
            }
            if ($report["district"] !== $adminDistrict) {
                throw new Exception("Access denied: You can only review reports in {$adminDistrict} District.");
            }
        }

        if ($report["status"] !== "Pending") {
            throw new Exception("This report has already been reviewed.");
        }

        $convertedDisasterId = null;

        if ($decision === "Accepted" && $convertOfficial) {
            $priority = ($report["severity"] === "Critical") ? "High" : $report["severity"];
            $formattedLocation = $report["exact_location"] . " (" . $report["ds_division"] . ")";

            $insDisaster = $conn->prepare("
                INSERT INTO disaster (title, disaster_type, description, district, location, priority, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'Ongoing', NOW())
            ");
            $insDisaster->execute([
                $report["title"],
                $report["disaster_type"],
                $report["description"],
                $report["district"],
                $formattedLocation,
                $priority
            ]);
            $convertedDisasterId = $conn->lastInsertId();

            $historyCols = $conn->query("SHOW COLUMNS FROM disaster_history")->fetchAll(PDO::FETCH_COLUMN);

            if (in_array("disaster_id", $historyCols, true)) {
                $insHistory = $conn->prepare("
                    INSERT INTO disaster_history (disaster_id, title, disaster_type, description, district, location, priority, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'Ongoing', NOW())
                ");
                $insHistory->execute([
                    $convertedDisasterId,
                    $report["title"],
                    $report["disaster_type"],
                    $report["description"],
                    $report["district"],
                    $formattedLocation,
                    $priority
                ]);
            } else {
                $insHistory = $conn->prepare("
                    INSERT INTO disaster_history (title, disaster_type, description, district, location, priority, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, 'Ongoing', NOW())
                ");
                $insHistory->execute([
                    $report["title"],
                    $report["disaster_type"],
                    $report["description"],
                    $report["district"],
                    $formattedLocation,
                    $priority
                ]);
            }
        }

        $updReport = $conn->prepare("
            UPDATE disaster_reports
            SET status = ?,
                reviewed_by = ?,
                decision_reason = ?,
                reviewed_at = NOW(),
                converted_disaster_id = ?
            WHERE report_id = ?
        ");
        $updReport->execute([$decision, $reviewerId, $reason, $convertedDisasterId, $reportId]);

        $conn->commit();
        $_SESSION["flash_success"] = "Report #REP-" . str_pad((string)$reportId, 4, "0", STR_PAD_LEFT) . " marked as {$decision}."
            . ($convertedDisasterId ? " Published as Official Disaster #{$convertedDisasterId} and logged to Disaster History." : "");
    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION["flash_error"] = $e->getMessage();
    }

    header("Location: ../views/disaster/review_reports.php");
    exit;
}
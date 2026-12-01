<?php

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../config/csrf.php";
require_once __DIR__ . "/../config/application_storage.php";
require_once __DIR__ . "/../models/InternationalApplication.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit();
}

$action = $_POST["action"] ?? "";
if ($action === "submit") {
    requireRole("registered_user");
    $redirect = "../views/international/international_programs.php";
} elseif ($action === "review") {
    requireRole("super_admin");
    $redirect = "../views/international/review_applications.php";
} else {
    http_response_code(400);
    exit("Invalid action.");
}

verifyCsrfToken();
$model = new InternationalApplication();
$savedFile = null;

try {
    if ($action === "submit") {
        $id = filter_var($_POST["program_id"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $file = $_FILES["application_file"] ?? null;
        if (!$id || !$file || $file["error"] !== UPLOAD_ERR_OK || $file["size"] > 5 * 1024 * 1024 ||
            !is_uploaded_file($file["tmp_name"]) ||
            strtolower(pathinfo($file["name"], PATHINFO_EXTENSION)) !== "pdf" ||
            (new finfo(FILEINFO_MIME_TYPE))->file($file["tmp_name"]) !== "application/pdf") {
            throw new RuntimeException("Please upload a PDF file of up to 5 MB.");
        }

        $name = bin2hex(random_bytes(24)) . ".pdf";
        $path = applicationDirectory() . DIRECTORY_SEPARATOR . $name;
        if (!move_uploaded_file($file["tmp_name"], $path)) {
            throw new RuntimeException("Unable to upload the file.");
        }
        $savedFile = $path;
        $model->submit($id, (int) $_SESSION["user_id"], $name);
        $savedFile = null;
        $_SESSION["application_message"] = "Application submitted successfully.";
    } else {
        $id = filter_var($_POST["application_id"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $status = $_POST["status"] ?? "";
        $notes = trim($_POST["review_notes"] ?? "");
        if (!$id || !in_array($status, ["Pending", "Accepted", "Rejected"], true) || strlen($notes) > 2000) {
            throw new RuntimeException("Invalid review details.");
        }
        if (!$model->review($id, $status, $notes, (int) $_SESSION["user_id"])) {
            throw new RuntimeException("Application not found or already reviewed.");
        }
        $_SESSION["application_message"] = "Application updated.";
    }
} catch (Throwable $e) {
    if ($savedFile !== null) {
        unlink($savedFile);
    }
    $_SESSION["application_message"] = $e instanceof RuntimeException && !($e instanceof PDOException)
        ? $e->getMessage() : "Unable to complete the request. Please try again.";
}

header("Location: " . $redirect);
exit();

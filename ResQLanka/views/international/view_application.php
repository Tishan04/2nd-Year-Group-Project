<?php

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/application_storage.php";
require_once __DIR__ . "/../../models/InternationalApplication.php";

requireRole("super_admin");
$model = new InternationalApplication();
$app = $model->application((int) ($_GET["id"] ?? 0));

if (!$app || !preg_match('/^[a-f0-9]{48}\.pdf$/D', $app["application_file"] ?? "")) {
    http_response_code(404);
    exit("Application file not found.");
}

try {
    $path = applicationDirectory() . DIRECTORY_SEPARATOR . $app["application_file"];
} catch (RuntimeException $e) {
    http_response_code(503);
    exit("Application storage is unavailable.");
}

if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit("Application file not found.");
}

header("Content-Type: application/pdf");
header('Content-Disposition: attachment; filename="Application-' . (int) $app["application_id"] . '.pdf"');
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");
readfile($path);
exit();

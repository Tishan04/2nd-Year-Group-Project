<?php

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../models/InternationalProgram.php";

requireRole("registered_user");

$id = filter_var($_GET["id"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
$model = new InternationalProgram();
$program = $id ? $model->find($id) : null;

if (!$program) {
    http_response_code(404);
    exit("Programme not found.");
}

$volunteer = $model->volunteerDetails((int) $_SESSION["user_id"]);
if ($model->eligibility($program, $volunteer)) {
    http_response_code(403);
    exit("You are not eligible to download this application form.");
}

function formE($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

header("Content-Type: text/html; charset=UTF-8");
header('Content-Disposition: attachment; filename="ResQLanka-Application-' . $id . '.html"');
header("Cache-Control: private, no-store");
header("X-Content-Type-Options: nosniff");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>International Volunteer Application</title>
    <style>
        body { font-family: Arial, sans-serif; color: #153678; max-width: 720px; margin: 30px auto; padding: 20px; }
        h1 { font-size: 24px; margin-bottom: 8px; }
        h2 { font-size: 17px; border-bottom: 1px solid #dce5f5; padding-bottom: 8px; margin-top: 25px; }
        p, label { font-size: 14px; line-height: 1.5; }
        label { display: block; margin: 12px 0; }
        input, textarea { display: block; width: 100%; box-sizing: border-box; border: 1px solid #b8c7dd; padding: 8px; margin-top: 5px; font: inherit; color: #222; }
        textarea { resize: vertical; }
        .details { background: #f5f8ff; padding: 15px; border-radius: 12px; }
        @media print { body { margin: 0; padding: 0; } .instructions { display: none; } }
    </style>
</head>
<body>
    <h1>ResQ Lanka</h1>
    <h2>International Volunteer Application</h2>
    <div class="details">
        <p><strong>Programme:</strong> <?= formE($program["title"]) ?></p>
        <p><strong>Reference:</strong> <?= (int) $program["program_id"] ?></p>
        <p><strong>Country:</strong> <?= formE($program["country"]) ?></p>
        <p><strong>Location:</strong> <?= formE($program["location"]) ?></p>
        <p><strong>Duration:</strong> <?= formE($program["duration"]) ?></p>
        <p><strong>Application deadline:</strong> <?= formE($program["application_deadline"]) ?></p>
    </div>
    <p class="instructions">Complete the fields below and print or save the completed form as a PDF. Upload the saved PDF through the international volunteering page.</p>
    <h2>Personal Details</h2>
    <label>Full Name <input type="text"></label>
    <label>Email Address <input type="email"></label>
    <label>Contact Number <input type="tel"></label>
    <label>District <input type="text"></label>
    <h2>Volunteer Details</h2>
    <label>Relevant Skills and Experience <textarea rows="4"></textarea></label>
    <label>Reason for Applying <textarea rows="4"></textarea></label>
    <label>Availability <textarea rows="2"></textarea></label>
    <h2>Declaration</h2>
    <p>I confirm that the information provided in this application is correct.</p>
    <label>Signature <input type="text"></label>
    <label>Date <input type="text"></label>
</body>
</html>

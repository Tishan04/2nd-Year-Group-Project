<?php

require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../config/csrf.php";
require_once __DIR__ . "/../models/InternationalProgram.php";

requireRole("super_admin");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

verifyCsrfToken();

$model = new InternationalProgram();
$id = filter_var($_POST["program_id"] ?? 0, FILTER_VALIDATE_INT);
$action = $_POST["action"] ?? "";

try {
    if ($id === false || $id < 0 || ($id > 0 && !$model->find($id))) {
        throw new RuntimeException("Programme not found.");
    }

    if ($action === "close" && $id > 0) {
        $model->close($id);
        $_SESSION["international_message"] = "Programme closed.";
    } elseif ($action === "save") {
        $data = [];
        $fields = ["title" => 150, "country" => 100, "location" => 150,
            "category" => 100, "duration" => 50, "description" => 10000];

        foreach ($fields as $field => $length) {
            $data[$field] = trim($_POST[$field] ?? "");
            if ($data[$field] === "" || mb_strlen($data[$field]) > $length) {
                throw new RuntimeException("Please enter valid programme details.");
            }
        }

        $deadline = $_POST["application_deadline"] ?? "";
        $date = DateTime::createFromFormat("!Y-m-d", $deadline);
        if (!$date || $date->format("Y-m-d") !== $deadline ||
            ($id === 0 && $deadline < date("Y-m-d"))) {
            throw new RuntimeException("Please enter a valid application deadline.");
        }

        $points = filter_var($_POST["minimum_points"] ?? "", FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 0, "max_range" => 2147483647]]);
        $tier = $_POST["minimum_tier"] ?? "";
        if ($points === false || !in_array($tier, ["Bronze", "Silver", "Gold", "Platinum"], true)) {
            throw new RuntimeException("Please enter valid eligibility requirements.");
        }

        $data["application_deadline"] = $deadline;
        $data["minimum_points"] = $points;
        $data["minimum_tier"] = $tier;
        $model->save($data, $id, (int) $_SESSION["user_id"]);
        $_SESSION["international_message"] = $id ? "Programme updated." : "Programme created.";
    } else {
        throw new RuntimeException("Invalid action.");
    }
} catch (PDOException $e) {
    $_SESSION["international_error"] = "Unable to save programme. Please try again.";
} catch (RuntimeException $e) {
    $_SESSION["international_error"] = $e->getMessage();
}

header("Location: ../views/international/manage_programs.php");
exit();

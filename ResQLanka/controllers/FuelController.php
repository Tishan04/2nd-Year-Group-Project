<?php
require_once __DIR__ . "/../config/session.php";
require_once __DIR__ . "/../config/csrf.php";
require_once __DIR__ . "/../models/FuelStation.php";

function fuelRedirect(string $path, string $message = ""): void
{
    $suffix = $message !== "" ? "?message=" . urlencode($message) : "";
    header("Location: " . $path . $suffix);
    exit();
}

function anonymousFuelVoterToken(): string
{
    if (!empty($_COOKIE["fuel_voter_token"]) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE["fuel_voter_token"])) {
        return $_COOKIE["fuel_voter_token"];
    }

    $token = bin2hex(random_bytes(32));
    setcookie("fuel_voter_token", $token, [
        "expires" => time() + 31536000,
        "path" => "/",
        "httponly" => true,
        "samesite" => "Lax"
    ]);
    return $token;
}

$action = $_POST["action"] ?? $_GET["action"] ?? "";
if (in_array($action, ["vote", "save", "delete"], true)) {
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        header("Allow: POST");
        http_response_code(405);
        exit("Method not allowed.");
    }

    if (!is_string($_POST["csrf_token"] ?? null)) {
        http_response_code(403);
        exit("Invalid request. Please refresh the page and try again.");
    }
    verifyCsrfToken();
}

$model = new FuelStation();

if ($action === "vote") {
    $stationId = (int) ($_POST["station_id"] ?? 0);
    $vote = $_POST["vote"] ?? "";

    if ($stationId < 1 || !in_array($vote, ["available", "out_of_stock"], true)) {
        fuelRedirect("../views/fuel/search.php", "Invalid vote.");
    }

    $userId = isset($_SESSION["user_id"]) ? (int) $_SESSION["user_id"] : null;
    $voterToken = $userId === null ? anonymousFuelVoterToken() : ($_COOKIE["fuel_voter_token"] ?? "");
    if (!is_string($voterToken) || !preg_match('/^[a-f0-9]{64}$/', $voterToken)) {
        $voterToken = "";
    }
    $model->vote($stationId, $userId, $voterToken, $vote);
    fuelRedirect("../views/fuel/search.php", "Thank you. Fuel availability has been updated.");
}

if (in_array($action, ["save", "delete"], true)) {
    requireRole(["district_admin", "super_admin"]);
    $role = $_SESSION["role"];
    $adminDistrict = trim((string) ($_SESSION["district"] ?? ""));
    if ($role === "district_admin" && $adminDistrict === "") {
        http_response_code(403);
        exit("No district assigned to your account.");
    }
    $districtScope = $role === "district_admin" ? $adminDistrict : null;

    if ($action === "delete") {
        $stationId = (int) ($_POST["station_id"] ?? 0);
        if ($stationId < 1 || !$model->deactivate($stationId, $districtScope)) {
            fuelRedirect("../views/fuel/manage_stations.php", "Station not found or you do not have permission to remove it.");
        }
        fuelRedirect("../views/fuel/manage_stations.php", "Fuel station removed.");
    }

    $stationId = (int) ($_POST["station_id"] ?? 0);
    $district = trim($_POST["district"] ?? "");
    if ($role === "district_admin") {
        $district = $adminDistrict;
    }

    $data = [
        "station_name" => trim($_POST["station_name"] ?? ""),
        "station_type" => trim($_POST["station_type"] ?? ""),
        "address" => trim($_POST["address"] ?? ""),
        "city" => trim($_POST["city"] ?? ""),
        "district" => $district,
        "latitude" => ($_POST["latitude"] ?? "") !== "" ? (float) $_POST["latitude"] : null,
        "longitude" => ($_POST["longitude"] ?? "") !== "" ? (float) $_POST["longitude"] : null,
        "fuel_status" => in_array($_POST["fuel_status"] ?? "", ["available", "out_of_stock", "unknown"], true) ? $_POST["fuel_status"] : "unknown"
    ];

    if ($data["station_name"] === "" || $data["station_type"] === "" || $data["address"] === "" || $data["district"] === "") {
        fuelRedirect("../views/fuel/manage_stations.php", "Please complete all required station details.");
    }

    if ($stationId > 0 && $role === "district_admin") {
        $existing = $model->find($stationId);
        if (!$existing || $existing["district"] !== $adminDistrict) {
            fuelRedirect("../views/fuel/manage_stations.php", "You can only manage stations in your district.");
        }
    }

    $savedId = $model->save($data, $stationId > 0 ? $stationId : null, $districtScope);
    if ($savedId === 0) {
        fuelRedirect("../views/fuel/manage_stations.php", "Station not found or you do not have permission to update it.");
    }
    fuelRedirect("../views/fuel/manage_stations.php", $stationId > 0 ? "Fuel station updated." : "Fuel station added.");
}

fuelRedirect("../views/fuel/search.php");

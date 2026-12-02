<?php

$pageTitle = "Disaster History | ResQ Lanka";
$pageCSS = "../../css/disaster_history.css";
$activePage = "history";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/database.php";

requireRole(["district_admin", "super_admin"]);

$role = $_SESSION["role"] ?? null;
$isSuperAdmin = $role === "super_admin";
$adminDistrict = $_SESSION["district"] ?? null;

function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$districts = require __DIR__ . "/../../config/districts.php";
$selectedDistrict = $_GET["district"] ?? "All";
$selectedStatus = $_GET["status"] ?? "All";

if (!in_array($selectedDistrict, $districts, true)) {
    $selectedDistrict = "All";
}

$validStatuses = ["All", "Ongoing", "Completed", "Deleted"];
if (!in_array($selectedStatus, $validStatuses, true)) {
    $selectedStatus = "All";
}

function getDisasterIcon($type)
{
    $icons = [
        'Flood' => ['icon' => 'fa-house-flood-water', 'class' => 'blue'],
        'Landslide' => ['icon' => 'fa-hill-rockslide', 'class' => 'brown'],
        'Road Blockage' => ['icon' => 'fa-tree', 'class' => 'green-alt'],
        'Strong Wind' => ['icon' => 'fa-wind', 'class' => 'purple'],
        'Thunderstorm' => ['icon' => 'fa-cloud-bolt', 'class' => 'yellow'],
        'Other' => ['icon' => 'fa-triangle-exclamation', 'class' => 'red']
    ];
    return $icons[$type] ?? $icons['Other'];
}

$db = new Database();
$conn = $db->connect();

$query = "SELECT * FROM disaster_history WHERE 1=1";
$params = [];

if (!$isSuperAdmin) {
    $query .= " AND district = ?";
    $params[] = $adminDistrict;
} elseif ($selectedDistrict !== 'All') {
    $query .= " AND district = ?";
    $params[] = $selectedDistrict;
}

if ($selectedStatus !== 'All') {
    $query .= " AND status = ?";
    $params[] = $selectedStatus;
}

$query .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$historyRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalCount = count($historyRecords);
$ongoingCount = 0;
$completedCount = 0;
$deletedCount = 0;

foreach ($historyRecords as $row) {
    if ($row['status'] === 'Ongoing') $ongoingCount++;
    elseif ($row['status'] === 'Completed') $completedCount++;
    elseif ($row['status'] === 'Deleted') $deletedCount++;
}

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>

<div class="app-layout">

<?php
if ($isSuperAdmin) {
    include __DIR__ . "/../layouts/super_admin_sidebar.php";
} else {
    include __DIR__ . "/../layouts/district_admin_sidebar.php";
}
?>

    <main class="assignments-content">

        <div class="page-header-actions">
            <div class="page-heading">
                <h2>Disaster History Log</h2>
                <p>Permanent archive of all reported, completed, and deleted disaster events</p>
            </div>
            <div class="create_button">
                <a href="manage_disasters.php" class="btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Back to Manage Disasters
                </a>
            </div>
        </div>

        <div class="summary-cards">
            <div class="summary-card total-card">
                <div class="card-icon blue-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div class="card-data">
                    <h2><?= $totalCount ?></h2>
                    <div class="card-text">
                        <strong>Total Logged</strong>
                        <span>All historical records</span>
                    </div>
                </div>
            </div>

            <div class="summary-card completed-card">
                <div class="card-icon green-icon"><i class="fa-solid fa-circle-check"></i></div>
                <div class="card-data">
                    <h2><?= $completedCount ?></h2>
                    <div class="card-text">
                        <strong>Completed</strong>
                        <span>Successfully resolved</span>
                    </div>
                </div>
            </div>

            <div class="summary-card deleted-card">
                <div class="card-icon red-icon"><i class="fa-solid fa-trash-can"></i></div>
                <div class="card-data">
                    <h2><?= $deletedCount ?></h2>
                    <div class="card-text">
                        <strong>Deleted Records</strong>
                        <span>Removed from active list</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="filter-controls-bar">
            <div class="status-pills">
                <a href="?status=All&district=<?= urlencode($selectedDistrict) ?>" class="pill <?= $selectedStatus === 'All' ? 'active' : '' ?>">All</a>
                <a href="?status=Ongoing&district=<?= urlencode($selectedDistrict) ?>" class="pill <?= $selectedStatus === 'Ongoing' ? 'active' : '' ?>">Ongoing</a>
                <a href="?status=Completed&district=<?= urlencode($selectedDistrict) ?>" class="pill <?= $selectedStatus === 'Completed' ? 'active' : '' ?>">Completed</a>
                <a href="?status=Deleted&district=<?= urlencode($selectedDistrict) ?>" class="pill <?= $selectedStatus === 'Deleted' ? 'active' : '' ?>">Deleted</a>
            </div>

            <div class="district-filter">
                <?php if ($isSuperAdmin): ?>
                    <form method="GET" class="filter-bar">
                        <input type="hidden" name="status" value="<?= escape($selectedStatus) ?>">
                        <label>
                            District:
                            <select name="district" onchange="this.form.submit()" class="custom-select">
                                <option value="All" <?= $selectedDistrict === 'All' ? 'selected' : '' ?>>All Districts</option>
                                <?php foreach ($districts as $district): ?>
                                    <option value="<?= escape($district) ?>" <?= $district === $selectedDistrict ? "selected" : "" ?>><?= escape($district) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </form>
                <?php else: ?>
                    <span class="locked-district"><i class="fa-solid fa-lock"></i> <?= escape($adminDistrict) ?> District</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-section">
            <h3 class="table-title">Archived & Active Records (<?= $totalCount ?>)</h3>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Disaster Event</th>
                            <th>District &amp; Location</th>
                            <th>Priority</th>
                            <th>Reported On</th>
                            <th>End / Deleted Date</th>
                            <th>Duration</th>
                            <th>History Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historyRecords)): ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    <i class="fa-regular fa-folder-open"></i>
                                    <p>No disaster history records found matching your filters.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($historyRecords as $record): 
                                $iconData = getDisasterIcon($record['disaster_type'] ?? 'Other');
                                $createdDate = date('d M Y', strtotime($record['created_at']));
                                $createdTime = date('h:i A', strtotime($record['created_at']));
                                
                                $status = $record['status'];
                                $endDateDisplay = '—';
                                $endTimeDisplay = '';

                                if ($status === 'Completed' && !empty($record['resolved_at'])) {
                                    $endDateDisplay = date('d M Y', strtotime($record['resolved_at']));
                                    $endTimeDisplay = date('h:i A', strtotime($record['resolved_at']));
                                } elseif ($status === 'Deleted' && !empty($record['deleted_at'])) {
                                    $endDateDisplay = date('d M Y', strtotime($record['deleted_at']));
                                    $endTimeDisplay = date('h:i A', strtotime($record['deleted_at']));
                                }

                                $priorityClass = strtolower($record['priority'] ?? 'low');
                            ?>
                            <tr class="<?= $status === 'Deleted' ? 'row-deleted' : '' ?>">
                                <td>
                                    <div class="title-cell">
                                        <div class="title-icon <?= escape($iconData['class']) ?>">
                                            <i class="fa-solid <?= escape($iconData['icon']) ?>"></i>
                                        </div>
                                        <div class="title-text">
                                            <strong><?= escape($record['title']) ?></strong>
                                            <span><?= escape($record['description'] ?: 'No description provided') ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="location-cell">
                                        <strong><?= escape($record['district']) ?></strong>
                                        <span><i class="fa-solid fa-location-dot"></i> <?= escape($record['location'] ?: 'N/A') ?></span>
                                    </div>
                                </td>
                                <td>
                                    <span class="priority-badge priority-<?= escape($priorityClass) ?>">
                                        <?= escape($record['priority'] ?? 'Low') ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="date-cell">
                                        <span><?= escape($createdDate) ?></span>
                                        <span class="time-sub"><?= escape($createdTime) ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="date-cell">
                                        <span><?= escape($endDateDisplay) ?></span>
                                        <?php if ($endTimeDisplay): ?>
                                            <span class="time-sub"><?= escape($endTimeDisplay) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="duration-text"><?= escape($record['duration'] ?: '—') ?></span>
                                </td>
                                <td>
                                    <?php if ($status === 'Ongoing'): ?>
                                        <span class="history-badge badge-ongoing">
                                            <i class="fa-solid fa-circle"></i> Ongoing
                                        </span>
                                    <?php elseif ($status === 'Completed'): ?>
                                        <span class="history-badge badge-completed">
                                            <i class="fa-regular fa-circle-check"></i> Completed
                                        </span>
                                    <?php elseif ($status === 'Deleted'): ?>
                                        <span class="history-badge badge-deleted">
                                            <i class="fa-solid fa-trash-can"></i> Deleted from Active
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>
</div>

<?php include __DIR__ . "/../layouts/footer.php"; ?>
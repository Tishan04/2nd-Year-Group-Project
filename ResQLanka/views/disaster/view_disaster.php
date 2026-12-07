<?php
$pageTitle = "Manage Disasters | ResQ Lanka";
$pageCSS = "../../css/view_disaster.css";
$activePage = "disasters";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/csrf.php";

requireRole(["district_admin", "super_admin"]);

$role = $_SESSION["role"] ?? null;
$isSuperAdmin = $role === "super_admin";
$adminDistrict = $_SESSION["district"] ?? null;

$fullName = $_SESSION["name"] ?? "John";
$tier = $_SESSION["tier"] ?? "Bronze";
$points = $_SESSION["points"] ?? 0;
$firstName = explode(" ", trim($fullName))[0];

function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function getDisasterCover($type)
{
    $covers = [
        'Flood' => ['image' => '../../images/flood.jpeg'],
        'Landslide' => ['image' => '../../images/landslide.jpeg'],
        'Road Blockage' => ['image' => '../../images/road_block.jpg'],
        'Strong Wind' => ['image' => '../../images/strong_wind.jpg'],
        'Thunderstorm' => ['image' => '../../images/thunderstorm.jpeg'],
        'Other' => ['image' => '../../images/other.jpeg']
    ];
    return $covers[$type] ?? $covers['Other'];
}

$id = $_GET['id'] ?? null;

if (!$id) {
    header("Location: manage_disasters.php");
    exit();
}

$db = new Database();
$conn = $db->connect();

$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$successMessage = '';
$errorMessage = '';

// UPDATE DISASTER HANDLER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_disaster') {
    $disasterId = $_POST['disaster_id'] ?? null;
    
    if ($disasterId) {
        try {
            $newStatus = trim($_POST['status'] ?? '');
            $title = trim($_POST['title'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $priority = trim($_POST['priority'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $formattedDate = date('Y-m-d H:i:s', strtotime($_POST['date']));

            // Fetch current record to check existing resolved_at / created_at
            $stmtCurrent = $conn->prepare("SELECT created_at, resolved_at FROM disaster WHERE disaster_id = ?");
            $stmtCurrent->execute([$disasterId]);
            $currentData = $stmtCurrent->fetch(PDO::FETCH_ASSOC);

            if ($newStatus === 'Completed') {
                $resolvedAt = !empty($currentData['resolved_at']) ? $currentData['resolved_at'] : date('Y-m-d H:i:s');
                $duration = trim($_POST['duration'] ?? '');
                if ($duration === '') {
                    $duration = null;
                }
            } else {
                // When changed to Ongoing (or Pending), automatically set resolved_at and duration to NULL
                $resolvedAt = null;
                $duration = null;
            }

            $stmtUpdate = $conn->prepare("
                UPDATE disaster 
                SET title = ?, location = ?, priority = ?, status = ?, resolved_at = ?, duration = ?, description = ?, created_at = ?
                WHERE disaster_id = ?
            ");
            
            $stmtUpdate->execute([
                $title,
                $location,
                $priority,
                $newStatus,
                $resolvedAt,
                $duration,
                $description,
                $formattedDate,
                $disasterId
            ]);

            // Sync changes to disaster_history table
            $historyStatus = ($newStatus === 'Completed') ? 'Completed' : 'Ongoing';
            $stmtHistoryUpdate = $conn->prepare("
                UPDATE disaster_history
                SET title = ?, location = ?, priority = ?, status = ?, resolved_at = ?, duration = ?, description = ?, created_at = ?
                WHERE disaster_id = ?
            ");
            $stmtHistoryUpdate->execute([
                $title,
                $location,
                $priority,
                $historyStatus,
                $resolvedAt,
                $duration,
                $description,
                $formattedDate,
                $disasterId
            ]);
            
            $successMessage = "Disaster details updated successfully!";
            
        } catch (PDOException $e) {
            $errorMessage = "Database Error: " . $e->getMessage();
        }
    }
}

// DELETE DISASTER HANDLER (Only allows deleting non-completed disasters)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_disaster') {
    $disasterId = $_POST['disaster_id'] ?? null;
    if ($disasterId) {
        $stmtDelete = $conn->prepare("DELETE FROM disaster WHERE disaster_id = ? AND status != 'Completed'");
        $stmtDelete->execute([$disasterId]);

        if ($stmtDelete->rowCount() > 0) {
            $stmtHistoryDelete = $conn->prepare("
                UPDATE disaster_history
                SET status = 'Deleted', deleted_at = CURRENT_TIMESTAMP
                WHERE disaster_id = ?
            ");
            $stmtHistoryDelete->execute([$disasterId]);
        }

        header("Location: manage_disasters.php"); 
        exit();
    }
}

try {
    $stmt = $conn->prepare("SELECT * FROM disaster WHERE disaster_id = ?");
    $stmt->execute([$id]);
    $disaster = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$disaster) {
        header("Location: manage_disasters.php?error=notfound");
        exit();
    }
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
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

    <main class="details-content">
        <section class="page-title-card">
            <div class="breadcrumb">
                <a href="manage_disasters.php">Active Disasters</a>
                <i class="fa-solid fa-chevron-right"></i>
                <span>Disaster Details</span>
            </div>
            <h2>Disaster Details</h2>
            <p>View the disaster details.</p>
        </section>

        <?php if (!empty($successMessage)): ?>
            <div style="background-color: #d4edda; color: #155724; padding: 15px; border-radius: 5px; margin-bottom: 20px; border: 1px solid #c3e6cb;">
                <strong>Success!</strong> <?= escape($successMessage) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errorMessage)): ?>
            <div style="background-color: #f8d7da; color: #721c24; padding: 15px; border-radius: 5px; margin-bottom: 20px; border: 1px solid #f5c6cb;">
                <strong>Update Failed!</strong> <?= escape($errorMessage) ?>
            </div>
        <?php endif; ?>

        <div class="details-grid">
            <section class="disaster-card">
                
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_disaster">
                    <input type="hidden" name="disaster_id" value="<?= escape($disaster['disaster_id']) ?>">

                    <div class="disaster-header">
                        <div class="disaster-image">
                            <?php 
                            $coverData = getDisasterCover($disaster['disaster_type'] ?? 'Other');
                            $image = $coverData['image'];
                            ?>
                            <img src="<?= escape($image) ?>" alt="image">
                        </div>

                        <div class="disaster-introduction">
                            <span class="<?= escape($disaster['priority']) ?>-badge">
                                <?= escape($disaster['priority']) ?>
                            </span>

                            <h1 id="view-title"><?= escape($disaster['title']) ?></h1>
                            <input type="text" name="title" id="edit-title" class="edit-input hidden" value="<?= escape($disaster['title']) ?>">

                            <div class="disaster-location">
                                <i class="fa-solid fa-location-dot"></i>
                                <span><?= escape($disaster['location']) ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="disaster-stats">
                        <div class="detail-stat">
                            <div class="stat-label">
                                <i class="fa-solid fa-location-dot"></i> Location
                            </div>
                            <strong id="view-location"><?= escape($disaster['location']) ?></strong>
                            <input type="text" name="location" id="edit-location" class="edit-input hidden" value="<?= escape($disaster['location']) ?>">
                        </div>

                        <div class="detail-stat">
                            <div class="stat-label">
                                <i class="fa-solid fa-triangle-exclamation"></i> Priority
                            </div>
                            <strong id="view-priority" class="priority-<?= escape($disaster['priority']) ?>">
                                <?= escape($disaster['priority']) ?>
                            </strong>
                            <select name="priority" id="edit-priority" class="edit-input hidden">
                                <option value="High" <?= $disaster['priority'] == 'High' ? 'selected' : '' ?>>High</option>
                                <option value="Medium" <?= $disaster['priority'] == 'Medium' ? 'selected' : '' ?>>Medium</option>
                                <option value="Low" <?= $disaster['priority'] == 'Low' ? 'selected' : '' ?>>Low</option>
                            </select>
                        </div>

                        <div class="detail-stat">
                            <?php $createdDate = date('d M Y', strtotime($disaster['created_at'])); ?>
                            <div class="stat-label">
                                <i class="fa-regular fa-calendar"></i> Date
                            </div>
                            <strong id="view-date"><?= escape($createdDate) ?></strong>
                            <input type="date" name="date" id="edit-date" class="edit-input hidden" value="<?= date('Y-m-d', strtotime($disaster['created_at'])) ?>">
                        </div>

                        <div class="detail-stat">
                            <div class="stat-label">
                                <i class="fa-regular fa-clock"></i> Status
                            </div>
                            <strong id="view-status"><?= escape($disaster['status']) ?></strong>
                            <select name="status" id="edit-status" class="edit-input hidden">
                                <option value="Pending" <?= $disaster['status'] == 'Pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="Ongoing" <?= $disaster['status'] == 'Ongoing' ? 'selected' : '' ?>>Ongoing</option>
                                <option value="Completed" <?= $disaster['status'] == 'Completed' ? 'selected' : '' ?>>Completed</option>
                            </select>
                        </div>

                        <div class="detail-stat">
                            <div class="stat-label">
                                <i class="fa-regular fa-clock"></i> Duration
                            </div>
                            <strong id="view-duration"><?= escape($disaster['duration'] ?? '-') ?></strong>
                            <input type="text" name="duration" id="edit-duration" class="edit-input hidden" value="<?= escape($disaster['duration'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="information-section">
                        <h3>
                            <i class="fa-regular fa-clipboard"></i> Disaster Summary
                        </h3>
                        <p id="view-summary"><?= escape($disaster['description']) ?></p>
                        <textarea name="description" id="edit-summary" class="edit-input hidden" style="width: 100%; min-height: 100px;"><?= escape($disaster['description']) ?></textarea>
                    </div>

                    <div class="update-buttons" style="display: flex; gap: 10px; margin-top: 15px;">
                        <button type="button" id="edit-btn" class="btn btn-edit">
                            <i id="edit-btn-icon" class="fa-solid fa-pen"></i>
                            <span id="edit-btn-text">Edit Disaster</span>
                        </button>
                        
                        <button type="submit" id="save-btn" class="btn btn-edit hidden" style="background-color: #28a745; color: white;">
                            <i class="fa-solid fa-check"></i> Save Changes
                        </button>
                </form>
               
                <?php if (($disaster['status'] ?? '') !== 'Completed'): ?>
                <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this disaster? This action cannot be undone.');">
                    <input type="hidden" name="action" value="delete_disaster">
                    <input type="hidden" name="disaster_id" value="<?= escape($disaster['disaster_id']) ?>">
                    <button type="submit" class="btn btn-delete" title="Delete">
                        <i class="fa-solid fa-trash-can"></i> Delete Disaster
                    </button>
                </form>
                <?php endif; ?>
                
                </div> 
            </section>
        </div>

        <script src="../../js/view_disaster.js"></script>
        <script>
            // Auto-clear duration field in the UI when switching status to Ongoing or Pending
            document.addEventListener('DOMContentLoaded', function () {
                const statusSelect = document.getElementById('edit-status');
                const durationInput = document.getElementById('edit-duration');

                if (statusSelect && durationInput) {
                    statusSelect.addEventListener('change', function () {
                        if (this.value !== 'Completed') {
                            durationInput.value = '';
                        }
                    });
                }
            });
        </script>
    
    </main>
</div>
<?php include __DIR__ . "/../layouts/footer.php"; ?>

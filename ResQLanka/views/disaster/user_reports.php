<?php
$pageTitle = "Inform About Disaster | ResQ Lanka";
$pageCSS = "../../css/user_reports.css";
$activePage = "report_disaster";

require_once __DIR__ . "/../../config/session.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../config/csrf.php";

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$isLoggedIn = isset($_SESSION["user_id"], $_SESSION["role"]);
$role =$_SESSION["role"] ?? null;
$showSidebar = ($isLoggedIn &&$role === "registered_user");

// Back button routing based on user state
$backUrl = "../auth/login.php";
$backText = "Back to Home";
if ($role === "registered_user") {
    $backUrl = "../dashboard/user_dashboard.php";
    $backText = "Back to Dashboard";
} elseif ($role === "district_admin") {
    $backUrl = "../dashboard/district_dashboard.php";
    $backText = "Back to Dashboard";
}

// Pre-fill user info if logged in
$prefillName =$_SESSION["name"] ?? "";
$prefillEmail =$_SESSION["email"] ?? "";
$prefillPhone =$_SESSION["phone"] ?? "";

$districts = require __DIR__ . "/../../config/districts.php";

// Flash messages
$successMsg =$_SESSION['flash_success'] ?? null;
$errorMsg =$_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'],$_SESSION['flash_error']);

include __DIR__ . "/../layouts/header.php";
include __DIR__ . "/../layouts/navbar.php";
?>

<div class="<?= $showSidebar ? 'app-layout' : 'public-layout' ?>">

    <?php if ($showSidebar): ?>
        <?php include __DIR__ . "/../layouts/sidebar.php"; ?>
    <?php endif; ?>

    <main class="<?= $showSidebar ? 'assignments-content' : 'public-content' ?>">
        
        <!-- Top Header Banner -->
        <section class="report-hero-banner">
            <div class="hero-left">
                <h1>Inform About Disaster</h1>
                <p>Report a disaster incident to alert the authorities and get immediate assistance.</p>
            </div>
            <div class="hero-right">
                <?php if ($showSidebar): ?>
                    <a href="user_reports.php" class="btn-outline" style="margin-right: 10px;">
                        <i class="fa-solid fa-clock-rotate-left"></i> My Reports
                    </a>
                <?php endif; ?>
                <a href="<?= escape($backUrl) ?>" class="btn-outline">
                    <i class="fa-solid fa-arrow-left"></i> <?= escape($backText) ?>
                </a>
            </div>
        </section>

        <?php if ($successMsg): ?>
            <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= escape($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= escape($errorMsg) ?></div>
        <?php endif; ?>

        <form action="../../controllers/DisasterReportController.php?action=submit" method="POST" enctype="multipart/form-data" id="disasterReportForm">
            <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token'] ?? '') ?>">
            <input type="hidden" name="latitude" id="latitude">
            <input type="hidden" name="longitude" id="longitude">

            <!-- SECTION 1: Incident Details -->
            <section class="form-card">
                <div class="section-header">
                    <span class="step-badge badge-blue">1</span>
                    <i class="fa-regular fa-file-lines text-blue"></i>
                    <h2>Incident Details</h2>
                </div>

                <div class="grid-5">
                    <div class="form-group">
                        <label>Type of Disaster <span class="req">*</span></label>
                        <select name="disaster_type" required>
                            <option value="">Select disaster type</option>
                            <option value="Flood">Flood</option>
                            <option value="Landslide">Landslide</option>
                            <option value="Road Blockage">Road Blockage</option>
                            <option value="Strong Wind">Strong Wind</option>
                            <option value="Thunderstorm">Thunderstorm</option>
                            <option value="Fire">Fire</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Incident Title <span class="req">*</span></label>
                        <input type="text" name="title" placeholder="e.g., Flooding in Kelaniya Area" required maxlength="255">
                    </div>

                    <div class="form-group">
                        <label>Date of Incident <span class="req">*</span></label>
                        <input type="date" name="incident_date" max="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="form-group">
                        <label>Time of Incident <span class="req">*</span></label>
                        <input type="time" name="incident_time" required>
                    </div>

                    <div class="form-group">
                        <label>Severity <span class="req">*</span></label>
                        <select name="severity" required>
                            <option value="">Select severity level</option>
                            <option value="Low">Low</option>
                            <option value="Medium">Medium</option>
                            <option value="High">High</option>
                            <option value="Critical">Critical</option>
                        </select>
                    </div>
                </div>

                <div class="form-group full-width" style="margin-top: 16px;">
                    <label>Description <span class="req">*</span></label>
                    <textarea name="description" id="descInput" rows="4" maxlength="1000" placeholder="Provide detailed information about the incident..." required></textarea>
                    <div class="char-counter"><span id="charCount">0</span>/1000</div>
                </div>
            </section>

            <!-- SECTION 2: Location Details -->
            <section class="form-card">
                <div class="section-header">
                    <span class="step-badge badge-green">2</span>
                    <i class="fa-solid fa-location-dot text-green"></i>
                    <h2>Location Details</h2>
                </div>

                <div class="grid-4">
                    <div class="form-group">
                        <label>District <span class="req">*</span></label>
                        <select name="district" id="districtSelect" required>
                            <option value="">Select district</option>
                            <?php foreach ($districts as$d): ?>
                                <option value="<?= escape($d) ?>"><?= escape($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Divisional Secretariat (DS) <span class="req">*</span></label>
                        <input type="text" name="ds_division" placeholder="Enter DS division" required>
                    </div>

                    <div class="form-group">
                        <label>Exact Location / Area <span class="req">*</span></label>
                        <input type="text" name="exact_location" id="exactLocation" placeholder="Enter exact location or area" required>
                    </div>

                    <div class="form-group">
                        <label>Nearby Landmark (Optional)</label>
                        <input type="text" name="landmark" placeholder="Enter nearby landmark">
                    </div>
                </div>

                <div class="location-share-row">
                    <label>Share Location</label>
                    <button type="button" id="btnGetLocation" class="btn-location">
                        <i class="fa-solid fa-location-crosshairs"></i> Use My Current Location
                    </button>
                    <span id="locationStatus" class="location-status"></span>
                </div>
            </section>

            <!-- SECTION 3: Additional Information -->
            <section class="form-card">
                <div class="section-header">
                    <span class="step-badge badge-purple">3</span>
                    <i class="fa-solid fa-users text-purple"></i>
                    <h2>Additional Information</h2>
                </div>

                <div class="grid-3">
                    <div class="form-group">
                        <label>Number of People Affected (Approx.)</label>
                        <input type="number" name="affected_people" min="0" placeholder="Enter number">
                    </div>

                    <div class="form-group">
                        <label>Immediate Needs / Help Required</label>
                        <input type="text" name="immediate_needs" placeholder="e.g., Food, Water, Medical aid, Rescue...">
                    </div>

                    <div class="form-group">
                        <label>Contact Person Name</label>
                        <input type="text" name="contact_name" value="<?= escape($prefillName) ?>" placeholder="Enter your name">
                    </div>

                    <div class="form-group">
                        <label>Contact Phone Number <span class="req">*</span></label>
                        <input type="tel" name="contact_phone" value="<?= escape($prefillPhone) ?>" placeholder="Enter phone number" required>
                    </div>

                    <div class="form-group">
                        <label>Email (Optional)</label>
                        <input type="email" name="contact_email" value="<?= escape($prefillEmail) ?>" placeholder="Enter email address">
                    </div>

                    <div class="form-group">
                        <label>Upload Photos / Videos (Optional)</label>
                        <div class="upload-dropzone" id="dropzone">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <p><span class="link-text">Click to upload</span> or drag and drop</p>
                            <small>Images, Videos (Max. 10MB each)</small>
                            <input type="file" name="evidence[]" id="evidenceInput" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" hidden>
                        </div>
                        <div id="fileList" class="file-preview-list"></div>
                    </div>
                </div>
            </section>

            
            <div class="form-actions-footer">
                <a href="<?= escape($backUrl) ?>" class="btn-cancel">
                    <i class="fa-solid fa-xmark"></i> Cancel
                </a>
                <button type="submit" class="btn-submit">
                    <i class="fa-regular fa-paper-plane"></i> Submit Report
                </button>
            </div>
        </form>
    </main>
</div>

<script src="../../js/uder_reports.js"></script>

<?php include __DIR__ . "/../layouts/footer.php"; ?>
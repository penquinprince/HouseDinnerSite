<?php
session_start();
include 'functions.php';

// Check if user is logged in
if (!isset($_SESSION['logged_in_user_id'])) {
    header('Location: login.php');
    exit;
}

// Database connection
$conn = new mysqli('localhost', 'root', '', 'student_house');

$admin_message = '';
$admin_mode = $_POST['admin_mode'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_action'])) {
    $admin_action = $_POST['admin_action'];
    $admin_user_id = intval($_POST['admin_user_id'] ?? 0);
    $result = ['success' => false, 'error' => 'Unknown action.'];

    switch ($admin_action) {
        case 'add_user':
            $add_name = trim($_POST['add_name'] ?? '');
            $add_email = trim($_POST['add_email'] ?? '');
            $add_password = trim($_POST['add_password'] ?? '');
            $add_allergies = trim($_POST['add_allergies'] ?? '');

            if ($add_name && $add_email && $add_password) {
                $result = add_user($add_name, $add_email, $add_password, $add_allergies ?: null);
            } else {
                $result = ['success' => false, 'error' => 'Name, email, and password are required to add a user.'];
            }
            break;
        case 'edit_user':
            if (!$admin_user_id) {
                $result = ['success' => false, 'error' => 'No user selected for editing.'];
                break;
            }
            $fields = [];
            $edit_name = trim($_POST['edit_name'] ?? '');
            $edit_email = trim($_POST['edit_email'] ?? '');
            $edit_password = trim($_POST['edit_password'] ?? '');
            $edit_allergies = trim($_POST['edit_allergies'] ?? '');

            if ($edit_name !== '') {
                $fields['name'] = $edit_name;
            }
            if ($edit_email !== '') {
                $fields['email'] = $edit_email;
            }
            if ($edit_password !== '') {
                $fields['password'] = $edit_password;
            }
            if ($edit_allergies !== '') {
                $fields['allergies'] = $edit_allergies;
            }

            if (empty($fields)) {
                $result = ['success' => false, 'error' => 'No fields were provided to update.'];
            } else {
                $result = edit_user($admin_user_id, $fields);
            }
            break;
        case 'remove_user':
            if (!$admin_user_id) {
                $result = ['success' => false, 'error' => 'No user selected for removal.'];
            } else {
                $result = remove_user($admin_user_id);
                if ($result['success'] && $admin_user_id == $_SESSION['logged_in_user_id']) {
                    session_destroy();
                    header('Location: login.php');
                    exit;
                }
            }
            break;
        case 'deactivate_user':
            if (!$admin_user_id) {
                $result = ['success' => false, 'error' => 'No user selected for deactivation.'];
            } else {
                $result = deactivate_user($admin_user_id);
            }
            break;
        case 'activate_user':
            if (!$admin_user_id) {
                $result = ['success' => false, 'error' => 'No user selected for activation.'];
            } else {
                $result = activate_user($admin_user_id);
            }
            break;
    }

    if ($result['success'] && $admin_action === 'edit_user' && !empty($fields['name'])) {
        $_SESSION['logged_in_user_name'] = $fields['name'];
    }

    $admin_message = $result['success'] ? 'Admin action completed successfully.' : 'Admin action failed: ' . $result['error'];
}

// Ensure selected user is available for dinner actions
$selected_user_id = $_SESSION['selected_user_id'] ?? $_SESSION['logged_in_user_id'];
$selected_user_name = $_SESSION['selected_user_name'] ?? $_SESSION['logged_in_user_name'];

// Handle dinner actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dinner_action'])) {
    $dinner_action = $_POST['dinner_action'];
    $dinner_date = $_POST['dinner_date'] ?? '';
    $result = ['success' => false, 'error' => 'Unknown action.'];

    switch ($dinner_action) {
        case 'signup_dinner':
            $result = signup_dinner($dinner_date, $selected_user_id);
            break;
        case 'signoff_dinner':
            $result = signoff_dinner($dinner_date, $selected_user_id);
            break;
        case 'signup_cook':
            $result = signup_cook($dinner_date, $selected_user_id);
            break;
        case 'close_signup':
            $result = close_signup($dinner_date, $selected_user_id);
            break;
        case 'open_signup':
            $query = "UPDATE dinner_calender SET signup_locked = FALSE WHERE date = ? AND cook_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("si", $dinner_date, $selected_user_id);
            if ($stmt->execute()) {
                $result = ['success' => true];
            } else {
                $result = ['success' => false, 'error' => 'Failed to open signup.'];
            }
            break;
        case 'add_cost':
            $total_cost = floatval($_POST['total_cost'] ?? 0);
            if ($total_cost > 0) {
                $result = add_dinner_cost($dinner_date, $selected_user_id, $total_cost);
            } else {
                $result = ['success' => false, 'error' => 'Invalid cost.'];
            }
            break;
        case 'signoff_cook':
            $result = signoff_cook($dinner_date, $selected_user_id);
            break;
    }

    // Redirect to prevent form resubmission on page refresh (PRG pattern)
    if ($result['success']) {
        header('Location: dashboard.php');
        exit;
    }
}

// Handle expense actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['expense_action'])) {
    $expense_action = $_POST['expense_action'];
    $payer_id = intval($_POST['payer_id'] ?? 0);
    $total_amount = floatval($_POST['total_amount'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $user_weights = $_POST['user_weights'] ?? [];
    
    if ($expense_action === 'add_expense') {
        $valid_weights = [];
        foreach ($user_weights as $uid => $w) {
            if (intval($w) > 0) {
                $valid_weights[intval($uid)] = intval($w);
            }
        }
        
        if ($payer_id && $total_amount > 0 && !empty($description) && !empty($valid_weights)) {
            $result = add_expense($payer_id, $total_amount, $description, $valid_weights);
        } else {
            $result = ['success' => false, 'error' => 'Please provide amount, description, and at least one beneficiary.'];
        }
    }
    
    if (isset($result) && $result['success']) {
        header('Location: dashboard.php');
        exit;
    } else if (isset($result) && !$result['success']) {
        $admin_message = 'Expense failed: ' . $result['error'];
    }
}

// Handle user selection from dropdown
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['selected_user_id']) && !isset($_POST['admin_action'])) {
    $selected_user_id = intval($_POST['selected_user_id']);
    
    // Verify the selected user exists and is active
    $query = "SELECT user_id, name FROM users WHERE user_id = ? AND status = 'active'";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $selected_user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if ($user) {
        $_SESSION['selected_user_id'] = $user['user_id'];
        $_SESSION['selected_user_name'] = $user['name'];
    }
}

// Initialize selected user if not set
if (!isset($_SESSION['selected_user_id'])) {
    $_SESSION['selected_user_id'] = $_SESSION['logged_in_user_id'];
    $_SESSION['selected_user_name'] = $_SESSION['logged_in_user_name'];
}

// Get dinner calendar
$dinner_calendar = get_next_month_dinner_calendar($selected_user_id);

// Get last 7 days of expenses with split information
$seven_days_ago = date('Y-m-d', strtotime('-7 days'));
$query = "SELECT e.expense_id, DATE(e.date_incurred) as expense_date, e.description, e.total_amount, 
                 u.user_id as payer_id, u.name as payer_name
          FROM expenses e
          JOIN users u ON e.payer_id = u.user_id
          WHERE DATE(e.date_incurred) >= ?
          ORDER BY e.date_incurred DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $seven_days_ago);
$stmt->execute();
$result = $stmt->get_result();
$recent_expenses = [];
while ($row = $result->fetch_assoc()) {
    // Get beneficiaries for this expense
    $expense_id = $row['expense_id'];
    $beneficiaries_query = "SELECT us.name, es.weight 
                           FROM expense_split es
                           JOIN users us ON es.user_id = us.user_id
                           WHERE es.expense_id = ?
                           ORDER BY us.name";
    $beneficiaries_stmt = $conn->prepare($beneficiaries_query);
    $beneficiaries_stmt->bind_param("i", $expense_id);
    $beneficiaries_stmt->execute();
    $beneficiaries_result = $beneficiaries_stmt->get_result();
    $beneficiaries = [];
    while ($benef = $beneficiaries_result->fetch_assoc()) {
        $beneficiaries[] = $benef;
    }
    $row['beneficiaries'] = $beneficiaries;
    $recent_expenses[] = $row;
}

// Get selected user data
$selected_user_id = $_SESSION['selected_user_id'];
$query = "SELECT user_id, name, email, allergies, balance, cooking_ratio FROM users WHERE user_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $selected_user_id);
$stmt->execute();
$result = $stmt->get_result();
$selected_user = $result->fetch_assoc();

// Get logged-in user data for edit profile
$logged_in_user_id = $_SESSION['logged_in_user_id'];
$query = "SELECT user_id, name, email, allergies FROM users WHERE user_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $logged_in_user_id);
$stmt->execute();
$result = $stmt->get_result();
$logged_in_user = $result->fetch_assoc();

// Get all active users for dropdown
$query = "SELECT user_id, name, balance, cooking_ratio FROM users WHERE status = 'active' ORDER BY name";
$stmt = $conn->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
$all_users = [];
while ($row = $result->fetch_assoc()) {
    $all_users[] = $row;
}

// Get all users for status management
$query = "SELECT user_id, name, status FROM users ORDER BY status, name";
$stmt = $conn->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
$all_users_status = [];
while ($row = $result->fetch_assoc()) {
    $all_users_status[] = $row;
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student House - Dashboard</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <!-- Header with User Dropdown -->
    <header class="main-header">
        <div class="header-container">
            <div class="user-selector">
                <button class="user-selector-btn" onclick="toggleUserDropdown()">
                    <span class="selected-user-name"><?php echo htmlspecialchars($_SESSION['selected_user_name']); ?></span>
                    <span class="dropdown-arrow">▼</span>
                </button>
                
                <div class="user-dropdown" id="userDropdown">
                    <div class="dropdown-header">
                        <span>Select User</span>
                    </div>
                    
                    <div class="dropdown-divider"></div>
                    
                    <div class="dropdown-content">
                        <?php foreach ($all_users as $user): ?>
                            <form method="POST" class="user-option-form">
                                <input type="hidden" name="selected_user_id" value="<?php echo $user['user_id']; ?>">
                                <button type="submit" class="user-option <?php echo ($user['user_id'] == $selected_user_id) ? 'active' : ''; ?>">
                                    <div class="user-option-name"><?php echo htmlspecialchars($user['name']); ?></div>
                                    <div class="user-option-stats">
                                        <span class="balance-badge <?php echo $user['balance'] > 0 ? 'positive' : ($user['balance'] < 0 ? 'negative' : 'neutral'); ?>">
                                            Balance: €<?php echo number_format($user['balance'], 2); ?>
                                        </span>
                                        <span class="cooking-ratio-badge">
                                            Cook Ratio: <?php echo number_format($user['cooking_ratio'], 2); ?>
                                        </span>
                                    </div>
                                </button>
                            </form>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="dropdown-divider"></div>
                    
                    <div class="dropdown-footer">
                        <a href="?logout=true" class="logout-btn">Logout</a>
                    </div>
                </div>
            </div>

            <?php if ($selected_user): ?>
            <div class="user-info-display">
                <div class="user-info-item">
                    <span class="info-label">Balance:</span>
                    <span class="info-value <?php echo $selected_user['balance'] > 0 ? 'positive' : ($selected_user['balance'] < 0 ? 'negative' : 'neutral'); ?>">
                        €<?php echo number_format($selected_user['balance'], 2); ?>
                    </span>
                </div>
                <div class="user-info-item">
                    <span class="info-label">Cook Ratio:</span>
                    <span class="info-value">
                        <?php echo number_format($selected_user['cooking_ratio'], 2); ?>
                    </span>
                </div>
            </div>
            <?php endif; ?>

            <div class="admin-menu admin-menu-right">
                <button class="admin-menu-btn" onclick="toggleAdminDropdown()">
                    Admin Menu
                    <span class="dropdown-arrow">▼</span>
                </button>
                <div class="admin-dropdown" id="adminDropdown">
                    <button type="button" class="admin-dropdown-item" onclick="openAdminPopup('add')">Add User</button>
                    <button type="button" class="admin-dropdown-item" onclick="openAdminPopup('edit')">Edit My Profile</button>
                    <button type="button" class="admin-dropdown-item" onclick="openAdminPopup('status')">Manage User Status</button>
                    <button type="button" class="admin-dropdown-item" onclick="openAdminPopup('delete')">Delete User</button>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content Area -->
    <main class="dashboard-content">
        <div class="content-container">
            <div class="admin-modal-backdrop" id="adminModalBackdrop" onclick="closeAdminPopup()"></div>
            <div class="admin-popup" id="adminPopup">
                <div class="admin-popup-header">
                    <h2>Admin Controls</h2>
                    <button class="close-popup" type="button" onclick="closeAdminPopup()">×</button>
                </div>
                <?php if ($admin_message): ?>
                            <div class="admin-message <?php echo strpos($admin_message, 'failed') !== false ? 'admin-error' : 'admin-success'; ?>">
                        <?php echo htmlspecialchars($admin_message); ?>
                    </div>
                <?php endif; ?>

                <div class="admin-panel-tabs">
                    <button type="button" class="admin-tab-button" data-panel="add" onclick="showAdminPanel('add')">Add User</button>
                    <button type="button" class="admin-tab-button" data-panel="edit" onclick="showAdminPanel('edit')">Edit My Profile</button>
                    <button type="button" class="admin-tab-button" data-panel="status" onclick="showAdminPanel('status')">Manage Status</button>
                    <button type="button" class="admin-tab-button" data-panel="delete" onclick="showAdminPanel('delete')">Delete User</button>
                </div>

                <div class="admin-panel-content">
                    <div class="admin-panel-section" id="admin-add" style="display: none;">
                        <form method="POST" class="admin-form">
                            <input type="hidden" name="admin_action" value="add_user">
                            <input type="hidden" name="admin_mode" value="add">
                            <div class="form-group">
                                <label for="add_name">Name</label>
                                <input type="text" id="add_name" name="add_name" required>
                            </div>
                            <div class="form-group">
                                <label for="add_email">Email</label>
                                <input type="email" id="add_email" name="add_email" required>
                            </div>
                            <div class="form-group">
                                <label for="add_password">Password</label>
                                <input type="password" id="add_password" name="add_password" required>
                            </div>
                            <div class="form-group">
                                <label for="add_allergies">Allergies</label>
                                <input type="text" id="add_allergies" name="add_allergies">
                            </div>
                            <button type="submit" class="btn-primary">Add User</button>
                        </form>
                    </div>

                    <div class="admin-panel-section" id="admin-edit" style="display: none;">
                        <form method="POST" class="admin-form">
                            <input type="hidden" name="admin_action" value="edit_user">
                            <input type="hidden" name="admin_mode" value="edit">
                            <input type="hidden" name="admin_user_id" value="<?php echo $_SESSION['logged_in_user_id']; ?>">
                            <div class="form-group">
                                <label for="edit_name">Name</label>
                                <input type="text" id="edit_name" name="edit_name" value="<?php echo htmlspecialchars($_SESSION['logged_in_user_name'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label for="edit_email">Email</label>
                                <input type="email" id="edit_email" name="edit_email" value="<?php echo htmlspecialchars($logged_in_user['email'] ?? ''); ?>">
                            </div>
                            <div class="form-group">
                                <label for="edit_password">Password (leave blank to keep current)</label>
                                <input type="password" id="edit_password" name="edit_password">
                            </div>
                            <div class="form-group">
                                <label for="edit_allergies">Allergies</label>
                                <input type="text" id="edit_allergies" name="edit_allergies" value="<?php echo htmlspecialchars($logged_in_user['allergies'] ?? ''); ?>">
                            </div>
                            <button type="submit" class="btn-primary">Save Changes</button>
                        </form>
                    </div>

                    <div class="admin-panel-section" id="admin-status" style="display: none;">
                        <div class="status-grid">
                            <div class="status-group">
                                <h3>Active Users</h3>
                                <?php foreach ($all_users_status as $user): ?>
                                    <?php if ($user['status'] === 'active'): ?>
                                        <form method="POST" class="admin-status-row">
                                            <input type="hidden" name="admin_action" value="deactivate_user">
                                            <input type="hidden" name="admin_user_id" value="<?php echo $user['user_id']; ?>">
                                            <span><?php echo htmlspecialchars($user['name']); ?></span>
                                            <button type="submit" class="status-btn status-deactivate">Deactivate</button>
                                        </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <div class="status-group">
                                <h3>Legacy Users</h3>
                                <?php foreach ($all_users_status as $user): ?>
                                    <?php if ($user['status'] === 'legacy'): ?>
                                        <form method="POST" class="admin-status-row">
                                            <input type="hidden" name="admin_action" value="activate_user">
                                            <input type="hidden" name="admin_user_id" value="<?php echo $user['user_id']; ?>">
                                            <span><?php echo htmlspecialchars($user['name']); ?></span>
                                            <button type="submit" class="status-btn status-activate">Activate</button>
                                        </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="admin-panel-section" id="admin-delete" style="display: none;">
                        <div class="delete-users-list">
                            <h3>Delete Users (Balance must be 0)</h3>
                            <?php foreach ($all_users_status as $user): ?>
                                <?php if ($user['status'] === 'legacy'): ?>
                                    <form method="POST" class="admin-delete-row">
                                        <input type="hidden" name="admin_action" value="remove_user">
                                        <input type="hidden" name="admin_user_id" value="<?php echo $user['user_id']; ?>">
                                        <span><?php echo htmlspecialchars($user['name']); ?> (Balance: €<?php echo number_format($user['balance'] ?? 0, 2); ?>)</span>
                                        <button type="submit" class="btn-danger" onclick="return confirm('Are you sure you want to delete this user?')">Delete</button>
                                    </form>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <button type="button" class="btn-secondary close-popup-bottom" onclick="closeAdminPopup()">Close</button>
            </div>

            <form method="POST" id="admin-action-form">
                <input type="hidden" id="admin_action" name="admin_action" value="">
                <input type="hidden" name="admin_user_id" value="<?php echo $_SESSION['logged_in_user_id']; ?>">
                <input type="hidden" name="admin_mode" id="admin_mode" value="<?php echo htmlspecialchars($admin_mode); ?>">
            </form>

            <div class="main-content">
                <!-- Dinner Calendar -->
                <div class="dinner-calendar-section">
                    <div class="dinner-calendar-grid">
                        <?php foreach ($dinner_calendar as $day): ?>
                        <div class="dinner-card <?php echo $day['signup_locked'] ? 'locked' : ''; ?>">
                            <div class="dinner-card-header-new">
                                <div class="dinner-header-left">
                                    <strong><?php echo $day['display_date']; ?></strong>
                                    <span class="dinner-card-weekday"><?php echo $day['weekday']; ?></span>
                                </div>
                                <div class="dinner-header-middle">
                                    <span><?php echo $day['cook_name'] ?: 'No cook'; ?></span>
                                </div>
                                <?php if (!($day['total_cost'] > 0)): ?>
                                <?php if ($day['cook_name'] == $_SESSION['selected_user_name']): ?>
                                <div class="dinner-header-middle">
                                    <form method="POST" class="dinner-action-form">
                                        <input type="hidden" name="dinner_action" value="<?php echo $day['signup_locked'] ? 'open_signup' : 'close_signup'; ?>">
                                        <input type="hidden" name="dinner_date" value="<?php echo $day['date']; ?>">
                                        <button type="submit" class="btn-secondary"><?php echo $day['signup_locked'] ? 'Open Signup' : 'Close Signup'; ?></button>
                                    </form>
                                </div>
                                <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($day['total_cost'] > 0): ?>
                                <div class="dinner-status-section">
                                    <span class="status-bubble cost">€<?php echo number_format($day['total_cost'], 2); ?></span>
                                </div>
                                <?php endif; ?>
                                <div class="dinner-header-right">
                                    <strong><?php echo $day['total_signups']; ?></strong>
                                </div>
                            </div>
                            <div class="dinner-card-body">
                                <div class="dinner-status-section">
                                    <?php if (count($day['signed_up']) > 0): ?>
                                        <?php foreach ($day['signed_up'] as $name => $count): ?>
                                        <span class="status-bubble signed-up"><?php echo htmlspecialchars($name); ?> <?php echo $count > 1 ? "($count)" : ''; ?></span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="dinner-status-section">
                                    <?php if (count($day['unsigned_users']) > 0): ?>
                                        <?php foreach ($day['unsigned_users'] as $name): ?>
                                        <span class="status-bubble not-responded"><?php echo htmlspecialchars($name); ?></span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="dinner-status-section">
                                    <?php if (count($day['signed_out']) > 0): ?>
                                        <?php foreach ($day['signed_out'] as $name): ?>
                                        <span class="status-bubble signed-out"><?php echo htmlspecialchars($name); ?></span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="dinner-card-actions">
                                <?php if (!($day['total_cost'] > 0)): ?>
                                <?php if (!$day['signup_locked']): ?>
                                <form method="POST" class="dinner-action-form">
                                    <input type="hidden" name="dinner_action" value="signup_dinner">
                                    <input type="hidden" name="dinner_date" value="<?php echo $day['date']; ?>">
                                    <button type="submit" class="btn-primary">Sign In</button>
                                </form>
                                <form method="POST" class="dinner-action-form">
                                    <input type="hidden" name="dinner_action" value="signoff_dinner">
                                    <input type="hidden" name="dinner_date" value="<?php echo $day['date']; ?>">
                                    <button type="submit" class="btn-secondary">Sign Out</button>
                                </form>
                                <?php if (!$day['cook_name']): ?>
                                <form method="POST" class="dinner-action-form">
                                    <input type="hidden" name="dinner_action" value="signup_cook">
                                    <input type="hidden" name="dinner_date" value="<?php echo $day['date']; ?>">
                                    <button type="submit" class="btn-primary">Sign Up as Cook</button>
                                </form>
                                <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($day['cook_name'] == $_SESSION['selected_user_name']): ?>
                                <?php if (!$day['signup_locked']): ?>
                                <form method="POST" class="dinner-action-form">
                                    <input type="hidden" name="dinner_action" value="signoff_cook">
                                    <input type="hidden" name="dinner_date" value="<?php echo $day['date']; ?>">
                                    <button type="submit" class="btn-danger">Sign Out as Cook</button>
                                </form>
                                <?php endif; ?>
                                <?php if ($day['signup_locked']): ?>
                                <form method="POST" class="dinner-action-form">
                                    <input type="number" name="total_cost" placeholder="Total cost" step="0.01" required>
                                    <input type="hidden" name="dinner_action" value="add_cost">
                                    <input type="hidden" name="dinner_date" value="<?php echo $day['date']; ?>">
                                    <button type="submit" class="btn-primary">Add Cost</button>
                                </form>
                                <?php endif; ?>
                                <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Expense Log Section -->
                <div class="expense-log-section">
                    <div class="expense-log-header">
                        <h2>Last 7 Days Expenses</h2>
                        <button class="btn-primary" onclick="openExpensePopup('add')">+ Add Expense</button>
                    </div>
                    
                    <div class="expense-log-list">
                        <?php if (count($recent_expenses) > 0): ?>
                            <?php foreach ($recent_expenses as $expense): ?>
                            <div class="expense-log-item">
                                <div class="expense-log-date">
                                    <?php echo $expense['expense_date']; ?>
                                </div>
                                <div class="expense-log-content">
                                    <div class="expense-log-row">
                                        <span class="expense-label">Payer:</span>
                                        <span class="expense-value"><?php echo htmlspecialchars($expense['payer_name']); ?></span>
                                    </div>
                                    <div class="expense-log-row">
                                        <span class="expense-label">Description:</span>
                                        <span class="expense-value"><?php echo htmlspecialchars($expense['description']); ?></span>
                                    </div>
                                    <div class="expense-log-row">
                                        <span class="expense-label">Beneficiaries:</span>
                                        <span class="expense-value">
                                            <?php if (count($expense['beneficiaries']) > 0): ?>
                                                <?php 
                                                    $beneficiary_strs = [];
                                                    foreach ($expense['beneficiaries'] as $benef) {
                                                        $beneficiary_strs[] = htmlspecialchars($benef['name']) . ' (' . $benef['weight'] . ')';
                                                    }
                                                    echo implode(', ', $beneficiary_strs);
                                                ?>
                                            <?php else: ?>
                                                No beneficiaries
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <div class="expense-log-row">
                                        <span class="expense-label">Total Amount:</span>
                                        <span class="expense-value expense-total">€<?php echo number_format($expense['total_amount'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="expense-log-actions">
                                    <button class="btn-secondary" onclick="openExpensePopup('edit', <?php echo $expense['expense_id']; ?>)">Edit</button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="expense-log-empty">
                                <p>No expenses in the last 7 days</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Expense Popup -->
            <div class="expense-modal-backdrop" id="expenseModalBackdrop" onclick="closeExpensePopup()"></div>
            <div class="expense-popup" id="expensePopup">
                <div class="expense-popup-header">
                    <h2 id="expensePopupTitle">Add Expense</h2>
                    <button type="button" class="close-popup" onclick="closeExpensePopup()">✕</button>
                </div>
                <div id="expensePopupContent">
                    <!-- Content will be populated by JavaScript -->
                </div>
                <button type="button" class="btn-secondary close-popup-bottom" onclick="closeExpensePopup()">Close</button>
            </div>
        </div>
    </main>

    <script>
        // Toggle user dropdown
        function toggleUserDropdown() {
            const dropdown = document.getElementById('userDropdown');
            dropdown.classList.toggle('active');
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
            const userSelector = document.querySelector('.user-selector');
            const dropdown = document.getElementById('userDropdown');
            
            if (!userSelector.contains(event.target)) {
                dropdown.classList.remove('active');
            }
        });

        // Toggle admin dropdown
        function toggleAdminDropdown() {
            const dropdown = document.getElementById('adminDropdown');
            dropdown.classList.toggle('active');
        }

        // Show admin popup and panel sections
        function openAdminPopup(panel) {
            const backdrop = document.getElementById('adminModalBackdrop');
            const popup = document.getElementById('adminPopup');
            backdrop.classList.add('active');
            popup.classList.add('active');
            showAdminPanel(panel);
        }

        function closeAdminPopup() {
            const backdrop = document.getElementById('adminModalBackdrop');
            const popup = document.getElementById('adminPopup');
            backdrop.classList.remove('active');
            popup.classList.remove('active');
        }

        // Show admin panel sections
        function showAdminPanel(panel) {
            const addPanel = document.getElementById('admin-add');
            const editPanel = document.getElementById('admin-edit');
            const statusPanel = document.getElementById('admin-status');
            const deletePanel = document.getElementById('admin-delete');
            const tabs = document.querySelectorAll('.admin-tab-button');
            const popup = document.getElementById('adminPopup');

            popup.classList.add('active');
            addPanel.style.display = panel === 'add' ? 'block' : 'none';
            editPanel.style.display = panel === 'edit' ? 'block' : 'none';
            statusPanel.style.display = panel === 'status' ? 'block' : 'none';
            deletePanel.style.display = panel === 'delete' ? 'block' : 'none';

            tabs.forEach(tab => {
                tab.classList.toggle('active', tab.dataset.panel === panel);
            });

            document.getElementById('admin_mode').value = panel;
        }

        function submitAdminAction(action) {
            const form = document.getElementById('admin-action-form');
            const input = document.getElementById('admin_action');
            input.value = action;
            form.submit();
        }

        // Close dropdowns when clicking outside
        document.addEventListener('click', function(event) {
            const dropdowns = [
                {container: document.querySelector('.user-selector'), menu: document.getElementById('userDropdown')},
                {container: document.querySelector('.admin-menu'), menu: document.getElementById('adminDropdown')}
            ];

            dropdowns.forEach(dropdown => {
                if (dropdown.menu && dropdown.container && !dropdown.container.contains(event.target)) {
                    dropdown.menu.classList.remove('active');
                }
            });
        });

        // Prevent dropdown from closing when clicking inside it
        document.getElementById('userDropdown').addEventListener('click', function(event) {
            if (event.target.closest('.user-option-form')) {
                event.stopPropagation();
            }
        });

        document.getElementById('adminDropdown').addEventListener('click', function(event) {
            event.stopPropagation();
        });

        document.getElementById('adminPopup').addEventListener('click', function(event) {
            event.stopPropagation();
        });

        // Open saved admin panel if mode is set
        window.addEventListener('DOMContentLoaded', function() {
            const adminMode = '<?php echo addslashes($admin_mode); ?>';
            if (adminMode === 'add' || adminMode === 'edit' || adminMode === 'status') {
                openAdminPopup(adminMode);
            }
        });

        // Expense popup functions
        function openExpensePopup(mode, expenseId = null) {
            const backdrop = document.getElementById('expenseModalBackdrop');
            const popup = document.getElementById('expensePopup');
            const title = document.getElementById('expensePopupTitle');
            const content = document.getElementById('expensePopupContent');

            backdrop.classList.add('active');
            popup.classList.add('active');

            if (mode === 'add') {
                title.textContent = 'Add Expense';
                content.innerHTML = '<p>Add expense form will be populated here</p>';
                let html = '<form method="POST" class="admin-form">';
                html += '<input type="hidden" name="expense_action" value="add_expense">';
                
                html += '<div class="form-group">';
                html += '<label for="expense_payer">Payer</label>';
                html += '<select id="expense_payer" name="payer_id" class="form-control" required>';
                const users = <?php echo json_encode($all_users); ?>;
                const selectedUserId = <?php echo $selected_user_id; ?>;
                users.forEach(user => {
                    const selected = user.user_id == selectedUserId ? 'selected' : '';
                    html += `<option value="${user.user_id}" ${selected}>${user.name}</option>`;
                });
                html += '</select></div>';

                html += '<div class="form-group">';
                html += '<label for="expense_amount">Amount (€)</label>';
                html += '<input type="number" id="expense_amount" name="total_amount" step="0.01" min="0.01" required>';
                html += '</div>';

                html += '<div class="form-group">';
                html += '<label for="expense_description">Description</label>';
                html += '<input type="text" id="expense_description" name="description" required>';
                html += '</div>';

                html += '<div class="form-group">';
                html += '<label>List of active users</label>';
                html += '<div class="beneficiaries-list" style="max-height: 250px; overflow-y: auto; padding-right: 10px;">';
                
                users.forEach(user => {
                    html += `
                        <div class="expense-log-row" style="align-items: center; justify-content: space-between; margin-bottom: 8px;">
                            <span style="font-weight: 600;">${user.name}</span>
                            <div style="display: flex; gap: 5px; align-items: center;">
                                <button type="button" class="btn-secondary" style="padding: 2px 10px; width: auto;" onclick="adjustWeight(${user.user_id}, 1)">+</button>
                                <input type="number" id="weight_${user.user_id}" name="user_weights[${user.user_id}]" value="0" min="0" style="width: 60px; text-align: center; border: 2px solid var(--border-color); border-radius: 6px; padding: 6px;" readonly>
                                <button type="button" class="btn-secondary" style="padding: 2px 10px; width: auto;" onclick="adjustWeight(${user.user_id}, -1)">-</button>
                            </div>
                        </div>`;
                });
                
                html += '</div></div>';
                
                html += '<button type="submit" class="btn-primary" style="margin-top: 15px;">Save expense</button>';
                html += '</form>';

                content.innerHTML = html;
            } else if (mode === 'edit' && expenseId) {
                title.textContent = 'Edit Expense';
                content.innerHTML = '<p>Edit expense form for ID ' + expenseId + ' will be populated here</p>';
            }
        }

        function closeExpensePopup() {
            const backdrop = document.getElementById('expenseModalBackdrop');
            const popup = document.getElementById('expensePopup');
            backdrop.classList.remove('active');
            popup.classList.remove('active');
        }

        // Prevent expense popup from closing when clicking inside it
        document.getElementById('expensePopup').addEventListener('click', function(event) {
            event.stopPropagation();
        });

        function adjustWeight(userId, change) {
            const input = document.getElementById('weight_' + userId);
            let val = parseInt(input.value) || 0;
            val += change;
            if (val < 0) val = 0;
            input.value = val;
        }

        // Save and restore scroll position for the dinner calendar
        document.addEventListener("DOMContentLoaded", function() {
            const calendarSection = document.querySelector('.dinner-calendar-section');
            if (calendarSection) {
                const savedScroll = sessionStorage.getItem('dinnerCalendarScrollTop');
                if (savedScroll) {
                    calendarSection.scrollTop = savedScroll;
                }

                calendarSection.addEventListener('scroll', function() {
                    sessionStorage.setItem('dinnerCalendarScrollTop', calendarSection.scrollTop);
                });
            }
        });
    </script>
</body>
</html>

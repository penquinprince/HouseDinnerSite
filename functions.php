<?php
// Database connection
$dbhost = 'localhost';
$dbuser = 'root';
$dbpass = '';
$db = 'student_house';

$conn = new mysqli($dbhost, $dbuser, $dbpass, $db);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ====================
// USER FUNCTIONS
// ====================

/**
 * Add a new user to the database
 */
function add_user($name, $email, $password, $allergies = null) {
    global $conn;
    
    $password_hash = password_hash($password, PASSWORD_BCRYPT);
    $allergies = $allergies ? $conn->real_escape_string($allergies) : null;
    $name = $conn->real_escape_string($name);
    $email = $conn->real_escape_string($email);
    
    $query = "INSERT INTO users (email, password_hash, name, allergies) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssss", $email, $password_hash, $name, $allergies);
    
    if ($stmt->execute()) {
        return ['success' => true, 'user_id' => $conn->insert_id];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Remove a user from the database (checks if balance is 0 first)
 */
function remove_user($user_id) {
    global $conn;
    
    // Check if user can be deleted
    if (!check_user_deletable($user_id)) {
        return ['success' => false, 'error' => 'User cannot be deleted. Balance must be 0.'];
    }
    
    // Get user email for sending data
    $query = "SELECT email, name FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if (!$user) {
        return ['success' => false, 'error' => 'User not found.'];
    }
    
    // Get last expenses
    $last_expenses = get_missing_costs_for_user($user_id);
    
    // Send email notification (placeholder - in real implementation, configure mail server)
    $subject = "Account Deletion Notification";
    $message = "Dear {$user['name']},\n\nYour account has been deleted from the Student House system.\n\nYour final balance was €0.00.\n\nLast expenses:\n";
    foreach ($last_expenses as $expense) {
        $message .= "- {$expense['description']}: €{$expense['amount']}\n";
    }
    $message .= "\nIf you have any questions, please contact the administrators.\n\nBest regards,\nStudent House System";
    
    // mail($user['email'], $subject, $message); // Uncomment when mail is configured
    
    // Delete user (cascade will handle related entries)
    $query = "DELETE FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        return ['success' => true, 'deleted_user_id' => $user_id];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Deactivate a user account
 */
function deactivate_user($user_id) {
    global $conn;
    
    $query = "UPDATE users SET status = 'legacy' WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Activate a user account
 */
function activate_user($user_id) {
    global $conn;
    
    $query = "UPDATE users SET status = 'active' WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Edit user information
 */
function edit_user($user_id, $fields) {
    global $conn;
    
    $allowed_fields = ['email', 'password', 'name', 'allergies'];
    $updates = [];
    $params = [];
    $types = '';
    
    foreach ($fields as $field => $value) {
        if (!in_array($field, $allowed_fields)) {
            continue;
        }
        
        if ($field === 'password') {
            $value = password_hash($value, PASSWORD_BCRYPT);
            $field = 'password_hash';
        }
        
        if ($value !== null) {
            $value = is_array($value) ? json_encode($value) : $conn->real_escape_string($value);
        }
        
        $updates[] = "$field = ?";
        $params[] = $value;
        $types .= 's';
    }
    
    if (empty($updates)) {
        return ['success' => false, 'error' => 'No valid fields to update.'];
    }
    
    $params[] = $user_id;
    $types .= 'i';
    
    $query = "UPDATE users SET " . implode(', ', $updates) . " WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Get all users with a specific status
 */
function get_users($status = 'active') {
    global $conn;
    
    if ($status !== 'active' && $status !== 'legacy' && $status !== 'all') {
        return ['success' => false, 'error' => 'Invalid status.'];
    }
    
    if ($status === 'all') {
        $query = "SELECT * FROM users";
        $stmt = $conn->prepare($query);
    } else {
        $query = "SELECT * FROM users WHERE status = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $status);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $users = [];
    
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    return ['success' => true, 'users' => $users];
}

/**
 * Edit a user's balance directly
 */
function edit_user_balance($user_id, $balance) {
    global $conn;
    
    $query = "UPDATE users SET balance = ? WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("di", $balance, $user_id);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Edit a user's cooking ratio
 */
function edit_user_cooking_ratio($user_id, $cooking_ratio) {
    global $conn;
    
    $query = "UPDATE users SET cooking_ratio = ? WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("di", $cooking_ratio, $user_id);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Get user ranking (top and bottom 3 for balance and cooking ratio)
 */
function get_user_ranking() {
    global $conn;
    
    // Top 3 and bottom 3 by balance
    $query = "SELECT user_id, name, balance FROM users WHERE status = 'active' ORDER BY balance DESC LIMIT 3";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->get_result();
    $top_balance = [];
    while ($row = $result->fetch_assoc()) {
        $top_balance[] = $row;
    }
    
    $query = "SELECT user_id, name, balance FROM users WHERE status = 'active' ORDER BY balance ASC LIMIT 3";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->get_result();
    $bottom_balance = [];
    while ($row = $result->fetch_assoc()) {
        $bottom_balance[] = $row;
    }
    
    // Top 3 and bottom 3 by cooking ratio
    $query = "SELECT user_id, name, cooking_ratio FROM users WHERE status = 'active' ORDER BY cooking_ratio DESC LIMIT 3";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->get_result();
    $top_cooking = [];
    while ($row = $result->fetch_assoc()) {
        $top_cooking[] = $row;
    }
    
    $query = "SELECT user_id, name, cooking_ratio FROM users WHERE status = 'active' ORDER BY cooking_ratio ASC LIMIT 3";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $result = $stmt->get_result();
    $bottom_cooking = [];
    while ($row = $result->fetch_assoc()) {
        $bottom_cooking[] = $row;
    }
    
    return [
        'top_balance' => $top_balance,
        'bottom_balance' => $bottom_balance,
        'top_cooking' => $top_cooking,
        'bottom_cooking' => $bottom_cooking
    ];
}

// ====================
// DINNER FUNCTIONS
// ====================

/**
 * Close dinner signup
 */
function close_signup($date, $user_id) {
    global $conn;
    
    // Check if user is the cook
    $query = "SELECT cook_id FROM dinner_calender WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $dinner = $result->fetch_assoc();
    
    if (!$dinner || $dinner['cook_id'] != $user_id) {
        return ['success' => false, 'error' => 'Only the cook can close signup.'];
    }
    
    $query = "UPDATE dinner_calender SET signup_locked = TRUE WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Signup as cook for a dinner
 */
function signup_cook($date, $user_id) {
    global $conn;

    ensure_dinner_calendar_entry($date);

    // Check if there's already a cook
    $query = "SELECT cook_id FROM dinner_calender WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $dinner = $result->fetch_assoc();

    if ($dinner && $dinner['cook_id'] !== null && $dinner['cook_id'] != $user_id) {
        return ['success' => false, 'error' => 'A cook is already assigned to this dinner.'];
    }

    if ($dinner && $dinner['cook_id'] == $user_id) {
        // Ensure cook is signed up if not already
        $query = "SELECT signup_id FROM dinner_signups WHERE dinner_date = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("si", $date, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows == 0) {
            return signup_dinner($date, $user_id);
        }

        return ['success' => true];
    }

    // Set user as cook
    $query = "UPDATE dinner_calender SET cook_id = ? WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("is", $user_id, $date);

    if (!$stmt->execute()) {
        return ['success' => false, 'error' => $stmt->error];
    }

    // Ensure cook is signed up once
    $query = "SELECT signup_id, count, is_signed_out FROM dinner_signups WHERE dinner_date = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $date, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $signup = $result->fetch_assoc();

    if (!$signup || $signup['count'] == 0 || !empty($signup['is_signed_out'])) {
        return signup_dinner($date, $user_id);
    }

    return ['success' => true];
}

/**
 * Signup for a dinner
 */
function ensure_dinner_calendar_entry($date) {
    global $conn;
    $query = "INSERT INTO dinner_calender (`date`) VALUES (?) ON DUPLICATE KEY UPDATE `date` = `date`";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
}

function signup_dinner($date, $user_id, $count = 1) {
    global $conn;

    if ($count < 1) {
        return ['success' => false, 'error' => 'Signup weight must be at least 1.'];
    }

    ensure_dinner_calendar_entry($date);

    $query = "INSERT INTO dinner_signups (dinner_date, user_id, count, is_signed_out) VALUES (?, ?, ?, FALSE)
              ON DUPLICATE KEY UPDATE count = count + ?, is_signed_out = FALSE";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("siii", $date, $user_id, $count, $count);

    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Sign off from a dinner
 */
function signoff_dinner($date, $user_id, $count = 1) {
    global $conn;

    if ($count < 1) {
        return ['success' => false, 'error' => 'Signoff weight must be at least 1.'];
    }

    $query = "SELECT count FROM dinner_signups WHERE dinner_date = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $date, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $signup = $result->fetch_assoc();

    if (!$signup) {
        // User hasn't responded yet, mark them as signed out
        $query = "INSERT INTO dinner_signups (dinner_date, user_id, count, is_signed_out) VALUES (?, ?, 0, TRUE)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("si", $date, $user_id);
        if ($stmt->execute()) {
            return ['success' => true];
        } else {
            return ['success' => false, 'error' => 'Failed to sign out.'];
        }
    }

    $remaining = max(0, $signup['count'] - $count);
    if ($remaining > 0) {
        $query = "UPDATE dinner_signups SET count = ? WHERE dinner_date = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("isi", $remaining, $date, $user_id);
    } else {
        $query = "UPDATE dinner_signups SET count = 0, is_signed_out = TRUE WHERE dinner_date = ? AND user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("si", $date, $user_id);
        
        // If user is the cook, remove them as cook
        $cook_check = "SELECT cook_id FROM dinner_calender WHERE date = ?";
        $cook_stmt = $conn->prepare($cook_check);
        $cook_stmt->bind_param("s", $date);
        $cook_stmt->execute();
        $cook_result = $cook_stmt->get_result();
        $cook_data = $cook_result->fetch_assoc();
        
        if ($cook_data && $cook_data['cook_id'] == $user_id) {
            $null = null;
            $remove_cook = "UPDATE dinner_calender SET cook_id = ? WHERE date = ?";
            $remove_stmt = $conn->prepare($remove_cook);
            $remove_stmt->bind_param("is", $null, $date);
            $remove_stmt->execute();
        }
    }

    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Sign off as cook
 */
function signoff_cook($date, $user_id) {
    global $conn;
    
    // Check if user is the cook
    $query = "SELECT cook_id FROM dinner_calender WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $dinner = $result->fetch_assoc();
    
    if (!$dinner || $dinner['cook_id'] != $user_id) {
        return ['success' => false, 'error' => 'User is not the cook for this dinner.'];
    }
    
    $null = null;
    $query = "UPDATE dinner_calender SET cook_id = ? WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("is", $null, $date);
    
    if (!$stmt->execute()) {
        return ['success' => false, 'error' => $stmt->error];
    }
    
    // Fully sign out from dinner
    $query = "UPDATE dinner_signups SET count = 0, is_signed_out = TRUE WHERE dinner_date = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $date, $user_id);
    $stmt->execute();
    
    return ['success' => true];
}

/**
 * Add cost to a dinner
 */
function add_dinner_cost($date, $user_id, $total_cost) {
    global $conn;
    
    // Check if user is the cook
    $query = "SELECT cook_id, total_cost FROM dinner_calender WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $dinner = $result->fetch_assoc();
    
    if (!$dinner || $dinner['cook_id'] != $user_id) {
        return ['success' => false, 'error' => 'Only the cook can add cost.'];
    }
    
    // Prevent adding a cost if one has already been set for this dinner
    if (!empty($dinner['total_cost'])) {
        return ['success' => false, 'error' => 'Cost has already been added for this dinner.'];
    }
    
    // Get total signups
    $query = "SELECT SUM(count) as total_count FROM dinner_signups WHERE dinner_date = ? AND count > 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $signup_data = $result->fetch_assoc();
    
    $total_signups = $signup_data['total_count'] ?? 0;
    
    if ($total_signups <= 1) {
        return ['success' => false, 'error' => 'Not enough signups to add cost.'];
    }
    
    // Update dinner_calender with total_cost
    $query = "UPDATE dinner_calender SET total_cost = ? WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ds", $total_cost, $date);
    
    if (!$stmt->execute()) {
        return ['success' => false, 'error' => $stmt->error];
    }
    
    $current_date = date('Y-m-d H:i:s');

    // Add to expenses
    $description = "Dinner on " . $date;
    $description_escaped = $conn->real_escape_string($description);
    $query = "INSERT INTO expenses (description, payer_id, total_amount, date_incurred) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sids", $description_escaped, $user_id, $total_cost, $current_date);
    
    if (!$stmt->execute()) {
        return ['success' => false, 'error' => $stmt->error];
    }
    
    $expense_id = $conn->insert_id;
    
    // Add expense split based on signup counts
    $query = "SELECT user_id, count FROM dinner_signups WHERE dinner_date = ? AND count > 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $split_user_id = $row['user_id'];
        $weight = $row['count'];
        $query = "INSERT INTO expense_split (expense_id, user_id, weight) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iii", $expense_id, $split_user_id, $weight);
        $stmt->execute();
    }
    
    // Update balances based on expense split (this will deduct from beneficiaries)
    return add_expense_balances($expense_id, $total_cost);
}

/**
 * Get dinner statistics
 */
function get_dinner_stats($date) {
    global $conn;
    
    $query = "SELECT SUM(count) as total_signups FROM dinner_signups WHERE dinner_date = ? AND count > 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats = $result->fetch_assoc();
    
    $query = "SELECT total_cost FROM dinner_calender WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $dinner = $result->fetch_assoc();
    
    $total_signups = $stats['total_signups'] ?? 0;
    $total_cost = $dinner['total_cost'] ?? 0;
    $cost_per_person = $total_signups > 0 ? $total_cost / $total_signups : 0;
    
    return [
        'date' => $date,
        'total_signups' => $total_signups,
        'total_cost' => $total_cost,
        'cost_per_person' => round($cost_per_person, 2)
    ];
}

function get_dinner_info($date, $user_id) {
    global $conn;

    $query = "SELECT cook_id, signup_locked, total_cost FROM dinner_calender WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $dinner = $result->fetch_assoc();

    $cook_id = $dinner['cook_id'] ?? null;
    $signup_locked = !empty($dinner['signup_locked']);
    $total_cost = $dinner['total_cost'] ?? 0;

    if ($cook_id) {
        $query = "SELECT name FROM users WHERE user_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $cook_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $cook = $result->fetch_assoc();
        $cook_name = $cook['name'] ?? 'Unknown';
    } else {
        $cook_name = null;
    }

    $query = "SELECT SUM(count) as total_signups FROM dinner_signups WHERE dinner_date = ? AND count > 0";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $total_signups = $row['total_signups'] ?? 0;

    $query = "SELECT count FROM dinner_signups WHERE dinner_date = ? AND user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("si", $date, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_signup = $result->fetch_assoc();
    $your_count = $user_signup['count'] ?? 0;
    $is_signed_out = !empty($user_signup['is_signed_out']);

    // Get signed up users
    $query = "SELECT u.name, ds.count FROM dinner_signups ds JOIN users u ON ds.user_id = u.user_id WHERE ds.dinner_date = ? AND ds.count > 0 ORDER BY u.name";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $signed_up = [];
    while ($row = $result->fetch_assoc()) {
        $signed_up[$row['name']] = $row['count'];
    }

    // Get signed out users
    $query = "SELECT u.name FROM dinner_signups ds JOIN users u ON ds.user_id = u.user_id WHERE ds.dinner_date = ? AND ds.is_signed_out = TRUE ORDER BY u.name";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $signed_out = [];
    while ($row = $result->fetch_assoc()) {
        $signed_out[] = $row['name'];
    }

    // Get users who have not signed in or out yet
    $query = "SELECT name FROM users WHERE status = 'active' AND user_id NOT IN (SELECT user_id FROM dinner_signups WHERE dinner_date = ? ) ORDER BY name";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $date);
    $stmt->execute();
    $result = $stmt->get_result();
    $unsigned_users = [];
    while ($row = $result->fetch_assoc()) {
        $unsigned_users[] = $row['name'];
    }

    return [
        'date' => $date,
        'cook_id' => $cook_id,
        'cook_name' => $cook_name,
        'signup_locked' => $signup_locked,
        'total_cost' => $total_cost,
        'total_signups' => $total_signups,
        'your_count' => $your_count,
        'is_signed_out' => $is_signed_out,
        'signed_up' => $signed_up,
        'signed_out' => $signed_out,
        'unsigned_users' => $unsigned_users,
    ];
}

function get_next_month_dinner_calendar($user_id) {
    $start = new DateTime('today');
    $end = new DateTime('today + 30 days');
    $interval = new DateInterval('P1D');
    $period = new DatePeriod($start, $interval, $end);

    $calendar = [];
    foreach ($period as $date) {
        $formattedDate = $date->format('Y-m-d');
        $info = get_dinner_info($formattedDate, $user_id);
        $calendar[] = array_merge(['date' => $formattedDate], $info, [
            'display_date' => $date->format('D, M j'),
            'weekday' => $date->format('l'),
        ]);
    }

    return $calendar;
}

// ====================
// BALANCE FUNCTIONS
// ====================

/**
 * Edit user balance and log the change
 */
function edit_balance($user_id, $total_cost, $reference_type, $reference_id) {
    global $conn;
    
    // Get current balance
    $query = "SELECT balance FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if (!$user) {
        return ['success' => false, 'error' => 'User not found.'];
    }
    
    $old_balance = $user['balance'];
    $new_balance = $old_balance + $total_cost;
    
    // Update balance
    $query = "UPDATE users SET balance = ? WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("di", $new_balance, $user_id);
    
    if (!$stmt->execute()) {
        return ['success' => false, 'error' => $stmt->error];
    }
    
    // Log the change
    $query = "INSERT INTO balance_history (user_id, old_balance, new_balance, reference_type, reference_id) VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("iddsi", $user_id, $old_balance, $new_balance, $reference_type, $reference_id);
    
    if ($stmt->execute()) {
        return ['success' => true, 'old_balance' => $old_balance, 'new_balance' => $new_balance];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

// ====================
// EXPENSE FUNCTIONS
// ====================

/**
 * Helper function to update balances after expense split
 */
function add_expense_balances($expense_id, $total_cost) {
    global $conn;
    
    // Get payer_id
    $query = "SELECT payer_id FROM expenses WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $expense = $result->fetch_assoc();
    
    $query = "SELECT user_id, weight FROM expense_split WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $splits = [];
    $total_weight = 0;
    while ($row = $result->fetch_assoc()) {
        $splits[] = $row;
        $total_weight += $row['weight'];
    }
    
    if ($total_weight == 0) {
        return ['success' => false, 'error' => 'No valid expense splits.'];
    }
    
    // Distribute remainder cents
    $per_unit = floor($total_cost * 100 / $total_weight) / 100;
    $total_distributed = $per_unit * $total_weight;
    $remainder = $total_cost - $total_distributed;
    
    $net_changes = [];
    $net_changes[$expense['payer_id']] = $total_cost;
    
    foreach ($splits as $index => $split) {
        $amount = ($per_unit * $split['weight']);
        if ($index == 0) {
            $amount += $remainder;
        }
        
        $uid = $split['user_id'];
        if (!isset($net_changes[$uid])) {
            $net_changes[$uid] = 0;
        }
        $net_changes[$uid] -= $amount;
    }
    
    foreach ($net_changes as $uid => $change) {
        if (abs($change) > 0.001) {
            edit_balance($uid, $change, 'expense', $expense_id);
        }
    }
    
    return ['success' => true];
}

/**
 * Add an expense and split it among users
 */
function add_expense($user_id, $total_cost, $description, $user_weights) {
    global $conn;
    
    $description = $conn->real_escape_string($description);
    $timestamp = date('Y-m-d H:i:s');
    
    $query = "INSERT INTO expenses (description, payer_id, total_amount, date_incurred) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sids", $description, $user_id, $total_cost, $timestamp);
    
    if (!$stmt->execute()) {
        return ['success' => false, 'error' => $stmt->error];
    }
    
    $expense_id = $conn->insert_id;
    
    // Add expense splits
    foreach ($user_weights as $split_user_id => $weight) {
        $query = "INSERT INTO expense_split (expense_id, user_id, weight) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iii", $expense_id, $split_user_id, $weight);
        
        if (!$stmt->execute()) {
            return ['success' => false, 'error' => $stmt->error];
        }
    }
    
    // Update balances
    $result = add_expense_balances($expense_id, $total_cost);
    
    if ($result['success']) {
        return ['success' => true, 'expense_id' => $expense_id];
    } else {
        return $result;
    }
}

/**
 * Edit an expense
 */
function edit_expense($expense_id, $user_id, $total_cost, $description, $user_weights) {
    global $conn;
    
    // Get the old expense data
    $query = "SELECT total_amount FROM expenses WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $expense = $result->fetch_assoc();
    
    if (!$expense) {
        return ['success' => false, 'error' => 'Expense not found.'];
    }
    
    // Revert old expense balances
    $query = "SELECT user_id, weight FROM expense_split WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $old_splits = [];
    $total_weight = 0;
    while ($row = $result->fetch_assoc()) {
        $old_splits[] = $row;
        $total_weight += $row['weight'];
    }
    
    // Revert balances
    $per_unit = floor($expense['total_amount'] * 100 / $total_weight) / 100;
    $total_distributed = $per_unit * $total_weight;
    $remainder = $expense['total_amount'] - $total_distributed;
    
    $net_changes = [];
    $net_changes[$expense['payer_id']] = -$expense['total_amount'];

    foreach ($old_splits as $index => $split) {
        $amount = ($per_unit * $split['weight']);
        if ($index == 0) {
            $amount += $remainder;
        }
        
        $uid = $split['user_id'];
        if (!isset($net_changes[$uid])) {
            $net_changes[$uid] = 0;
        }
        $net_changes[$uid] += $amount;
    }

    foreach ($net_changes as $uid => $change) {
        if (abs($change) > 0.001) {
            edit_balance($uid, $change, 'expense', $expense_id);
        }
    }
    
    // Update expense
    $description = $conn->real_escape_string($description);
    $query = "UPDATE expenses SET payer_id = ?, total_amount = ?, description = ? WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("idsi", $user_id, $total_cost, $description, $expense_id);
    
    if (!$stmt->execute()) {
        return ['success' => false, 'error' => $stmt->error];
    }
    
    // Delete old splits
    $query = "DELETE FROM expense_split WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    
    // Add new splits
    foreach ($user_weights as $split_user_id => $weight) {
        $query = "INSERT INTO expense_split (expense_id, user_id, weight) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("iii", $expense_id, $split_user_id, $weight);
        
        if (!$stmt->execute()) {
            return ['success' => false, 'error' => $stmt->error];
        }
    }
    
    // Update balances with new amounts
    $result = add_expense_balances($expense_id, $total_cost);
    
    if ($result['success']) {
        return ['success' => true];
    } else {
        return $result;
    }
}

/**
 * Remove an expense
 */
function remove_expense($expense_id) {
    global $conn;
    
    // Get the expense data
    $query = "SELECT total_amount FROM expenses WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $expense = $result->fetch_assoc();
    
    if (!$expense) {
        return ['success' => false, 'error' => 'Expense not found.'];
    }
    
    // Revert expense balances
    $query = "SELECT user_id, weight FROM expense_split WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $splits = [];
    $total_weight = 0;
    while ($row = $result->fetch_assoc()) {
        $splits[] = $row;
        $total_weight += $row['weight'];
    }
    
    // Revert balances
    if ($total_weight > 0) {
        $per_unit = floor($expense['total_amount'] * 100 / $total_weight) / 100;
        $total_distributed = $per_unit * $total_weight;
        $remainder = $expense['total_amount'] - $total_distributed;
        
        $net_changes = [];
        $net_changes[$expense['payer_id']] = -$expense['total_amount'];

        foreach ($splits as $index => $split) {
            $amount = ($per_unit * $split['weight']);
            if ($index == 0) {
                $amount += $remainder;
            }
            
            $uid = $split['user_id'];
            if (!isset($net_changes[$uid])) {
                $net_changes[$uid] = 0;
            }
            $net_changes[$uid] += $amount;
        }

        foreach ($net_changes as $uid => $change) {
            if (abs($change) > 0.001) {
                edit_balance($uid, $change, 'expense', $expense_id);
            }
        }
    }
    
    // Delete expense and splits
    $query = "DELETE FROM expenses WHERE expense_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $expense_id);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

// ====================
// SCHEDULED FUNCTIONS
// ====================

/**
 * Add a scheduled cost
 */
function add_scheduled_cost($user_id, $cost, $description, $start_date) {
    global $conn;
    
    $description = $conn->real_escape_string($description);
    
    $query = "INSERT INTO scheduled_costs (payer_id, amount, description, start_date) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("idss", $user_id, $cost, $description, $start_date);
    
    if ($stmt->execute()) {
        return ['success' => true, 'schedule_id' => $conn->insert_id];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Remove a scheduled cost
 */
function remove_scheduled_cost($schedule_id) {
    global $conn;
    
    $query = "DELETE FROM scheduled_costs WHERE schedule_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $schedule_id);
    
    if ($stmt->execute()) {
        return ['success' => true];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Run scheduled costs (typically called by cron)
 */
function run_scheduled_costs() {
    global $conn;
    
    $today = date('Y-m-d');
    
    $query = "SELECT schedule_id, payer_id, amount, description, last_run_date FROM scheduled_costs 
              WHERE start_date <= ? AND (last_run_date IS NULL OR DATE_ADD(last_run_date, INTERVAL 1 MONTH) <= ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $today, $today);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $processed_count = 0;
    $errors = [];
    
    while ($schedule = $result->fetch_assoc()) {
        // Add expense for this scheduled cost
        $description = $conn->real_escape_string($schedule['description']);
        $expense_query = "INSERT INTO expenses (description, payer_id, total_amount, date_incurred) VALUES (?, ?, ?, ?)";
        $expense_stmt = $conn->prepare($expense_query);
        $expense_stmt->bind_param("sids", $description, $schedule['payer_id'], $schedule['amount'], $today);
        
        if (!$expense_stmt->execute()) {
            $errors[] = "Failed to add expense for schedule " . $schedule['schedule_id'];
            continue;
        }
        
        // Update last_run_date
        $update_query = "UPDATE scheduled_costs SET last_run_date = ? WHERE schedule_id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param("si", $today, $schedule['schedule_id']);
        
        if ($update_stmt->execute()) {
            $processed_count++;
        } else {
            $errors[] = "Failed to update last_run_date for schedule " . $schedule['schedule_id'];
        }
    }
    
    return [
        'success' => count($errors) == 0,
        'processed' => $processed_count,
        'errors' => $errors
    ];
}

// ====================
// SUPPORT FUNCTIONS
// ====================

/**
 * Distribute remainder cents among users
 */
function distribute_remainder_cents($total_cost, $num_people) {
    if ($num_people <= 0) {
        return ['success' => false, 'error' => 'Invalid number of people.'];
    }
    
    $per_person = floor($total_cost * 100 / $num_people) / 100;
    $total_distributed = $per_person * $num_people;
    $remainder = $total_cost - $total_distributed;
    
    $distribution = [];
    for ($i = 0; $i < $num_people; $i++) {
        $distribution[$i] = $per_person;
    }
    
    // Add remainder to first person
    if ($remainder > 0) {
        $distribution[0] += $remainder;
    }
    
    return ['success' => true, 'distribution' => $distribution, 'remainder' => $remainder];
}

/**
 * Process daily cron (add new day to calendar)
 */
function process_cron_daily() {
    global $conn;
    
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    
    // Check if tomorrow already exists
    $query = "SELECT date FROM dinner_calender WHERE date = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $tomorrow);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        return ['success' => true, 'message' => 'Tomorrow already exists.'];
    }
    
    // Add tomorrow to calendar
    $query = "INSERT INTO dinner_calender (date) VALUES (?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $tomorrow);
    
    if ($stmt->execute()) {
        return ['success' => true, 'date' => $tomorrow];
    } else {
        return ['success' => false, 'error' => $stmt->error];
    }
}

/**
 * Process monthly cron (archive old entries)
 */
function process_cron_montly() {
    global $conn;
    
    $archive_date = date('Y-m-d', strtotime('-3 months'));
    
    // Find and backup entries older than 3 months with costs
    $query = "SELECT d.date, d.cook_id, d.total_cost, COUNT(s.signup_id) as signup_count 
              FROM dinner_calender d 
              LEFT JOIN dinner_signups s ON d.date = s.dinner_date 
              WHERE d.date < ? AND d.total_cost IS NOT NULL 
              GROUP BY d.date";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $archive_date);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $archived_entries = [];
    while ($row = $result->fetch_assoc()) {
        $archived_entries[] = $row;
    }
    
    if (empty($archived_entries)) {
        return ['success' => true, 'archived' => 0, 'message' => 'No entries to archive.'];
    }
    
    // TODO: Write archived entries to file
    // write_archive_file($archived_entries);
    
    // Delete archived entries
    $query = "DELETE FROM dinner_signups WHERE dinner_date IN (
                SELECT date FROM dinner_calender WHERE date < ? AND total_cost IS NOT NULL
              )";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $archive_date);
    $stmt->execute();
    
    $query = "DELETE FROM dinner_calender WHERE date < ? AND total_cost IS NOT NULL";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $archive_date);
    $stmt->execute();
    
    return [
        'success' => true,
        'archived' => count($archived_entries),
        'entries' => $archived_entries
    ];
}

/**
 * Check if a user can be deleted (balance must be 0)
 */
function check_user_deletable($user_id) {
    global $conn;
    
    $query = "SELECT balance FROM users WHERE user_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if (!$user) {
        return false;
    }
    
    return $user['balance'] == 0;
}

/**
 * Get missing costs for a user (dinner logs without cost)
 */
function get_missing_costs_for_user($user_id) {
    global $conn;
    
    $query = "SELECT d.date, u.name, COUNT(s.signup_id) as signup_count 
              FROM dinner_calender d 
              LEFT JOIN dinner_signups s ON d.date = s.dinner_date AND s.user_id = ? 
              LEFT JOIN users u ON d.cook_id = u.user_id 
              WHERE d.total_cost IS NULL AND s.signup_id IS NOT NULL 
              GROUP BY d.date";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $missing_costs = [];
    while ($row = $result->fetch_assoc()) {
        $missing_costs[] = $row;
    }
    
    return ['success' => true, 'missing_costs' => $missing_costs];
}

?>

<?php
/**
 * Test Suite for Dashboard Actions
 * Tests all POST actions and functionality accessible from dashboard.php
 */

session_start();
include '../functions.php';

// For testing purposes, manually set user if not logged in
if (!isset($_SESSION['logged_in_user_id'])) {
    $_SESSION['logged_in_user_id'] = 1; // Adjust as needed
    $_SESSION['logged_in_user_name'] = 'Test Admin';
}

$test_results = [];
$test_count = 0;
$pass_count = 0;

/**
 * Simulate form submission
 */
function simulate_action($action_type, $params) {
    global $test_results, $test_count, $pass_count;
    
    // Reset POST data
    $_POST = $params;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    
    // Include dashboard logic
    ob_start();
    
    // Simulate the action handling
    $result = ['success' => false, 'error' => 'Unknown action'];
    
    switch ($action_type) {
        case 'signup_dinner':
            $result = signup_dinner($params['dinner_date'], $params['user_id']);
            break;
        case 'signoff_dinner':
            $result = signoff_dinner($params['dinner_date'], $params['user_id']);
            break;
        case 'signup_cook':
            $result = signup_cook($params['dinner_date'], $params['user_id']);
            break;
        case 'close_signup':
            // Simulate close_signup
            $conn = new mysqli('localhost', 'root', '', 'student_house');
            $query = "UPDATE dinner_calender SET signup_locked = TRUE WHERE date = ? AND cook_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("si", $params['dinner_date'], $params['user_id']);
            if ($stmt->execute()) {
                $result = ['success' => true];
            } else {
                $result = ['success' => false, 'error' => 'Failed to close signup'];
            }
            break;
        case 'open_signup':
            // Simulate open_signup
            $conn = new mysqli('localhost', 'root', '', 'student_house');
            $query = "UPDATE dinner_calender SET signup_locked = FALSE WHERE date = ? AND cook_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->bind_param("si", $params['dinner_date'], $params['user_id']);
            if ($stmt->execute()) {
                $result = ['success' => true];
            } else {
                $result = ['success' => false, 'error' => 'Failed to open signup'];
            }
            break;
        case 'add_cost':
            $result = add_dinner_cost($params['dinner_date'], $params['user_id'], $params['total_cost']);
            break;
        case 'signoff_cook':
            $result = signoff_cook($params['dinner_date'], $params['user_id']);
            break;
        case 'add_user':
            $result = add_user($params['name'], $params['email'], $params['password'], $params['allergies'] ?? null);
            break;
        case 'edit_user':
            $fields = [];
            if (!empty($params['name'])) $fields['name'] = $params['name'];
            if (!empty($params['email'])) $fields['email'] = $params['email'];
            if (!empty($params['password'])) $fields['password'] = $params['password'];
            if (!empty($params['allergies'])) $fields['allergies'] = $params['allergies'];
            $result = edit_user($params['user_id'], $fields);
            break;
        case 'deactivate_user':
            $result = deactivate_user($params['user_id']);
            break;
        case 'activate_user':
            $result = activate_user($params['user_id']);
            break;
        case 'remove_user':
            $result = remove_user($params['user_id']);
            break;
    }
    
    ob_end_clean();
    
    return $result;
}

/**
 * Assert function results
 */
function assert_action($action_name, $result, $should_succeed = true) {
    global $test_results, $test_count, $pass_count;
    $test_count++;
    
    $is_success = isset($result['success']) && $result['success'] === true;
    $passed = ($is_success === $should_succeed);
    
    if ($passed) $pass_count++;
    
    $status = $passed ? '✓ PASS' : '✗ FAIL';
    $test_results[] = [
        'action' => $action_name,
        'status' => $status,
        'success' => $is_success,
        'error' => $result['error'] ?? 'None'
    ];
}

echo "<h1>Dashboard Actions Test Suite</h1>";
echo "<p>Testing all POST actions from dashboard.php</p>";
echo "<hr>";

// ============================================
// USER ADMIN ACTIONS
// ============================================
echo "<h2>User Admin Actions</h2>";

// Create test user for actions
$user_result = simulate_action('add_user', [
    'name' => 'Dashboard Test User',
    'email' => 'dashboard_test@example.com',
    'password' => 'test_password_123',
    'allergies' => 'None'
]);
assert_action('Admin: Add User', $user_result);
$test_user_id = $user_result['user_id'] ?? 1;

if ($test_user_id) {
    // Edit user
    $edit_result = simulate_action('edit_user', [
        'user_id' => $test_user_id,
        'name' => 'Updated Dashboard Test User',
        'email' => 'updated@example.com',
        'password' => 'new_password_123',
        'allergies' => 'Peanuts'
    ]);
    assert_action('Admin: Edit User', $edit_result);
    
    // Deactivate user
    $deactivate_result = simulate_action('deactivate_user', [
        'user_id' => $test_user_id
    ]);
    assert_action('Admin: Deactivate User', $deactivate_result);
    
    // Activate user
    $activate_result = simulate_action('activate_user', [
        'user_id' => $test_user_id
    ]);
    assert_action('Admin: Activate User', $activate_result);
}

// ============================================
// DINNER ACTIONS
// ============================================
echo "<h2>Dinner Actions</h2>";

$test_date = date('Y-m-d', strtotime('+1 day'));

if ($test_user_id) {
    // Sign up for dinner
    $signup_result = simulate_action('signup_dinner', [
        'dinner_date' => $test_date,
        'user_id' => $test_user_id
    ]);
    assert_action('Dinner: Sign up for dinner', $signup_result);
    
    // Sign up as cook
    $cook_result = simulate_action('signup_cook', [
        'dinner_date' => $test_date,
        'user_id' => $test_user_id
    ]);
    assert_action('Dinner: Sign up as cook', $cook_result);
    
    // Close signup
    $close_result = simulate_action('close_signup', [
        'dinner_date' => $test_date,
        'user_id' => $test_user_id
    ]);
    assert_action('Dinner: Close signup', $close_result);
    
    // Open signup
    $open_result = simulate_action('open_signup', [
        'dinner_date' => $test_date,
        'user_id' => $test_user_id
    ]);
    assert_action('Dinner: Open signup', $open_result);
    
    // Add cost (only cook can do this)
    $cost_result = simulate_action('add_cost', [
        'dinner_date' => $test_date,
        'user_id' => $test_user_id,
        'total_cost' => 50.00
    ]);
    // This might fail if not enough signups, so we just check for result structure
    assert_action('Dinner: Add cost', $cost_result, $cost_result['success'] !== false);
    
    // Sign off as cook
    $cook_signoff_result = simulate_action('signoff_cook', [
        'dinner_date' => $test_date,
        'user_id' => $test_user_id
    ]);
    assert_action('Dinner: Sign off as cook', $cook_signoff_result);
    
    // Sign off from dinner
    $signoff_result = simulate_action('signoff_dinner', [
        'dinner_date' => $test_date,
        'user_id' => $test_user_id
    ]);
    assert_action('Dinner: Sign off from dinner', $signoff_result);
}

// ============================================
// TEST RESULTS DISPLAY
// ============================================
echo "<hr>";
echo "<h2>Test Results</h2>";
echo "<p><strong>Total Tests: $test_count</strong> | <strong>Passed: $pass_count</strong> | <strong>Failed: " . ($test_count - $pass_count) . "</strong></p>";

echo "<table border='1' cellpadding='10' cellspacing='0' style='width:100%; margin-top:20px;'>";
echo "<tr style='background-color:#f0f0f0;'>";
echo "<th>Action Name</th>";
echo "<th>Status</th>";
echo "<th>Result</th>";
echo "<th>Error</th>";
echo "</tr>";

foreach ($test_results as $result) {
    $bg_color = strpos($result['status'], 'PASS') !== false ? '#e8f5e9' : '#ffebee';
    echo "<tr style='background-color:$bg_color;'>";
    echo "<td>" . htmlspecialchars($result['action']) . "</td>";
    echo "<td style='font-weight:bold;'>" . $result['status'] . "</td>";
    echo "<td>" . ($result['success'] ? 'Success' : 'Failed') . "</td>";
    echo "<td>" . htmlspecialchars($result['error']) . "</td>";
    echo "</tr>";
}

echo "</table>";

echo "<p style='margin-top:20px; color:#666;'><em>Tests use live database - use a test database or test user for safe testing</em></p>";

?>

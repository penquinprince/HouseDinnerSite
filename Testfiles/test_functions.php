<?php
/**
 * Test Suite for functions.php
 * Tests all major functions in the student house application
 */

session_start();
include '../functions.php';

$test_results = [];
$test_count = 0;
$pass_count = 0;

/**
 * Helper function to run a test
 */
function run_test($test_name, $condition, $expected = true) {
    global $test_results, $test_count, $pass_count;
    $test_count++;
    
    $passed = ($condition === $expected);
    if ($passed) $pass_count++;
    
    $status = $passed ? '✓ PASS' : '✗ FAIL';
    $test_results[] = [
        'name' => $test_name,
        'status' => $status,
        'result' => $condition,
        'expected' => $expected
    ];
}

/**
 * Helper function to test results
 */
function assert_result($name, $result, $expected_success = true) {
    global $test_results, $test_count, $pass_count;
    $test_count++;
    
    if (is_array($result)) {
        $passed = ($result['success'] === $expected_success);
        if ($passed) $pass_count++;
        
        $status = $passed ? '✓ PASS' : '✗ FAIL';
        $test_results[] = [
            'name' => $name,
            'status' => $status,
            'success' => $result['success'] ?? false,
            'error' => $result['error'] ?? ''
        ];
        return $passed;
    }
    return false;
}

echo "<h1>Functions.php Test Suite</h1>";
echo "<p>Testing all functions from functions.php</p>";
echo "<hr>";

// ============================================
// USER FUNCTIONS TESTS
// ============================================
echo "<h2>User Functions</h2>";

// Test: add_user
$user_result = add_user('Test User', 'test@example.com', 'password123', 'None');
assert_result('add_user - Create new user', $user_result);
$test_user_id = $user_result['user_id'] ?? null;

if ($test_user_id) {
    // Test: get_users
    $users = get_users('active');
    run_test('get_users - Returns array', is_array($users['users']), true);
    run_test('get_users - Contains success key', isset($users['success']), true);
    
    // Test: edit_user
    $edit_result = edit_user($test_user_id, ['name' => 'Updated Test User']);
    assert_result('edit_user - Update user name', $edit_result);
    
    // Test: edit_user_balance
    $balance_result = edit_user_balance($test_user_id, 50.00);
    assert_result('edit_user_balance - Set balance', $balance_result);
    
    // Test: edit_user_cooking_ratio
    $ratio_result = edit_user_cooking_ratio($test_user_id, 1.5);
    assert_result('edit_user_cooking_ratio - Set ratio', $ratio_result);
    
    // Test: deactivate_user
    $deactivate_result = deactivate_user($test_user_id);
    assert_result('deactivate_user - Deactivate user', $deactivate_result);
    
    // Test: activate_user
    $activate_result = activate_user($test_user_id);
    assert_result('activate_user - Activate user', $activate_result);
}

// ============================================
// DINNER FUNCTIONS TESTS
// ============================================
echo "<h2>Dinner Functions</h2>";

if ($test_user_id) {
    $test_date = date('Y-m-d', strtotime('+1 day'));
    
    // Test: signup_dinner
    $signup_result = signup_dinner($test_date, $test_user_id, 1);
    assert_result('signup_dinner - Sign up for dinner', $signup_result);
    
    // Test: signup_cook
    $cook_result = signup_cook($test_date, $test_user_id);
    assert_result('signup_cook - Sign up as cook', $cook_result);
    
    // Test: get_dinner_info
    $dinner_info = get_dinner_info($test_date, $test_user_id);
    run_test('get_dinner_info - Returns cook name', isset($dinner_info['cook_name']), true);
    run_test('get_dinner_info - Returns total signups', isset($dinner_info['total_signups']), true);
    run_test('get_dinner_info - Cook is test user', $dinner_info['cook_name'] === 'Updated Test User', true);
    
    // Test: close_signup
    $close_result = close_signup($test_date, $test_user_id);
    assert_result('close_signup - Lock dinner signup', $close_result);
    
    // Test: signoff_dinner with signed out user still signed up
    $signoff_result = signoff_dinner($test_date, $test_user_id, 1);
    assert_result('signoff_dinner - Sign off from dinner', $signoff_result);
    
    // Test: signoff_cook
    $cook_signoff_result = signoff_cook($test_date, $test_user_id);
    assert_result('signoff_cook - Sign off as cook', $cook_signoff_result);
    
    // Test: get_next_month_dinner_calendar
    $calendar = get_next_month_dinner_calendar($test_user_id);
    run_test('get_next_month_dinner_calendar - Returns array', is_array($calendar), true);
    run_test('get_next_month_dinner_calendar - Has entries', count($calendar) > 0, true);
}

// ============================================
// USER RANKING TESTS
// ============================================
echo "<h2>User Ranking Functions</h2>";

$ranking = get_user_ranking();
run_test('get_user_ranking - Returns array', is_array($ranking), true);
run_test('get_user_ranking - Has top_balance', isset($ranking['top_balance']), true);
run_test('get_user_ranking - Has bottom_balance', isset($ranking['bottom_balance']), true);
run_test('get_user_ranking - Has top_cooking', isset($ranking['top_cooking']), true);
run_test('get_user_ranking - Has bottom_cooking', isset($ranking['bottom_cooking']), true);

// ============================================
// TEST RESULTS DISPLAY
// ============================================
echo "<hr>";
echo "<h2>Test Results</h2>";
echo "<p><strong>Total Tests: $test_count</strong> | <strong>Passed: $pass_count</strong> | <strong>Failed: " . ($test_count - $pass_count) . "</strong></p>";

echo "<table border='1' cellpadding='10' cellspacing='0' style='width:100%; margin-top:20px;'>";
echo "<tr style='background-color:#f0f0f0;'>";
echo "<th>Test Name</th>";
echo "<th>Status</th>";
echo "<th>Details</th>";
echo "</tr>";

foreach ($test_results as $result) {
    $bg_color = strpos($result['status'], 'PASS') !== false ? '#e8f5e9' : '#ffebee';
    echo "<tr style='background-color:$bg_color;'>";
    echo "<td>" . htmlspecialchars($result['name']) . "</td>";
    echo "<td style='font-weight:bold;'>" . $result['status'] . "</td>";
    echo "<td>";
    if (isset($result['success'])) {
        echo "Success: " . ($result['success'] ? 'Yes' : 'No');
        if (isset($result['error']) && !empty($result['error'])) {
            echo "<br>Error: " . htmlspecialchars($result['error']);
        }
    } else if (isset($result['result'])) {
        echo "Got: " . ($result['result'] ? 'true' : 'false') . " | Expected: " . ($result['expected'] ? 'true' : 'false');
    }
    echo "</td>";
    echo "</tr>";
}

echo "</table>";

// Cleanup
if ($test_user_id) {
    // Only delete if balance is 0
    if ($pass_count > 5) {
        echo "<p style='margin-top:20px; color:#666;'><em>Test user created (ID: $test_user_id) - delete manually if needed</em></p>";
    }
}

?>

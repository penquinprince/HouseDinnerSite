<?php
// Database connection
$conn = new mysqli('localhost', 'root', '', 'student_house');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Define dummy users - name and password are the same
$users = [
    [
        'name' => 'Alice',
        'email' => 'alice@studenthouse.com',
        'password' => 'Alice',
        'allergies' => 'Peanuts'
    ],
    [
        'name' => 'Bob',
        'email' => 'bob@studenthouse.com',
        'password' => 'Bob',
        'allergies' => null
    ],
    [
        'name' => 'Charlie',
        'email' => 'charlie@studenthouse.com',
        'password' => 'Charlie',
        'allergies' => 'Dairy'
    ],
    [
        'name' => 'Diana',
        'email' => 'diana@studenthouse.com',
        'password' => 'Diana',
        'allergies' => null
    ],
    [
        'name' => 'Eva',
        'email' => 'eva@studenthouse.com',
        'password' => 'Eva',
        'allergies' => 'Gluten'
    ],
    [
        'name' => 'Frank',
        'email' => 'frank@studenthouse.com',
        'password' => 'Frank',
        'allergies' => null
    ],
    [
        'name' => 'Grace',
        'email' => 'grace@studenthouse.com',
        'password' => 'Grace',
        'allergies' => 'Shellfish'
    ],
    [
        'name' => 'Henry',
        'email' => 'henry@studenthouse.com',
        'password' => 'Henry',
        'allergies' => null
    ]
];

// Insert users into database
foreach ($users as $user) {
    $password_hash = password_hash($user['password'], PASSWORD_BCRYPT);
    $allergies = $user['allergies'] ? $conn->real_escape_string($user['allergies']) : null;
    $name = $conn->real_escape_string($user['name']);
    $email = $conn->real_escape_string($user['email']);
    
    $query = "INSERT INTO users (email, password_hash, name, allergies) 
              VALUES (?, ?, ?, ?) 
              ON DUPLICATE KEY UPDATE password_hash = ?, allergies = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ssssss", $email, $password_hash, $name, $allergies, $password_hash, $allergies);
    
    if ($stmt->execute()) {
        echo "✓ User '{$user['name']}' created/updated successfully<br>";
    } else {
        echo "✗ Error creating user '{$user['name']}': " . $stmt->error . "<br>";
    }
}

$conn->close();
echo "<hr>";
echo "<p><strong>Seeding complete!</strong></p>";
echo "<p>You can now log in with any of these users:</p>";
echo "<ul>";
foreach ($users as $user) {
    echo "<li><strong>Email:</strong> {$user['email']} | <strong>Password:</strong> {$user['password']}</li>";
}
echo "</ul>";
echo "<p><a href='../login.php'>Go to Login</a></p>";
?>

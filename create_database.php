CREATE DATABASE IF NOT EXISTS student_house;
USE student_house;

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    name VARCHAR(100) NOT NULL,
    balance DECIMAL(10, 2) DEFAULT 0.00,
    status ENUM('active', 'legacy') DEFAULT 'active',
    cooking_ratio DECIMAL(5, 2) DEFAULT 0.00,
    allergies TEXT
);

CREATE TABLE dinner_calender (
    date DATE PRIMARY KEY,
    cook_id INT,
    total_cost DECIMAL(10, 2) DEFAULT NULL,
    signup_locked BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (cook_id) REFERENCES users(user_id)
);

CREATE TABLE dinner_signups (
    signup_id INT AUTO_INCREMENT PRIMARY KEY,
    dinner_date DATE NOT NULL,
    user_id INT NOT NULL,
    count INT DEFAULT 1, -- This handles "Lisa 2" (Lisa + 1 guest)
    is_signed_out BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (dinner_date) REFERENCES dinner_calender(date) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_per_day (dinner_date, user_id) -- Prevents duplicate rows for the same person
);

CREATE TABLE balance_history (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    old_balance DECIMAL(10, 2),
    new_balance DECIMAL(10, 2),
    reference_type ENUM('expense', 'dinner', 'monthly_schedule'),
    reference_id INT,
    change_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE scheduled_costs (
    schedule_id INT AUTO_INCREMENT PRIMARY KEY,
    payer_id INT,
    amount DECIMAL(10, 2) NOT NULL,
    description VARCHAR(255),
    start_date DATE NOT NULL,
    last_run_date DATE DEFAULT NULL,
    FOREIGN KEY (payer_id) REFERENCES users(user_id)
);

CREATE TABLE expenses (
    expense_id INT AUTO_INCREMENT PRIMARY KEY,
    description VARCHAR(255) NOT NULL,
    payer_id INT,
    total_amount DECIMAL(10, 2) NOT NULL,
    date_incurred TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (payer_id) REFERENCES users(user_id)
);

CREATE TABLE expense_split (
    split_id INT AUTO_INCREMENT PRIMARY KEY,
    expense_id INT,
    user_id INT,
    weight INT DEFAULT 1, -- "Lisa counts 2 times" = weight 2
    FOREIGN KEY (expense_id) REFERENCES expenses(expense_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

<?php
session_start();
require_once "config.php";

// Define current state variables
$current_view = isset($_GET['view']) ? $_GET['view'] : 'dashboard'; // Default to dashboard if logged in
$message = "";
$user_id = $_SESSION['user_id'] ?? null; // Get user ID from session

// Redirect unauthorized users
if (!$user_id && !in_array($current_view, ['login', 'register'])) {
    $current_view = 'login';
}

// --- LOGIC: USER AUTHENTICATION ---

// A. Registration Logic
if ($current_view == 'register' && $_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reg_username'])) {
    $username = trim($_POST['reg_username']);
    $email = trim($_POST['reg_email']);
    $password = $_POST['reg_password'];
    
    // Hash password before storing it!
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    $sql = "INSERT INTO users (username, email, password) VALUES (?, ?, ?)";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("sss", $username, $email, $hashed_password);
        if ($stmt->execute()) {
            $message = "Registration successful! Please log in.";
            $current_view = 'login';
        } else {
            $message = "Error: Username or Email already exists.";
        }
        $stmt->close();
    }
}

// B. Login Logic
if ($current_view == 'login' && $_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['login_username'])) {
    $username = trim($_POST['login_username']);
    $password = $_POST['login_password'];

    $sql = "SELECT id, password FROM users WHERE username = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            // Verify stored hash against the submitted password
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $user_id = $user['id'];
                $message = "Welcome back, " . $username . "!";
                $current_view = 'dashboard';
            } else {
                $message = "Invalid username or password.";
            }
        } else {
            $message = "Invalid username or password.";
        }
        $stmt->close();
    }
}

// C. Logout Logic
if ($current_view == 'logout') {
    session_unset();
    session_destroy();
    $user_id = null;
    $current_view = 'login';
    $message = "You have been logged out.";
}


// --- LOGIC: CRUD (Protected by $user_id) ---

$log_date = date('Y-m-d');
$edit_log = null;

if ($user_id) {
    // 1. C/U - CREATE & UPDATE (Handle Form Submission)
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['log_date']) && !isset($_POST['login_username']) && !isset($_POST['reg_username'])) {
        $log_date = $_POST['log_date'];
        $mood = (int)$_POST['mood_level'];
        $stress = (int)$_POST['stress_level'];
        $sleep = (float)$_POST['sleep_hours'];
        $notes = trim($_POST['notes']);
        $log_id = isset($_POST['log_id']) ? $_POST['log_id'] : null;

        if ($log_id) {
            // UPDATE operation
            $sql = "UPDATE mood_logs SET mood_level=?, stress_level=?, sleep_hours=?, notes=? WHERE id=? AND user_id=?";
            if ($stmt = $conn->prepare($sql)) {
                $stmt->bind_param("iidsii", $mood, $stress, $sleep, $notes, $log_id, $user_id);
                if ($stmt->execute()) {
                    $message = "Log updated successfully for " . $log_date . ".";
                } else {
                    $message = "Error updating log: " . $stmt->error;
                }
                $stmt->close();
            }
        } else {
            // CREATE operation
            $sql = "INSERT INTO mood_logs (user_id, log_date, mood_level, stress_level, sleep_hours, notes) VALUES (?, ?, ?, ?, ?, ?)";
            if ($stmt = $conn->prepare($sql)) {
                $stmt->bind_param("isiids", $user_id, $log_date, $mood, $stress, $sleep, $notes);
                if ($stmt->execute()) {
                    $message = "Daily log saved successfully for " . $log_date . ".";
                } else {
                    $message = "Error saving log: You already have an entry for this date.";
                }
                $stmt->close();
            }
        }
    }

    // 2. R - READ (Prepare for Update - Edit mode)
    if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
        $edit_id = $_GET['id'];
        $sql = "SELECT * FROM mood_logs WHERE id = ? AND user_id = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("ii", $edit_id, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $edit_log = $result->fetch_assoc();
            $stmt->close();
            if ($edit_log) $log_date = $edit_log['log_date'];
        }
    }

    // 3. D - DELETE
    if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
        $delete_id = $_GET['id'];
        $sql = "DELETE FROM mood_logs WHERE id = ? AND user_id = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("ii", $delete_id, $user_id);
            if ($stmt->execute()) {
                $message = "Log entry deleted successfully.";
            } else {
                $message = "Error deleting log.";
            }
            $stmt->close();
        }
    }
}


// --- DASHBOARD DATA (R - READ for Summary/Charts) ---
$logs = [];
$avg_mood = 0;
$avg_stress = 0;
$total_entries = 0;

if ($user_id) {
    $sql_data = "SELECT * FROM mood_logs WHERE user_id = ? ORDER BY log_date DESC LIMIT 30";
    if ($stmt_data = $conn->prepare($sql_data)) {
        $stmt_data->bind_param("i", $user_id);
        $stmt_data->execute();
        $result_data = $stmt_data->get_result();

        while($row = $result_data->fetch_assoc()) {
            $logs[] = $row;
        }
        $stmt_data->close();
    }
    
    $total_entries = count($logs);
    if ($total_entries > 0) {
        $total_mood = array_sum(array_column($logs, 'mood_level'));
        $total_stress = array_sum(array_column($logs, 'stress_level'));
        $avg_mood = round($total_mood / $total_entries, 2);
        $avg_stress = round($total_stress / $total_entries, 2);
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Daily Mental Health Tracker</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        /* CSS for the status bars */
        .status-bar-container { width: 100%; background-color: #f1f1f1; border-radius: 5px; margin: 5px 0; }
        .status-bar-mood { height: 20px; text-align: right; line-height: 20px; color: white; background-color: #4CAF50; border-radius: 5px; transition: width 1s; }
        .status-bar-stress { height: 20px; text-align: right; line-height: 20px; color: white; background-color: #f44336; border-radius: 5px; transition: width 1s; }
        .split-content { display: flex; gap: 30px; }
        .column-left, .column-right { flex: 1; padding: 15px; border: 1px solid #eee; border-radius: 8px; background-color: #fcfcfc; }
        .auth-form { max-width: 400px; margin: 50px auto; padding: 20px; border: 1px solid #ccc; border-radius: 5px; background: #fff; }
        .auth-form input[type="text"], .auth-form input[type="password"], .auth-form input[type="email"] { width: 100%; padding: 10px; margin-bottom: 15px; box-sizing: border-box; }
        .auth-form input[type="submit"] { width: 100%; background-color: #007bff; color: white; padding: 10px; border: none; cursor: pointer; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧘 Daily Mental Health Tracker</h1>
        
        <?php if ($message): ?>
            <div class="message"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if (!$user_id): // GUEST VIEW: Login/Registration ?>
            <?php if ($current_view == 'register'): ?>
                <div class="auth-form">
                    <h2>Register Account</h2>
                    <form action="index.php?view=register" method="post">
                        <input type="text" name="reg_username" placeholder="Username" required>
                        <input type="email" name="reg_email" placeholder="Email" required>
                        <input type="password" name="reg_password" placeholder="Password (min 6 characters)" required>
                        <input type="submit" value="Register">
                    </form>
                    <p style="text-align: center;"><a href="index.php?view=login">Already have an account? Login here.</a></p>
                </div>
            <?php else: ?>
                <div class="auth-form">
                    <h2>Secure Login</h2>
                    <form action="index.php?view=login" method="post">
                        <input type="text" name="login_username" placeholder="Username" required>
                        <input type="password" name="login_password" placeholder="Password" required>
                        <input type="submit" value="Login">
                    </form>
                    <p style="text-align: center;"><a href="index.php?view=register">Don't have an account? Register here.</a></p>
                </div>
            <?php endif; ?>

        <?php else: // AUTHENTICATED VIEW: Dashboard and CRUD ?>
            <div class="navbar">
                <a href="index.php?view=dashboard">Dashboard</a>
                <a href="index.php?view=logout" style="float: right;">Logout</a>
            </div>
            
            <div class="split-content">
                <div class="column-left">
                    <h2><?php echo $edit_log ? '✏️ Edit Log for ' . date('M d, Y', strtotime($log_date)) : '➕ Log Today\'s Well-being'; ?></h2>
                    <form action="index.php?view=dashboard" method="post">
                        <?php if ($edit_log): ?>
                            <input type="hidden" name="log_id" value="<?php echo $edit_log['id']; ?>">
                        <?php endif; ?>
                        
                        <label>Date:</label>
                        <input type="date" name="log_date" value="<?php echo htmlspecialchars($log_date); ?>" required <?php echo $edit_log ? 'readonly' : ''; ?>>
                        
                        <label>Mood Level (1=Bad, 5=Excellent):</label>
                        <input type="number" name="mood_level" min="1" max="5" required 
                            value="<?php echo $edit_log ? htmlspecialchars($edit_log['mood_level']) : '3'; ?>">
                        
                        <label>Stress Level (1=Low, 5=High):</label>
                        <input type="number" name="stress_level" min="1" max="5" required 
                            value="<?php echo $edit_log ? htmlspecialchars($edit_log['stress_level']) : '3'; ?>">
                        
                        <label>Sleep (Hours):</label>
                        <input type="number" name="sleep_hours" step="0.5" min="0" max="18"
                            value="<?php echo $edit_log ? htmlspecialchars($edit_log['sleep_hours']) : '7.5'; ?>">
                        
                        <label>Notes / Reflection (Habits Log):</label>
                        <textarea name="notes" rows="3"><?php echo $edit_log ? htmlspecialchars($edit_log['notes']) : ''; ?></textarea>
                        
                        <input type="submit" value="<?php echo $edit_log ? 'Update Log' : 'Save Daily Log'; ?>">
                        <?php if ($edit_log): ?>
                            <a href="index.php?view=dashboard" class="cancel-link">Cancel Edit</a>
                        <?php endif; ?>
                    </form>
                </div>

                <div class="column-right">
                    <h2>📈 Trends & Visualization (Last <?php echo $total_entries; ?> Days)</h2>
                    
                    <?php if ($total_entries > 0): ?>
                        <div class="summary-box">
                            <h3>Average Mood: <?php echo $avg_mood; ?> / 5.0 (Optimal)</h3>
                            <div class="status-bar-container">
                                <div class="status-bar-mood" style="width: <?php echo ($avg_mood / 5) * 100; ?>%;">
                                    <?php echo $avg_mood; ?>
                                </div>
                            </div>
                        </div>

                        <div class="summary-box">
                            <h3>Average Stress: <?php echo $avg_stress; ?> / 5.0 (Lowest is Best)</h3>
                            <div class="status-bar-container">
                                <?php $stress_percent = 100 - (($avg_stress / 5) * 100); ?>
                                <div class="status-bar-stress" style="width: <?php echo $stress_percent; ?>%;">
                                    <?php echo $avg_stress; ?>
                                </div>
                            </div>
                            <small>Stress visualization shows the average score where 1.0 is the minimum score (best). The bar shows remaining capacity.</small>
                        </div>

                    <?php else: ?>
                        <div class="summary-box">
                            <h3>No Data Available</h3>
                            <p>Log a few days to see your trend visualization here.</p>
                        </div>
                    <?php endif; ?>

                    <hr>
                    
                    <h3>Recent Log Entries (R, U, D)</h3>
                    <?php if ($total_entries > 0): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Mood</th>
                                    <th>Stress</th>
                                    <th>Sleep (hrs)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($logs as $log): ?>
                                <tr>
                                    <td><?php echo date('M d', strtotime($log['log_date'])); ?></td>
                                    <td><?php echo $log['mood_level']; ?></td>
                                    <td><?php echo $log['stress_level']; ?></td>
                                    <td><?php echo $log['sleep_hours']; ?></td>
                                    <td>
                                        <a href="index.php?view=dashboard&action=edit&id=<?php echo $log['id']; ?>">Edit</a> | 
                                        <a href="index.php?view=dashboard&action=delete&id=<?php echo $log['id']; ?>" onclick="return confirm('Are you sure?')">Delete</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>No data logged yet. Start tracking your well-being!</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
<?php 
// Close connection safely
if (isset($conn) && $conn !== false) {
    $conn->close();
}
?>
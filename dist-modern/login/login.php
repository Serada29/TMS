<?php
session_start();
include '../includes/db_connect.php';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email']);
  $password = trim($_POST['password']);

  // Fetch user by email
  $sql = "SELECT * FROM users WHERE email = ?";
  $stmt = $conn->prepare($sql);
  $stmt->bind_param("s", $email);
  $stmt->execute();
  $result = $stmt->get_result();

  if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();

    // ✅ Verify the hashed password
    if (password_verify($password, $user['password'])) {

      // Optional: Rehash password if outdated
      if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $update = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $update->bind_param("si", $newHash, $user['id']);
        $update->execute();
      }

      // ✅ Set session variables
      $_SESSION['user_id'] = $user['id'];
      $_SESSION['fullname'] = $user['fullname'];
      $_SESSION['role'] = $user['role'];

      // ✅ Redirect based on role
      switch ($user['role']) {
        case 'admin':
          header("Location: http://localhost/truckingDashboard/dist-modern/admin/index.php");
          break;
        case 'trucking':
          header("Location: http://localhost/truckingDashboard/dist-modern/trucking/index.php");
          break;
        case 'accounting':
          header("Location: http://localhost/truckingDashboard/dist-modern/accounting/index.php");
          break;
        case 'brokerage':
          header("Location: http://localhost/truckingDashboard/dist-modern/brokerage/index.php");
          break;
        default:
          header("Location: login.php");
          break;
      }
      exit;
    } else {
      $error = "Invalid password!";
    }
  } else {
    $error = "Email not found!";
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Corporate Login Form</title>
  <link rel="stylesheet" href="style.css" />
</head>

<body>
  <div class="login-container">
    <div class="login-card">
      <div class="login-header">
        <h2>Welcome Back</h2>
        <p>Please sign in to your corporate account</p>
      </div>

      <!-- ✅ Changed method and added PHP action -->
      <form class="login-form" id="loginForm" method="POST" action="" novalidate>
        <div class="form-group">
          <div class="input-wrapper">
            <input type="email" id="email" name="email" required autocomplete="email" />
            <label for="email">Email</label>
            <span class="input-border"></span>
          </div>
          <span class="error-message" id="emailError"></span>
        </div>

        <div class="form-group">
          <div class="input-wrapper password-wrapper">
            <input type="password" id="password" name="password" required autocomplete="current-password" />
            <label for="password">Password</label>
            <button type="button" class="password-toggle" id="passwordToggle" aria-label="Toggle password visibility">
              <span class="toggle-icon"></span>
            </button>
            <span class="input-border"></span>
          </div>
          <span class="error-message" id="passwordError"></span>
        </div>

        <div class="form-options">
          <div class="remember-wrapper">
            <input type="checkbox" id="remember" name="remember" />
            <label for="remember" class="checkbox-label">
              <span class="checkbox-custom"></span>
              Keep me signed in
            </label>
          </div>
          <a href="#" class="forgot-password">Reset password</a>
        </div>

        <button type="submit" class="login-btn">
          <span class="btn-text">Sign In</span>
          <span class="btn-loader"></span>
        </button>
      </form>

      <?php if (isset($error)): ?>
        <p style="color: red; text-align: center; margin-top: 1rem;"><?php echo $error; ?></p>
      <?php endif; ?>

      <div class="footer-links">
        <a href="#" class="footer-link">Privacy Policy</a>
        <span class="separator">•</span>
        <a href="#" class="footer-link">Terms of Service</a>
        <span class="separator">•</span>
        <a href="#" class="footer-link">Support</a>
      </div>

      <div class="success-message" id="successMessage">
        <div class="success-icon">✓</div>
        <h3>Authentication Successful</h3>
        <p>Redirecting to your workspace...</p>
      </div>
    </div>
  </div>

  <script src="../../shared/js/form-utils.js"></script>
  <script src="script.js"></script>
</body>

</html>
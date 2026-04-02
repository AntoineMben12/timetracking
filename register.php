<?php
require_once __DIR__ . '/includes/config.php';

if (isLoggedIn()) {
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $name      = trim($_POST['name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $password  = $_POST['password'] ?? '';
        $confirm   = $_POST['confirm_password'] ?? '';

        if (empty($name) || empty($email) || empty($password)) {
            $error = 'All fields are required.';
        } elseif (strlen($name) < 2) {
            $error = 'Name must be at least 2 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $db = getDB();
            $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = 'An account with this email already exists.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $stmt = $db->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
                $stmt->execute([$name, $email, $hash]);
                flash('success', 'Account created! Please sign in.');
                header('Location: ' . APP_URL . '/login.php');
                exit;
            }
        }
    }
}

$csrf = generateCSRF();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= APP_NAME ?> — Register</title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
</head>
<body class="auth-body">

<div class="auth-wrapper fade-in">
  <div class="auth-logo">
    <div class="logo-mark">⏱</div>
    <h1><?= APP_NAME ?></h1>
    <p>Professional Time Tracking System</p>
  </div>

  <div class="auth-card">
    <h2>Create an account</h2>
    <p class="subtitle">Start tracking your time efficiently</p>

    <?php if ($error): ?>
      <div class="alert alert-error">✕ <?= sanitize($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

      <div class="form-group">
        <label for="name">Full Name</label>
        <div class="input-icon">
          <span class="icon">◉</span>
          <input type="text" id="name" name="name" class="form-control"
                 placeholder="Your full name"
                 value="<?= sanitize($_POST['name'] ?? '') ?>" required autofocus />
        </div>
      </div>

      <div class="form-group">
        <label for="email">Email Address</label>
        <div class="input-icon">
          <span class="icon">✉</span>
          <input type="email" id="email" name="email" class="form-control"
                 placeholder="you@example.com"
                 value="<?= sanitize($_POST['email'] ?? '') ?>" required />
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="password">Password</label>
          <div class="input-icon">
            <span class="icon">🔒</span>
            <input type="password" id="password" name="password" class="form-control"
                   placeholder="Min. 8 characters" required />
          </div>
        </div>

        <div class="form-group">
          <label for="confirm_password">Confirm Password</label>
          <div class="input-icon">
            <span class="icon">🔒</span>
            <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                   placeholder="Repeat password" required />
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-full btn-lg" style="margin-top:8px">
        Create Account →
      </button>
    </form>
  </div>

  <div class="auth-footer">
    Already have an account? <a href="<?= APP_URL ?>/login.php">Sign in</a>
  </div>
</div>

<script>
// Password strength indicator
const pwd = document.getElementById('password');
pwd.addEventListener('input', function() {
  const val = this.value;
  const strong = val.length >= 8 && /[A-Z]/.test(val) && /[0-9]/.test(val);
  const medium = val.length >= 8;
  this.style.borderColor = val.length === 0 ? '' : strong ? 'var(--accent-green)' : medium ? 'var(--accent-yellow)' : 'var(--accent-red)';
});
</script>
</body>
</html>

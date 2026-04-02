<?php
require_once __DIR__ . '/includes/config.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: ' . APP_URL . '/dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please try again.';
    } else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Please fill in all fields.';
        } else {
            $db   = getDB();
            $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_role'] = $user['role'];
                session_regenerate_id(true);
                flash('success', 'Welcome back, ' . $user['name'] . '!');
                header('Location: ' . APP_URL . '/dashboard.php');
                exit;
            } else {
                $error = 'Invalid email or password.';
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
  <title><?= APP_NAME ?> — Login</title>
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
    <h2>Welcome back 👋</h2>
    <p class="subtitle">Sign in to your account to continue</p>

    <?php if ($error): ?>
      <div class="alert alert-error">✕ <?= sanitize($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

      <div class="form-group">
        <label for="email">Email Address</label>
        <div class="input-icon">
          <span class="icon">✉</span>
          <input type="email" id="email" name="email" class="form-control"
                 placeholder="you@example.com"
                 value="<?= sanitize($_POST['email'] ?? '') ?>" required autofocus />
        </div>
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <div class="input-icon">
          <span class="icon">🔒</span>
          <input type="password" id="password" name="password" class="form-control"
                 placeholder="Enter your password" required />
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-full btn-lg" style="margin-top:8px">
        Sign In →
      </button>
    </form>
  </div>

  <div class="auth-footer">
    Don't have an account? <a href="<?= APP_URL ?>/register.php">Create one free</a>
  </div>
</div>

</body>
</html>

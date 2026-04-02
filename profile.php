<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();

$db  = getDB();
$uid = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) { flash('error','Invalid request.'); header('Location: profile.php'); exit; }
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        if (empty($name) || empty($email)) { flash('error','Name and email are required.'); header('Location: profile.php'); exit; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('error','Invalid email.'); header('Location: profile.php'); exit; }

        // Check email unique
        $stmt = $db->prepare("SELECT id FROM users WHERE email=? AND id!=?");
        $stmt->execute([$email, $uid]);
        if ($stmt->fetch()) { flash('error','Email already in use.'); header('Location: profile.php'); exit; }

        $db->prepare("UPDATE users SET name=?, email=? WHERE id=?")->execute([$name, $email, $uid]);
        $_SESSION['user_name'] = $name;
        flash('success', 'Profile updated successfully.');
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $db->prepare("SELECT password FROM users WHERE id=?");
        $stmt->execute([$uid]); $row = $stmt->fetch();

        if (!password_verify($current, $row['password'])) { flash('error','Current password is incorrect.'); }
        elseif (strlen($new) < 8) { flash('error','New password must be at least 8 characters.'); }
        elseif ($new !== $confirm) { flash('error','Passwords do not match.'); }
        else {
            $hash = password_hash($new, PASSWORD_BCRYPT, ['cost'=>12]);
            $db->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $uid]);
            flash('success','Password changed successfully.');
        }
    }

    if ($action === 'delete_account') {
        $confirm = $_POST['confirm_delete'] ?? '';
        if ($confirm !== 'DELETE') { flash('error','Please type DELETE to confirm.'); header('Location: profile.php'); exit; }
        $db->prepare("DELETE FROM users WHERE id=?")->execute([$uid]);
        session_destroy();
        header('Location: ' . APP_URL . '/login.php');
        exit;
    }

    header('Location: profile.php'); exit;
}

$user = currentUser();

// Stats
$stmt = $db->prepare("SELECT COUNT(*) FROM projects WHERE user_id=?"); $stmt->execute([$uid]); $totalProjects = $stmt->fetchColumn();
$stmt = $db->prepare("SELECT COUNT(*) FROM time_logs WHERE user_id=?"); $stmt->execute([$uid]); $totalLogs = $stmt->fetchColumn();
$stmt = $db->prepare("SELECT COALESCE(SUM(duration_seconds),0) FROM time_logs WHERE user_id=?"); $stmt->execute([$uid]); $totalSec = $stmt->fetchColumn();

$csrf = generateCSRF();
include __DIR__ . '/includes/header.php';
?>

<!-- Profile Header -->
<div class="profile-header">
  <div class="profile-avatar"><?= strtoupper(substr($user['name'],0,1)) ?></div>
  <div>
    <div style="font-family:var(--font-display);font-size:22px;font-weight:800"><?= sanitize($user['name']) ?></div>
    <div style="color:var(--text-secondary);font-size:14px;margin-top:2px"><?= sanitize($user['email']) ?></div>
    <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap">
      <span class="badge badge-active"><?= $user['role'] ?></span>
      <span class="text-muted text-xs">Joined <?= date('F Y', strtotime($user['created_at'])) ?></span>
    </div>
  </div>
</div>

<!-- Lifetime Stats -->
<div class="stats-grid mb-24" style="grid-template-columns:repeat(3,1fr)">
  <div class="stat-card blue">
    <div class="icon">◫</div>
    <div class="label">Total Projects</div>
    <div class="value"><?= $totalProjects ?></div>
  </div>
  <div class="stat-card orange">
    <div class="icon">≡</div>
    <div class="label">Time Entries</div>
    <div class="value"><?= $totalLogs ?></div>
  </div>
  <div class="stat-card green">
    <div class="icon">⏱</div>
    <div class="label">Total Tracked</div>
    <div class="value"><?= formatHours($totalSec) ?>h</div>
    <div class="sub"><?= formatDuration($totalSec) ?></div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px" class="profile-grid">

  <!-- Update Profile -->
  <div class="card">
    <div class="card-header"><h3>◉ Personal Information</h3></div>
    <div class="card-body">
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="update_profile">

        <div class="form-group">
          <label>Full Name</label>
          <input type="text" name="name" class="form-control" value="<?= sanitize($user['name']) ?>" required />
        </div>
        <div class="form-group">
          <label>Email Address</label>
          <input type="email" name="email" class="form-control" value="<?= sanitize($user['email']) ?>" required />
        </div>
        <div class="form-group">
          <label>Role</label>
          <input type="text" class="form-control" value="<?= ucfirst($user['role']) ?>" disabled />
        </div>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </form>
    </div>
  </div>

  <!-- Change Password -->
  <div class="card">
    <div class="card-header"><h3>🔒 Change Password</h3></div>
    <div class="card-body">
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="change_password">

        <div class="form-group">
          <label>Current Password</label>
          <input type="password" name="current_password" class="form-control" placeholder="Your current password" required />
        </div>
        <div class="form-group">
          <label>New Password</label>
          <input type="password" name="new_password" class="form-control" placeholder="Min. 8 characters" required />
        </div>
        <div class="form-group">
          <label>Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control" placeholder="Repeat new password" required />
        </div>
        <button type="submit" class="btn btn-warning">Update Password</button>
      </form>
    </div>
  </div>
</div>

<!-- Danger Zone -->
<div class="card" style="margin-top:20px;border-color:rgba(249,96,96,.3)">
  <div class="card-header" style="border-color:rgba(249,96,96,.2)">
    <h3 style="color:var(--accent-red)">⚠ Danger Zone</h3>
  </div>
  <div class="card-body">
    <p class="text-secondary text-sm" style="margin-bottom:16px">
      Deleting your account is <strong>permanent and irreversible</strong>. All your projects, time logs, and reports will be deleted.
    </p>
    <button class="btn btn-danger btn-sm" onclick="openModal('deleteModal')">Delete My Account</button>
  </div>
</div>

<!-- Delete Confirm Modal -->
<div class="modal-overlay" id="deleteModal">
  <div class="modal">
    <div class="modal-header">
      <h3 style="color:var(--accent-red)">⚠ Delete Account</h3>
      <button class="modal-close" onclick="closeModal('deleteModal')">✕</button>
    </div>
    <p class="text-secondary" style="margin-bottom:20px;font-size:14px">
      This action <strong>cannot be undone</strong>. All your data will be permanently deleted. Type <strong>DELETE</strong> to confirm.
    </p>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="delete_account">
      <div class="form-group">
        <input type="text" name="confirm_delete" class="form-control" placeholder='Type "DELETE" to confirm' />
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" class="btn btn-ghost" onclick="closeModal('deleteModal')">Cancel</button>
        <button type="submit" class="btn btn-danger">Delete Forever</button>
      </div>
    </form>
  </div>
</div>

<style>
@media (max-width:768px) { .profile-grid { grid-template-columns:1fr !important; } }
</style>

<script>
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if(e.target===m) closeModal(m.id); }));
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

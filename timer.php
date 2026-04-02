<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();

$db  = getDB();
$uid = $_SESSION['user_id'];

// Handle timer actions via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        flash('error', 'Invalid request.'); header('Location: timer.php'); exit;
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'start') {
        $pid  = (int)($_POST['project_id'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        if (!$pid) { flash('error', 'Please select a project.'); header('Location: timer.php'); exit; }

        // Stop any running timers first
        $stmt = $db->prepare("SELECT id, start_time FROM time_logs WHERE user_id=? AND is_running=1");
        $stmt->execute([$uid]);
        foreach ($stmt->fetchAll() as $r) {
            $elapsed = time() - strtotime($r['start_time']);
            $db->prepare("UPDATE time_logs SET end_time=NOW(), duration_seconds=?, is_running=0 WHERE id=?")
               ->execute([$elapsed, $r['id']]);
        }

        $db->prepare("INSERT INTO time_logs (user_id, project_id, description, start_time, is_running) VALUES (?,?,?,NOW(),1)")
           ->execute([$uid, $pid, $desc]);
        flash('success', 'Timer started!');
    }

    if ($action === 'stop') {
        $id = (int)($_POST['log_id'] ?? 0);
        $stmt = $db->prepare("SELECT start_time FROM time_logs WHERE id=? AND user_id=? AND is_running=1");
        $stmt->execute([$id, $uid]);
        $log = $stmt->fetch();
        if ($log) {
            $elapsed = time() - strtotime($log['start_time']);
            $db->prepare("UPDATE time_logs SET end_time=NOW(), duration_seconds=?, is_running=0 WHERE id=?")
               ->execute([$elapsed, $id]);
            flash('success', 'Timer stopped. ' . formatDuration($elapsed) . ' logged.');
        }
    }

    if ($action === 'manual') {
        $pid   = (int)($_POST['project_id'] ?? 0);
        $desc  = trim($_POST['description'] ?? '');
        $date  = $_POST['date'] ?? date('Y-m-d');
        $start = $_POST['start_time'] ?? '09:00';
        $end   = $_POST['end_time']   ?? '10:00';
        if ($pid) {
            $startDT = $date . ' ' . $start . ':00';
            $endDT   = $date . ' ' . $end   . ':00';
            $elapsed = max(0, strtotime($endDT) - strtotime($startDT));
            $db->prepare("INSERT INTO time_logs (user_id, project_id, description, start_time, end_time, duration_seconds, is_running) VALUES (?,?,?,?,?,?,0)")
               ->execute([$uid, $pid, $desc, $startDT, $endDT, $elapsed]);
            flash('success', 'Manual entry added: ' . formatDuration($elapsed) . ' logged.');
        }
    }

    header('Location: timer.php'); exit;
}

// Active timer
$stmt = $db->prepare("SELECT tl.*, p.name as pname, p.color as pcolor FROM time_logs tl JOIN projects p ON tl.project_id=p.id WHERE tl.user_id=? AND tl.is_running=1 LIMIT 1");
$stmt->execute([$uid]);
$active = $stmt->fetch();

// Projects for selector
$stmt = $db->prepare("SELECT id, name, color FROM projects WHERE user_id=? AND status='active' ORDER BY name");
$stmt->execute([$uid]);
$projects = $stmt->fetchAll();

// Today's logs
$stmt = $db->prepare("SELECT tl.*, p.name as pname, p.color as pcolor FROM time_logs tl LEFT JOIN projects p ON tl.project_id=p.id WHERE tl.user_id=? AND DATE(tl.start_time)=CURDATE() ORDER BY tl.start_time DESC");
$stmt->execute([$uid]);
$todayLogs = $stmt->fetchAll();

$todayTotal = array_sum(array_column($todayLogs, 'duration_seconds'));
$csrf = generateCSRF();
include __DIR__ . '/includes/header.php';
?>

<!-- Timer Card -->
<div class="timer-card">
  <?php if ($active): ?>
    <!-- Running State -->
    <div style="display:flex;align-items:center;justify-content:center;gap:8px;margin-bottom:12px">
      <span class="running-dot"></span>
      <span style="font-size:13px;color:var(--accent-red);font-weight:600;text-transform:uppercase;letter-spacing:1px">Timer Running</span>
    </div>
    <div style="color:var(--text-muted);font-size:14px;margin-bottom:8px"><?= sanitize($active['pname']) ?></div>
    <div class="timer-display" id="timerDisplay">00:00:00</div>
    <div style="font-size:13px;color:var(--text-secondary);margin-top:10px">
      Started at <?= date('H:i', strtotime($active['start_time'])) ?>
      <?php if ($active['description']): ?> — <?= sanitize($active['description']) ?><?php endif; ?>
    </div>
    <div class="timer-controls">
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="stop">
        <input type="hidden" name="log_id" value="<?= $active['id'] ?>">
        <button type="submit" class="btn btn-danger btn-lg">⏹ Stop Timer</button>
      </form>
    </div>
    <script>
      const startTime = <?= strtotime($active['start_time']) * 1000 ?>;
      function tick() {
        const elapsed = Math.floor((Date.now() - startTime) / 1000);
        const h = String(Math.floor(elapsed / 3600)).padStart(2,'0');
        const m = String(Math.floor((elapsed % 3600) / 60)).padStart(2,'0');
        const s = String(elapsed % 60).padStart(2,'0');
        document.getElementById('timerDisplay').textContent = `${h}:${m}:${s}`;
      }
      tick(); setInterval(tick, 1000);
    </script>

  <?php else: ?>
    <!-- Idle State -->
    <div style="color:var(--text-muted);font-size:13px;margin-bottom:12px;text-transform:uppercase;letter-spacing:1px">Ready to Track</div>
    <div class="timer-display">00:00:00</div>

    <form method="POST" style="margin-top:28px;max-width:420px;margin-left:auto;margin-right:auto;text-align:left">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="start">

      <div class="form-group">
        <label>Select Project *</label>
        <select name="project_id" class="form-control" required>
          <option value="">— Choose a project —</option>
          <?php foreach ($projects as $p): ?>
            <option value="<?= $p['id'] ?>" <?= ($_GET['project_id'] ?? '') == $p['id'] ? 'selected' : '' ?>>
              <?= sanitize($p['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (empty($projects)): ?>
          <p class="text-sm text-muted mt-8">No active projects. <a href="projects.php">Create one</a> first.</p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label>What are you working on?</label>
        <input type="text" name="description" class="form-control" placeholder="Brief description (optional)" />
      </div>

      <div class="timer-controls" style="margin-top:16px">
        <button type="submit" class="btn btn-success btn-lg" <?= empty($projects) ? 'disabled' : '' ?>>▶ Start Timer</button>
        <button type="button" class="btn btn-ghost btn-lg" onclick="openModal('manualModal')">+ Manual Entry</button>
      </div>
    </form>
  <?php endif; ?>
</div>

<!-- Today's Summary -->
<div class="card">
  <div class="card-header">
    <h3>📅 Today's Sessions</h3>
    <span class="text-muted text-sm">Total: <strong class="text-accent"><?= formatDuration($todayTotal) ?></strong></span>
  </div>
  <div class="table-wrap">
    <?php if (empty($todayLogs)): ?>
      <div class="empty-state" style="padding:40px">
        <p>No sessions yet today. Start your first timer!</p>
      </div>
    <?php else: ?>
      <table>
        <thead>
          <tr><th>Project</th><th>Description</th><th>Start</th><th>End</th><th>Duration</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($todayLogs as $log): ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:8px">
                  <span class="project-dot" style="background:<?= sanitize($log['pcolor'] ?? '#4f9cf9') ?>"></span>
                  <?= sanitize($log['pname'] ?? '—') ?>
                </div>
              </td>
              <td class="text-sm text-secondary"><?= sanitize($log['description'] ?? '—') ?></td>
              <td class="text-sm"><?= date('H:i', strtotime($log['start_time'])) ?></td>
              <td class="text-sm"><?= $log['end_time'] ? date('H:i', strtotime($log['end_time'])) : '—' ?></td>
              <td class="font-bold"><?= formatDuration($log['duration_seconds']) ?></td>
              <td>
                <?php if ($log['is_running']): ?>
                  <span class="badge badge-running"><span class="running-dot" style="width:6px;height:6px;margin:0"></span> Running</span>
                <?php else: ?>
                  <span class="badge badge-completed">Done</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<!-- Manual Entry Modal -->
<div class="modal-overlay" id="manualModal">
  <div class="modal">
    <div class="modal-header">
      <h3>+ Manual Time Entry</h3>
      <button class="modal-close" onclick="closeModal('manualModal')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="manual">

      <div class="form-group">
        <label>Project *</label>
        <select name="project_id" class="form-control" required>
          <option value="">— Choose project —</option>
          <?php foreach ($projects as $p): ?>
            <option value="<?= $p['id'] ?>"><?= sanitize($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Description</label>
        <input type="text" name="description" class="form-control" placeholder="What did you work on?" />
      </div>
      <div class="form-group">
        <label>Date</label>
        <input type="date" name="date" class="form-control" value="<?= date('Y-m-d') ?>" required />
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Start Time</label>
          <input type="time" name="start_time" class="form-control" value="09:00" required />
        </div>
        <div class="form-group">
          <label>End Time</label>
          <input type="time" name="end_time" class="form-control" value="10:00" required />
        </div>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px">
        <button type="button" class="btn btn-ghost" onclick="closeModal('manualModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Log Time</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => {
  m.addEventListener('click', e => { if (e.target === m) closeModal(m.id); });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

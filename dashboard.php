<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();

$db   = getDB();
$uid  = $_SESSION['user_id'];

// Stats
$stmt = $db->prepare("SELECT COUNT(*) FROM projects WHERE user_id = ? AND status = 'active'");
$stmt->execute([$uid]); $activeProjects = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(duration_seconds),0) FROM time_logs WHERE user_id = ? AND DATE(start_time) = CURDATE()");
$stmt->execute([$uid]); $todaySec = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(duration_seconds),0) FROM time_logs WHERE user_id = ? AND YEARWEEK(start_time,1) = YEARWEEK(NOW(),1)");
$stmt->execute([$uid]); $weekSec = $stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM time_logs WHERE user_id = ? AND is_running = 1");
$stmt->execute([$uid]); $running = $stmt->fetchColumn();

// Recent logs
$stmt = $db->prepare("
    SELECT tl.*, p.name as project_name, p.color as project_color
    FROM time_logs tl
    LEFT JOIN projects p ON tl.project_id = p.id
    WHERE tl.user_id = ?
    ORDER BY tl.start_time DESC
    LIMIT 8
");
$stmt->execute([$uid]);
$recentLogs = $stmt->fetchAll();

// Projects list
$stmt = $db->prepare("SELECT * FROM projects WHERE user_id = ? AND status = 'active' LIMIT 5");
$stmt->execute([$uid]);
$projects = $stmt->fetchAll();

// Daily hours for last 7 days
$stmt = $db->prepare("
    SELECT DATE(start_time) as day, SUM(duration_seconds) as total
    FROM time_logs
    WHERE user_id = ? AND start_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(start_time)
    ORDER BY day
");
$stmt->execute([$uid]);
$dailyData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$maxDay = max(array_values($dailyData) ?: [1]);

include __DIR__ . '/includes/header.php';
?>

<!-- Stats -->
<div class="stats-grid">
  <div class="stat-card blue">
    <div class="icon">◫</div>
    <div class="label">Active Projects</div>
    <div class="value"><?= $activeProjects ?></div>
    <div class="sub">currently in progress</div>
  </div>
  <div class="stat-card orange">
    <div class="icon">◷</div>
    <div class="label">Today's Hours</div>
    <div class="value"><?= formatHours($todaySec) ?>h</div>
    <div class="sub"><?= formatDuration($todaySec) ?></div>
  </div>
  <div class="stat-card green">
    <div class="icon">📅</div>
    <div class="label">This Week</div>
    <div class="value"><?= formatHours($weekSec) ?>h</div>
    <div class="sub">tracked this week</div>
  </div>
  <div class="stat-card purple">
    <div class="icon">⏱</div>
    <div class="label">Running Timers</div>
    <div class="value"><?= $running ?></div>
    <div class="sub"><?= $running > 0 ? '<a href="timer.php">View active timer</a>' : 'None active' ?></div>
  </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px" class="dashboard-grid">

  <!-- Weekly Chart -->
  <div class="card">
    <div class="card-header">
      <h3>⊞ Activity — Last 7 Days</h3>
      <span class="text-muted text-sm"><?= formatHours($weekSec) ?>h total</span>
    </div>
    <div class="card-body">
      <?php
      $days7 = [];
      for ($i = 6; $i >= 0; $i--) {
          $d = date('Y-m-d', strtotime("-$i days"));
          $days7[] = ['date' => $d, 'label' => date('D', strtotime($d)), 'sec' => $dailyData[$d] ?? 0];
      }
      ?>
      <div class="chart-bar" style="align-items:flex-end;gap:8px;height:100px;margin-bottom:8px">
        <?php foreach ($days7 as $day): ?>
          <?php $pct = $maxDay > 0 ? round(($day['sec'] / $maxDay) * 100) : 0; ?>
          <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:4px">
            <div title="<?= formatDuration($day['sec']) ?>"
                 class="bar"
                 style="width:100%;height:<?= max(4, $pct) ?>px;background:var(--gradient-1);border-radius:4px 4px 0 0;opacity:<?= $day['sec'] > 0 ? .85 : .2 ?>">
            </div>
            <span style="font-size:10px;color:var(--text-muted)"><?= $day['label'] ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Active Projects -->
  <div class="card">
    <div class="card-header">
      <h3>◫ Active Projects</h3>
      <a href="<?= APP_URL ?>/projects.php" class="btn btn-ghost btn-sm">View all</a>
    </div>
    <div class="card-body" style="padding:0">
      <?php if (empty($projects)): ?>
        <div class="empty-state" style="padding:30px">
          <p>No active projects yet.<br><a href="projects.php">Create one →</a></p>
        </div>
      <?php else: ?>
        <?php foreach ($projects as $p): ?>
          <div style="padding:14px 22px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:12px">
            <span class="project-dot" style="background:<?= sanitize($p['color']) ?>"></span>
            <div style="flex:1;min-width:0">
              <div style="font-size:14px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <?= sanitize($p['name']) ?>
              </div>
              <div style="font-size:12px;color:var(--text-muted)"><?= ucfirst($p['status']) ?></div>
            </div>
            <span class="badge badge-<?= $p['status'] ?>"><?= $p['status'] ?></span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

</div>

<!-- Recent Logs -->
<div class="card" style="margin-top:20px">
  <div class="card-header">
    <h3>≡ Recent Time Logs</h3>
    <a href="<?= APP_URL ?>/logs.php" class="btn btn-ghost btn-sm">All logs</a>
  </div>
  <div class="table-wrap">
    <?php if (empty($recentLogs)): ?>
      <div class="empty-state">
        <div class="icon">⏱</div>
        <h4>No logs yet</h4>
        <p>Start tracking time on your projects.</p>
        <a href="timer.php" class="btn btn-primary">Go to Timer</a>
      </div>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>Project</th>
            <th>Description</th>
            <th>Start</th>
            <th>Duration</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentLogs as $log): ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:8px">
                  <span class="project-dot" style="background:<?= sanitize($log['project_color'] ?? '#4f9cf9') ?>"></span>
                  <?= sanitize($log['project_name'] ?? '—') ?>
                </div>
              </td>
              <td class="text-secondary text-sm"><?= sanitize($log['description'] ?? '—') ?></td>
              <td class="text-sm text-muted"><?= date('M d, H:i', strtotime($log['start_time'])) ?></td>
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

<style>
@media (max-width: 768px) {
  .dashboard-grid { grid-template-columns: 1fr !important; }
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>

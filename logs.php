<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();

$db  = getDB();
$uid = $_SESSION['user_id'];

// Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) { flash('error','Invalid request.'); header('Location: logs.php'); exit; }
    if (($_POST['action'] ?? '') === 'delete') {
        $id = (int)$_POST['id'];
        $db->prepare("DELETE FROM time_logs WHERE id=? AND user_id=?")->execute([$id, $uid]);
        flash('success','Log entry deleted.');
    }
    $qs = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: logs.php' . ($qs !== '' ? '?' . $qs : '')); exit;
}

// Filters
$search  = trim($_GET['search'] ?? '');
$projF   = (int)($_GET['project'] ?? 0);
$dateF   = $_GET['date'] ?? '';
$page    = max(1, (int)($_GET['p'] ?? 1));
$perPage = 15;
$offset  = ($page - 1) * $perPage;

$where = ['tl.user_id = ?'];
$params = [$uid];

if ($search) {
    $where[] = "(tl.description LIKE ? OR p.name LIKE ?)";
    $params[] = "%$search%"; $params[] = "%$search%";
}
if ($projF) { $where[] = "tl.project_id = ?"; $params[] = $projF; }
if ($dateF) { $where[] = "DATE(tl.start_time) = ?"; $params[] = $dateF; }

$whereStr = implode(' AND ', $where);

$countStmt = $db->prepare("SELECT COUNT(*) FROM time_logs tl LEFT JOIN projects p ON tl.project_id=p.id WHERE $whereStr");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$pages = ceil($total / $perPage);

$stmt = $db->prepare("SELECT tl.*, p.name as pname, p.color as pcolor FROM time_logs tl LEFT JOIN projects p ON tl.project_id=p.id WHERE $whereStr ORDER BY tl.start_time DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Projects for filter
$stmt = $db->prepare("SELECT id, name FROM projects WHERE user_id=? ORDER BY name");
$stmt->execute([$uid]); $projects = $stmt->fetchAll();

// Summary for current filter
$sumStmt = $db->prepare("SELECT COALESCE(SUM(tl.duration_seconds),0) FROM time_logs tl LEFT JOIN projects p ON tl.project_id=p.id WHERE $whereStr");
$sumStmt->execute($params); $totalSec = $sumStmt->fetchColumn();

$csrf = generateCSRF();
include __DIR__ . '/includes/header.php';
?>

<!-- Filters -->
<div class="card mb-16">
  <div class="card-body" style="padding:16px">
    <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
      <div class="form-group" style="margin:0;flex:2;min-width:160px">
        <label style="font-size:12px">Search</label>
        <input type="text" name="search" class="form-control" placeholder="Project or description…" value="<?= sanitize($search) ?>"/>
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:130px">
        <label style="font-size:12px">Project</label>
        <select name="project" class="form-control">
          <option value="">All projects</option>
          <?php foreach ($projects as $p): ?>
            <option value="<?= $p['id'] ?>" <?= $projF == $p['id'] ? 'selected' : '' ?>><?= sanitize($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:130px">
        <label style="font-size:12px">Date</label>
        <input type="date" name="date" class="form-control" value="<?= sanitize($dateF) ?>"/>
      </div>
      <button type="submit" class="btn btn-primary btn-sm">Filter</button>
      <a href="logs.php" class="btn btn-ghost btn-sm">Reset</a>
    </form>
  </div>
</div>

<!-- Summary bar -->
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;padding:0 2px">
  <span class="text-muted text-sm"><?= $total ?> log<?= $total != 1 ? 's' : '' ?> found</span>
  <span class="text-sm">Total: <strong class="text-accent"><?= formatDuration($totalSec) ?></strong> (<?= formatHours($totalSec) ?>h)</span>
</div>

<!-- Logs table -->
<div class="card">
  <div class="table-wrap">
    <?php if (empty($logs)): ?>
      <div class="empty-state">
        <div class="icon">≡</div>
        <h4>No logs found</h4>
        <p>Try adjusting your filters or start tracking time.</p>
        <a href="timer.php" class="btn btn-primary">Go to Timer</a>
      </div>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Project</th>
            <th>Description</th>
            <th>Date</th>
            <th>Start → End</th>
            <th>Duration</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $i => $log): ?>
            <tr>
              <td class="text-muted text-xs"><?= $offset + $i + 1 ?></td>
              <td>
                <div style="display:flex;align-items:center;gap:8px;white-space:nowrap">
                  <span class="project-dot" style="background:<?= sanitize($log['pcolor'] ?? '#4f9cf9') ?>"></span>
                  <?= sanitize($log['pname'] ?? 'No project') ?>
                </div>
              </td>
              <td class="text-sm text-secondary" style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                <?= sanitize($log['description'] ?: '—') ?>
              </td>
              <td class="text-sm"><?= date('M d, Y', strtotime($log['start_time'])) ?></td>
              <td class="text-sm text-muted">
                <?= date('H:i', strtotime($log['start_time'])) ?> → <?= $log['end_time'] ? date('H:i', strtotime($log['end_time'])) : '—' ?>
              </td>
              <td class="font-bold"><?= formatDuration($log['duration_seconds']) ?></td>
              <td>
                <?php if ($log['is_running']): ?>
                  <span class="badge badge-running">Running</span>
                <?php else: ?>
                  <span class="badge badge-completed">Done</span>
                <?php endif; ?>
              </td>
              <td>
                <form method="POST" onsubmit="return confirm('Delete this log entry?')" style="display:inline">
                  <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= $log['id'] ?>">
                  <button class="btn btn-icon btn-ghost btn-sm" title="Delete">✕</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <!-- Pagination -->
      <?php if ($pages > 1): ?>
        <div style="padding:16px 20px;display:flex;gap:6px;justify-content:center;border-top:1px solid var(--border)">
          <?php
          $qs = http_build_query(array_filter(['search'=>$search,'project'=>$projF,'date'=>$dateF]));
          for ($i = 1; $i <= $pages; $i++):
          ?>
            <a href="?p=<?= $i ?>&<?= $qs ?>"
               class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-ghost' ?>"
               style="min-width:36px;justify-content:center"><?= $i ?></a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

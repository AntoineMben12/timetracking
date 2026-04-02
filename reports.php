<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();

$db  = getDB();
$uid = $_SESSION['user_id'];

// Report CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) { flash('error','Invalid request.'); header('Location: reports.php'); exit; }
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $title    = trim($_POST['title'] ?? '');
        $content  = trim($_POST['content'] ?? '');
        $pid      = (int)($_POST['project_id'] ?? 0) ?: null;
        $rdate    = $_POST['report_date'] ?? date('Y-m-d');
        $hours    = (float)($_POST['total_hours'] ?? 0);
        if ($title) {
            $db->prepare("INSERT INTO reports (user_id, project_id, title, content, report_date, total_hours) VALUES (?,?,?,?,?,?)")
               ->execute([$uid, $pid, $title, $content, $rdate, $hours]);
            flash('success', 'Report created!');
        }
    }
    if ($action === 'delete') {
        $db->prepare("DELETE FROM reports WHERE id=? AND user_id=?")->execute([(int)$_POST['id'], $uid]);
        flash('success', 'Report deleted.');
    }
    header('Location: reports.php'); exit;
}

// Date range filter — whitelist $range to prevent SQL injection
$allowedRanges = [7, 14, 30, 90, 365];
$range = in_array((int)($_GET['range'] ?? 30), $allowedRanges) ? (int)$_GET['range'] : 30;
$projF = (int)($_GET['project'] ?? 0);

// Filters for joined queries using "tl" alias
$dateFilterTL = "AND tl.start_time >= DATE_SUB(NOW(), INTERVAL $range DAY)";
$projFilterTL = $projF ? "AND tl.project_id = $projF" : '';

// Filters for direct time_logs queries (no alias)
$dateFilterRaw = "AND start_time >= DATE_SUB(NOW(), INTERVAL $range DAY)";
$projFilterRaw = $projF ? "AND project_id = $projF" : '';

// Per-project breakdown
$stmt = $db->prepare("
    SELECT p.name, p.color, SUM(tl.duration_seconds) as total_sec, COUNT(tl.id) as sessions
    FROM time_logs tl
    JOIN projects p ON tl.project_id = p.id
    WHERE tl.user_id = ? $dateFilterTL $projFilterTL
    GROUP BY p.id, p.name, p.color
    ORDER BY total_sec DESC
");
$stmt->execute([$uid]); $breakdown = $stmt->fetchAll();

// Daily trend
$stmt = $db->prepare("
    SELECT DATE(start_time) as day, SUM(duration_seconds) as total
    FROM time_logs
    WHERE user_id = ? $dateFilterRaw $projFilterRaw
    GROUP BY day ORDER BY day
");
$stmt->execute([$uid]); $daily = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$totalSec = array_sum(array_column($breakdown,'total_sec'));
$maxSec   = max(array_column($breakdown,'total_sec') ?: [1]);
$maxDay   = max(array_values($daily) ?: [1]);

// Saved reports
$reports = $db->prepare("SELECT r.*, p.name as pname FROM reports r LEFT JOIN projects p ON r.project_id=p.id WHERE r.user_id=? ORDER BY r.report_date DESC LIMIT 20");
$reports->execute([$uid]); $reports = $reports->fetchAll();

$projects = $db->prepare("SELECT id, name FROM projects WHERE user_id=? ORDER BY name");
$projects->execute([$uid]); $projects = $projects->fetchAll();

$csrf = generateCSRF();
include __DIR__ . '/includes/header.php';
?>

<!-- Controls -->
<div class="d-flex justify-between align-center mb-24" style="flex-wrap:wrap;gap:12px">
  <form method="GET" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
    <div class="tabs" style="margin:0">
      <?php foreach (['7'=>'7D','14'=>'2W','30'=>'30D','90'=>'3M','365'=>'1Y'] as $v=>$l): ?>
        <button type="submit" name="range" value="<?=$v?>" class="tab <?=$range==$v?'active':''?>"><?=$l?></button>
      <?php endforeach; ?>
    </div>
    <select name="project" class="form-control" style="width:auto" onchange="this.form.submit()">
      <option value="">All Projects</option>
      <?php foreach ($projects as $p): ?>
        <option value="<?=$p['id']?>" <?=$projF==$p['id']?'selected':''?>><?=sanitize($p['name'])?></option>
      <?php endforeach; ?>
    </select>
    <input type="hidden" name="range" value="<?=$range?>">
  </form>
  <button class="btn btn-primary" onclick="openModal('createReport')">+ Save Report</button>
</div>

<!-- Summary Stats -->
<div class="stats-grid" style="grid-template-columns:repeat(3,1fr)">
  <div class="stat-card blue">
    <div class="icon">⏱</div>
    <div class="label">Total Time</div>
    <div class="value"><?=formatHours($totalSec)?>h</div>
    <div class="sub"><?=formatDuration($totalSec)?></div>
  </div>
  <div class="stat-card green">
    <div class="icon">◫</div>
    <div class="label">Projects</div>
    <div class="value"><?=count($breakdown)?></div>
    <div class="sub">in this period</div>
  </div>
  <div class="stat-card orange">
    <div class="icon">📅</div>
    <div class="label">Avg / Day</div>
    <?php $avgSec = count($daily) > 0 ? round($totalSec / max(1,count($daily))) : 0; ?>
    <div class="value"><?=formatHours($avgSec)?>h</div>
    <div class="sub">active days only</div>
  </div>
</div>

<div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;margin-top:20px" class="report-grid">

  <!-- Daily chart -->
  <div class="card">
    <div class="card-header"><h3>◈ Daily Activity</h3></div>
    <div class="card-body">
      <?php if (empty($daily)): ?>
        <div class="empty-state" style="padding:30px"><p>No data for this period.</p></div>
      <?php else: ?>
        <div style="display:flex;align-items:flex-end;gap:4px;height:130px;overflow-x:auto;padding-bottom:4px">
          <?php foreach ($daily as $day => $sec): ?>
            <?php $pct = round(($sec / $maxDay) * 100); ?>
            <div style="flex-shrink:0;width:28px;display:flex;flex-direction:column;align-items:center;gap:4px">
              <div title="<?=date('M d',strtotime($day))?>: <?=formatDuration($sec)?>"
                   style="width:100%;height:<?=max(4,$pct)?>px;background:var(--gradient-1);border-radius:3px 3px 0 0;opacity:.85;cursor:pointer;transition:opacity .15s"
                   onmouseenter="this.style.opacity=1" onmouseleave="this.style.opacity=.85"></div>
              <span style="font-size:9px;color:var(--text-muted);white-space:nowrap"><?=date('d',strtotime($day))?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Project breakdown -->
  <div class="card">
    <div class="card-header"><h3>◫ By Project</h3></div>
    <div class="card-body">
      <?php if (empty($breakdown)): ?>
        <p class="text-muted text-sm">No data.</p>
      <?php else: ?>
        <?php foreach ($breakdown as $row): ?>
          <?php $pct = $totalSec > 0 ? round(($row['total_sec'] / $totalSec) * 100) : 0; ?>
          <div style="margin-bottom:14px">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px">
              <div style="display:flex;align-items:center;gap:7px;font-size:13px;font-weight:500">
                <span class="project-dot" style="background:<?=sanitize($row['color'])?>"></span>
                <?=sanitize($row['name'])?>
              </div>
              <span style="font-size:12px;color:var(--text-muted)"><?=formatHours($row['total_sec'])?>h</span>
            </div>
            <div class="progress-bar">
              <div class="progress-fill" style="width:<?=$pct?>%;background:<?=sanitize($row['color'])?>"></div>
            </div>
            <div style="font-size:11px;color:var(--text-muted);margin-top:3px"><?=$pct?>% · <?=$row['sessions']?> sessions</div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Saved Reports -->
<div class="card" style="margin-top:20px">
  <div class="card-header"><h3>◈ Saved Reports</h3></div>
  <div class="table-wrap">
    <?php if (empty($reports)): ?>
      <div class="empty-state" style="padding:40px">
        <p>No saved reports yet.</p>
        <button class="btn btn-primary btn-sm" onclick="openModal('createReport')">+ Create Report</button>
      </div>
    <?php else: ?>
      <table>
        <thead><tr><th>Title</th><th>Project</th><th>Date</th><th>Hours</th><th>Notes</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($reports as $r): ?>
            <tr>
              <td class="font-bold"><?=sanitize($r['title'])?></td>
              <td class="text-sm"><?=sanitize($r['pname'] ?? '—')?></td>
              <td class="text-sm text-muted"><?=date('M d, Y',strtotime($r['report_date']))?></td>
              <td class="font-bold text-accent"><?=$r['total_hours']?>h</td>
              <td class="text-sm text-secondary" style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=sanitize($r['content']??'—')?></td>
              <td>
                <form method="POST" onsubmit="return confirm('Delete report?')" style="display:inline">
                  <input type="hidden" name="csrf_token" value="<?=$csrf?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?=$r['id']?>">
                  <button class="btn btn-icon btn-ghost btn-sm">✕</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<!-- Create Report Modal -->
<div class="modal-overlay" id="createReport">
  <div class="modal">
    <div class="modal-header">
      <h3>+ Save Report</h3>
      <button class="modal-close" onclick="closeModal('createReport')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?=$csrf?>">
      <input type="hidden" name="action" value="create">
      <div class="form-group">
        <label>Report Title *</label>
        <input type="text" name="title" class="form-control" placeholder="e.g. Week 13 Summary" required/>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Project</label>
          <select name="project_id" class="form-control">
            <option value="">All Projects</option>
            <?php foreach ($projects as $p): ?>
              <option value="<?=$p['id']?>"><?=sanitize($p['name'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Date</label>
          <input type="date" name="report_date" class="form-control" value="<?=date('Y-m-d')?>" required/>
        </div>
      </div>
      <div class="form-group">
        <label>Total Hours</label>
        <input type="number" name="total_hours" class="form-control" step="0.25" min="0" value="<?=formatHours($totalSec)?>"/>
      </div>
      <div class="form-group">
        <label>Notes / Summary</label>
        <textarea name="content" class="form-control" placeholder="What was accomplished this period?"></textarea>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px">
        <button type="button" class="btn btn-ghost" onclick="closeModal('createReport')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Report</button>
      </div>
    </form>
  </div>
</div>

<style>
@media (max-width:768px) { .report-grid { grid-template-columns:1fr !important; } }
</style>

<script>
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if(e.target===m) closeModal(m.id); }));
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

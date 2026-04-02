<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();

$db  = getDB();
$uid = $_SESSION['user_id'];

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRF($_POST['csrf_token'] ?? '')) {
        flash('error', 'Invalid request.'); header('Location: projects.php'); exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name   = trim($_POST['name'] ?? '');
        $desc   = trim($_POST['description'] ?? '');
        $color  = $_POST['color'] ?? '#4f9cf9';
        $status = $_POST['status'] ?? 'active';
        $dl     = $_POST['deadline'] ?: null;

        if (empty($name)) { flash('error', 'Project name is required.'); }
        else {
            $stmt = $db->prepare("INSERT INTO projects (user_id, name, description, color, status, deadline) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$uid, $name, $desc, $color, $status, $dl]);
            flash('success', 'Project "' . $name . '" created successfully!');
        }
        header('Location: projects.php'); exit;
    }

    if ($action === 'edit') {
        $id     = (int)($_POST['id'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $desc   = trim($_POST['description'] ?? '');
        $color  = $_POST['color'] ?? '#4f9cf9';
        $status = $_POST['status'] ?? 'active';
        $dl     = $_POST['deadline'] ?: null;

        if ($name && $id) {
            $stmt = $db->prepare("UPDATE projects SET name=?, description=?, color=?, status=?, deadline=? WHERE id=? AND user_id=?");
            $stmt->execute([$name, $desc, $color, $status, $dl, $id, $uid]);
            flash('success', 'Project updated.');
        }
        header('Location: projects.php'); exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $db->prepare("DELETE FROM projects WHERE id=? AND user_id=?");
        $stmt->execute([$id, $uid]);
        flash('success', 'Project deleted.');
        header('Location: projects.php'); exit;
    }
}

// Filter
$filter = $_GET['status'] ?? 'all';
$where  = $filter !== 'all' ? "AND status = " . $db->quote($filter) : '';
$stmt = $db->prepare("SELECT p.*, (SELECT COALESCE(SUM(duration_seconds),0) FROM time_logs WHERE project_id = p.id) as total_sec FROM projects p WHERE user_id = ? $where ORDER BY created_at DESC");
$stmt->execute([$uid]);
$projects = $stmt->fetchAll();

$csrf   = generateCSRF();
$colors = ['#4f9cf9','#7c6af7','#f97b4f','#3ecf8e','#f9c94f','#f96060','#9b59b6','#1abc9c','#e67e22','#2980b9'];

include __DIR__ . '/includes/header.php';
?>

<!-- Header bar -->
<div class="d-flex justify-between align-center mb-24">
  <div>
    <div class="text-muted text-sm"><?= count($projects) ?> project<?= count($projects) != 1 ? 's' : '' ?></div>
  </div>
  <div class="d-flex gap-8">
    <div class="tabs" style="margin:0;padding:4px;gap:4px">
      <?php foreach (['all','active','paused','completed','archived'] as $s): ?>
        <a href="?status=<?= $s ?>" class="tab <?= $filter === $s ? 'active' : '' ?>" style="flex:unset;padding:6px 14px;font-size:13px"><?= ucfirst($s) ?></a>
      <?php endforeach; ?>
    </div>
    <button class="btn btn-primary" onclick="openModal('createModal')">+ New Project</button>
  </div>
</div>

<!-- Projects grid -->
<?php if (empty($projects)): ?>
  <div class="empty-state">
    <div class="icon">◫</div>
    <h4>No projects found</h4>
    <p>Create your first project to start tracking time.</p>
    <button class="btn btn-primary" onclick="openModal('createModal')">+ Create Project</button>
  </div>
<?php else: ?>
  <div class="projects-grid">
    <?php foreach ($projects as $p): ?>
      <div class="project-card" style="--proj-color:<?= sanitize($p['color']) ?>">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:4px">
          <span class="badge badge-<?= $p['status'] ?>"><?= $p['status'] ?></span>
          <span class="text-muted text-xs"><?= date('M d, Y', strtotime($p['created_at'])) ?></span>
        </div>
        <div class="proj-name"><?= sanitize($p['name']) ?></div>
        <div class="proj-desc"><?= sanitize($p['description'] ?: 'No description.') ?></div>

        <div class="proj-meta">
          <span>⏱ <?= formatHours($p['total_sec']) ?>h tracked</span>
          <?php if ($p['deadline']): ?>
            <span>📅 <?= date('M d', strtotime($p['deadline'])) ?></span>
          <?php endif; ?>
        </div>

        <div class="proj-actions">
          <button class="btn btn-ghost btn-sm"
            onclick="openEdit(<?= htmlspecialchars(json_encode($p)) ?>)">✎ Edit</button>
          <form method="POST" style="display:inline" onsubmit="return confirm('Delete this project?')">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $p['id'] ?>">
            <button class="btn btn-danger btn-sm">✕ Delete</button>
          </form>
          <a href="timer.php?project_id=<?= $p['id'] ?>" class="btn btn-success btn-sm">▶ Track</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Create Modal -->
<div class="modal-overlay" id="createModal">
  <div class="modal">
    <div class="modal-header">
      <h3>◫ New Project</h3>
      <button class="modal-close" onclick="closeModal('createModal')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="create">

      <div class="form-group">
        <label>Project Name *</label>
        <input type="text" name="name" class="form-control" placeholder="e.g. Website Redesign" required />
      </div>
      <div class="form-group">
        <label>Description</label>
        <textarea name="description" class="form-control" placeholder="Brief description..."></textarea>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Status</label>
          <select name="status" class="form-control">
            <option value="active">Active</option>
            <option value="paused">Paused</option>
            <option value="completed">Completed</option>
          </select>
        </div>
        <div class="form-group">
          <label>Deadline</label>
          <input type="date" name="deadline" class="form-control" />
        </div>
      </div>
      <div class="form-group">
        <label>Project Color</label>
        <div class="color-picker-row" id="createColors">
          <?php foreach ($colors as $c): ?>
            <div class="color-swatch <?= $c === '#4f9cf9' ? 'selected' : '' ?>"
                 style="background:<?= $c ?>"
                 data-color="<?= $c ?>"
                 onclick="selectColor(this,'createColorInput')"></div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="color" id="createColorInput" value="#4f9cf9">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px">
        <button type="button" class="btn btn-ghost" onclick="closeModal('createModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Create Project</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
  <div class="modal">
    <div class="modal-header">
      <h3>✎ Edit Project</h3>
      <button class="modal-close" onclick="closeModal('editModal')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="editId">

      <div class="form-group">
        <label>Project Name *</label>
        <input type="text" name="name" id="editName" class="form-control" required />
      </div>
      <div class="form-group">
        <label>Description</label>
        <textarea name="description" id="editDesc" class="form-control"></textarea>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Status</label>
          <select name="status" id="editStatus" class="form-control">
            <option value="active">Active</option>
            <option value="paused">Paused</option>
            <option value="completed">Completed</option>
            <option value="archived">Archived</option>
          </select>
        </div>
        <div class="form-group">
          <label>Deadline</label>
          <input type="date" name="deadline" id="editDeadline" class="form-control" />
        </div>
      </div>
      <div class="form-group">
        <label>Project Color</label>
        <div class="color-picker-row" id="editColors">
          <?php foreach ($colors as $c): ?>
            <div class="color-swatch"
                 style="background:<?= $c ?>"
                 data-color="<?= $c ?>"
                 onclick="selectColor(this,'editColorInput')"></div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="color" id="editColorInput" value="#4f9cf9">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px">
        <button type="button" class="btn btn-ghost" onclick="closeModal('editModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
const colors = <?= json_encode($colors) ?>;

function openModal(id) {
  document.getElementById(id).classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeModal(id) {
  document.getElementById(id).classList.remove('open');
  document.body.style.overflow = '';
}
function selectColor(el, inputId) {
  el.closest('.color-picker-row').querySelectorAll('.color-swatch').forEach(s => s.classList.remove('selected'));
  el.classList.add('selected');
  document.getElementById(inputId).value = el.dataset.color;
}
function openEdit(p) {
  document.getElementById('editId').value = p.id;
  document.getElementById('editName').value = p.name;
  document.getElementById('editDesc').value = p.description || '';
  document.getElementById('editStatus').value = p.status;
  document.getElementById('editDeadline').value = p.deadline || '';
  document.getElementById('editColorInput').value = p.color;
  document.querySelectorAll('#editColors .color-swatch').forEach(s => {
    s.classList.toggle('selected', s.dataset.color === p.color);
  });
  openModal('editModal');
}
document.querySelectorAll('.modal-overlay').forEach(m => {
  m.addEventListener('click', function(e) {
    if (e.target === this) closeModal(this.id);
  });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

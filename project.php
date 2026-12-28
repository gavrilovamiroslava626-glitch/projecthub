<?php
require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';
require_login();

$user = current_user();
$action = $_GET['action'] ?? '';

// Создание проекта
if ($action === 'new' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $title = trim($_POST['title'] ?? '');
    if ($title === '') die('Название обязательно');
    $stmt = $pdo->prepare(
        'INSERT INTO projects (title, description, owner_id, deadline) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$title, $_POST['description'] ?? '', $user['id'], $_POST['deadline'] ?: null]);
    $projectId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO project_members (project_id, user_id) VALUES (?, ?)')
        ->execute([$projectId, $user['id']]);
    header('Location: /project.php?id=' . $projectId);
    exit;
}

// Редактирование проекта
if ($action === 'edit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $projectId = (int)($_POST['project_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = $_POST['description'] ?? '';
    $deadline = $_POST['deadline'] ?: null;
    if ($title === '') die('Название обязательно');
    $stmt = $pdo->prepare('SELECT owner_id FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $p = $stmt->fetch();
    if (!$p || ($p['owner_id'] != $user['id'] && $user['role'] !== 'admin')) {
        http_response_code(403); die('403 Forbidden');
    }
    $pdo->prepare('UPDATE projects SET title = ?, description = ?, deadline = ? WHERE id = ?')
        ->execute([$title, $description, $deadline, $projectId]);
    header('Location: /project.php?id=' . $projectId);
    exit;
}

// Архивация / восстановление
if ($action === 'archive' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $projectId = (int)($_POST['project_id'] ?? 0);
    $to = $_POST['to'] === 'active' ? 'active' : 'archived';
    $stmt = $pdo->prepare('SELECT owner_id FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $p = $stmt->fetch();
    if (!$p || ($p['owner_id'] != $user['id'] && $user['role'] !== 'admin')) {
        http_response_code(403); die('403 Forbidden');
    }
    $pdo->prepare('UPDATE projects SET status = ? WHERE id = ?')->execute([$to, $projectId]);
    header('Location: /project.php?id=' . $projectId);
    exit;
}

// Управление участниками
if ($action === 'members' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $projectId = (int)($_POST['project_id'] ?? 0);
    $op = $_POST['op'] ?? '';
    $targetUserId = (int)($_POST['user_id'] ?? 0);

    $stmt = $pdo->prepare('SELECT owner_id FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $p = $stmt->fetch();
    if (!$p || ($p['owner_id'] != $user['id'] && $user['role'] !== 'admin')) {
        http_response_code(403); die('403 Forbidden');
    }

    if ($op === 'add' && $targetUserId) {
        $pdo->prepare('INSERT IGNORE INTO project_members (project_id, user_id) VALUES (?, ?)')
            ->execute([$projectId, $targetUserId]);
    } elseif ($op === 'remove' && $targetUserId) {
        if ($targetUserId != (int)$p['owner_id']) {
            $pdo->prepare('DELETE FROM project_members WHERE project_id = ? AND user_id = ?')
                ->execute([$projectId, $targetUserId]);
        }
    }
    header('Location: /project.php?id=' . $projectId);
    exit;
}

// Форма создания
if ($action === 'new') {
    $title = 'Новый проект — ProjectHub';
    require __DIR__ . '/templates/header.php';
    ?>
    <h1>Новый проект</h1>
    <form method="post" class="form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <label>Название<input type="text" name="title" required></label>
      <label>Описание<textarea name="description"></textarea></label>
      <label>Дедлайн<input type="date" name="deadline"></label>
      <button type="submit">Создать</button>
    </form>
    <?php
    require __DIR__ . '/templates/footer.php';
    exit;
}

// Канбан-доска
$projectId = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM projects WHERE id = ?');
$stmt->execute([$projectId]);
$project = $stmt->fetch();
if (!$project) { http_response_code(404); die('Проект не найден'); }

$access = $project['owner_id'] == $user['id'] || $user['role'] === 'admin';
if (!$access) {
    $stmt = $pdo->prepare('SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?');
    $stmt->execute([$projectId, $user['id']]);
    $access = (bool)$stmt->fetch();
}
if (!$access) { http_response_code(403); die('403 Forbidden'); }

$stmt = $pdo->prepare('SELECT * FROM tasks WHERE project_id = ? ORDER BY created_at');
$stmt->execute([$projectId]);
$tasks = $stmt->fetchAll();
$columns = ['todo' => 'To Do', 'in_progress' => 'In Progress', 'done' => 'Done'];

// Участники и кандидаты
$membersStmt = $pdo->prepare(
    'SELECT u.id, u.login, u.full_name, pm.role_in_project
     FROM project_members pm JOIN users u ON u.id = pm.user_id
     WHERE pm.project_id = ? ORDER BY u.full_name'
);
$membersStmt->execute([$projectId]);
$members = $membersStmt->fetchAll();

$memberIds = array_column($members, 'id');
$allUsers = $pdo->query('SELECT id, login, full_name FROM users ORDER BY full_name')->fetchAll();
$candidates = array_filter($allUsers, fn($u) => !in_array($u['id'], $memberIds));

$isOwner = $project['owner_id'] == $user['id'] || $user['role'] === 'admin';

// Собираем имена исполнителей для карточек
$assignees = [];
if ($tasks) {
    $assigneeIds = array_unique(array_column($tasks, 'assignee_id'));
    $assigneeIds = array_values(array_filter($assigneeIds));
    if ($assigneeIds) {
        $placeholders = implode(',', array_fill(0, count($assigneeIds), '?'));
        $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id IN ($placeholders)");
        $stmt->execute($assigneeIds);
        foreach ($stmt->fetchAll() as $u) {
            $assignees[$u['id']] = $u['full_name'];
        }
    }
}

$title = $project['title'] . ' — ProjectHub';
require __DIR__ . '/templates/header.php';
?>
<h1>
  <?= e($project['title']) ?>
  <?php if ($project['status'] === 'archived'): ?>
    <span class="badge archived">архив</span>
  <?php endif; ?>
  <?php if ($isOwner): ?>
    <button onclick="document.getElementById('edit-form').style.display='block'" style="margin-left:16px;font-size:14px;">Редактировать</button>
  <?php endif; ?>
</h1>
<p><?= e($project['description']) ?></p>

<?php if ($isOwner): ?>
<div id="edit-form" style="display:none;background:#fff;padding:16px;border-radius:8px;margin:16px 0;">
  <h3>Редактировать проект</h3>
  <form method="post" action="?action=edit" class="form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
    <label>Название<input type="text" name="title" value="<?= e($project['title']) ?>" required></label>
    <label>Описание<textarea name="description"><?= e($project['description']) ?></textarea></label>
    <label>Дедлайн<input type="date" name="deadline" value="<?= e($project['deadline']) ?>"></label>
    <button type="submit">Сохранить</button>
    <button type="button" onclick="document.getElementById('edit-form').style.display='none'" style="background:#999;">Отмена</button>
  </form>
</div>

<div class="project-actions" style="margin:16px 0;">
  <?php if ($project['status'] === 'active'): ?>
    <form method="post" action="?action=archive" class="inline">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
      <input type="hidden" name="to" value="archived">
      <button type="submit" class="btn" style="background:#7f8c8d;">В архив</button>
    </form>
  <?php else: ?>
    <form method="post" action="?action=archive" class="inline">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
      <input type="hidden" name="to" value="active">
      <button type="submit" class="btn" style="background:#27ae60;">Восстановить из архива</button>
    </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<h2>Участники</h2>
<ul class="member-list">
  <?php foreach ($members as $m): ?>
    <li>
      <span><?= e($m['full_name']) ?> (<?= e($m['login']) ?>)</span>
      <?php if ((int)$m['id'] === (int)$project['owner_id']): ?>
        <em class="owner-tag">владелец</em>
      <?php endif; ?>
      <?php if ($isOwner && (int)$m['id'] !== (int)$project['owner_id']): ?>
        <form method="post" action="?action=members" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
          <input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="op" value="remove">
          <button type="submit" class="danger">убрать</button>
        </form>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
</ul>

<?php if ($isOwner && $candidates): ?>
<form method="post" action="?action=members" class="form" style="max-width:420px;">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="project_id" value="<?= (int)$project['id'] ?>">
  <input type="hidden" name="op" value="add">
  <label>Добавить участника
    <select name="user_id">
      <?php foreach ($candidates as $c): ?>
        <option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?> (<?= e($c['login']) ?>)</option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit">Добавить</button>
</form>
<?php endif; ?>

<div class="kanban" data-project="<?= (int)$projectId ?>">
  <?php foreach ($columns as $key => $label): ?>
    <div class="column" data-status="<?= e($key) ?>">
      <h3><?= e($label) ?></h3>
      <div class="cards">
        <?php foreach ($tasks as $t): if ($t['status'] !== $key) continue; ?>
          <div class="card" data-id="<?= (int)$t['id'] ?>" draggable="true">
            <a href="/task.php?id=<?= (int)$t['id'] ?>" class="card-link"><strong><?= e($t['title']) ?></strong></a>
            <div class="meta">
              <span class="priority <?= e($t['priority']) ?>"><?= e($t['priority']) ?></span>
              <?php if ($t['deadline']): ?><span>до <?= e($t['deadline']) ?></span><?php endif; ?>
            </div>
            <?php if ($t['assignee_id'] && isset($assignees[$t['assignee_id']])): ?>
              <div class="assignee"> <?= e($assignees[$t['assignee_id']]) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<form id="new-task-form" class="form">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="text" name="title" placeholder="Новая задача" required>
  <label>Приоритет
    <select name="priority">
      <option value="low">Низкий</option>
      <option value="medium" selected>Средний</option>
      <option value="high">Высокий</option>
    </select>
  </label>
  <label>Исполнитель
    <select name="assignee_id">
      <option value="">— не назначен —</option>
      <?php foreach ($members as $m): ?>
        <option value="<?= (int)$m['id'] ?>"><?= e($m['full_name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit">Добавить</button>
</form>

<script src="/static/js/board.js"></script>
<?php require __DIR__ . '/templates/footer.php'; ?>
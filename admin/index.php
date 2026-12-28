<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../functions.php';
require_role('admin');

$user = current_user();
$action = $_POST['action'] ?? '';

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if ($action === 'change_role') {
        $id = (int)$_POST['user_id'];
        $role = $_POST['role'];
        if (in_array($role, ['student','teacher','admin'], true)) {
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
        }
    }

    if ($action === 'change_group') {
        $id = (int)$_POST['user_id'];
        $groupId = $_POST['group_id'] === '' ? null : (int)$_POST['group_id'];
        $pdo->prepare('UPDATE users SET group_id = ? WHERE id = ?')->execute([$groupId, $id]);
    }

    if ($action === 'toggle_block') {
        $id = (int)$_POST['user_id'];
        $pdo->prepare('UPDATE users SET is_blocked = 1 - is_blocked WHERE id = ?')->execute([$id]);
    }

    if ($action === 'delete_project') {
        $id = (int)$_POST['project_id'];
        $pdo->prepare('DELETE FROM projects WHERE id = ?')->execute([$id]);
    }

    if ($action === 'toggle_archive') {
        $id = (int)$_POST['project_id'];
        $status = $_POST['status'] === 'active' ? 'archived' : 'active';
        $pdo->prepare('UPDATE projects SET status = ? WHERE id = ?')->execute([$status, $id]);
    }

    if ($action === 'add_group') {
        $name = trim($_POST['name'] ?? '');
        if ($name !== '') {
            $pdo->prepare('INSERT IGNORE INTO `groups` (name) VALUES (?)')->execute([$name]);
        }
    }

    if ($action === 'delete_group') {
        $id = (int)$_POST['group_id'];
        $pdo->prepare('DELETE FROM `groups` WHERE id = ?')->execute([$id]);
    }

    if ($action === 'delete_comment') {
        $id = (int)$_POST['comment_id'];
        $pdo->prepare('DELETE FROM comments WHERE id = ?')->execute([$id]);
    }

    header('Location: /admin/index.php');
    exit;
}

$users = $pdo->query('SELECT u.*, g.name AS group_name FROM users u LEFT JOIN `groups` g ON g.id = u.group_id ORDER BY u.id')->fetchAll();
$projects = $pdo->query('SELECT p.*, u.full_name AS owner FROM projects p JOIN users u ON u.id = p.owner_id ORDER BY p.created_at DESC')->fetchAll();

$groups = $pdo->query('
    SELECT g.*,
        (SELECT COUNT(*) FROM users u WHERE u.group_id = g.id) AS member_count,
        (SELECT GROUP_CONCAT(u.full_name SEPARATOR ", ") FROM users u WHERE u.group_id = g.id) AS member_names
    FROM `groups` g
    ORDER BY g.name
')->fetchAll();

// Комментарии для модерации (последние 50)
$comments = $pdo->query('
    SELECT c.*, u.full_name, u.login, t.title as task_title, p.title as project_title
    FROM comments c
    JOIN users u ON u.id = c.user_id
    JOIN tasks t ON t.id = c.task_id
    JOIN projects p ON p.id = t.project_id
    ORDER BY c.created_at DESC
    LIMIT 50
')->fetchAll();

$stats = [
    'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'projects' => (int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
    'tasks' => (int)$pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn(),
    'comments' => (int)$pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn(),
    'overdue' => (int)$pdo->query('SELECT COUNT(*) FROM tasks WHERE deadline < CURDATE() AND status != "done"')->fetchColumn(),
];

$title = 'Админ-панель — ProjectHub';
require __DIR__ . '/../templates/header.php';
?>
<h1>Админ-панель</h1>

<section class="stats">
  <div class="stat"><span><?= $stats['users'] ?></span>пользователей</div>
  <div class="stat"><span><?= $stats['projects'] ?></span>проектов</div>
  <div class="stat"><span><?= $stats['tasks'] ?></span>задач</div>
  <div class="stat"><span><?= $stats['comments'] ?></span>комментариев</div>
  <div class="stat"><span><?= $stats['overdue'] ?></span>просрочено</div>
</section>

<h2>Пользователи</h2>
<table class="admin-table">
  <thead>
    <tr><th>ID</th><th>Логин</th><th>ФИО</th><th>Роль</th><th>Группа</th><th>Статус</th><th>Действия</th></tr>
  </thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= (int)$u['id'] ?></td>
      <td><?= e($u['login']) ?></td>
      <td><?= e($u['full_name']) ?></td>
      <td>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="change_role">
          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <select name="role" onchange="this.form.submit()">
            <?php foreach (['student','teacher','admin'] as $r): ?>
              <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= $r ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </td>
      <td>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="change_group">
          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <select name="group_id" onchange="this.form.submit()">
            <option value="">— не выбрана —</option>
            <?php foreach ($groups as $g): ?>
              <option value="<?= (int)$g['id'] ?>" <?= $u['group_id'] == $g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </td>
      <td><?= $u['is_blocked'] ? 'заблокирован' : 'активен' ?></td>
      <td>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="toggle_block">
          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <button type="submit"><?= $u['is_blocked'] ? 'Разблокировать' : 'Заблокировать' ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<h2>Проекты</h2>
<table class="admin-table">
  <thead>
    <tr><th>ID</th><th>Название</th><th>Владелец</th><th>Статус</th><th>Действия</th></tr>
  </thead>
  <tbody>
  <?php foreach ($projects as $p): ?>
    <tr>
      <td><?= (int)$p['id'] ?></td>
      <td><a href="/project.php?id=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a></td>
      <td><?= e($p['owner']) ?></td>
      <td><?= $p['status'] === 'archived' ? 'архив' : 'активен' ?></td>
      <td>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="toggle_archive">
          <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
          <input type="hidden" name="status" value="<?= e($p['status']) ?>">
          <button type="submit" class="btn-archive"><?= $p['status'] === 'active' ? 'В архив' : 'Восстановить' ?></button>
        </form>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete_project">
          <input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>">
          <button type="submit" class="danger" onclick="return confirm('Удалить проект?')">Удалить</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<h2>Комментарии (последние 50)</h2>
<table class="admin-table">
  <thead>
    <tr><th>ID</th><th>Автор</th><th>Задача</th><th>Проект</th><th>Текст</th><th>Дата</th><th>Действия</th></tr>
  </thead>
  <tbody>
  <?php foreach ($comments as $c): ?>
    <tr>
      <td><?= (int)$c['id'] ?></td>
      <td><?= e($c['full_name']) ?> (<?= e($c['login']) ?>)</td>
      <td><a href="/task.php?id=<?= (int)$c['task_id'] ?>"><?= e($c['task_title']) ?></a></td>
      <td><?= e($c['project_title']) ?></td>
      <td style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= e(mb_substr($c['text'], 0, 100)) ?></td>
      <td><?= e(date('d.m.Y H:i', strtotime($c['created_at']))) ?></td>
      <td>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete_comment">
          <input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">
          <button type="submit" class="danger" onclick="return confirm('Удалить комментарий?')">Удалить</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<h2>Управление группами</h2>
<form method="post" class="form" style="max-width:420px;margin-bottom:16px;">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="action" value="add_group">
  <label>Новая группа<input type="text" name="name" required></label>
  <button type="submit">Добавить</button>
</form>

<table class="admin-table">
  <thead>
    <tr><th>ID</th><th>Название</th><th>Участников</th><th>Состав</th><th>Действия</th></tr>
  </thead>
  <tbody>
  <?php foreach ($groups as $g): ?>
    <tr>
      <td><?= (int)$g['id'] ?></td>
      <td><?= e($g['name']) ?></td>
      <td><b><?= (int)$g['member_count'] ?></b></td>
      <td><?= e($g['member_names'] ?? '—') ?></td>
      <td>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete_group">
          <input type="hidden" name="group_id" value="<?= (int)$g['id'] ?>">
          <button type="submit" class="danger">Удалить</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<?php require __DIR__ . '/../templates/footer.php'; ?>


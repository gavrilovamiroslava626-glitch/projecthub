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

    if ($action === 'toggle_block') {
        $id = (int)$_POST['user_id'];
        $pdo->prepare('UPDATE users SET is_blocked = 1 - is_blocked WHERE id = ?')->execute([$id]);
    }

    if ($action === 'delete_project') {
        $id = (int)$_POST['project_id'];
        $pdo->prepare('DELETE FROM projects WHERE id = ?')->execute([$id]);
    }

    if ($action === 'add_group') {
        $name = trim($_POST['name'] ?? '');
        if ($name !== '') {
            $pdo->prepare('INSERT IGNORE INTO groups (name) VALUES (?)')->execute([$name]);
        }
    }

    if ($action === 'delete_group') {
        $id = (int)$_POST['group_id'];
        $pdo->prepare('DELETE FROM groups WHERE id = ?')->execute([$id]);
    }

    header('Location: /admin/index.php');
    exit;
}

$users = $pdo->query('SELECT u.*, g.name AS group_name FROM users u LEFT JOIN groups g ON g.id = u.group_id ORDER BY u.id')->fetchAll();
$projects = $pdo->query('SELECT p.*, u.full_name AS owner FROM projects p JOIN users u ON u.id = p.owner_id ORDER BY p.created_at DESC')->fetchAll();
$groups = $pdo->query('SELECT * FROM groups ORDER BY name')->fetchAll();

$stats = [
    'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'projects' => (int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
    'tasks' => (int)$pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn(),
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
      <td><?= e($u['group_name'] ?? '—') ?></td>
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
<?php
require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';
require_login();

$user = current_user();
$taskId = (int)($_GET['id'] ?? 0);

// Задача + проект
$stmt = $pdo->prepare(
    'SELECT t.*, p.title AS project_title, p.owner_id AS project_owner, p.id AS project_id
     FROM tasks t JOIN projects p ON p.id = t.project_id
     WHERE t.id = ?'
);
$stmt->execute([$taskId]);
$task = $stmt->fetch();
if (!$task) { http_response_code(404); die('Задача не найдена'); }

// Проверка доступа к проекту
$access = $task['project_owner'] == $user['id'] || $user['role'] === 'admin';
if (!$access) {
    $stmt = $pdo->prepare('SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?');
    $stmt->execute([$task['project_id'], $user['id']]);
    $access = (bool)$stmt->fetch();
}
if (!$access) { http_response_code(403); die('403 Forbidden'); }

// Исполнитель задачи
$assigneeName = null;
if ($task['assignee_id']) {
    $stmt = $pdo->prepare('SELECT full_name FROM users WHERE id = ?');
    $stmt->execute([$task['assignee_id']]);
    $a = $stmt->fetch();
    $assigneeName = $a ? $a['full_name'] : null;
}

// Добавление комментария
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_comment') {
    check_csrf();
    $text = trim($_POST['text'] ?? '');
    if ($text !== '') {
        $pdo->prepare('INSERT INTO comments (task_id, user_id, text) VALUES (?, ?, ?)')
            ->execute([$taskId, $user['id'], $text]);
    }
    header('Location: /task.php?id=' . $taskId);
    exit;
}

// Удаление комментария
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_comment') {
    check_csrf();
    $commentId = (int)($_POST['comment_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT user_id FROM comments WHERE id = ? AND task_id = ?');
    $stmt->execute([$commentId, $taskId]);
    $c = $stmt->fetch();
    if ($c && ($c['user_id'] == $user['id'] || $user['role'] === 'admin')) {
        $pdo->prepare('DELETE FROM comments WHERE id = ?')->execute([$commentId]);
    }
    header('Location: /task.php?id=' . $taskId);
    exit;
}

// Загрузка файла
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_file') {
    check_csrf();
    if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $originalName = $_FILES['file']['name'];
        $tmpPath = $_FILES['file']['tmp_name'];
        $fileSize = $_FILES['file']['size'];
        
        // Проверка размера (5 МБ)
        if ($fileSize > 5 * 1024 * 1024) {
            die('Файл слишком большой (максимум 5 МБ)');
        }
        
        // Генерируем уникальное имя
        $ext = pathinfo($originalName, PATHINFO_EXTENSION);
        $newName = bin2hex(random_bytes(16)) . '.' . $ext;
        $destPath = $uploadDir . $newName;
        
        if (move_uploaded_file($tmpPath, $destPath)) {
            $pdo->prepare('INSERT INTO attachments (task_id, filename, path) VALUES (?, ?, ?)')
                ->execute([$taskId, $originalName, $newName]);
        }
    }
    header('Location: /task.php?id=' . $taskId);
    exit;
}

// Удаление файла
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_file') {
    check_csrf();
    $fileId = (int)($_POST['file_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT path FROM attachments WHERE id = ? AND task_id = ?');
    $stmt->execute([$fileId, $taskId]);
    $f = $stmt->fetch();
    if ($f) {
        $filePath = __DIR__ . '/uploads/' . $f['path'];
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        $pdo->prepare('DELETE FROM attachments WHERE id = ?')->execute([$fileId]);
    }
    header('Location: /task.php?id=' . $taskId);
    exit;
}

// Список комментариев
$stmt = $pdo->prepare(
    'SELECT c.*, u.full_name, u.login
     FROM comments c JOIN users u ON u.id = c.user_id
     WHERE c.task_id = ? ORDER BY c.created_at ASC'
);
$stmt->execute([$taskId]);
$comments = $stmt->fetchAll();

// Список файлов
$stmt = $pdo->prepare('SELECT * FROM attachments WHERE task_id = ? ORDER BY uploaded_at DESC');
$stmt->execute([$taskId]);
$attachments = $stmt->fetchAll();

$statusLabels = ['todo' => 'To Do', 'in_progress' => 'In Progress', 'done' => 'Done'];
$title = $task['title'] . ' — ProjectHub';
require __DIR__ . '/templates/header.php';
?>
<h1><?= e($task['title']) ?></h1>
<p><a href="/project.php?id=<?= (int)$task['project_id'] ?>">К проекту «<?= e($task['project_title']) ?>»</a></p>

<div class="task-details">
  <p><b>Статус:</b> <?= e($statusLabels[$task['status']] ?? $task['status']) ?></p>
  <p><b>Приоритет:</b> <span class="priority <?= e($task['priority']) ?>"><?= e($task['priority']) ?></span></p>
  <?php if ($task['deadline']): ?><p><b>Дедлайн:</b> до <?= e($task['deadline']) ?></p><?php endif; ?>
  <?php if ($assigneeName): ?><p><b>Исполнитель:</b> <?= e($assigneeName) ?></p><?php endif; ?>
  <?php if ($task['description']): ?><p><b>Описание:</b> <?= e($task['description']) ?></p><?php endif; ?>
</div>

<h2>Файлы (<?= count($attachments) ?>)</h2>
<div class="file-list">
  <?php if (!$attachments): ?>
    <p class="empty">Файлов нет.</p>
  <?php endif; ?>
  <?php foreach ($attachments as $a): ?>
    <div class="file-item">
      <a href="/uploads/<?= e($a['path']) ?>" download class="file-link"><?= e($a['filename']) ?></a>
      <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="delete_file">
        <input type="hidden" name="file_id" value="<?= (int)$a['id'] ?>">
        <button type="submit" class="danger">удалить</button>
      </form>
    </div>
  <?php endforeach; ?>
</div>

<form method="post" enctype="multipart/form-data" class="form">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="action" value="upload_file">
  <label>Загрузить файл
    <input type="file" name="file" required>
  </label>
  <button type="submit">Загрузить</button>
</form>

<h2>Обсуждение (<?= count($comments) ?>)</h2>
<div class="comment-list">
  <?php if (!$comments): ?>
    <p class="empty">Комментариев пока нет. Напишите первый.</p>
  <?php endif; ?>
  <?php foreach ($comments as $c): ?>
    <div class="comment">
      <div class="comment-head">
        <strong><?= e($c['full_name']) ?></strong>
        <span class="comment-date"><?= e(date('d.m.Y H:i', strtotime($c['created_at']))) ?></span>
        <?php if ($c['user_id'] == $user['id'] || $user['role'] === 'admin'): ?>
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete_comment">
            <input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">
            <button type="submit" class="danger">удалить</button>
          </form>
        <?php endif; ?>
      </div>
      <div class="comment-body"><?= nl2br(e($c['text'])) ?></div>
    </div>
  <?php endforeach; ?>
</div>

<form method="post" class="form">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="action" value="add_comment">
  <label>Новый комментарий
    <textarea name="text" rows="3" required></textarea>
  </label>
  <button type="submit">Отправить</button>
</form>
<?php require __DIR__ . '/templates/footer.php'; ?>





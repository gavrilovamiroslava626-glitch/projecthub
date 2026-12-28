<?php
require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';
require_login();

$user = current_user();

// Получаем проекты пользователя (где он владелец или участник)
$stmt = $pdo->prepare(
    'SELECT DISTINCT p.* FROM projects p
     LEFT JOIN project_members pm ON pm.project_id = p.id
     WHERE p.status = "active"
       AND (p.owner_id = ? OR pm.user_id = ?)
     ORDER BY p.created_at DESC'
);
$stmt->execute([$user['id'], $user['id']]);
$projects = $stmt->fetchAll();

// Считаем задачи по каждому проекту
$projectStats = [];
foreach ($projects as $p) {
    $stmt = $pdo->prepare('
        SELECT 
            COUNT(*) as total,
            SUM(status = "todo") as todo,
            SUM(status = "in_progress") as in_progress,
            SUM(status = "done") as done
        FROM tasks WHERE project_id = ?'
    );
    $stmt->execute([$p['id']]);
    $projectStats[$p['id']] = $stmt->fetch();
}

// Просроченные задачи
$stmt = $pdo->prepare('
    SELECT t.*, p.title as project_title 
    FROM tasks t 
    JOIN projects p ON p.id = t.project_id
    WHERE t.deadline < CURDATE() 
      AND t.status != "done"
      AND (t.assignee_id = ? OR p.owner_id = ?)
    ORDER BY t.deadline ASC
');
$stmt->execute([$user['id'], $user['id']]);
$overdueTasks = $stmt->fetchAll();

// Последняя активность (комментарии и задачи)
$stmt = $pdo->prepare('
    (SELECT c.created_at, u.full_name, "комментарий" as type, 
            CONCAT("В задаче: ", t.title) as description,
            t.id as task_id
     FROM comments c 
     JOIN users u ON u.id = c.user_id
     JOIN tasks t ON t.id = c.task_id
     JOIN projects p ON p.id = t.project_id
     WHERE p.owner_id = ? OR p.id IN (
         SELECT project_id FROM project_members WHERE user_id = ?
     ))
    UNION ALL
    (SELECT t.created_at, u.full_name, "задача" as type,
            CONCAT("В проекте: ", p.title) as description,
            t.id as task_id
     FROM tasks t
     JOIN users u ON u.id = t.assignee_id
     JOIN projects p ON p.id = t.project_id
     WHERE p.owner_id = ? OR p.id IN (
         SELECT project_id FROM project_members WHERE user_id = ?
     ))
    ORDER BY created_at DESC
    LIMIT 10
');
$stmt->execute([$user['id'], $user['id'], $user['id'], $user['id']]);
$activity = $stmt->fetchAll();

$title = 'Дашборд — ProjectHub';
require __DIR__ . '/templates/header.php';
?>
<h1>Дашборд</h1>

<?php if ($overdueTasks): ?>
<section class="overdue-section">
  <h2>Просроченные задачи (<?= count($overdueTasks) ?>)</h2>
  <ul class="task-list">
    <?php foreach ($overdueTasks as $t): ?>
      <li class="overdue-task">
        <a href="/task.php?id=<?= (int)$t['id'] ?>"><?= e($t['title']) ?></a>
        <span class="project-name">в проекте «<?= e($t['project_title']) ?>»</span>
        <span class="deadline">дедлайн: <?= e($t['deadline']) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<section class="projects-progress">
  <h2>Мои проекты</h2>
  <?php if (!$projects): ?>
    <p class="empty">У вас пока нет проектов. <a href="/project.php?action=new">Создать первый</a></p>
  <?php else: ?>
    <div class="project-cards">
      <?php foreach ($projects as $p): 
        $stats = $projectStats[$p['id']];
        $progress = $stats['total'] > 0 ? round(($stats['done'] / $stats['total']) * 100) : 0;
      ?>
        <div class="project-card">
          <h3><a href="/project.php?id=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a></h3>
          <div class="progress-bar">
            <div class="progress-fill" style="width: <?= $progress ?>%"></div>
          </div>
          <div class="progress-stats">
            <span><?= $progress ?>% выполнено</span>
            <span><?= (int)$stats['done'] ?>/<?= (int)$stats['total'] ?> задач</span>
          </div>
          <div class="task-breakdown">
            <span class="todo">To Do: <?= (int)$stats['todo'] ?></span>
            <span class="in-progress">В работе: <?= (int)$stats['in_progress'] ?></span>
            <span class="done">Готово: <?= (int)$stats['done'] ?></span>
          </div>
          <?php if ($p['deadline']): ?>
            <div class="deadline">Дедлайн: <?= e($p['deadline']) ?></div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($activity): ?>
<section class="activity-section">
  <h2>Последняя активность</h2>
  <ul class="activity-list">
    <?php foreach ($activity as $a): ?>
      <li class="activity-item">
        <span class="activity-type"><?= e($a['type']) ?></span>
        <span class="activity-user"><?= e($a['full_name']) ?></span>
        <span class="activity-desc"><?= e($a['description']) ?></span>
        <span class="activity-date"><?= e(date('d.m.Y H:i', strtotime($a['created_at']))) ?></span>
        <a href="/task.php?id=<?= (int)$a['task_id'] ?>" class="activity-link">открыть</a>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php require __DIR__ . '/templates/footer.php'; ?>
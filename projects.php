<?php
require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';
require_login();

$user = current_user();
$stmt = $pdo->prepare(
    'SELECT DISTINCT p.* FROM projects p
     LEFT JOIN project_members pm ON pm.project_id = p.id
     WHERE p.status != "archived"
       AND (p.owner_id = ? OR pm.user_id = ? OR ? = "admin")
     ORDER BY p.created_at DESC'
);
$stmt->execute([$user['id'], $user['id'], $user['role']]);
$projects = $stmt->fetchAll();

$title = 'Проекты — ProjectHub';
require __DIR__ . '/templates/header.php';
?>
<h1>Проекты</h1>
<p><a class="btn" href="/project.php?action=new">+ Новый проект</a></p>
<ul class="project-list">
  <?php foreach ($projects as $p): ?>
    <li>
      <a href="/project.php?id=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a>
      <span class="status"><?= e($p['status']) ?></span>
    </li>
  <?php endforeach; ?>
</ul>
<?php require __DIR__ . '/templates/footer.php'; ?>
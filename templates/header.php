<?php
require_once __DIR__ . '/../functions.php';
$user = current_user();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <title><?= e($title ?? 'ProjectHub') ?></title>
  <link rel="stylesheet" href="/static/css/style.css">
</head>
<body>
<header class="topbar">
  <div class="brand">ProjectHub</div>
  <nav>
    <?php if ($user): ?>
      <a href="/dashboard.php">Дашборд</a>
      <a href="/projects.php">Проекты</a>
      <?php if ($user['role'] === 'admin'): ?>
        <a href="/admin/index.php">Админ-панель</a>
      <?php endif; ?>
      <span class="user-info"><?= e($user['full_name']) ?> (<?= e($user['role']) ?>)</span>
      <a href="/logout.php">Выйти</a>
    <?php else: ?>
      <a href="/login.php">Вход</a>
      <a href="/register.php">Регистрация</a>
    <?php endif; ?>
  </nav>
</header>
<main class="container">
<?php
require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $login = trim($_POST['login'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($login === '' || $fullName === '' || $password === '') {
        $error = 'Заполните все поля';
    } elseif (mb_strlen($password) < 6) {
        $error = 'Пароль минимум 6 символов';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE login = ?');
        $stmt->execute([$login]);
        if ($stmt->fetch()) {
            $error = 'Логин уже занят';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (login, password_hash, full_name, role) VALUES (?, ?, ?, "student")'
            );
            $stmt->execute([$login, $hash, $fullName]);
            header('Location: /login.php?registered=1');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <title>Регистрация — ProjectHub</title>
  <link rel="stylesheet" href="/static/css/style.css">
</head>
<body class="auth-page">
  <form method="post" class="auth-form">
    <h1>Регистрация</h1>
    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <label>Логин<input type="text" name="login" required></label>
    <label>ФИО<input type="text" name="full_name" required></label>
    <label>Пароль<input type="password" name="password" required></label>
    <button type="submit">Создать аккаунт</button>
    <p><a href="/login.php">Уже есть аккаунт? Войти</a></p>
  </form>
</body>
</html>
















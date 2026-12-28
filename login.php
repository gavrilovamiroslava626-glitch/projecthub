<?php
require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM users WHERE login = ?');
    $stmt->execute([$login]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $error = 'Неверный логин или пароль';
    } elseif ((int)$user['is_blocked'] === 1) {
        $error = 'Аккаунт заблокирован';
    } else {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'login' => $user['login'],
            'full_name' => $user['full_name'],
            'role' => $user['role'],
        ];
        header('Location: /projects.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <title>Вход — ProjectHub</title>
  <link rel="stylesheet" href="/static/css/style.css">
</head>
<body class="auth-page">
  <form method="post" class="auth-form">
    <h1>Вход</h1>
    <?php if (!empty($_GET['registered'])): ?>
      <div class="success">Регистрация успешна. Войдите.</div>
    <?php endif; ?>
    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <label>Логин<input type="text" name="login" required></label>
    <label>Пароль<input type="password" name="password" required></label>
    <button type="submit">Войти</button>
    <p><a href="/register.php">Нет аккаунта? Регистрация</a></p>
  </form>
</body>
</html>







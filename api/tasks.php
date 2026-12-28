<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../functions.php';
require_login();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'PATCH') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($_GET['id'] ?? 0);
    $status = $input['status'] ?? '';

    if (!in_array($status, ['todo','in_progress','done'], true)) {
        json_response(['error' => 'Неверный статус'], 400);
    }

    $stmt = $pdo->prepare('SELECT project_id FROM tasks WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) json_response(['error' => 'Задача не найдена'], 404);

    $pdo->prepare('UPDATE tasks SET status = ? WHERE id = ?')->execute([$status, $id]);
    json_response(['ok' => true, 'id' => $id, 'status' => $status]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $projectId = (int)($input['project_id'] ?? 0);
    $title = trim($input['title'] ?? '');
    $priority = $input['priority'] ?? 'medium';
    $assigneeId = $input['assignee_id'] ?? null;

    if ($title === '' || !$projectId) json_response(['error' => 'Некорректные данные'], 400);
    if (!in_array($priority, ['low','medium','high'], true)) {
        json_response(['error' => 'Неверный приоритет'], 400);
    }

    $user = current_user();
    $stmt = $pdo->prepare('SELECT owner_id FROM projects WHERE id = ?');
    $stmt->execute([$projectId]);
    $p = $stmt->fetch();
    if (!$p) json_response(['error' => 'Проект не найден'], 404);

    $stmt = $pdo->prepare('INSERT INTO tasks (project_id, title, status, priority, assignee_id) VALUES (?, ?, "todo", ?, ?)');
    $stmt->execute([$projectId, $title, $priority, $assigneeId]);
    json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
}

json_response(['error' => 'Метод не поддерживается'], 405);
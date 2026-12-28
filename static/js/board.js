document.addEventListener('DOMContentLoaded', () => {
  const kanban = document.querySelector('.kanban');
  const params = new URLSearchParams(window.location.search);
  let projectId = parseInt(params.get('id'));
  if (isNaN(projectId) || projectId <= 0) {
    projectId = kanban ? parseInt(kanban.dataset.project) : 0;
  }

  let dragged = null;
  document.querySelectorAll('.card').forEach(card => {
    card.addEventListener('dragstart', () => {
      dragged = card;
      card.classList.add('dragging');
    });
    card.addEventListener('dragend', () => {
      card.classList.remove('dragging');
      dragged = null;
    });
  });

  document.querySelectorAll('.column').forEach(col => {
    col.addEventListener('dragover', e => e.preventDefault());
    col.addEventListener('drop', async e => {
      e.preventDefault();
      if (!dragged) return;
      col.querySelector('.cards').appendChild(dragged);
      const id = dragged.dataset.id;
      const status = col.dataset.status;
      const res = await fetch(`/api/tasks.php?id=${id}`, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ status }),
      });
      if (!res.ok) alert('Ошибка сохранения статуса');
    });
  });

  const form = document.getElementById('new-task-form');
  if (!form) return;
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const title = form.querySelector('[name="title"]').value.trim();
    if (!title) return;

    const priority = form.querySelector('[name="priority"]').value;
    const assigneeId = form.querySelector('[name="assignee_id"]').value;

    const res = await fetch('/api/tasks.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        project_id: projectId,
        title,
        priority,
        assignee_id: assigneeId ? parseInt(assigneeId) : null,
      }),
    });

    const data = await res.json();
    if (data.ok) location.reload();
    else alert(data.error || 'Ошибка');
  });
});
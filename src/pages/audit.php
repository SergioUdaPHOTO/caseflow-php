<h1>Audit log</h1>
<table>
  <tr><th>When</th><th>Who</th><th>Action</th><th>Ref</th><th>Detail</th></tr>
  <?php foreach ($rows as $row): ?>
    <tr><td><?= h($row['created_at']) ?></td><td><?= h($row['actor_name']) ?></td><td><?= h($row['action']) ?></td><td><?= h($row['ref']) ?></td><td><?= h($row['detail']) ?></td></tr>
  <?php endforeach; ?>
</table>

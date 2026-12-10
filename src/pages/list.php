<h1><?= h($heading) ?></h1>
<table>
  <tr><th>Service Case</th><th>Department</th><th>Customer</th><th>Employee</th><th>Status</th></tr>
  <?php foreach ($rows as $row): ?>
    <tr>
      <td><a href="/app/cases/<?= h($row['id']) ?>"><?= h($row['service_case_number'] ?: ($row['route'] === 'tbo' ? $row['internal_ref'] : 'No Service Case yet')) ?></a></td>
      <td><?= h($row['department'] ?? '—') ?></td>
      <td><?= h($row['customer_name']) ?><div><?= h($row['customer_number']) ?></div></td>
      <td><?= h($row['origin_user_name']) ?><div><?= h($row['origin_location_name']) ?></div></td>
      <td><?php foreach (Rules::pills($row, $user['role']) as [$text, $tone]): ?><span class="pill <?= h($tone) ?>"><?= h($text) ?></span><?php endforeach; ?></td>
    </tr>
  <?php endforeach; ?>
</table>
<?php if (!$rows): ?><p>No Service Cases.</p><?php endif; ?>

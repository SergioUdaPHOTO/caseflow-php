<h1>Reports</h1>
<form method="get" class="panel filters">
  <input type="hidden" name="load" value="1">
  <label>Employee <select name="user_id"><option value="">All</option><?php foreach ($people as $person): ?><option value="<?= h($person['id']) ?>" <?= $filters['user_id'] === $person['id'] ? 'selected' : '' ?>><?= h($person['display_name']) ?></option><?php endforeach; ?></select></label>
  <label>Location <select name="location_id"><option value="">All</option><?php foreach ($locations as $location): ?><option value="<?= h($location['id']) ?>" <?= $filters['location_id'] === $location['id'] ? 'selected' : '' ?>><?= h($location['name']) ?></option><?php endforeach; ?></select></label>
  <label>From <input type="date" name="from" value="<?= h($filters['from']) ?>"></label>
  <label>To <input type="date" name="to" value="<?= h($filters['to']) ?>"></label>
  <label>Resolution
    <select name="outcome">
      <option value="">All</option>
      <option value="just" <?= $filters['outcome'] === 'just' ? 'selected' : '' ?>>Just</option>
      <option value="unjust" <?= $filters['outcome'] === 'unjust' ? 'selected' : '' ?>>Unjust</option>
      <option value="unqualified" <?= $filters['outcome'] === 'unqualified' ? 'selected' : '' ?>>Unqualified</option>
    </select>
  </label>
  <label>Reason <select name="reason_id"><option value="">All</option><?php foreach ($reasons as $reason): ?><option value="<?= h($reason['id']) ?>" <?= $filters['reason_id'] === $reason['id'] ? 'selected' : '' ?>><?= h($reason['name']) ?></option><?php endforeach; ?></select></label>
  <label>Category <select name="category_id"><option value="">All</option><?php foreach ($categories as $category): ?><option value="<?= h($category['id']) ?>" <?= $filters['category_id'] === $category['id'] ? 'selected' : '' ?>><?= h($category['name']) ?></option><?php endforeach; ?></select></label>
  <button>Load report</button>
</form>
<?php if (isset($_GET['load'])): $heading = 'Service Cases'; ?><p><?= count($rows) ?> Service Cases</p><?php require __DIR__ . '/list.php'; endif; ?>

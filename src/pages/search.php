<h1>Search</h1>
<?php if ($removed !== ''): ?><div class="panel"><p><?= h($removed) ?></p></div><?php endif; ?>
<?php if ($q !== '' && !$rows && $removed === ''): ?><p>Nothing found.</p><?php endif; ?>
<?php $heading = 'Results'; if ($rows) require __DIR__ . '/list.php'; ?>

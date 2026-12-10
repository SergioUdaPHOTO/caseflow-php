<h1><?php
  $hour = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('G');
  echo h(($hour < 12 ? 'Goedemorgen' : ($hour < 18 ? 'Goedemiddag' : 'Goedeavond')) . ' ' . $user['first_name']);
?></h1>
<?php if ($user['role'] !== 'manager'):
  $cards = [
    ['My Urgent Work', $counts['urgent'], '/app/urgent'],
    ['My Work', $counts['work'], '/app/work'],
    ['Closed Cases', $counts['closed'], '/app/closed'],
  ];
?>
  <div class="grid">
    <?php foreach ($cards as [$label, $count, $href]): ?>
      <a class="tile <?= h(Rules::cardBorder($label, (int) $count)) ?>" href="<?= h($href) ?>">
        <span><?= h($label) ?></span><strong><?= (int) $count ?></strong>
      </a>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <p>Open requests and reports stay with Admin. Work baskets are hidden for Managers.</p>
<?php endif; ?>

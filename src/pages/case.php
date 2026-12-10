<?php if (!empty($error)): ?><div class="banner"><?= h($error) ?></div><?php endif; ?>
<header>
  <h1><?= h($item['service_case_number'] ?: ($item['route'] === 'tbo' ? $item['internal_ref'] : 'No Service Case yet')) ?></h1>
  <p><?= h($item['customer_name']) ?> · <?= h($item['route'] === 'internal' ? 'Handover to Backoffice' : 'Handover in Origin') ?></p>
  <p><?php foreach (Rules::pills($item, $user['role']) as [$text, $tone]): ?><span class="pill <?= h($tone) ?>"><?= h($text) ?></span><?php endforeach; ?></p>
</header>
<div class="layout">
  <section class="panel">
    <h2>Customer</h2>
    <p><?= h($item['customer_number']) ?></p>
    <p><?= h($item['phone']) ?></p>
    <p><?= h($item['email']) ?></p>
    <p><?= h($item['origin_user_name']) ?> · <?= h($item['origin_location_name']) ?></p>
    <p>Department: <?= h($item['department'] ?? '—') ?></p>
    <?php if (!empty($item['tbo_outcome'])): ?><p>Resolution: <?= h(ucfirst((string) $item['tbo_outcome'])) ?></p><?php endif; ?>
    <p><?= h($item['category_name']) ?> · <?= h($item['reason_name']) ?></p>
  </section>
  <section class="panel"><h2>Details</h2><p><?= nl2br(h($item['description'])) ?></p></section>
  <section class="panel">
    <h2>Next step</h2>
    <?php $waitingTbo = $item['route'] === 'tbo' && $item['phase'] === 'waiting';
          $waitingBo = $item['route'] === 'internal' && $item['phase'] === 'waiting';
          $closed = $item['phase'] === 'closed'; ?>
    <?php if ($waitingTbo): ?>
      <form method="post">
        <input type="hidden" name="action" value="resolve">
        <p>Just follows the normal flow. Unjust and Unqualified close the Service Case after Reason and Steps taken.</p>
        <label>Resolution
          <select name="outcome" id="outcome" required>
            <option value="just">Just</option>
            <option value="unjust">Unjust</option>
            <option value="unqualified">Unqualified</option>
          </select>
        </label>
        <div id="outcome-extra" hidden>
          <label>Reason <textarea name="outcome_reason" minlength="10"></textarea></label>
          <label>Steps taken <textarea name="outcome_steps" minlength="10"></textarea></label>
          <label>Department <input name="linked_department" placeholder="Billing"></label>
          <label>Linked Service Case <input name="linked_service" placeholder="S- of SS- (niet verplicht)"></label>
        </div>
        <button>Set to Resolved</button>
      </form>
      <p>Set to Resolved only if the department has solved this Service Case in Pega.</p>
      <script>
        const outcome = document.getElementById("outcome");
        const extra = document.getElementById("outcome-extra");
        const button = outcome.form.querySelector("button");
        const syncOutcome = () => {
          const closing = outcome.value !== "just";
          extra.hidden = !closing;
          button.textContent = closing ? "Close Service Case" : "Set to Resolved";
        };
        outcome.addEventListener("change", syncOutcome);
        syncOutcome();
      </script>
    <?php endif; ?>
    <?php if ($waitingBo && $user['role'] === 'backoffice'): ?>
      <form method="post"><input type="hidden" name="action" value="resolve"><button>Set to Resolved</button></form>
    <?php elseif ($waitingBo): ?>
      <div class="banner">This Service Case is Waiting for Backoffice and cannot be closed yet.</div>
    <?php endif; ?>
    <?php if (!$closed && !$waitingTbo && !$waitingBo && (int) $item['contact_step'] === 0 && !$item['last_contact_kind']): ?>
      <form method="post"><input type="hidden" name="action" value="contacted"><button>Customer contacted</button></form>
      <form method="post"><input type="hidden" name="action" value="voicemail"><button class="btn quiet" type="submit">Voicemail left</button></form>
      <form method="post"><input type="hidden" name="action" value="first"><button class="btn quiet" type="submit">1st contact</button></form>
    <?php endif; ?>
    <?php if (!$closed && $item['last_contact_kind'] === 'contacted'): ?>
      <form method="post"><input type="hidden" name="action" value="close"><button>Close Service Case</button></form>
    <?php endif; ?>
    <?php if (!$closed && in_array((int) $item['contact_step'], [1, 2], true)): ?>
      <form method="post">
        <label><?= (int) $item['contact_step'] === 1 ? '2nd contact' : '3rd contact' ?>
          <textarea name="comment" minlength="10" required></textarea>
        </label>
        <input type="hidden" name="action" value="<?= (int) $item['contact_step'] === 1 ? 'second' : 'third' ?>">
        <button class="btn quiet" type="submit">Record attempt</button>
      </form>
      <form method="post">
        <input type="hidden" name="action" value="<?= (int) $item['contact_step'] === 1 ? 'second' : 'third' ?>">
        <input type="hidden" name="close" value="1">
        <label>Comment <textarea name="comment" minlength="10" required></textarea></label>
        <label>Why is the customer not reached? <textarea name="reason" minlength="10" required></textarea></label>
        <button>Record and close</button>
      </form>
    <?php endif; ?>
    <?php if (!$closed && (int) $item['contact_step'] >= 3): ?>
      <div class="banner"><?= h(Rules::THIRD) ?></div>
      <form method="post">
        <input type="hidden" name="action" value="close">
        <label>Why is the customer not reached? <textarea name="reason" minlength="10" required></textarea></label>
        <button>Close Service Case</button>
      </form>
    <?php endif; ?>
    <?php if (!$item['service_case_number'] && in_array($user['role'], ['backoffice', 'manager', 'admin', 'superuser'], true)): ?>
      <form method="post">
        <input type="hidden" name="action" value="link">
        <label>Service Case number <input name="service_case" placeholder="S- of SS-" required></label>
        <button>Add number</button>
      </form>
    <?php endif; ?>
    <?php if (in_array($user['role'], ['manager', 'admin', 'superuser'], true)): ?>
      <form method="post">
        <input type="hidden" name="action" value="delete">
        <label>Delete reason <textarea name="reason" minlength="10" required></textarea></label>
        <button class="btn quiet">Delete Service Case</button>
      </form>
    <?php endif; ?>
  </section>
</div>
<section>
  <h2>History</h2>
  <?php foreach ($events as $event): ?><p><strong><?= h($event['actor_name']) ?></strong> · <?= h($event['detail']) ?></p><?php endforeach; ?>
  <h2>Contact log</h2>
  <?php foreach ($logs as $log): ?><p><strong><?= h($log['attempt_label']) ?></strong> · <?= h($log['user_name']) ?> <?= h($log['comment'] ?? '') ?></p><?php endforeach; ?>
</section>

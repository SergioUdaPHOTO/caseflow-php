<h1>Admin</h1>
<?php if (!empty($error)): ?><div class="banner"><?= h($error) ?></div><?php endif; ?>
<div class="tabs">
  <?php foreach (['users' => 'Users', 'locations' => 'Locations', 'categories' => 'Categories', 'departments' => 'Departments', 'reasons' => 'Handover reasons', 'websites' => 'Websites', 'hours' => 'Escalations'] as $id => $label):
    if ($user['role'] === 'manager' && $id !== 'users') continue; ?>
    <a class="<?= $tab === $id ? 'on' : '' ?>" href="/app/admin?tab=<?= h($id) ?>"><?= h($label) ?></a>
  <?php endforeach; ?>
</div>
<?php if ($tab === 'users'): ?>
  <?php if (in_array($user['role'], ['admin', 'superuser'], true)): ?>
    <form method="post" class="panel">
      <input type="hidden" name="do" value="user"><input type="hidden" name="tab" value="users">
      <label>First name <input name="first_name" required></label>
      <label>Last name <input name="last_name" required></label>
      <label>Role <select name="role"><option>employee</option><option>backoffice</option><option>manager</option><?php if ($user['role'] === 'superuser'): ?><option>admin</option><?php endif; ?></select></label>
      <label>Location <select name="location_id"><?php foreach ($locations as $location): ?><option value="<?= h($location['id']) ?>"><?= h($location['name']) ?></option><?php endforeach; ?></select></label>
      <label>Password <input name="password" required></label>
      <button>Save user</button>
    </form>
  <?php endif; ?>
  <table>
    <tr><th>Name</th><th>Role</th><th>Location</th><th>Status</th><th></th></tr>
    <?php foreach ($people as $person): ?>
      <tr>
        <td><?= h($person['display_name']) ?></td>
        <td><?= h($person['role']) ?></td>
        <td><?= h($person['location_name']) ?></td>
        <td><?= h($person['status']) ?></td>
        <td>
          <?php if (in_array($user['role'], ['manager', 'admin', 'superuser'], true)): ?>
            <button type="button" class="btn quiet" onclick="showPassword('<?= h($person['id']) ?>', this)">Password</button>
          <?php endif; ?>
          <?php if ($person['role'] !== 'superuser' && in_array($user['role'], ['manager', 'admin', 'superuser'], true)): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="do" value="status"><input type="hidden" name="tab" value="users">
              <input type="hidden" name="id" value="<?= h($person['id']) ?>">
              <input type="hidden" name="status" value="<?= $person['status'] === 'active' ? 'paused' : 'active' ?>">
              <button class="btn quiet"><?= $person['status'] === 'active' ? 'Pause' : 'Activate' ?></button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
  <script>
    async function showPassword(id, button) {
      const body = new FormData();
      body.set("do", "password"); body.set("id", id); body.set("tab", "users");
      const response = await fetch("/app/admin", { method: "POST", body });
      const data = await response.json();
      button.textContent = data.password || "No password stored";
    }
  </script>
<?php elseif ($tab === 'locations'): ?>
  <ul><?php foreach ($locations as $location): ?><li><?= h($location['name']) ?></li><?php endforeach; ?></ul>
  <form method="post"><input type="hidden" name="do" value="location"><input type="hidden" name="tab" value="locations"><label>Name <input name="name" required></label><button>Add location</button></form>
<?php elseif ($tab === 'categories'): ?>
  <ul><?php foreach ($categories as $category): ?><li><?= h($category['name']) ?></li><?php endforeach; ?></ul>
  <form method="post"><input type="hidden" name="do" value="category"><input type="hidden" name="tab" value="categories"><label>Name <input name="name" required></label><button>Add category</button></form>
<?php elseif ($tab === 'departments'): ?>
  <ul><?php foreach ($departments as $department): ?><li><?= h($department['name']) ?></li><?php endforeach; ?></ul>
  <form method="post"><input type="hidden" name="do" value="department"><input type="hidden" name="tab" value="departments"><label>Name <input name="name" required></label><button>Add department</button></form>
<?php elseif ($tab === 'reasons'): ?>
  <ul><?php foreach ($reasons as $reason): ?><li><?= h($reason['name']) ?></li><?php endforeach; ?></ul>
  <form method="post"><input type="hidden" name="do" value="reason"><input type="hidden" name="tab" value="reasons"><label>Name <input name="name" required></label><button>Add reason</button></form>
<?php elseif ($tab === 'websites'): ?>
  <ul><?php foreach ($websites as $site): ?><li><?= h($site['name']) ?> · <?= h($site['url']) ?></li><?php endforeach; ?></ul>
  <form method="post"><input type="hidden" name="do" value="website"><input type="hidden" name="tab" value="websites"><label>Name <input name="name" required></label><label>https address <input name="url" placeholder="https://" required></label><button>Add website</button></form>
<?php else: ?>
  <form method="post" class="panel">
    <input type="hidden" name="do" value="hours"><input type="hidden" name="tab" value="hours">
    <label>Logout time <input name="shop_close" type="time" value="<?= h($hours['shop_close']) ?>"></label>
    <label>TBO follow-up hours <input name="tbo_hours" value="<?= h($hours['tbo_hours']) ?>"></label>
    <label>Backoffice 48 hour step <input name="hours_48" value="<?= h($hours['hours_48']) ?>"></label>
    <label>Backoffice 72 hour step <input name="hours_72" value="<?= h($hours['hours_72']) ?>"></label>
    <button>Save</button>
  </form>
<?php endif; ?>

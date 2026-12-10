<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Oxanium:wght@600&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<?php if (!$user): ?>
  <?= $body ?>
<?php else:
  $role = $user['role'];
  $links = [
    ['/app', 'Dashboard', 'Work', true],
    ['/app/new', 'New Service Case', 'Work', true],
    ['/app/work', 'My Work', 'Work', $role !== 'manager'],
    ['/app/urgent', 'My Urgent Work', 'Work', $role !== 'manager'],
    ['/app/closed', 'Closed Cases', 'Cases', $role !== 'manager'],
    ['/app/all', 'All Service Cases', 'Cases', in_array($role, ['backoffice', 'manager', 'admin', 'superuser'], true)],
    ['/app/reports', 'Reports', 'Insight', in_array($role, ['manager', 'admin', 'superuser'], true)],
    ['/app/audit', 'Audit log', 'Insight', in_array($role, ['manager', 'admin', 'superuser'], true)],
    ['/app/admin', 'Admin', 'Admin', in_array($role, ['manager', 'admin', 'superuser'], true)],
  ];
?>
  <div class="shell">
    <nav>
      <div class="logo" style="color:#fff;font-size:1.4rem;margin-bottom:1rem">CASEFLOW</div>
      <?php $group = ''; foreach ($links as [$href, $label, $section, $show]): if (!$show) continue; ?>
        <?php if ($group !== $section): $group = $section; ?><div class="group"><?= h($section) ?></div><?php endif; ?>
        <a class="<?= $path === $href ? 'active' : '' ?>" href="<?= h($href) ?>"><?= h($label) ?></a>
      <?php endforeach; ?>
      <a href="/logout">Log out</a>
    </nav>
    <main>
      <form method="get" action="/app/search" style="margin-bottom:1rem">
        <input name="q" placeholder="Search Service Case or customer" value="<?= h($_GET['q'] ?? '') ?>">
      </form>
      <?= $body ?>
    </main>
  </div>
  <?php if (!in_array($role, ['superuser', 'admin', 'manager'], true)): ?>
    <div class="modal" id="vpn" hidden>
      <section>
        <h2>VPN - Global Protect</h2>
        <p>Open Global Protect VPN to continue.</p>
        <button type="button" id="vpn-ok">VPN is open</button>
      </section>
    </div>
    <script>
      const key = "cf-start-stay:<?= h($user['id']) ?>";
      const sites = <?= json_encode(array_column($sites, 'url'), JSON_UNESCAPED_SLASHES) ?>;
      const modal = document.getElementById("vpn");
      if (sessionStorage.getItem(key) !== "1") modal.hidden = false;
      document.getElementById("vpn-ok").onclick = () => {
        const ordered = sites.filter((url) => String(url).startsWith("https://")).reverse();
        const html = "<!doctype html><title></title><script>var urls=" + JSON.stringify(ordered).replace(/</g, "\\u003c") + ";for(var i=0;i<urls.length;i++){window.open(urls[i],'_blank');try{window.opener.focus()}catch(e){}}<\/script>";
        const popup = window.open(URL.createObjectURL(new Blob([html], {type:"text/html"})), "_blank");
        window.focus();
        setTimeout(() => { window.focus(); try { if (popup && !popup.closed) popup.close(); } catch (e) {} window.focus(); }, 400);
        sessionStorage.setItem(key, "1");
        modal.hidden = true;
      };
    </script>
  <?php endif; ?>
  <?php if (!in_array($role, ['superuser', 'admin', 'manager'], true)): ?>
    <script>
      async function tick() {
        const res = await fetch("/app?clock=1", {headers: {"X-Requested-With": "fetch"}});
        if (res.redirected) location.href = "/?closed=1";
      }
      setInterval(tick, 20000);
    </script>
  <?php endif; ?>
<?php endif; ?>
</body>
</html>

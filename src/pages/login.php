<div class="login"><div class="card">
  <div class="logo">CASEFLOW</div>
  <h2>Log in</h2>
  <?php if (!empty($closed)): ?><div class="banner"><?= h(Rules::SHOP_CLOSED) ?></div><?php endif; ?>
  <?php if (!empty($error)): ?><div class="banner"><?= h($error) ?></div><?php endif; ?>
  <form method="post" action="/" autocomplete="off">
    <label>Location *
      <div class="combo" id="loc-box">
        <input id="loc" placeholder="Vestigingen" autocomplete="off" role="combobox">
        <input type="hidden" name="location_id" id="loc-id">
        <div class="combo-list" id="loc-list" hidden></div>
      </div>
    </label>
    <label>Name *
      <div class="combo" id="name-box">
        <input id="name" placeholder="Naam" autocomplete="off" role="combobox">
        <input type="hidden" name="user_id" id="name-id">
        <div class="combo-list" id="name-list" hidden></div>
      </div>
    </label>
    <label>Password * <input type="password" name="password" required></label>
    <button type="submit">Log in</button>
  </form>
</div></div>
<script>
const locations = <?= json_encode(array_map(fn ($row) => ['id' => $row['id'], 'name' => $row['name']], $locations), JSON_UNESCAPED_UNICODE) ?>;
const users = <?= json_encode(array_map(fn ($row) => ['id' => $row['id'], 'name' => $row['display_name']], $users), JSON_UNESCAPED_UNICODE) ?>;
function combo(input, hidden, list, rows) {
  let active = 0, open = false;
  const draw = () => {
    const q = input.value.trim().toLowerCase();
    const chosen = rows.find((row) => row.id === hidden.value);
    const matches = !q || (chosen && q === chosen.name.toLowerCase()) ? rows : rows.filter((row) => row.name.toLowerCase().startsWith(q));
    list.innerHTML = "";
    matches.forEach((row, index) => {
      const button = document.createElement("button");
      button.type = "button";
      button.textContent = row.name;
      if (index === active) button.className = "active";
      button.onmouseenter = () => { active = index; draw(); };
      button.onmousedown = (event) => event.preventDefault();
      button.onclick = () => pick(row);
      list.append(button);
    });
    if (!matches.length) list.innerHTML = "<p style='padding:.6rem'>No match</p>";
    list.hidden = !open;
    return matches;
  };
  const pick = (row) => { hidden.value = row.id; input.value = row.name; open = false; draw(); };
  input.onfocus = () => { open = true; input.select(); active = Math.max(0, rows.findIndex((row) => row.id === hidden.value)); draw(); };
  input.oninput = () => { open = true; active = 0; if (!rows.some((row) => row.id === hidden.value && row.name.toLowerCase() === input.value.trim().toLowerCase())) hidden.value = ""; draw(); };
  input.onkeydown = (event) => {
    const matches = draw();
    if (event.key === "ArrowDown") { event.preventDefault(); open = true; active = Math.min(active + 1, matches.length - 1); draw(); }
    if (event.key === "ArrowUp") { event.preventDefault(); open = true; active = Math.max(active - 1, 0); draw(); }
    if (event.key === "Enter" && open && matches[active]) { event.preventDefault(); pick(matches[active]); (input.id === "loc" ? document.getElementById("name") : document.querySelector("[name=password]")).focus(); }
    if (event.key === "Escape") { open = false; draw(); }
  };
  document.addEventListener("pointerdown", (event) => { if (!input.parentElement.contains(event.target)) { open = false; draw(); } });
}
combo(document.getElementById("loc"), document.getElementById("loc-id"), document.getElementById("loc-list"), locations);
combo(document.getElementById("name"), document.getElementById("name-id"), document.getElementById("name-list"), users);
</script>

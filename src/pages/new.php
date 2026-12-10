<h1>New Service Case</h1>
<?php if (!empty($error)): ?><div class="banner"><?= h($error) ?></div><?php endif; ?>
<form method="post" action="/app/cases" enctype="multipart/form-data">
  <label>Handover
    <select name="route" id="route">
      <option value="tbo">Handover in Origin</option>
      <?php if ($user['role'] !== 'backoffice'): ?><option value="internal">Handover to Backoffice</option><?php endif; ?>
    </select>
  </label>
  <label id="department-field">Department *
    <select name="department" required>
      <option value="">Kies</option>
      <?php foreach ($departments as $department): ?><option value="<?= h($department['name']) ?>"><?= h($department['name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Service Case <input name="service_case" placeholder="S- of SS-"></label>
  <label>Customer <input name="customer_name" required></label>
  <label>Customer number <input name="customer_number" required></label>
  <label>Phone <input name="phone" id="phone" placeholder="+32" required></label>
  <label>Email <input name="email" placeholder="No mail address? Enter MISSING EMAIL." required></label>
  <div id="case-meta">
  <label>Category
    <select name="category_id" id="category">
      <?php foreach ($categories as $category): ?><option value="<?= h($category['id']) ?>"><?= h($category['name']) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Handover reason
    <select name="reason_id"><?php foreach ($reasons as $reason): ?><option value="<?= h($reason['id']) ?>"><?= h($reason['name']) ?></option><?php endforeach; ?></select>
  </label>
  </div>
  <div id="tbo">
    <label class="wide">Vrije tekst
      <textarea name="tbo[text]" id="tbo-text" rows="5" placeholder="Vul hier je Service Case naar TBO in." required></textarea>
    </label>
    <label>Error
      <input name="tbo[error]" id="tbo-error">
    </label>
    <pre id="tbo-preview" class="panel"></pre>
    <button type="button" id="tbo-copy" class="btn quiet">Copy</button>
  </div>
  <div id="move">
    <label>Oud adres <input name="oldAddress" placeholder="Fill in address"></label>
    <label>Nieuw adres <input name="newAddress" placeholder="Fill in address"></label>
    <label>Diensten
      <select name="scope">
        <option value="all">Alle diensten verhuizen</option>
        <option value="fixed">Enkel vaste diensten verhuizen</option>
        <option value="mobile">Enkel mobiele diensten verhuizen</option>
      </select>
    </label>
    <label>Installatie
      <select name="install"><option value="comfort">Comfort</option><option value="selfstarter">Selfstarter</option></select>
    </label>
    <label>Mobiele nummers <input name="mobiles[]" placeholder="+324"></label>
    <label>MAC-adres modem <input name="mac" placeholder="A1B2C3D4E5F6"></label>
  </div>
  <div id="account">
    <label>Rekeningnummer <input name="account" placeholder="BE"></label>
  </div>
  <div id="takeover">
    <label>Diensten overnemen
      <select name="takeover">
        <option value="all">Alle diensten overnemen</option>
        <option value="fixed">Enkel vaste diensten overnemen</option>
        <option value="mobile">Enkel mobiele diensten overnemen</option>
      </select>
    </label>
    <label>Upload here your Change Ownership documents <input type="file" name="overname"></label>
  </div>
  <div id="sites"></div>
  <input type="hidden" name="sites_json" id="sites_json">
  <label id="description-field">Omschrijving
    <textarea name="description" rows="5" placeholder="Plak hier je service case naar TBO in"></textarea>
  </label>
  <button type="submit">Save Service Case</button>
</form>
<script>
const category = document.getElementById("category");
const route = document.querySelector("[name=route]");
function sync() {
  const name = category.selectedOptions[0].textContent.toLowerCase();
  const internal = route.value === "internal";
  const department = document.querySelector("[name=department]");
  document.getElementById("case-meta").hidden = !internal;
  document.getElementById("department-field").hidden = internal;
  if (department) department.disabled = internal;
  document.getElementById("tbo").hidden = internal;
  document.getElementById("move").hidden = !(internal && name === "verhuis");
  document.getElementById("account").hidden = !(internal && name.includes("domicil"));
  document.getElementById("takeover").hidden = !(internal && name === "overname");
  document.getElementById("description-field").hidden = !internal;
}
category.addEventListener("change", sync);
route.addEventListener("change", sync);
sync();
document.getElementById("phone").addEventListener("input", (event) => {
  const input = event.target;
  let value = input.value.replace(/[^\d+]/g, "");
  if (value.startsWith("00")) value = "+" + value.slice(2);
  if (value.startsWith("0")) value = "+32" + value.slice(1);
  else if (value.startsWith("32")) value = "+" + value;
  if (value.startsWith("+32")) {
    let national = value.slice(3);
    if (national.startsWith("0")) national = national.slice(1);
    value = "+32" + national.slice(0, national.startsWith("4") ? 9 : 8);
  }
  input.value = value;
});
</script>
<script>
const signer = <?= json_encode($user['first_name'] . "\nPOS: AUVA " . $user['session_location_name'], JSON_UNESCAPED_UNICODE) ?>;
const preview = document.getElementById("tbo-preview");
const text = document.getElementById("tbo-text");
const fault = document.getElementById("tbo-error");
function paint() {
  const written = text.value.trim();
  const problem = fault.value.trim();
  const lines = ["Dag collega,", "", written || "[Vrije tekst]", ""];
  if (problem) lines.push("Error: " + problem, "");
  lines.push(
    "- Callback: " + ((document.querySelector("[name=phone]") || {}).value || "[Callback]"),
    "",
    "Alvast bedankt!",
    "",
    signer,
  );
  preview.textContent = lines.join("\n");
}
[text, fault, document.querySelector("[name=phone]")].forEach((input) => input && input.addEventListener("input", paint));
document.getElementById("tbo-copy").onclick = (event) => {
  event.preventDefault();
  const value = preview.textContent || "";
  const area = document.createElement("textarea");
  area.value = value;
  area.setAttribute("readonly", "");
  area.style.position = "fixed";
  area.style.opacity = "0";
  document.body.appendChild(area);
  area.focus();
  area.select();
  let ok = false;
  try { ok = document.execCommand("copy"); } catch (error) { ok = false; }
  area.remove();
  const button = document.getElementById("tbo-copy");
  if (ok || !navigator.clipboard) { button.textContent = ok ? "Copied" : "Copy"; return; }
  navigator.clipboard.writeText(value).then(() => { button.textContent = "Copied"; });
};
paint();
</script>
<script>window.CF_CATALOG = <?= json_encode(Catalog::brands(), JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="/assets/case.js"></script>

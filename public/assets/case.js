(function () {
  const root = document.getElementById("sites");
  const hidden = document.getElementById("sites_json");
  const category = document.getElementById("category");
  const route = document.querySelector("[name=route]");
  if (!root || !window.CF_CATALOG) return;
  const blankGear = () => ({ serial: "", ponr: false });
  const blankPort = () => ({ kind: "", number: "", provider: "", oldCustomer: "", oldSim: "", sim: "" });
  const blank = () => ({ address: "", brand: "telenet", segment: "residential", productIds: [], mobiles: {}, pods: [blankGear()], landlines: [""], tvBoxes: {}, accessPoints: false, accessPointSerials: [blankGear()], powerlines: false, powerlineSerial: blankGear(), wifiPowerlines: [blankGear()], all: false, ports: {}, linePort: blankPort() });
  let sites = [blank()];
  const family = (id) => {
    if (!id.includes("/entertainment/")) return "";
    const slug = id.split("/").pop();
    if (slug.startsWith("streamz")) return "streamz";
    if (slug.startsWith("netflix")) return "netflix";
    if (slug.startsWith("disney")) return "disney";
    if (slug.startsWith("hbo")) return "hbo";
    if (slug.startsWith("play-sports") || slug.startsWith("dazn")) return "play-sports";
    return slug;
  };
  const mode = () => category.selectedOptions[0].textContent.toLowerCase().includes("deactiv") ? "stop" : "book";
  const active = () => {
    const name = category.selectedOptions[0].textContent.toLowerCase();
    return route.value === "internal" && (name.includes("deactiv") || name.includes("inboeken"));
  };
  function shape(value, kind) {
    let next = value.replace(/[^\d+]/g, "");
    if (next.startsWith("00")) next = "+" + next.slice(2);
    if (next.startsWith("0")) next = "+32" + next.slice(1);
    else if (next.startsWith("32")) next = "+" + next;
    if (!next.startsWith("+32")) return next;
    let rest = next.slice(3);
    if (rest.startsWith("0")) rest = rest.slice(1);
    const limit = kind === "landline" || (kind !== "mobile" && rest !== "" && !rest.startsWith("4")) ? 8 : 9;
    return "+32" + rest.slice(0, limit);
  }
  function field(value, oninput, placeholder) {
    const input = document.createElement("input");
    input.value = value;
    input.placeholder = placeholder;
    input.oninput = () => oninput(input.value);
    return input;
  }
  function gearRows(rows, placeholder, exact, onchange) {
    const box = document.createElement("div");
    box.className = "gear";
    rows.forEach((row, index) => {
      const line = document.createElement("div");
      line.className = "row";
      const input = field(row.ponr ? "" : row.serial, (value) => { rows[index].serial = value.replace(/[^0-9a-zA-Z]/g, "").slice(0, exact || 24).toUpperCase(); sync(); }, row.ponr ? "PONR" : placeholder);
      input.disabled = row.ponr;
      const ponr = document.createElement("label");
      ponr.className = "check";
      const boxIn = document.createElement("input");
      boxIn.type = "checkbox";
      boxIn.checked = row.ponr;
      boxIn.onchange = () => { rows[index] = { serial: boxIn.checked ? "" : row.serial, ponr: boxIn.checked }; sync(); };
      ponr.append(boxIn, document.createTextNode(" PONR"));
      line.append(input, ponr);
      box.append(line);
    });
    const add = document.createElement("button");
    add.type = "button";
    add.className = "link";
    add.textContent = "Add";
    add.onclick = () => { rows.push(blankGear()); sync(); };
    box.append(add);
    return box;
  }
  function render() {
    root.innerHTML = "";
    root.hidden = !active();
    if (active()) document.getElementById("description-field").hidden = true;
    if (!active()) { hidden.value = ""; return; }
    sites.forEach((site, index) => {
      const brand = CF_CATALOG.find((item) => item.id === site.brand) || CF_CATALOG[0];
      const segment = brand.segments.find((item) => item.id === site.segment) || brand.segments[0];
      const card = document.createElement("section");
      card.className = "panel";
      const title = document.createElement("p");
      title.textContent = "Adres " + (index + 1);
      card.append(title, field(site.address, (value) => { site.address = value; hidden.value = JSON.stringify(sites); }, "Fill in address"));
      const kinds = document.createElement("div");
      kinds.className = "choices";
      CF_CATALOG.forEach((item) => {
        const button = document.createElement("button");
        button.type = "button";
        button.textContent = item.label;
        button.className = site.brand === item.id ? "on" : "";
        button.onclick = () => { sites[index] = { ...blank(), address: site.address, brand: item.id, segment: "residential" }; sync(); };
        kinds.append(button);
      });
      brand.segments.forEach((item) => {
        const button = document.createElement("button");
        button.type = "button";
        button.textContent = item.label;
        button.className = site.segment === item.id ? "on" : "";
        button.onclick = () => { sites[index] = { ...blank(), address: site.address, brand: site.brand, segment: item.id }; sync(); };
        kinds.append(button);
      });
      card.append(kinds);
      if (mode() === "stop") {
        const all = document.createElement("label");
        all.className = "check";
        const box = document.createElement("input");
        box.type = "checkbox";
        box.checked = Boolean(site.all);
        box.onchange = () => { sites[index] = { ...blank(), address: site.address, brand: site.brand, segment: site.segment, all: box.checked }; sync(); };
        all.append(box, document.createTextNode(" Alle diensten deactiveren"));
        card.append(all);
      }
      if (!site.all) segment.groups.forEach((group) => {
        const set = document.createElement("fieldset");
        const legend = document.createElement("legend");
        legend.textContent = group.label;
        set.append(legend);
        const items = [];
        (group.sections || []).forEach((section) => items.push(...section.items));
        (group.items || []).forEach((item) => items.push(item));
        items.forEach((item) => set.append(product(site, item)));
        if (mode() === "stop" && group.label === "Extra" && site.brand !== "base") {
          set.append(flag(site, "accessPoints", "accessPointSerials", "Access Points", "Serial number"));
          set.append(flag(site, "powerlines", null, "Powerlines", "Powerline serial number"));
        }
        card.append(set);
      });
      if (sites.length > 1) {
        const remove = document.createElement("button");
        remove.type = "button";
        remove.className = "link";
        remove.textContent = "Remove address";
        remove.onclick = () => { sites = sites.filter((_, item) => item !== index); sync(); };
        card.append(remove);
      }
      root.append(card);
    });
    if (sites.length < 12) {
      const add = document.createElement("button");
      add.type = "button";
      add.className = "link";
      add.textContent = "Adres toevoegen";
      add.onclick = () => { sites.push(blank()); sync(); };
      root.append(add);
    }
    hidden.value = JSON.stringify(sites);
  }
  function product(site, item) {
    const wrap = document.createElement("div");
    const label = document.createElement("label");
    label.className = "check";
    const box = document.createElement("input");
    box.type = "checkbox";
    box.checked = site.productIds.includes(item.id);
    const forced = mode() === "stop" && item.id.endsWith("/phone/international") && site.productIds.includes(item.id.replace(/\/international$/, "/vaste-lijn"));
    box.disabled = forced;
    box.onchange = () => toggle(site, item.id);
    label.append(box, document.createTextNode(" " + item.label));
    wrap.append(label);
    if (!box.checked) return wrap;
    if (mode() === "stop" && (item.id.includes("/mobile/") || item.id.endsWith("/backup-4g"))) {
      const numbers = site.mobiles[item.id]?.[0]?.numbers || [""];
      numbers.forEach((number, numberIndex) => wrap.append(field(number, (value) => { site.mobiles[item.id][0].numbers[numberIndex] = shape(value, "mobile"); hidden.value = JSON.stringify(sites); }, "+32476123456")));
    }
    if (mode() === "stop" && item.id.endsWith("/vaste-lijn")) site.landlines.forEach((number, numberIndex) => wrap.append(field(number, (value) => { site.landlines[numberIndex] = shape(value, "landline"); hidden.value = JSON.stringify(sites); }, "+3211234567")));
    if (mode() === "stop" && item.id.endsWith("/wifi-pods")) wrap.append(gearRows(site.pods, "WiFi Pod serial number", 24));
    if (mode() === "stop" && item.id.includes("/tv/") && !item.id.endsWith("/app") && !item.id.startsWith("base/")) wrap.append(gearRows(site.tvBoxes[item.id], "CAID", 12));
    if (mode() === "book" && (item.id.endsWith("/wifi-pods") || item.id.endsWith("/eos") || item.id.endsWith("/apollo"))) {
      const rows = item.id.endsWith("/wifi-pods") ? site.pods : (site.tvBoxes[item.id] || [blankGear()]);
      rows.forEach((row, index) => wrap.append(field(row.serial, (value) => { rows[index].serial = value.replace(/[^0-9a-zA-Z]/g, "").slice(0, 24).toUpperCase(); hidden.value = JSON.stringify(sites); }, "Serial number")));
    }
    if (mode() === "book" && item.id.includes("/mobile/") && !/(roaming|international|data-sim|datasim-pro)$/.test(item.id)) wrap.append(port(site.ports[item.id], "mobile"));
    if (mode() === "book" && item.id.endsWith("/vaste-lijn")) wrap.append(port(site.linePort, "landline"));
    return wrap;
  }
  function port(current, kind) {
    const box = document.createElement("div");
    ["new", "port"].forEach((value) => {
      const label = document.createElement("label");
      label.className = "check";
      const radio = document.createElement("input");
      radio.type = "radio";
      radio.checked = current.kind === value;
      radio.onchange = () => { current.kind = value; sync(); };
      label.append(radio, document.createTextNode(value === "new" ? " New number" : " Port-in"));
      box.append(label);
    });
    if (current.kind === "port") {
      box.append(field(current.number, (value) => { current.number = shape(value, kind); hidden.value = JSON.stringify(sites); }, kind === "mobile" ? "+32476123456" : "+3211234567"));
      box.append(field(current.provider, (value) => { current.provider = value; hidden.value = JSON.stringify(sites); }, "Previous provider"));
      box.append(field(current.oldCustomer, (value) => { current.oldCustomer = value; hidden.value = JSON.stringify(sites); }, "Previous customer number"));
      if (kind === "mobile") {
        box.append(field(current.oldSim, (value) => { current.oldSim = value; hidden.value = JSON.stringify(sites); }, "Previous SIM"));
        box.append(field(current.sim, (value) => { current.sim = value; hidden.value = JSON.stringify(sites); }, "Our SIM"));
      }
    }
    return box;
  }
  function flag(site, key, serialKey, labelText, placeholder) {
    const wrap = document.createElement("div");
    const label = document.createElement("label");
    label.className = "check";
    const box = document.createElement("input");
    box.type = "checkbox";
    box.checked = Boolean(site[key]);
    box.onchange = () => { site[key] = box.checked; sync(); };
    label.append(box, document.createTextNode(" " + labelText));
    wrap.append(label);
    if (site[key] && serialKey) wrap.append(gearRows(site[serialKey], placeholder, 24));
    if (site[key] && key === "powerlines") {
      wrap.append(gearRows([site.powerlineSerial], "Powerline serial number", 24));
      wrap.append(gearRows(site.wifiPowerlines, "WiFi Powerline serial number", 24));
    }
    return wrap;
  }
  function toggle(site, id) {
    const on = site.productIds.includes(id);
    let ids = on ? site.productIds.filter((item) => item !== id) : site.productIds.concat(id);
    if (!on && id.includes("/internet/")) ids = ids.filter((item) => item === id || !item.includes("/internet/"));
    const fam = family(id);
    if (!on && fam) ids = ids.filter((item) => item === id || family(item) !== fam);
    if (!on && id.startsWith("base/") && id.includes("/tv/")) ids = ids.filter((item) => item === id || !(item.startsWith("base/") && item.includes("/tv/")));
    if (mode() === "stop" && id.endsWith("/phone/vaste-lijn")) {
      const intl = id.replace(/\/vaste-lijn$/, "/international");
      ids = on ? ids.filter((item) => item !== intl) : (ids.includes(intl) ? ids : ids.concat(intl));
    }
    site.productIds = ids;
    if (!on && (id.includes("/mobile/") || id.endsWith("/backup-4g"))) site.mobiles[id] = [{ numbers: [""] }];
    if (!on && id.endsWith("/wifi-pods") && !site.pods.length) site.pods = [blankGear()];
    if (!on && (id.endsWith("/eos") || id.endsWith("/apollo"))) site.tvBoxes[id] = [blankGear()];
    if (!on && id.includes("/tv/") && mode() === "stop") site.tvBoxes[id] = [blankGear()];
    if (!on && id.includes("/mobile/") && mode() === "book") site.ports[id] = blankPort();
    sync();
  }
  function sync() { render(); }
  category.addEventListener("change", sync);
  route.addEventListener("change", sync);
  render();
})();

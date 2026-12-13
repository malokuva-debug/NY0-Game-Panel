(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const form = $("#wizard"); if (!form) return;
  const steps = $$("[data-step]", form), inds = $$("[data-ind]"), total = steps.length;
  const back = $("[data-back]", form), next = $("[data-next]", form), submit = $("[data-submit]", form);
  const needToken = !!form.dataset.token;
  let cur = 1;

  // ---- step navigation ----
  const show = (n) => {
    cur = Math.max(1, Math.min(total, n));
    steps.forEach((s) => (s.hidden = +s.dataset.step !== cur));
    inds.forEach((i) => { const k = +i.dataset.ind; i.classList.toggle("active", k === cur); i.classList.toggle("done", k < cur); });
    back.hidden = cur === 1; next.hidden = cur === total; submit.hidden = cur !== total;
    if (cur === total) review();
    window.scrollTo({ top: 0, behavior: "smooth" });
  };
  const problem = (el, msg) => { el.focus(); el.setCustomValidity(msg); el.reportValidity(); el.addEventListener("input", () => el.setCustomValidity(""), { once: true }); return false; };

  const valid = async (n) => {
    const sec = steps[n - 1];
    for (const el of $$("input, select", sec)) {
      if (el.closest("[hidden]") && el.closest("[hidden]") !== sec) continue;   // fields of an unused DB driver
      if (!el.checkValidity()) { el.reportValidity(); return false; }
    }
    if (n === 1) {
      const p = $("[data-pw]"), p2 = $("[data-pw2]");
      if (p.value !== p2.value) return problem(p2, "The two passwords do not match.");
    }
    if (n === 2) {
      const ips = $$('[name="ips[]"]').map((i) => i.value.trim()).filter(Boolean);
      if (!ips.length) { $("[data-ip-add]").click(); return problem($$('[name="ips[]"]').pop(), "Add at least one IP address."); }
      for (const i of $$('[name="ips[]"]')) if (i.value.trim() && !isIp(i.value.trim())) return problem(i, `"${i.value}" is not a valid IP address.`);
      if (new Set(ips).size !== ips.length) return problem($$('[name="ips[]"]')[0], "An IP address is listed twice.");
    }
    if (n === 3 && driver() === "mysql") {
      const r = await testDb(true);
      if (!r.ok) return false;
    }
    return true;
  };
  next.addEventListener("click", async () => { next.disabled = true; try { if (await valid(cur)) show(cur + 1); } finally { next.disabled = false; } });
  back.addEventListener("click", () => show(cur - 1));
  form.addEventListener("keydown", (e) => { if (e.key === "Enter" && e.target.tagName !== "BUTTON" && cur < total) { e.preventDefault(); next.click(); } });
  form.addEventListener("submit", async (e) => {
    e.preventDefault();   // validation is async, so the real submit happens below
    if (submit.disabled) return;
    submit.disabled = true;
    // Re-validate everything so a late edit on an earlier step can't slip through.
    for (let n = 1; n <= total; n++) {
      if (!(await valid(n).catch(() => false))) { submit.disabled = false; show(n); return; }
    }
    submit.textContent = "Installing…";
    form.submit();
  });

  // ---- step 1: password strength ----
  const pw = $("[data-pw]"), bar = $("[data-strength] i");
  pw.addEventListener("input", () => {
    const v = pw.value; let s = 0;
    if (v.length >= 8) s++; if (v.length >= 12) s++; if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++; if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) s++;
    bar.style.width = (v ? Math.max(1, s) * 25 : 0) + "%"; bar.className = s <= 1 ? "bad" : s === 2 ? "warn" : "";
  });

  // ---- step 2: IP list ----
  const list = $("[data-ips]", form);
  const isIp = (v) => /^(\d{1,3}\.){3}\d{1,3}$/.test(v) ? v.split(".").every((x) => +x <= 255) : /^[0-9a-fA-F:]+$/.test(v) && v.includes(":");
  const hasIp = (v) => $$('[name="ips[]"]', list).some((i) => i.value.trim() === v);
  const addRow = (value = "") => {
    const row = document.createElement("div"); row.className = "ip-row";
    row.innerHTML = '<label class="radio" title="Primary address"><input type="radio" name="primary_ip"><span></span></label><input class="input mono" name="ips[]" placeholder="203.0.113.10"><button type="button" class="btn btn-ghost btn-icon" data-ip-remove aria-label="Remove">&times;</button>';
    const text = $('[name="ips[]"]', row), radio = $('[type="radio"]', row);
    text.value = value; radio.value = value;
    text.addEventListener("input", () => (radio.value = text.value.trim()));
    list.appendChild(row);
    if (!$('[name="primary_ip"]:checked', list)) radio.checked = true;
    if (!value) text.focus();
    return row;
  };
  $$(".ip-row", list).forEach((r) => { const t = $('[name="ips[]"]', r), rd = $('[type="radio"]', r); t.addEventListener("input", () => (rd.value = t.value.trim())); });
  list.addEventListener("click", (e) => {
    if (!e.target.closest("[data-ip-remove]")) return;
    const row = e.target.closest(".ip-row"), was = $('[type="radio"]', row).checked; row.remove();
    if (was) { const first = $('[type="radio"]', list); if (first) first.checked = true; }
  });
  $("[data-ip-add]").addEventListener("click", () => addRow());
  $$("[data-detected-ip]").forEach((b) => b.addEventListener("click", () => {
    const ip = b.dataset.detectedIp;
    if (hasIp(ip)) return;
    const empty = $$('[name="ips[]"]', list).find((i) => !i.value.trim());
    if (empty) { empty.value = ip; empty.dispatchEvent(new Event("input")); } else addRow(ip);
    b.classList.add("used");
  }));
  if (!$$(".ip-row", list).length) addRow();
  const msg = $("[data-detect-msg]");
  $("[data-detect-public]").addEventListener("click", async (e) => {
    e.currentTarget.disabled = true; msg.textContent = "Looking up…";
    try {
      const r = await (await fetch("/setup/public-ip", { method: "POST", body: new FormData(form) })).json();
      if (r.ok) {
        msg.textContent = hasIp(r.ip) ? `${r.ip} is already listed.` : `Found ${r.ip}`;
        if (!hasIp(r.ip)) { const empty = $$('[name="ips[]"]', list).find((i) => !i.value.trim()); if (empty) { empty.value = r.ip; empty.dispatchEvent(new Event("input")); } else addRow(r.ip); }
      } else msg.textContent = r.message || "Could not detect.";
    } catch { msg.textContent = "Request failed."; }
    e.target.closest("button").disabled = false;
  });

  // ---- step 3: database ----
  const driver = () => $('[name="db_driver"]:checked', form).value;
  const mysql = $("[data-mysql]", form), result = $("[data-test-result]", form);
  const syncDb = () => { mysql.hidden = driver() !== "mysql"; result.textContent = ""; result.className = "test-result"; $$(".choice-card", form).forEach((c) => c.classList.toggle("sel", $("input", c).checked)); };
  $$('[name="db_driver"]', form).forEach((r) => r.addEventListener("change", syncDb)); syncDb();
  const testDb = async (quiet = false) => {
    result.className = "test-result"; result.textContent = "Testing…";
    try {
      const r = await (await fetch("/setup/test-db", { method: "POST", body: new FormData(form) })).json();
      result.textContent = r.message || r.error || "Unknown response"; result.className = "test-result " + (r.ok ? "ok" : "bad");
      return r;
    } catch { result.textContent = "The test request failed."; result.className = "test-result bad"; return { ok: false }; }
  };
  $("[data-test-db]", form).addEventListener("click", () => testDb());

  // ---- step 4: time zone default + review ----
  const tz = $('[name="timezone"]', form);
  if (!$("[data-server-error]")) { try { const z = Intl.DateTimeFormat().resolvedOptions().timeZone; if (z && [...tz.options].some((o) => o.value === z)) tz.value = z; } catch {} }
  const val = (n) => ($(`[name="${n}"]`, form) || {}).value || "";
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  function review() {
    const ips = $$('[name="ips[]"]', list).filter((i) => i.value.trim()).map((i) => { const p = $('[type="radio"]', i.closest(".ip-row")).checked; return esc(i.value.trim()) + (p ? " <em>(primary)</em>" : ""); });
    const db = driver() === "mysql" ? `MySQL / MariaDB — ${esc(val("db_user"))}@${esc(val("db_host"))}:${esc(val("db_port"))}/${esc(val("db_name"))}` : "SQLite (data/panel.sqlite)";
    $("[data-review]").innerHTML = `<h3>Review</h3><dl class="kv"><dt>Administrator</dt><dd>${esc(val("username"))}</dd><dt>Panel / server</dt><dd>${esc(val("panel_name"))} · ${esc(val("node_name"))}</dd>` +
      `<dt>Hostname</dt><dd>${esc(val("hostname")) || "—"}</dd><dt>IP addresses</dt><dd>${ips.join(", ") || "—"}</dd><dt>Database</dt><dd>${db}</dd></dl>`;
  }

  show(+form.dataset.start || 1);
})();

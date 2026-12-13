(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const csrf = $('meta[name="csrf"]')?.content || "";
  const tones = { online: "success", starting: "warning", stopping: "warning", installing: "info", error: "error" };

  // ---- navigation + theme ----
  $$("[data-nav-open]").forEach((b) => b.addEventListener("click", () => document.body.classList.add("nav-open")));
  $$("[data-nav-close]").forEach((b) => b.addEventListener("click", () => document.body.classList.remove("nav-open")));
  $("[data-theme-toggle]")?.addEventListener("click", () => {
    const next = document.documentElement.dataset.theme === "light" ? "dark" : "light";
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem("ny0theme", next); } catch {}
  });
  $$("[data-copy]").forEach((b) => b.addEventListener("click", async () => {
    try { await navigator.clipboard.writeText(b.dataset.copy); const t = b.innerHTML; b.textContent = "Copied!"; setTimeout(() => (b.innerHTML = t), 1200); } catch {}
  }));

  const post = async (id, body) => {
    const res = await fetch(`/api/servers/${id}/action`, { method: "POST", headers: { "X-CSRF": csrf }, body: new URLSearchParams(body) });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) alert(data.error || "Action failed");
    else if (data.supervisor === false) alert("Request queued, but the supervisor (ny0d) isn't running — nothing will happen until it is started.");
    return res.ok;
  };

  const setBadge = (badge, status) => {
    if (!badge) return;
    badge.textContent = status;
    badge.className = "badge" + (tones[status] ? ` badge-${tones[status]}` : "");
  };
  const setQuick = (row, status) => {
    row.dataset.statusValue = status;
    const b = $("[data-quick]", row); if (!b) return;
    const running = status === "online" || status === "starting";
    b.dataset.quick = running ? "stop" : "start";
    b.className = "btn btn-sm " + (running ? "btn-danger" : "btn-success");
    b.disabled = status === "installing" || status === "stopping";
    const label = $("span", b); if (label) label.textContent = running ? "Stop" : "Start";
  };

  // ---- server lists (dashboard + servers page) ----
  $$("[data-quick]").forEach((b) => b.addEventListener("click", async () => {
    const row = b.closest("[data-sid]"); b.disabled = true;
    await post(row.dataset.sid, { action: b.dataset.quick });
  }));
  const ft = $("[data-filter-text]"), fs = $("[data-filter-status]");
  if (ft && fs) {
    const run = () => {
      const t = ft.value.toLowerCase(); let shown = 0;
      $$("[data-sid]").forEach((r) => {
        const ok = r.textContent.toLowerCase().includes(t) && (!fs.value || r.dataset.statusValue === fs.value);
        r.classList.toggle("hidden", !ok); shown += ok;
      });
      $("[data-no-match]")?.classList.toggle("hidden", shown > 0);
    };
    ft.addEventListener("input", run); fs.addEventListener("change", run);
  }

  // ---- dashboard live stats ----
  const mb = (n) => (n >= 1073741824 ? (n / 1073741824).toFixed(1) + " GB" : Math.round(n / 1048576) + " MB");
  const meter = (key, pct, detail) => {
    const m = $(`[data-meter="${key}"]`); if (!m) return;
    const bar = $("i", m); bar.style.width = Math.max(0, Math.min(100, pct || 0)) + "%";
    bar.className = pct > 90 ? "bad" : pct > 75 ? "warn" : "";
    $("[data-meter-detail]", m).textContent = detail;
  };
  const live = (k, v) => { const e = $(`[data-live="${k}"]`); if (e) e.textContent = v; };
  const pollStats = async () => {
    try {
      const d = await (await fetch("/api/stats")).json();
      const h = d.host, t = d.totals;
      live("servers", t.total); live("servers-sub", `${t.up} running`); live("players", t.players);
      live("cpu", h.cpu == null ? "—" : h.cpu + "%");
      if (h.mem_total) { live("mem", Math.round((100 * h.mem_used) / h.mem_total) + "%"); live("mem-sub", `${mb(h.mem_used)} of ${mb(h.mem_total)}`); }
      meter("cpu", h.cpu, h.cpu == null ? "n/a" : h.cpu + "%" + (h.load ? ` · load ${h.load[0]}` : ""));
      if (h.mem_total) {
        meter("mem", (100 * h.mem_used) / h.mem_total, `${mb(h.mem_used)} / ${mb(h.mem_total)}`);
        meter("alloc", (100 * t.rss) / h.mem_total, `${mb(t.rss)} of ${mb(h.mem_total)}`);
      }
      if (h.disk_total) meter("disk", (100 * h.disk_used) / h.disk_total, `${mb(h.disk_used)} / ${mb(h.disk_total)}`);
      d.servers.forEach((s) => {
        const row = $(`[data-sid="${s.id}"]`); if (!row) return;
        setBadge($("[data-status]", row), s.status); setQuick(row, s.status);
        const p = $("[data-players]", row); if (p) p.textContent = s.players;
      });
      const sup = $("[data-sup]");
      if (sup) { sup.className = "sup " + (d.daemon ? "ok" : "bad"); const l = $("span", sup); if (l) l.textContent = d.daemon ? "Supervisor online" : "Supervisor offline"; }
      $("[data-sup-warning]")?.classList.toggle("hidden", d.daemon);
    } catch {}
    setTimeout(pollStats, 4000);
  };
  if ($("[data-live]") || $("[data-server-list]")) pollStats();

  // ---- create-server form ----
  const cform = $("form[data-create]");
  if (cform) {
    const ports = JSON.parse(cform.dataset.ports), port = $("[data-port]", cform);
    const sync = () => {
      const g = ($('input[name="game"]:checked', cform) || {}).value;
      if (g && port) port.placeholder = ports[g] ? `auto (${ports[g]})` : "auto";
      $$("[data-for]", cform).forEach((e) => {
        const on = e.dataset.for === g; e.classList.toggle("hidden", !on);
        $$("input,select", e).forEach((i) => (i.disabled = !on));
      });
    };
    $$('input[name="game"]', cform).forEach((r) => r.addEventListener("change", sync)); sync();
    const gf = $("[data-game-filter]", cform);
    gf?.addEventListener("input", () => {
      const q = gf.value.toLowerCase().trim(); let any = false;
      $$("[data-cat]", cform).forEach((c) => {
        let n = 0; $$("[data-gname]", c).forEach((l) => { const ok = l.dataset.gname.includes(q); l.classList.toggle("hidden", !ok); n += ok; });
        c.classList.toggle("hidden", !n); any ||= n > 0;
      });
      $("[data-no-game]", cform).classList.toggle("hidden", any);
    });
  }

  // ---- single server page ----
  const root = $("#server");
  if (!root) return;
  const id = root.dataset.id, con = $("[data-console]", root), badge = $("[data-status]", root);
  const players = $("[data-players]", root), rssEl = $("[data-rss]", root), upEl = $("[data-uptime]", root);
  const colors = { error: "var(--error)", warn: "var(--warning)", system: "var(--accent-strong)", cmd: "var(--info)" };
  let offset = 0, started = root.dataset.started ? +root.dataset.started : null, tick = 0;

  $$("[data-action]", root).forEach((b) => b.addEventListener("click", () => {
    const a = b.dataset.action;
    if (a === "install" && !confirm("Download the game server files again?")) return;
    if (a === "kill" && !confirm("Force-stop kills the process immediately and may lose unsaved data. Continue?")) return;
    post(id, { action: a });
  }));
  $("[data-command]", root).addEventListener("submit", (e) => {
    e.preventDefault(); const input = e.target.cmd;
    if (input.value.trim()) post(id, { action: "command", cmd: input.value });
    input.value = "";
  });

  const dur = (s) => { s = Math.max(0, s | 0); const d = (s / 86400) | 0, h = ((s % 86400) / 3600) | 0, m = ((s % 3600) / 60) | 0; return d ? `${d}d ${h}h` : h ? `${h}h ${m}m` : m ? `${m}m ${s % 60}s` : `${s}s`; };
  setInterval(() => { upEl.textContent = started ? dur(Date.now() / 1000 - started) : "—"; }, 1000);
  upEl.textContent = started ? dur(Date.now() / 1000 - started) : "—";

  // Buttons only make sense in some states: Start when stopped, Stop/Restart when running, etc.
  const applyState = (st) => {
    const idle = st === "offline" || st === "error", up = st === "online" || st === "starting";
    const can = { start: idle, restart: st === "online", stop: up, kill: !idle, install: idle };
    $$("[data-action]", root).forEach((b) => { if (b.dataset.action in can) b.disabled = !can[b.dataset.action]; });
  };
  applyState(badge.textContent.trim());

  const poll = async () => {
    try {
      const d = await (await fetch(`/api/servers/${id}/console?offset=${offset}${tick++ % 5 === 0 ? "&stats=1" : ""}`)).json();
      const stick = con.scrollTop + con.clientHeight >= con.scrollHeight - 30;
      for (const l of d.lines) {
        const row = document.createElement("div");
        row.textContent = `[${l.t}] ${l.m}`;
        if (colors[l.l]) row.style.color = colors[l.l];
        con.appendChild(row);
      }
      while (con.childElementCount > 1500) con.firstChild.remove();
      if (stick) con.scrollTop = con.scrollHeight;
      offset = d.offset; setBadge(badge, d.status); applyState(d.status); players.textContent = d.players; started = d.started;
      if (d.rss !== undefined) rssEl.textContent = d.status === "online" ? d.rss + " MB" : "—";
      if (d.status !== "online") { rssEl.textContent = "—"; }
    } catch {}
    setTimeout(poll, 1000);
  };

  // ---- tabs ----
  const tabs = $$("[data-tab]", root), panes = $$("[data-pane]", root);
  const showTab = (name) => {
    if (!tabs.some((b) => b.dataset.tab === name)) name = "console";
    tabs.forEach((b) => { const on = b.dataset.tab === name; b.classList.toggle("on", on); b.setAttribute("aria-selected", on); });
    panes.forEach((p) => (p.hidden = p.dataset.pane !== name));
    if (name === "performance") window.NY0Perf?.mountAll();
    if (name === "addons") addons.refresh();
    if (name === "console") con.scrollTop = con.scrollHeight;
  };
  tabs.forEach((b) => b.addEventListener("click", () => { history.replaceState(null, "", "#" + b.dataset.tab); showTab(b.dataset.tab); }));

  const api = async (path, body) => {
    const o = body ? { method: "POST", headers: { "X-CSRF": csrf }, body: new URLSearchParams(body) } : {};
    const r = await fetch(`/api/servers/${id}/${path}`, o); const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(d.error || "Request failed");
    return d;
  };
  const toast = (msg, bad) => {
    let t = $("#toast"); if (!t) { t = document.createElement("div"); t.id = "toast"; document.body.appendChild(t); }
    t.textContent = msg; t.className = "show" + (bad ? " bad" : ""); clearTimeout(toast.t); toast.t = setTimeout(() => (t.className = ""), 3800);
  };

  // ---- reload plugins (no restart) ----
  $$("[data-reload]", root).forEach((b) => b.addEventListener("click", async () => {
    b.disabled = true;
    try { await api("reload", {}); toast("Reload sent. Watch the console for the result."); } catch (e) { toast(e.message, true); }
    b.disabled = false;
  }));

  // ---- change map dialog ----
  const dlg = $("[data-map-dialog]", root);
  if (dlg) {
    $("[data-open-map]", root).addEventListener("click", () => {
      const f = $("[data-map-form]", dlg), live = f.dataset.live === "1", up = badge.textContent.trim() === "online";
      $("[data-map-note]", dlg).textContent = !live ? "This game picks its world at start-up, so the choice is saved and used at the next restart."
        : up ? "Players on the server are moved to the new map right away." : "The server is not running: your choice is saved and used at the next start.";
      dlg.showModal();
    });
    $$("[data-close]", dlg).forEach((b) => b.addEventListener("click", () => dlg.close()));
    dlg.addEventListener("click", (e) => { if (e.target === dlg) dlg.close(); });
    $("[data-map-form]", dlg).addEventListener("submit", async (e) => {
      e.preventDefault();
      const f = e.target, err = $("[data-map-error]", dlg), btn = $("button[value=ok]", f); err.classList.add("hidden"); btn.disabled = true;
      try {
        const d = await api("map", Object.fromEntries(new FormData(f)));
        dlg.close(); toast(d.live ? "Changing map now..." : "Saved. It will be used the next time the server starts.");
        const sel = $('input[name="map"]:checked', f), lbl = $("[data-open-map] .muted", root);
        if (sel && lbl) lbl.textContent = `(${sel.closest("label").querySelector("b").textContent})`;
      } catch (x) { err.textContent = x.message; err.classList.remove("hidden"); }
      btn.disabled = false;
    });
  }

  // ---- add-ons ----
  const addons = (() => {
    const box = $("[data-addons]", root);
    if (!box || box.dataset.kind === "none") return { refresh() {} };
    const list = $("[data-installed]", box), banner = $("[data-addon-status]", box), results = $("[data-results]", box);
    const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
    const size = (n) => (n > 1048576 ? (n / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(n / 1024)) + " KB");
    let timer = null, wasRunning = false;
    const draw = (items) => {
      list.innerHTML = items.length ? items.map((i) => `<div class="inst"><span class="grow"><b>${esc(i.name)}</b><small class="muted"> ${esc(i.dir ? "" : i.file)} ${size(i.size)}</small></span><button class="btn btn-ghost btn-sm" data-rm="${esc(i.file)}" title="Remove">Remove</button></div>`).join("")
        : '<p class="muted pad">Nothing installed here yet.</p>';
    };
    const status = (st) => {
      const run = st.state === "running";
      banner.className = "alert " + (run ? "alert-info" : st.state === "error" ? "alert-error" : "alert-success") + (st.state === "idle" ? " hidden" : "");
      banner.textContent = run ? `Working: ${st.msg || "installing"}` : st.state === "error" ? `Failed: ${st.msg}` : st.msg;
      $$("[data-fw],[data-install],[data-url-install] button", box).forEach((b) => (b.disabled = run));
      if (run && !timer) timer = setInterval(refresh, 2000);
      if (!run && timer) { clearInterval(timer); timer = null; }
      if (wasRunning && !run) refresh();
      wasRunning = run;
    };
    async function refresh() {
      try { const d = await api("addons/status"); draw(d.installed); status(d.status); } catch {}
    }
    const start = async (body, label) => {
      try { await api("addons/install", body); status({ state: "running", msg: label }); refresh(); } catch (e) { toast(e.message, true); }
    };
    $$("[data-fw]", box).forEach((b) => b.addEventListener("click", () => start({ op: "framework", id: b.dataset.fw }, "downloading framework")));
    $("[data-url-install]", box)?.addEventListener("submit", (e) => { e.preventDefault(); start(Object.fromEntries(new FormData(e.target)), "downloading file"); });
    box.addEventListener("click", async (e) => {
      const rm = e.target.closest("[data-rm]");
      if (rm && confirm(`Remove ${rm.dataset.rm}?`)) { try { await api("addons/remove", { file: rm.dataset.rm }); toast("Removed. Use Reload plugins to unload it."); refresh(); } catch (x) { toast(x.message, true); } }
      const ins = e.target.closest("[data-install]");
      if (ins) start({ op: ins.dataset.op, id: ins.dataset.install, url: ins.dataset.url || "" }, "downloading " + ins.dataset.title);
    });
    const search = async (q) => {
      results.innerHTML = '<p class="muted pad">Searching...</p>';
      try {
        const r = await (await fetch(`/api/servers/${id}/addons/search?q=${encodeURIComponent(q)}`)).json();
        if (r.error) throw new Error(r.error);
        const op = box.dataset.kind === "umod" ? "umod" : "modrinth";
        results.innerHTML = r.results.length ? r.results.map((x) => `<div class="res">${x.icon ? `<img src="${esc(x.icon)}" alt="" loading="lazy" referrerpolicy="no-referrer">` : '<span class="res-ph"></span>'}<div class="grow"><b>${esc(x.title)}</b> <span class="muted xs">${esc(x.author)}</span><div class="muted sm clamp">${esc(x.desc)}</div><div class="muted xs">${Number(x.downloads).toLocaleString()} downloads${x.page ? ` - <a href="${esc(x.page)}" target="_blank" rel="noopener">details</a>` : ""}</div></div>
          <button class="btn btn-primary btn-sm" data-install="${esc(x.id)}" data-op="${op}" data-url="${esc(x.url || "")}" data-title="${esc(x.title)}">Install</button></div>`).join("") : '<p class="muted pad">No results.</p>';
      } catch (x) { results.innerHTML = `<p class="pad text-bad">${esc(x.message)}</p>`; }
    };
    const sf = $("[data-search]", box);
    sf?.addEventListener("submit", (e) => { e.preventDefault(); search(sf.q.value.trim()); });
    let first = true;
    return { refresh() { refresh(); if (first && sf) { first = false; search(""); } } };
  })();

  // ---- start tab (from the URL fragment) ----
  showTab((location.hash || "#console").slice(1));
  window.addEventListener("hashchange", () => showTab((location.hash || "#console").slice(1)));

  poll();
})();

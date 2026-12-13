// Performance charts: dependency-free SVG line/area charts with a hover read-out. Data comes from /api/metrics.
(() => {
  const NS = "http://www.w3.org/2000/svg";
  const fmtB = (n) => (n >= 1073741824 ? (n / 1073741824).toFixed(1) + " GB" : n >= 1048576 ? Math.round(n / 1048576) + " MB" : Math.round(n / 1024) + " KB");
  const nice = (v) => { if (v <= 0) return 1; const p = Math.pow(10, Math.floor(Math.log10(v))), m = v / p; return (m <= 1 ? 1 : m <= 2 ? 2 : m <= 5 ? 5 : 10) * p; };
  const clock = (ts, range, span) => { const d = new Date(ts * 1000); if (span && span < 900) return d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit", second: "2-digit" }); return range > 86400 ? d.toLocaleString([], { weekday: "short", hour: "2-digit", minute: "2-digit" }) : d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }); };

  function chart(title, rows, o) {
    // o: {fmt, max, color, step}
    const card = document.createElement("section"); card.className = "card chart";
    const last = rows.length ? rows[rows.length - 1][1] : null;
    card.innerHTML = `<div class="chart-head"><h2>${title}</h2><span class="chart-now">${last == null ? "no data yet" : o.fmt(last)}</span></div><div class="chart-box"></div>`;
    const box = card.querySelector(".chart-box");
    const draw = () => {
      box.textContent = "";
      const W = Math.max(260, box.clientWidth), H = 170, L = 44, R = 10, T = 8, B = 20, w = W - L - R, h = H - T - B;
      if (rows.length < 2) { box.innerHTML = '<div class="chart-empty">Collecting data. Samples are taken every 15 seconds while the supervisor runs.</div>'; return; }
      const t0 = rows[0][0], t1 = rows[rows.length - 1][0], max = o.max || nice(Math.max(...rows.map((r) => r[1])) * 1.1);
      const x = (t) => L + (w * (t - t0)) / Math.max(1, t1 - t0), y = (v) => T + h - (h * Math.min(v, max)) / max;
      const svg = document.createElementNS(NS, "svg"); svg.setAttribute("width", W); svg.setAttribute("height", H); svg.setAttribute("viewBox", `0 0 ${W} ${H}`);
      let g = "";
      for (let i = 0; i <= 3; i++) { const v = (max * i) / 3, yy = y(v); g += `<line x1="${L}" x2="${W - R}" y1="${yy}" y2="${yy}" class="grid"/><text x="${L - 6}" y="${yy + 3}" text-anchor="end" class="axis">${o.tick(v)}</text>`; }
      for (let i = 0; i <= 3; i++) { const t = t0 + ((t1 - t0) * i) / 3; g += `<text x="${Math.min(W - R - 18, Math.max(L + 18, x(t)))}" y="${H - 4}" text-anchor="middle" class="axis">${clock(t, o.range, t1 - t0)}</text>`; }
      // split into runs so a gap in sampling shows as a gap
      const deltas = rows.slice(1).map((r, i) => r[0] - rows[i][0]).sort((a, b) => a - b), gap = Math.max(60, (deltas[deltas.length >> 1] || 15) * 4);
      let runs = [[rows[0]]]; for (let i = 1; i < rows.length; i++) (rows[i][0] - rows[i - 1][0] > gap ? runs.push([rows[i]]) : runs[runs.length - 1].push(rows[i]));
      for (const run of runs) {
        if (run.length < 2) { g += `<circle cx="${x(run[0][0])}" cy="${y(run[0][1])}" r="2" class="dot"/>`; continue; }
        const pts = run.map((r) => `${x(r[0]).toFixed(1)},${y(r[1]).toFixed(1)}`);
        g += `<path d="M${pts[0]} L${pts.join(" L")} L${x(run[run.length - 1][0]).toFixed(1)},${T + h} L${x(run[0][0]).toFixed(1)},${T + h} Z" class="area"/><path d="M${pts.join(" L")}" class="line"/>`;
      }
      svg.innerHTML = g + `<line class="cursor" y1="${T}" y2="${T + h}" style="display:none"/><circle class="cdot" r="3.5" style="display:none"/>`;
      const tip = document.createElement("div"); tip.className = "chart-tip"; tip.style.display = "none";
      const cur = svg.querySelector(".cursor"), cdot = svg.querySelector(".cdot");
      const move = (ev) => {
        const r = svg.getBoundingClientRect(), px = (ev.touches ? ev.touches[0].clientX : ev.clientX) - r.left, t = t0 + ((px - L) / w) * (t1 - t0);
        let best = rows[0]; for (const q of rows) if (Math.abs(q[0] - t) < Math.abs(best[0] - t)) best = q;
        const bx = x(best[0]), by = y(best[1]);
        cur.setAttribute("x1", bx); cur.setAttribute("x2", bx); cdot.setAttribute("cx", bx); cdot.setAttribute("cy", by);
        cur.style.display = cdot.style.display = tip.style.display = "";
        tip.textContent = `${clock(best[0], o.range, t1 - t0)}  ${o.fmt(best[1])}`; tip.style.left = Math.min(W - 150, Math.max(0, bx - 60)) + "px";
      };
      const out = () => (cur.style.display = cdot.style.display = tip.style.display = "none");
      svg.addEventListener("mousemove", move); svg.addEventListener("touchmove", move, { passive: true }); svg.addEventListener("mouseleave", out); svg.addEventListener("touchend", out);
      box.append(svg, tip);
    };
    new ResizeObserver(draw).observe(box); requestAnimationFrame(draw);
    return card;
  }

  async function load(el) {
    const scope = el.parentElement, sel = scope.querySelector("[data-perf-target]");
    const sid = sel ? sel.value : el.dataset.server, range = el.dataset.range || "3600";
    try {
      const d = await (await fetch(`/api/metrics?server=${encodeURIComponent(sid)}&range=${range}`)).json();
      const rows = d.rows || [], R = +range, host = sid === "0";
      el.textContent = "";
      const col = (i) => rows.map((r) => [r[0], r[i]]);
      if (host) {
        el.append(chart("CPU", col(1), { fmt: (v) => v.toFixed(0) + "%", tick: (v) => v.toFixed(0) + "%", max: 100, range: R }),
                  chart("Memory", col(2), { fmt: fmtB, tick: fmtB, max: d.mem_total || 0, range: R }));
      } else {
        const peak = Math.max(0, ...rows.map((r) => r[1]));
        el.append(chart("CPU (100% = one core)", col(1), { fmt: (v) => v.toFixed(0) + "%", tick: (v) => v.toFixed(0) + "%", max: Math.max(100, nice(peak * 1.1)), range: R }),
                  chart("Memory", col(2), { fmt: fmtB, tick: fmtB, range: R }),
                  chart("Players", col(3), { fmt: (v) => Math.round(v) + "", tick: (v) => Math.round(v) + "", max: Math.max(4, nice(Math.max(0, ...col(3).map((r) => r[1])))), range: R }));
      }
      if (!rows.length) el.insertAdjacentHTML("afterbegin", '<div class="alert alert-info" style="grid-column:1/-1">No samples recorded yet. The supervisor takes one every 15 seconds.</div>');
    } catch { el.innerHTML = '<div class="alert alert-error">Could not load performance data.</div>'; }
  }

  function mount(el) {
    if (!el.dataset.range) el.dataset.range = "3600";
    if (!el._wired) {
      el._wired = true; const scope = el.parentElement;
      scope.querySelectorAll("[data-range]").forEach((b) => { if (b !== el) b.addEventListener("click", () => { el.dataset.range = b.dataset.range; scope.querySelectorAll("[data-range]").forEach((x) => x !== el && x.classList.toggle("on", x === b)); load(el); }); });
      scope.querySelector("[data-perf-target]")?.addEventListener("change", (e) => { history.replaceState(null, "", e.target.value === "0" ? "/performance" : `/performance?server=${e.target.value}`); load(el); });
      setInterval(() => { if (el.offsetParent) load(el); }, 15000);
    }
    load(el);
  }
  window.NY0Perf = { mountAll: () => document.querySelectorAll("[data-perf]").forEach(mount) };
  document.querySelectorAll("[data-perf]:not([data-lazy])").forEach(mount);
})();

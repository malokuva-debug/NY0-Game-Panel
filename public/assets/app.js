(() => {
  const root = document.getElementById("server");
  if (!root) return;
  const id = root.dataset.id;
  const csrf = document.querySelector('meta[name="csrf"]').content;
  const con = root.querySelector("[data-console]");
  const badge = root.querySelector("[data-status]");
  const players = root.querySelector("[data-players]");
  const colors = { error: "var(--error)", warn: "var(--warning)", system: "var(--accent-strong)", cmd: "var(--info)" };
  let offset = 0;

  const post = async (body) => {
    const res = await fetch(`/api/servers/${id}/action`, { method: "POST", headers: { "X-CSRF": csrf }, body: new URLSearchParams(body) });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) alert(data.error || "Action failed");
  };

  root.querySelectorAll("[data-action]").forEach((b) =>
    b.addEventListener("click", () => {
      if (b.dataset.action === "install" && !confirm("Download the game server files again?")) return;
      post({ action: b.dataset.action });
    })
  );
  root.querySelector("[data-command]").addEventListener("submit", (e) => {
    e.preventDefault();
    const input = e.target.cmd;
    if (input.value.trim()) post({ action: "command", cmd: input.value });
    input.value = "";
  });

  const poll = async () => {
    try {
      const res = await fetch(`/api/servers/${id}/console?offset=${offset}`);
      const d = await res.json();
      const stick = con.scrollTop + con.clientHeight >= con.scrollHeight - 30;
      for (const l of d.lines) {
        const row = document.createElement("div");
        row.textContent = `[${l.t}] ${l.m}`;
        if (colors[l.l]) row.style.color = colors[l.l];
        con.appendChild(row);
      }
      while (con.childElementCount > 1500) con.firstChild.remove();
      if (stick) con.scrollTop = con.scrollHeight;
      offset = d.offset;
      badge.textContent = d.status;
      players.textContent = d.players;
    } catch {}
    setTimeout(poll, 1000);
  };
  poll();
})();

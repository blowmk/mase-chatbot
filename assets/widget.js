/* MASE – widget de chat pentru WordPress. Configurația vine din MASE_CFG (wp_localize_script). */
(function () {
  "use strict";
  var cfg = window.MASE_CFG || {};
  var endpoint = cfg.endpoint || "/wp-json/mase/v1/chat";
  var assets = cfg.assets || "";
  var pos = cfg.position === "left" ? "left" : "right";
  var STORAGE = "mase-turns";
  var MAX_TURNS = 16;
  // limba ferestrei = limba paginii (trimisă de server); limba butoanelor de sub un răspuns = limba răspunsului
  var lang = cfg.lang === "en" ? "en" : "ro";
  var TEXT = {
    ro: { open: "Deschide asistentul ", show: "Arată asistentul ", hide: "Ascunde asistentul", bubble: "Salut! Sunt MASE.\nCu ce te pot ajuta?",
      reset: "Conversație nouă", close: "Închide", message: "Mesaj", send: "Trimite", placeholder: "Scrie un mesaj...", greeting: "Bună! Sunt MASE.",
      openLink: "Deschide", error: "Eroare ", noAnswer: "Nu am primit niciun răspuns. Reîncercați.", choose: "Alege o opțiune:", unreachable: "Nu s-a putut contacta asistentul.",
      year: "alege anul:", series: "alege seria:", group: "alege grupa:", programme: "alege programul:", back: "← Înapoi", again: "↻ Altă alegere" },
    en: { open: "Open the assistant ", show: "Show the assistant ", hide: "Hide the assistant", bubble: "Hi! I'm MASE.\nHow can I help you?",
      reset: "New conversation", close: "Close", message: "Message", send: "Send", placeholder: "Type a message...", greeting: "Hello! I'm MASE.",
      openLink: "Open", error: "Error ", noAnswer: "No answer was received. Please try again.", choose: "Choose an option:", unreachable: "The assistant could not be reached.",
      year: "choose the year:", series: "choose the series:", group: "choose the group:", programme: "choose the programme:", back: "← Back", again: "↻ Choose again" }
  };
  var T = TEXT[lang];
  function tr(l) { return TEXT[l === "en" ? "en" : l === "ro" ? "ro" : lang]; }
  var ICONS = {
    cap: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11.5V16c0 1.5 3 3 6 3s6-1.5 6-3v-4.5"/><path d="M22 9v6"/></svg>',
    cal: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>',
    doc: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/></svg>',
    info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>',
    ev: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="m9.5 15 2 2 3.5-3.5"/></svg>',
    q: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .8-1 1.5"/><path d="M12 17h.01"/></svg>'
  };

  // ---------- markup ----------
  document.documentElement.style.setProperty("--mase-c", cfg.color || "#8c1a2d");
  var btn = document.createElement("button");
  btn.id = "mase-btn"; btn.className = pos; btn.type = "button";
  btn.setAttribute("aria-label", T.open + (cfg.title || "MASE"));
  if (cfg.launcher !== "button") {
    // mascota cu bulă de text (ca la ase.ro); dispare cât timp chatul este deschis
    btn.classList.add("mascot");
    var bubbleText = (cfg.launcherText == null ? T.bubble : cfg.launcherText).trim();
    var bubble = "";
    if (bubbleText) {
      bubble = '<span class="mase-bubble">' + bubbleText.split("\n").map(function (l) { return "<span>" + esc(l.trim()) + "</span>"; }).join("") + "</span>";
    }
    // poza mascotei: „floating” (plutind, cu tableta) pe pagină și „standing” (în picioare) în chat, sau invers
    btn.innerHTML = bubble + '<img src="' + assets + (cfg.mascot === "standing" ? "mase-standing.png" : "mase-hero.png") + '" alt="">';
  }

  var panel = document.createElement("div");
  panel.id = "mase"; panel.className = pos;
  panel.setAttribute("role", "dialog"); panel.setAttribute("aria-label", cfg.title || "MASE");
  panel.innerHTML =
    '<div class="mase-head"><div class="mase-logo"><img src="' + assets + 'mase-logo.png" alt=""></div>' +
    '<div class="mase-ttl"><h2></h2><p></p></div>' +
    '<div class="mase-tools"><button type="button" class="mase-reset"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/></svg></button>' +
    '<button type="button" class="mase-close"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div></div>' +
    '<div class="mase-thread" aria-live="polite">' +
    '<div class="mase-hero" aria-hidden="true"><img src="' + assets + (cfg.mascot === "standing" ? "mase-hero.png" : "mase-standing.png") + '" alt=""></div>' +
    '<div class="mase-row mase-greet"><div class="mase-av greet" aria-hidden="true"><img src="' + assets + 'mase-standing.png" alt=""></div><div class="mase-m bot"></div></div>' +
    '<div class="mase-opts"></div></div>' +
    '<p class="mase-note" hidden></p>' +
    '<form><textarea rows="1"></textarea><button type="submit" class="mase-send"><svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2.5 11.2 21 3.4c.8-.3 1.6.5 1.3 1.3l-6.6 17.6c-.3.9-1.6.9-1.9 0l-2.6-7.3-7.1-2.1c-.9-.3-.9-1.5-.2-1.7zm9.9 3.3 2.2 6.1 4.9-13.1-7.1 7z"/></svg></button></form>' +
    '<div class="mase-foot"></div>';
  panel.querySelector(".mase-ttl h2").textContent = cfg.title || "MASE";
  panel.querySelector(".mase-ttl p").textContent = cfg.subtitle || "";
  panel.querySelector(".mase-foot").textContent = cfg.footer || "";
  panel.setAttribute("lang", lang);
  panel.querySelector(".mase-reset").title = T.reset;
  panel.querySelector(".mase-reset").setAttribute("aria-label", T.reset);
  panel.querySelector(".mase-close").setAttribute("aria-label", T.close);
  panel.querySelector("textarea").setAttribute("aria-label", T.message);
  panel.querySelector(".mase-send").setAttribute("aria-label", T.send);
  var thread = panel.querySelector(".mase-thread");
  var opts = panel.querySelector(".mase-opts");
  var note = panel.querySelector(".mase-note");
  var form = panel.querySelector("form");
  var input = panel.querySelector("textarea");
  var send = panel.querySelector(".mase-send");
  input.placeholder = cfg.placeholder || T.placeholder;
  (cfg.topics || []).forEach(function (t) {
    var b = document.createElement("button");
    b.type = "button"; b.className = "mase-opt"; b.setAttribute("data-q", t.q || t.label);
    b.innerHTML = (ICONS[t.icon] || ICONS.q) + "<span></span>";
    b.querySelector("span").textContent = t.label;
    opts.appendChild(b);
  });
  // containerul launcher-ului: mascota/butonul, X-ul de ascundere și săgeata de readucere (de la marginea ecranului)
  var launch = document.createElement("div");
  launch.id = "mase-launch"; launch.className = pos;
  var hideBtn = document.createElement("button");
  hideBtn.type = "button"; hideBtn.className = "mase-hide"; hideBtn.setAttribute("aria-label", T.hide); hideBtn.innerHTML = "&times;";
  var tab = document.createElement("button");
  tab.type = "button"; tab.className = "mase-tab"; tab.setAttribute("aria-label", T.show + (cfg.title || "MASE"));
  tab.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + (pos === "left" ? "M9 6l6 6-6 6" : "M15 6l-6 6 6 6") + '"/></svg><img src="' + assets + 'mase-avatar.png" alt="">';
  launch.appendChild(btn); launch.appendChild(hideBtn); launch.appendChild(tab);
  document.body.appendChild(launch); document.body.appendChild(panel);
  // "1" = ascunsă de vizitator, "0" = adusă înapoi de vizitator; fără valoare = implicit (pe pagina principală poate porni ascunsă)
  function setHidden(h) {
    launch.classList.toggle("hidden", h);
    try { sessionStorage.setItem("mase_hidden", h ? "1" : "0"); } catch (e) {}
  }
  var st = null; try { st = sessionStorage.getItem("mase_hidden"); } catch (e) {}
  if (st === "1" || (st !== "0" && cfg.startHidden)) launch.classList.add("hidden", "nofx");
  hideBtn.addEventListener("click", function (e) { e.stopPropagation(); setHidden(true); });
  tab.addEventListener("click", function () { launch.classList.remove("nofx"); setHidden(false); });

  // ---------- redare Markdown minimală și sigură ----------
  function esc(s) { return s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;"); }
  function inline(s) {
    return s.replace(/`([^`]+)`/g, "<code>$1</code>")
      .replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>")
      .replace(/(^|[^*])\*([^*\n]+)\*/g, "$1<em>$2</em>")
      .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>')
      .replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, '$1<a href="$2" target="_blank" rel="noopener noreferrer">$2</a>');
  }
  function render(md, l) {
    var lines = esc(md).split("\n"), html = "", list = null, para = [];
    // un paragraf format doar dintr-un link devine un buton de deschis (ex. foaia de orar)
    var ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3h7v7"/><path d="M21 3l-9 9"/><path d="M19 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h6"/></svg>';
    function closePara() {
      if (!para.length) return;
      var txt = para.join(" "), only = /^\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)\s*\.?$/.exec(txt);
      if (only) html += '<a class="mase-link" href="' + only[2] + '" target="_blank" rel="noopener noreferrer"><span class="t">' + inline(only[1]) + '</span><span class="o">' + ICON + tr(l).openLink + '</span></a>';
      else html += "<p>" + inline(txt) + "</p>";
      para = [];
    }
    function closeList() { if (list) { html += "</" + list + ">"; list = null; } }
    for (var i = 0; i < lines.length; i++) {
      var ln = lines[i];
      var ul = /^\s*[-*•]\s+(.*)/.exec(ln), ol = /^\s*\d+[.)]\s+(.*)/.exec(ln), h = /^\s*#{1,6}\s+(.*)/.exec(ln);
      if (ul || ol) { closePara(); var t = ul ? "ul" : "ol"; if (list !== t) { closeList(); list = t; html += "<" + t + ">"; } html += "<li>" + inline((ul || ol)[1]) + "</li>"; }
      else if (h) { closePara(); closeList(); html += "<p><strong>" + inline(h[1]) + "</strong></p>"; }
      else if (ln.trim() === "") { closePara(); closeList(); }
      else { closeList(); para.push(ln.trim()); }
    }
    closePara(); closeList();
    return html;
  }
  panel.querySelector(".mase-greet .mase-m").innerHTML = render(cfg.greeting || T.greeting);

  // ---------- stare ----------
  var turns = [], busy = false;
  try { turns = JSON.parse(sessionStorage.getItem(STORAGE) || "[]"); } catch (e) { turns = []; }
  function save() { try { sessionStorage.setItem(STORAGE, JSON.stringify(turns.slice(-MAX_TURNS))); } catch (e) {} }
  function showNote(t) { note.textContent = t || ""; note.hidden = !t; }
  function add(role, text, l) {
    var el = document.createElement("div");
    el.className = "mase-m " + role;
    if (role === "user") { el.textContent = text; thread.appendChild(el); }
    else {
      el.innerHTML = render(text, l);
      if (el.querySelector(".mase-link")) el.classList.add("wide");
      var row = document.createElement("div"); row.className = "mase-row";
      row.innerHTML = '<div class="mase-av" aria-hidden="true"><img src="' + assets + 'mase-avatar.png" alt=""></div>';
      row.appendChild(el); thread.appendChild(row);
    }
    thread.scrollTop = thread.scrollHeight;
    return el;
  }
  function restore() {
    turns.forEach(function (m) { add(m.role === "user" ? "user" : "bot", m.content, m.lang); });
    opts.hidden = turns.length > 0;
  }
  function setBusy(b) { busy = b; send.disabled = b; input.disabled = b; }

  // ---------- trimitere ----------
  function ask(text) {
    text = (text || "").trim();
    if (!text || busy) return;
    showNote(""); opts.hidden = true;
    if (flowBox) { flowBox.remove(); flowBox = null; }
    input.value = ""; input.style.height = "auto";
    add("user", text);
    turns.push({ role: "user", content: text }); turns = turns.slice(-MAX_TURNS);
    var bot = add("bot", "");
    bot.innerHTML = '<span class="mase-typing"><i></i><i></i><i></i></span>';
    setBusy(true);
    // serverului îi ajung doar rolul și textul; limba paginii decide răspunsul când mesajul nu o arată
    var payload = JSON.stringify({ messages: turns.map(function (m) { return { role: m.role, content: m.content }; }), stream: !!cfg.stream, lang: lang });
    fetch(endpoint, { method: "POST", headers: { "Content-Type": "application/json" }, body: payload, credentials: "same-origin" })
      .then(function (res) {
        var ct = res.headers.get("content-type") || "";
        if (ct.indexOf("text/event-stream") === 0) return readStream(res, bot);
        return res.json().then(function (j) {
          if (!res.ok || j.error) throw new Error(j.error || j.message || (T.error + res.status));
          return { answer: j.answer || "", flow: j.flow || null, lang: j.lang };
        });
      })
      .then(function (r) {
        if (typeof r === "string") r = { answer: r, flow: null };
        if (!r.answer && !r.flow) throw new Error(T.noAnswer);
        var rl = r.lang === "en" || r.lang === "ro" ? r.lang : lang;
        bot.innerHTML = render(r.answer || tr(rl).choose, rl);
        if (bot.querySelector(".mase-link")) bot.classList.add("wide");
        turns.push({ role: "assistant", content: r.answer || "", lang: rl }); save();
        if (r.flow && r.flow.length) renderFlow(r.flow, [], rl);
      })
      .catch(function (err) {
        turns.pop(); save();
        bot.classList.add("err");
        bot.textContent = err.message || T.unreachable;
      })
      .finally(function () { setBusy(false); thread.scrollTop = thread.scrollHeight; input.focus(); });
  }
  // ---------- pași ghidați (butoane sub răspuns, fără apel la server) ----------
  var flowBox = null;
  function renderFlow(nodes, trail, l) {
    var F = tr(l);
    if (flowBox) flowBox.remove();
    flowBox = document.createElement("div");
    // butoane uniforme: eticheta scurtă (ex. „MAP”) pe buton, numele complet apare ca mesaj după apăsare
    var labels = nodes.map(function (n) { return n.short || n.label || ""; });
    var maxLen = Math.max.apply(null, labels.map(function (l) { return l.length; }));
    flowBox.className = "mase-opts mase-flow" + (maxLen > 22 ? " one-col" : (maxLen <= 8 && nodes.length >= 5 ? " cols3" : ""));
    nodes.forEach(function (n, i) {
      var b = document.createElement("button");
      b.type = "button"; b.className = "mase-opt";
      if (n.short && n.short !== n.label) b.title = n.label;
      b.innerHTML = "<span></span>"; b.querySelector("span").textContent = labels[i];
      b.addEventListener("click", function () {
        flowBox.remove(); flowBox = null;
        add("user", n.label);
        if (n.options && n.options.length) {
          var first = (n.options[0].label || "").toLowerCase();
          var ask = /^(anul|year)/.test(first) ? F.year : /^(seria|series|english series)/.test(first) ? F.series : /^(grupa|group)/.test(first) ? F.group : F.programme;
          add("bot", n.label + " – " + ask, l);
          renderFlow(n.options, trail.concat([{ nodes: nodes, label: n.label }]), l);
        } else {
          add("bot", n.answer || "", l);
          turns.push({ role: "user", content: n.label }, { role: "assistant", content: n.answer || "", lang: l }); save();
          renderRestart(trail.length ? trail[0].nodes : nodes, l);
        }
      });
      flowBox.appendChild(b);
    });
    if (trail.length) {
      var back = document.createElement("button");
      back.type = "button"; back.className = "mase-opt mase-back"; back.innerHTML = "<span>" + F.back + "</span>";
      back.addEventListener("click", function () { var prev = trail[trail.length - 1]; renderFlow(prev.nodes, trail.slice(0, -1), l); });
      flowBox.appendChild(back);
    }
    thread.appendChild(flowBox); thread.scrollTop = thread.scrollHeight;
  }
  function renderRestart(rootNodes, l) {
    flowBox = document.createElement("div");
    flowBox.className = "mase-opts mase-flow";
    var b = document.createElement("button");
    b.type = "button"; b.className = "mase-opt mase-back"; b.innerHTML = "<span>" + tr(l).again + "</span>";
    b.addEventListener("click", function () { renderFlow(rootNodes, [], l); });
    flowBox.appendChild(b); thread.appendChild(flowBox); thread.scrollTop = thread.scrollHeight;
  }

  function readStream(res, bot) {
    var reader = res.body.getReader(), dec = new TextDecoder(), buf = "", answer = "", error = null, alang = null;
    function pump() {
      return reader.read().then(function (r) {
        if (r.done) return;
        buf += dec.decode(r.value, { stream: true });
        var parts = buf.split("\n\n"); buf = parts.pop();
        parts.forEach(function (p) {
          var line = p.split("\n").find(function (l) { return l.indexOf("data: ") === 0; });
          if (!line) return;
          try {
            var ev = JSON.parse(line.slice(6));
            if (ev.type === "delta") { answer += ev.text; bot.innerHTML = render(answer); thread.scrollTop = thread.scrollHeight; }
            else if (ev.type === "done") alang = ev.lang || null;
            else if (ev.type === "error") error = ev.message;
          } catch (e) {}
        });
        return pump();
      });
    }
    return pump().then(function () { if (error) throw new Error(error); return { answer: answer, flow: null, lang: alang }; });
  }

  // ---------- evenimente ----------
  form.addEventListener("submit", function (e) { e.preventDefault(); ask(input.value); });
  input.addEventListener("keydown", function (e) { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); ask(input.value); } });
  input.addEventListener("input", function () { input.style.height = "auto"; input.style.height = Math.min(input.scrollHeight, 140) + "px"; });
  opts.addEventListener("click", function (e) { var b = e.target.closest(".mase-opt"); if (b) ask(b.getAttribute("data-q")); });
  // Pe telefon, înălțimea ferestrei se măsoară din JavaScript (visualViewport): pe iOS unitățile CSS
  // nu urmăresc corect bara Safari și tastatura, iar fereastra rămânea mai scurtă decât ecranul.
  function fitMobile() {
    var mobile = (window.innerWidth <= 600 || window.innerHeight <= 520) && panel.classList.contains("open");
    if (!mobile) { panel.style.height = ""; panel.style.top = ""; return; }
    var vv = window.visualViewport;
    var h = vv ? vv.height : window.innerHeight;
    var t = vv ? vv.offsetTop : 0;
    panel.style.top = Math.max(0, t) + "px";
    panel.style.height = Math.round(h) + "px";
    thread.scrollTop = thread.scrollHeight;
  }
  function setOpen(open) {
    panel.classList.toggle("open", open);
    document.body.classList.toggle("mase-open", open);
    document.documentElement.classList.toggle("mase-open", open);
    fitMobile();
    if (open) { thread.scrollTop = thread.scrollHeight; if (window.innerWidth > 600 && window.innerHeight > 520) input.focus(); }
  }
  window.addEventListener("resize", fitMobile);
  window.addEventListener("orientationchange", function () { setTimeout(fitMobile, 300); });
  if (window.visualViewport) { window.visualViewport.addEventListener("resize", fitMobile); window.visualViewport.addEventListener("scroll", fitMobile); }
  input.addEventListener("focus", function () { setTimeout(fitMobile, 300); });
  input.addEventListener("blur", function () { setTimeout(fitMobile, 300); });
  btn.addEventListener("click", function () { setOpen(!panel.classList.contains("open")); });
  panel.querySelector(".mase-close").addEventListener("click", function () { setOpen(false); });
  panel.querySelector(".mase-reset").addEventListener("click", function () {
    if (busy) return;
    turns = []; save(); flowBox = null;
    Array.prototype.slice.call(thread.children).forEach(function (el) {
      // rămân doar mascota, întâmpinarea și subiectele; butoanele unui răspuns anterior (mase-flow) se șterg și ele
      var keep = el.classList.contains("mase-hero") || el.classList.contains("mase-greet") || (el.classList.contains("mase-opts") && !el.classList.contains("mase-flow"));
      if (!keep) el.remove();
    });
    opts.hidden = false; showNote("");
  });
  restore();
})();

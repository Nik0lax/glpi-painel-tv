<?php
/**
 * Painel de Chamados em tempo real (tela cheia para TV/monitor, sem scroll).
 * HTML + CSS + JavaScript puro, sem dependencias externas (sem CDN).
 *
 * Mesmo sistema visual do Painel de Gestao:
 *  - Paleta 60/30/10 (base / superficies e texto / acento unico).
 *  - Von Restorff: "Abertos agora" e o unico contador com acento.
 *  - Hick/Miller: 5 contadores, 5 chamados por pagina.
 *  - Doherty: barra de rotacao de pagina e de atualizacao visiveis.
 *  - Tesler: o SLA de cada chamado aparece como barra e tempo restante,
 *    sem o operador precisar calcular nada.
 */

include('../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight('ticket', Ticket::READALL);

$refresh = (int) PluginPainelConfig::get('refresh', 30);
if ($refresh < 10) {
    $refresh = 10;
}
$sound = (int) PluginPainelConfig::get('sound', 1);
$theme = PluginPainelConfig::get('theme', 'dark') === 'light' ? 'light' : 'dark';

$data_url        = $CFG_GLPI['root_doc'] . '/plugins/painel/ajax/data.php';
$ticket_form_url = $CFG_GLPI['root_doc'] . '/front/ticket.form.php';

// ---- Colunas exibidas (configuraveis) ----
$cfg_columns    = PluginPainelConfig::getColumns();
$cfg_col_labels = PluginPainelConfig::getAvailableColumns();
$fill_col = in_array('title', $cfg_columns, true) ? 'title' : end($cfg_columns);

// ---- Entidade(s) exibidas (rodape) ----
global $DB;
if (trim((string) PluginPainelConfig::get('entities', '')) === '') {
    $entity_label = 'Entidades ativas do usuário';
} else {
    $entity_names = [];
    $entity_ids   = PluginPainelConfig::getEntities();
    if (!empty($entity_ids)) {
        foreach ($DB->request(['FROM' => 'glpi_entities', 'WHERE' => ['id' => $entity_ids]]) as $ent) {
            $entity_names[] = $ent['completename'] !== '' ? $ent['completename'] : $ent['name'];
        }
    }
    $entity_label = $entity_names ? implode(', ', $entity_names) : 'Todas as entidades';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Painel de Chamados · TI</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
html{font-size:clamp(12px,min(1.9vh,1.05vw),30px)}

/* ===== Paleta 60 / 30 / 10 (igual ao Painel de Gestao) ===== */
body.theme-dark{
  --base:#0c0d0f;
  --surface:#15171a; --surface-2:#1c1f23; --line:#26292e;
  --ink:#eceae4; --ink-2:#a3a29c; --ink-3:#64645f;
  --accent:#d4f25a; --accent-ink:#0c0d0f; --accent-soft:rgba(212,242,90,.14);
  --warn:#ff6b4a; --warn-soft:rgba(255,107,74,.12); --caution:#f2c14e; --caution-soft:rgba(242,193,78,.10);
  --track:rgba(236,234,228,.07);
}
body.theme-light{
  --base:#efede7;
  --surface:#ffffff; --surface-2:#f6f5f1; --line:#dedbd2;
  --ink:#141412; --ink-2:#5e5d57; --ink-3:#9a988f;
  --accent:#3b5bfd; --accent-ink:#ffffff; --accent-soft:rgba(59,91,253,.10);
  --warn:#d6411f; --warn-soft:rgba(214,65,31,.08); --caution:#b7860b; --caution-soft:rgba(183,134,11,.09);
  --track:rgba(20,20,18,.07);
}

html,body{height:100%;overflow:hidden;background:var(--base);color:var(--ink)}
body{font-family:"Segoe UI Variable","Segoe UI",Inter,Roboto,system-ui,sans-serif;
  display:grid;grid-template-rows:auto auto 1fr auto;-webkit-font-smoothing:antialiased}
.num{font-family:Bahnschrift,"DIN Alternate","DIN Condensed","Roboto Condensed","Arial Narrow",sans-serif;
  font-variant-numeric:tabular-nums;letter-spacing:-.01em;font-weight:600}
.eyebrow{font-size:.68rem;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--ink-3)}

/* ===== Header ===== */
header{position:relative;display:flex;align-items:center;justify-content:space-between;gap:2vw;padding:1.6vh 2vw 1.4vh}
.brand{display:flex;align-items:baseline;gap:.9rem;white-space:nowrap}
.brand b{font-size:1.25rem;font-weight:700;letter-spacing:-.01em}
.brand span{font-size:.8rem;color:var(--ink-3)}
.clock{display:flex;align-items:center;gap:1.4rem}
.date{text-align:right;line-height:1.25}
.date b{display:block;font-size:.9rem;font-weight:600;text-transform:capitalize}
.date span{font-size:.78rem;color:var(--ink-3)}
#clock{font-size:2.3rem;line-height:1}
.live{display:flex;align-items:center;gap:.45rem;font-size:.7rem;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--ink-2)}
.live i{width:.5rem;height:.5rem;border-radius:50%;background:var(--accent);animation:blink 2.4s ease-in-out infinite}
.live.stale{color:var(--warn)} .live.stale i{background:var(--warn);animation:none}
@keyframes blink{50%{opacity:.25}}
.cycle{position:absolute;left:2vw;right:2vw;bottom:0;height:2px;background:var(--track);overflow:hidden;border-radius:2px}
.cycle i{display:block;height:100%;background:var(--accent);transform-origin:left;transform:scaleX(0)}
.cycle.run i{animation:fill var(--cycle) linear forwards}
@keyframes fill{from{transform:scaleX(0)}to{transform:scaleX(1)}}

/* ===== Contadores ===== */
.kpis{display:grid;grid-template-columns:1.35fr repeat(4,1fr);gap:1vw;padding:1.6vh 2vw 0}
.kpi{background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:1.5vh 1.2vw;
  display:flex;flex-direction:column;justify-content:space-between;gap:.8vh;min-width:0;
  opacity:0;transform:translateY(8px);animation:rise .5s cubic-bezier(.2,.7,.2,1) forwards}
.kpi:nth-child(2){animation-delay:.04s}.kpi:nth-child(3){animation-delay:.08s}.kpi:nth-child(4){animation-delay:.12s}.kpi:nth-child(5){animation-delay:.16s}
@keyframes rise{to{opacity:1;transform:none}}
.kpi .v{font-size:2.9rem;line-height:.9;display:flex;align-items:baseline;gap:.6rem}
.kpi .v small{font-family:"Segoe UI",system-ui,sans-serif;font-size:.78rem;font-weight:500;color:var(--ink-3);letter-spacing:0}
.kpi.hero{background:var(--accent);border-color:transparent;color:var(--accent-ink)}
.kpi.hero .eyebrow{color:var(--accent-ink);opacity:.6}
.kpi.hero .v{font-size:3.6rem}
.kpi.hero .v small{color:var(--accent-ink);opacity:.65}
.trend.up{color:var(--warn)} .trend.down{color:var(--ink-2)}

/* ===== Lista de chamados ===== */
main{min-height:0;display:flex;flex-direction:column;padding:1.6vh 2vw 1.2vh}
.list-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:1vh;flex:0 0 auto}
.pager{display:flex;align-items:center;gap:.8rem}
.dots{display:flex;gap:.35rem}
.dots i{width:.45rem;height:.45rem;border-radius:50%;background:var(--line);transition:background .2s,width .2s}
.dots i.on{background:var(--ink);width:1.3rem;border-radius:999px}
.page-lbl{font-size:.75rem;color:var(--ink-3)}
.ticket-table{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;background:var(--surface);border:1px solid var(--line);border-radius:14px;overflow:hidden}
.ticket-row{display:flex;align-items:stretch;width:100%}
.ticket-head{flex:0 0 auto;border-bottom:1px solid var(--line)}
.ticket-head .col{padding:1.1vh .8vw;font-size:.66rem;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--ink-3)}
.ticket-head .col:first-child{padding-left:1.6vw}
.ticket-body{flex:1 1 auto;min-height:0;display:flex;flex-direction:column}
.ticket-body .ticket-row{flex:0 0 20%;min-height:0;position:relative;border-top:1px solid var(--line);
  animation:row-in .35s cubic-bezier(.2,.7,.2,1) both}
.ticket-body .ticket-row:first-child{border-top:0}
.ticket-body .ticket-row:nth-child(2){animation-delay:.04s}.ticket-body .ticket-row:nth-child(3){animation-delay:.08s}
.ticket-body .ticket-row:nth-child(4){animation-delay:.12s}.ticket-body .ticket-row:nth-child(5){animation-delay:.16s}
@keyframes row-in{from{opacity:0;transform:translateX(-10px)}to{opacity:1;transform:none}}
.ticket-body .ticket-row::before{content:"";position:absolute;left:0;top:18%;bottom:18%;width:4px;border-radius:0 3px 3px 0;background:var(--prio,transparent)}
/* Estado do SLA: perto de expirar = amarelo; expirado = laranja-alerta */
.ticket-body .ticket-row.row-urgent{background:var(--caution-soft)}
.ticket-body .ticket-row.row-late{background:var(--warn-soft)}
.ticket-body .ticket-row.row-late::before{background:var(--warn);top:0;bottom:0;width:5px}
.col{display:flex;align-items:center;min-width:0;padding:.4vh .8vw;overflow:hidden}
.ticket-body .col:first-child{padding-left:1.6vw}

.col-id{flex:0 0 5.2rem}
.col-status{flex:0 0 9.5rem}
.col-title{flex:1 1 auto;line-height:1.25}
.col-category{flex:0 0 9.5rem}
.col-tech,.col-req{flex:0 0 12.5rem;flex-direction:column;align-items:stretch;justify-content:center;gap:2px}
.col-loc{flex:0 0 13rem}
/* Localizacao sempre por extenso: quebra em linhas em vez de abreviar */
.wrap{display:block;width:100%;white-space:normal;overflow-wrap:anywhere;line-height:1.2}
.col-prio{flex:0 0 9.5rem;flex-direction:column;align-items:flex-start;justify-content:center;gap:.6vh}
.col-fill{flex:1 1 auto}
.truncate{display:block;width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

.col-id a{color:var(--ink-2);text-decoration:none;font-size:1.05rem}
.ttl{font-size:1.15rem;font-weight:600;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.ticket-body .col-category,.ticket-body .col-tech,.ticket-body .col-req,.ticket-body .col-loc{font-size:.92rem;color:var(--ink-2)}
.status-badge{display:inline-flex;align-items:center;gap:.45rem;max-width:100%;font-size:.88rem;font-weight:500;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.status-badge::before{content:"";flex:0 0 auto;width:.5rem;height:.5rem;border-radius:50%;border:2px solid var(--ink-3)}
.status-badge.s1::before{border-color:var(--ink);background:var(--ink)}
.status-badge.s2::before,.status-badge.s3::before{border-color:var(--ink-2);background:transparent}
.status-badge.s4::before{border-color:var(--caution);background:var(--caution)}
.prio{display:inline-flex;align-items:center;gap:.45rem;font-size:.92rem;font-weight:600}
.prio::before{content:"";width:.6rem;height:.6rem;border-radius:2px;background:var(--prio)}
/* SLA de 1o atendimento dentro da coluna de prioridade */
.sla{display:flex;align-items:center;gap:.5rem;width:100%;font-size:.74rem;color:var(--ink-3)}
.sla .bar{flex:1 1 auto;height:.3rem;border-radius:999px;background:var(--track);overflow:hidden}
.sla .bar i{display:block;height:100%;border-radius:999px;background:var(--ink-2)}
.sla.ok{color:var(--ink-2)} .sla.ok .bar i{background:var(--accent)}
.sla.urgent{color:var(--caution)} .sla.urgent .bar i{background:var(--caution)}
.sla.late{color:var(--warn);font-weight:600} .sla.late .bar i{background:var(--warn)}
.muted{color:var(--ink-3)}
.ticket-row.empty{flex:1 1 auto;align-items:center;justify-content:center;color:var(--ink-3);font-size:1.1rem}
.rotate{height:2px;background:var(--track);flex:0 0 auto}
.rotate i{display:block;height:100%;background:var(--ink-3);transform-origin:left;transform:scaleX(0)}
.rotate.run i{animation:fill var(--rotate) linear forwards}

/* Estado vazio (pico-final positivo) */
#empty-state{display:none;flex:1 1 auto;min-height:0;background:var(--surface);border:1px solid var(--line);border-radius:14px;
  align-items:center;justify-content:center;flex-direction:column;gap:2vh;text-align:center}
#empty-state.visible{display:flex}
#empty-state .big{font-size:3rem;font-weight:700;letter-spacing:-.02em}
#empty-state .big em{font-style:normal;color:var(--accent)}
#empty-state p{color:var(--ink-2);font-size:1rem}

#sound-enable{position:fixed;bottom:2vh;right:2vw;z-index:100;border:0;cursor:pointer;
  background:var(--accent);color:var(--accent-ink);font:600 .9rem/1 inherit;padding:.9rem 1.3rem;border-radius:999px}
#sound-enable.hidden{display:none}

footer{display:flex;justify-content:space-between;align-items:center;gap:2vw;padding:0 2vw 1.4vh;font-size:.76rem;color:var(--ink-3)}
footer #footer-entity{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
footer.stale #footer-status-text{color:var(--warn)}

@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}.kpi{opacity:1;transform:none}}
</style>
</head>
<body class="theme-<?php echo $theme; ?>" style="--cycle:<?php echo (int) $refresh; ?>s;--rotate:8s">

<header>
  <div class="brand"><b>Chamados em aberto</b><span>TI · tempo real</span></div>
  <div class="clock">
    <div class="live" id="live"><i></i><span id="live-text">Ao vivo</span></div>
    <div class="date"><b id="weekday">--</b><span id="date">--</span></div>
    <div class="num" id="clock">--:--:--</div>
  </div>
  <div class="cycle" id="cycle"><i></i></div>
</header>

<section class="kpis">
  <div class="kpi hero"><div class="eyebrow">Abertos agora</div><div class="v num"><span id="open-count">0</span></div></div>
  <div class="kpi"><div class="eyebrow">Abertos hoje</div><div class="v num"><span id="today-count">0</span><small id="today-arrow">—</small></div></div>
  <div class="kpi"><div class="eyebrow">Pendentes</div><div class="v num"><span id="pending-count">0</span></div></div>
  <div class="kpi"><div class="eyebrow">Atend. planejado</div><div class="v num"><span id="planned-count">0</span></div></div>
  <div class="kpi"><div class="eyebrow">Abertos no mês</div><div class="v num"><span id="month-open-count">0</span></div></div>
</section>

<main>
  <div class="list-head">
    <div class="eyebrow">Fila de chamados</div>
    <div class="pager"><span class="page-lbl" id="page-lbl"></span><div class="dots" id="dots"></div></div>
  </div>
  <div class="ticket-table" id="tickets-table">
    <div class="ticket-row ticket-head">
      <?php foreach ($cfg_columns as $col_key):
          $col_class = 'col col-' . $col_key . ($col_key === $fill_col ? ' col-fill' : '');
      ?>
        <div class="<?php echo htmlspecialchars($col_class); ?>"><?php echo htmlspecialchars($col_key === 'prio' ? 'Prioridade · SLA' : ($cfg_col_labels[$col_key] ?? $col_key)); ?></div>
      <?php endforeach; ?>
    </div>
    <div class="ticket-body" id="tickets-body"><div class="ticket-row empty">Carregando…</div></div>
    <div class="rotate" id="rotate"><i></i></div>
  </div>
  <div id="empty-state">
    <div class="big">Fila <em>zerada</em>.</div>
    <p>Nenhum chamado aberto no momento · monitorando em tempo real</p>
  </div>
</main>

<footer id="footer">
  <div id="footer-entity"><?php echo htmlspecialchars($entity_label); ?></div>
  <div id="footer-status-text">Atualização automática a cada <?php echo (int) $refresh; ?> segundos</div>
</footer>

<button id="sound-enable" class="hidden">Clique para habilitar o som</button>

<script>
(function () {
  "use strict";
  var DATA_URL   = <?php echo json_encode($data_url); ?>;
  var TICKET_URL = <?php echo json_encode($ticket_form_url); ?>;
  var REFRESH_MS = <?php echo (int) $refresh; ?> * 1000;
  var SOUND_ON   = <?php echo $sound ? 'true' : 'false'; ?>;
  var COLUMNS    = <?php echo json_encode(array_values($cfg_columns)); ?>;
  var FILL_COL   = <?php echo json_encode($fill_col); ?>;

  var $ = function (id) { return document.getElementById(id); };
  function pad(n) { return String(n).padStart(2, '0'); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  // ---------- Paginacao ----------
  var PAGE_SIZE = 5, ROTATE_MS = 8000;
  var allTickets = [], currentPage = 0;
  function totalPages() { return Math.max(1, Math.ceil(allTickets.length / PAGE_SIZE)); }

  // ---------- Relogio ----------
  var WEEKDAYS = ['domingo','segunda-feira','terça-feira','quarta-feira','quinta-feira','sexta-feira','sábado'];
  var MONTHS = ['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
  var lastDateKey = null;
  function tick() {
    var d = new Date();
    $('clock').textContent = pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
    var k = d.toDateString();
    if (k !== lastDateKey) {
      lastDateKey = k;
      $('weekday').textContent = WEEKDAYS[d.getDay()];
      $('date').textContent = d.getDate() + ' de ' + MONTHS[d.getMonth()] + ' de ' + d.getFullYear();
    }
  }
  setInterval(tick, 1000); tick();

  // ---------- Count-up ----------
  function countTo(el, to) {
    to = Number(to || 0);
    var from = Number(el.dataset.v || 0); el.dataset.v = to;
    if (from === to) { el.textContent = to; return; }
    var t0 = performance.now();
    (function step(t) {
      var k = Math.min(1, (t - t0) / 600); k = 1 - Math.pow(1 - k, 3);
      el.textContent = Math.round(from + (to - from) * k);
      if (k < 1) requestAnimationFrame(step);
    })(t0);
  }

  // ---------- Som (WebAudio + voz) ----------
  var audioCtx = null, audioReady = false, speechReady = false, lastTicketIds = null;
  function initAudio() {
    try {
      if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      if (audioCtx.state === 'suspended') audioCtx.resume();
      audioReady = true;
      speechReady = typeof window.speechSynthesis !== 'undefined';
      $('sound-enable').classList.add('hidden');
    } catch (e) { audioReady = false; }
  }
  function playTone(freq, delay, dur) {
    if (!audioReady || !audioCtx) return;
    var osc = audioCtx.createOscillator(), gain = audioCtx.createGain();
    osc.type = 'sine'; osc.frequency.value = freq;
    osc.connect(gain); gain.connect(audioCtx.destination);
    var t = audioCtx.currentTime + delay;
    gain.gain.setValueAtTime(0.0001, t);
    gain.gain.exponentialRampToValueAtTime(0.4, t + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, t + dur);
    osc.start(t); osc.stop(t + dur + 0.05);
  }
  function speakAlert(text) {
    if (!SOUND_ON || !text || !speechReady) return;
    try {
      window.speechSynthesis.cancel();
      var u = new SpeechSynthesisUtterance(text); u.lang = 'pt-BR'; u.rate = 1; u.pitch = 1;
      window.speechSynthesis.speak(u);
    } catch (e) {}
  }
  function alertNewTicket(id, priority) {
    if (!SOUND_ON) return;
    initAudio();
    playTone(880, 0, 0.18); playTone(1175, 0.2, 0.25);
    speakAlert(priority ? 'Novo chamado — prioridade ' + priority : 'Novo chamado');
  }
  if (SOUND_ON) {
    var btn = $('sound-enable');
    btn.classList.remove('hidden');
    btn.addEventListener('click', initAudio);
    document.addEventListener('click', function () { if (!audioReady) initAudio(); });
    initAudio();
  }

  // ---------- Celulas ----------
  function renderPeople(str) {
    if (!str) return '<span class="muted">—</span>';
    return str.split(',').map(function (s) { return s.trim(); }).filter(Boolean)
      .map(function (n) { return '<span class="wrap">' + esc(n) + '</span>'; }).join('');
  }
  function plain(v) { return v ? '<span class="truncate" title="' + esc(v) + '">' + esc(v) + '</span>' : '<span class="muted">—</span>'; }
  function dur(sec) {
    sec = Math.max(0, Math.round(sec || 0));
    var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
    return h ? h + 'h' + pad(m) : m ? m + 'min' : s + 's';
  }
  function slaHtml(t) {
    var cls, txt, pct = Math.max(0, Math.min(100, t.sla_percent || 0));
    if (t.sla_state === 'atrasado') { cls = 'late'; txt = '+' + dur(t.sla_seconds); pct = 100; }
    else if (t.sla_state === 'atendido') { cls = 'ok'; txt = 'em ' + dur(t.sla_attended_seconds); pct = 100; }
    else { cls = pct >= 80 ? 'urgent' : ''; txt = dur(t.sla_seconds); }
    return '<span class="sla ' + cls + '" title="SLA de 1º atendimento: ' + t.sla_limit + ' min"><span class="bar"><i style="width:' + pct + '%"></i></span><span class="num">' + txt + '</span></span>';
  }
  var COLUMN_RENDERERS = {
    id: function (t) { return '<a class="num" href="' + TICKET_URL + '?id=' + t.id + '" target="_blank">#' + t.id + '</a>'; },
    status: function (t) { return '<span class="status-badge s' + t.status_id + '">' + esc(t.status_name) + '</span>'; },
    title: function (t) { return '<span class="ttl" title="' + esc(t.title) + '">' + esc(t.title) + '</span>'; },
    category: function (t) { return plain(t.category); },
    tech: function (t) { return t.technician ? renderPeople(t.technician) : '<span class="muted">Sem técnico</span>'; },
    req: function (t) { return renderPeople(t.requester); },
    loc: function (t) { return t.location ? '<span class="wrap">' + esc(t.location) + '</span>' : '<span class="muted">—</span>'; },
    prio: function (t) { return '<span class="prio">' + esc(t.priority_name) + '</span>' + slaHtml(t); }
  };
  // SLA tambem aparece quando a coluna de prioridade estiver desligada
  var SLA_IN_PRIO = COLUMNS.indexOf('prio') !== -1;

  function renderTicketRow(t) {
    var rowClass = t.sla_state === 'atrasado' ? 'row-late' : (t.sla_state === 'andamento' && t.sla_percent >= 80 ? 'row-urgent' : '');
    var cols = '';
    COLUMNS.forEach(function (key) {
      var r = COLUMN_RENDERERS[key]; if (!r) return;
      var html = r(t);
      if (!SLA_IN_PRIO && key === FILL_COL) html = '<div style="display:flex;flex-direction:column;gap:.6vh;width:100%">' + html + slaHtml(t) + '</div>';
      cols += '<div class="col col-' + key + (key === FILL_COL ? ' col-fill' : '') + '">' + html + '</div>';
    });
    return '<div class="ticket-row ' + rowClass + '" style="--prio:' + esc(t.priority_color) + '">' + cols + '</div>';
  }

  function render(data) {
    countTo($('open-count'), data.open_count);
    countTo($('today-count'), data.today_count);
    countTo($('pending-count'), data.pending_count);
    countTo($('planned-count'), data.planned_count);
    countTo($('month-open-count'), data.month_open_count);

    var a = $('today-arrow'), td = +data.today_count, yd = +data.yesterday_count;
    a.className = 'trend ' + (td > yd ? 'up' : td < yd ? 'down' : '');
    a.textContent = (td > yd ? '↑ ' : td < yd ? '↓ ' : '= ') + 'ontem ' + yd;

    var curIds = (data.tickets || []).map(function (t) { return t.id; });
    if (lastTicketIds !== null) {
      curIds.filter(function (id) { return !lastTicketIds.has(id); }).slice(0, 3).forEach(function (id) {
        var tk = data.tickets.find(function (x) { return x.id === id; });
        alertNewTicket(tk ? tk.id : null, tk ? tk.priority_name : null);
      });
    }
    lastTicketIds = new Set(curIds);

    allTickets = data.tickets || [];
    currentPage = Math.min(currentPage, totalPages() - 1);
    renderCurrentPage(false);
  }

  var lastPageSig = '';
  function renderCurrentPage(rotated) {
    var table = $('tickets-table'), empty = $('empty-state');
    if (!allTickets.length) {
      table.style.display = 'none'; empty.classList.add('visible');
      $('dots').innerHTML = ''; $('page-lbl').textContent = '';
      return;
    }
    table.style.display = 'flex'; empty.classList.remove('visible');
    var start = currentPage * PAGE_SIZE;
    var html = allTickets.slice(start, start + PAGE_SIZE).map(renderTicketRow).join('');
    var body = $('tickets-body');
    // so anima a entrada quando a pagina muda (nao a cada atualizacao)
    var sig = currentPage + ':' + allTickets.slice(start, start + PAGE_SIZE).map(function (t) { return t.id; }).join(',');
    body.innerHTML = html;
    if (sig === lastPageSig && !rotated) body.querySelectorAll('.ticket-row').forEach(function (r) { r.style.animation = 'none'; });
    lastPageSig = sig;

    var n = totalPages(), dots = '';
    for (var i = 0; i < n && n > 1; i++) dots += '<i class="' + (i === currentPage ? 'on' : '') + '"></i>';
    $('dots').innerHTML = dots;
    $('page-lbl').textContent = allTickets.length + ' chamados' + (n > 1 ? ' · página ' + (currentPage + 1) + ' de ' + n : '');
    var rot = $('rotate');
    if (rotated || !rot.classList.contains('run')) { rot.classList.remove('run'); if (n > 1) { void rot.offsetWidth; rot.classList.add('run'); } }
    if (n <= 1) rot.classList.remove('run');
  }
  function rotatePage() {
    if (totalPages() <= 1) return;
    currentPage = (currentPage + 1) % totalPages();
    renderCurrentPage(true);
  }

  // ---------- Fetch ----------
  var failCount = 0, lastTime = null;
  function setStatus(stale) {
    $('footer').classList.toggle('stale', stale);
    $('live').classList.toggle('stale', stale);
    $('live-text').textContent = stale ? 'Sem conexão' : 'Ao vivo';
    $('footer-status-text').textContent = stale
      ? 'Falha ao atualizar · último dado às ' + (lastTime || '--:--:--')
      : 'Atualizado às ' + (lastTime || '--:--:--') + ' · a cada ' + (REFRESH_MS / 1000) + 's';
  }
  function restartCycle() { var c = $('cycle'); c.classList.remove('run'); void c.offsetWidth; c.classList.add('run'); }
  function refresh() {
    fetch(DATA_URL, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) {
        var ct = r.headers.get('content-type') || '';
        if (!r.ok || ct.indexOf('application/json') === -1) throw new Error('HTTP ' + r.status + ' / ' + ct);
        return r.json();
      })
      .then(function (data) {
        failCount = 0;
        lastTime = data.server_time || new Date().toLocaleTimeString('pt-BR');
        render(data); setStatus(false); restartCycle();
      })
      .catch(function (err) {
        console.error('Painel: falha ao atualizar', err);
        if (++failCount >= 2) setStatus(true);
        restartCycle();
      });
  }

  refresh();
  setInterval(refresh, REFRESH_MS);
  setInterval(rotatePage, ROTATE_MS);
})();
</script>
</body>
</html>

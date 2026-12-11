<?php
/**
 * Painel de Gestao (tela cheia para TV/monitor, one-page sem scroll).
 * Indicadores mensais: volumetria, resolutividade e SLA de atendimento.
 * HTML + CSS + JavaScript puro, sem dependencias externas (sem CDN).
 *
 * Diretrizes de design:
 *  - Paleta 60/30/10: 60% base (fundo), 30% superficie/texto de apoio,
 *    10% acento (um unico sinal: "resolvido / dentro do esperado").
 *    Cores de prioridade do GLPI aparecem so como marcadores pequenos.
 *  - Von Restorff: um unico numero heroi (total do mes) em destaque.
 *  - Hick/Miller: no maximo 7 blocos de leitura; criticidades viram uma
 *    matriz unica em vez de 6 gauges soltos.
 *  - Posicao serial / pico-final: o mais importante no inicio (topo-esq.)
 *    e o fechamento (SLA geral) no fim (topo-dir.), rodape com status.
 *  - Doherty: barra de ciclo de atualizacao + transicoes < 400ms.
 *  - Zeigarnik: "pendentes do mes" com barra de progresso incompleta.
 *  - Tesler: metas de SLA (15/30/60 min) e calculos ficam no sistema.
 */

include('../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight('ticket', Ticket::READALL);

$refresh_gestao = 10;
$theme = PluginPainelConfig::get('theme', 'dark') === 'light' ? 'light' : 'dark';

$data_url = $CFG_GLPI['root_doc'] . '/plugins/painel/ajax/gestao_data.php';

// Cores de prioridade reais do GLPI (mesma fonte do Painel de Chamados).
$prio_alta  = $_SESSION['glpipriority_4'] ?? '#ef5350';
$prio_media = $_SESSION['glpipriority_3'] ?? '#ffca28';
$prio_baixa = $_SESSION['glpipriority_2'] ?? '#2196f3';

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
<title>Painel de Gestão · TI</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
html{font-size:clamp(11px,min(1.6vh,.95vw),28px)}

/* ===== Paleta 60 / 30 / 10 ===== */
body.theme-dark{
  /* 60% — base */
  --base:#0c0d0f;
  /* 30% — superficies, linhas e texto de apoio */
  --surface:#15171a; --surface-2:#1c1f23; --line:#26292e;
  --ink:#eceae4; --ink-2:#a3a29c; --ink-3:#64645f;
  /* 10% — acento unico */
  --accent:#d4f25a; --accent-ink:#0c0d0f; --accent-soft:rgba(212,242,90,.14);
  --warn:#ff6b4a;
  --track:rgba(236,234,228,.07);
}
body.theme-light{
  --base:#efede7;
  --surface:#ffffff; --surface-2:#f6f5f1; --line:#dedbd2;
  --ink:#141412; --ink-2:#5e5d57; --ink-3:#9a988f;
  --accent:#3b5bfd; --accent-ink:#ffffff; --accent-soft:rgba(59,91,253,.10);
  --warn:#d6411f;
  --track:rgba(20,20,18,.07);
}

html,body{height:100%;overflow:hidden;background:var(--base);color:var(--ink)}
body{
  font-family:"Segoe UI Variable","Segoe UI",Inter,Roboto,system-ui,sans-serif;
  display:grid;grid-template-rows:auto 1fr auto;
  -webkit-font-smoothing:antialiased;
}
.num{font-family:Bahnschrift,"DIN Alternate","DIN Condensed","Roboto Condensed","Arial Narrow",sans-serif;
  font-variant-numeric:tabular-nums;letter-spacing:-.01em;font-weight:600}
.eyebrow{font-size:.72rem;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--ink-3)}

/* ===== Header ===== */
header{position:relative;display:grid;grid-template-columns:1fr auto 1fr;align-items:center;
  padding:1.6vh 2vw 1.4vh;gap:2vw}
.brand{display:flex;align-items:baseline;gap:.9rem;white-space:nowrap;min-width:0}
.brand b{font-size:1.25rem;font-weight:700;letter-spacing:-.01em}
.brand span{font-size:.8rem;color:var(--ink-3);overflow:hidden;text-overflow:ellipsis}
.month-nav{display:flex;align-items:center;gap:.4rem;background:var(--surface);
  border:1px solid var(--line);border-radius:999px;padding:.3rem}
.month-nav button{all:unset;cursor:pointer;height:2.4rem;min-width:2.4rem;display:grid;place-items:center;
  border-radius:999px;color:var(--ink-2);font-size:1.15rem;transition:background .15s,color .15s}
.month-nav button:hover,.month-nav button:focus-visible{background:var(--surface-2);color:var(--ink)}
.month-nav .month-label{min-width:12rem;text-align:center;font-size:1.05rem;font-weight:600;text-transform:capitalize}
.month-nav .today-btn{font-size:.72rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;padding:0 1rem;
  color:var(--accent-ink);background:var(--accent)}
.month-nav .today-btn:hover{background:var(--accent);color:var(--accent-ink);filter:brightness(1.08)}
.month-nav .today-btn[hidden]{display:none}
.clock{justify-self:end;display:flex;align-items:center;gap:1rem}
.clock .time{font-size:1.6rem;line-height:1}
.live{display:flex;align-items:center;gap:.45rem;font-size:.72rem;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--ink-2)}
.live i{width:.5rem;height:.5rem;border-radius:50%;background:var(--accent);animation:blink 2.4s ease-in-out infinite}
.live.stale{color:var(--warn)} .live.stale i{background:var(--warn);animation:none}
.live.past i{background:var(--ink-3);animation:none}
@keyframes blink{50%{opacity:.25}}
/* Doherty: ciclo de atualizacao visivel */
.cycle{position:absolute;left:2vw;right:2vw;bottom:0;height:2px;background:var(--track);overflow:hidden;border-radius:2px}
.cycle i{display:block;height:100%;width:100%;background:var(--accent);transform-origin:left;transform:scaleX(0)}
.cycle.run i{animation:cycle var(--cycle) linear forwards}
@keyframes cycle{from{transform:scaleX(0)}to{transform:scaleX(1)}}

/* ===== Grid principal ===== */
main{min-height:0;display:grid;gap:1.2vh 1vw;padding:1.6vh 2vw;
  grid-template-columns:1.25fr 1fr 1fr .95fr;
  grid-template-rows:minmax(0,.92fr) minmax(0,1.5fr);
  grid-template-areas:
    "hero hero res sla"
    "trend trend matrix cats"}
.tile{background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:1.8vh 1.3vw;
  min-height:0;min-width:0;display:flex;flex-direction:column;position:relative;overflow:hidden;
  opacity:0;transform:translateY(8px);animation:rise .5s cubic-bezier(.2,.7,.2,1) forwards}
.tile:nth-child(2){animation-delay:.05s}.tile:nth-child(3){animation-delay:.1s}
.tile:nth-child(4){animation-delay:.15s}.tile:nth-child(5){animation-delay:.2s}.tile:nth-child(6){animation-delay:.25s}
@keyframes rise{to{opacity:1;transform:none}}
.tile-head{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex:0 0 auto}

/* ---- Heroi (Von Restorff) ---- */
.hero{grid-area:hero;flex-direction:row;gap:2vw;align-items:stretch}
.hero-main{display:flex;flex-direction:column;justify-content:space-between;flex:0 0 auto}
.hero-value{font-size:7.2rem;line-height:.85;margin-top:1vh;letter-spacing:-.04em}
.delta{display:inline-flex;align-items:center;gap:.4rem;font-size:.9rem;font-weight:600;padding:.3rem .7rem;
  border-radius:999px;background:var(--surface-2);color:var(--ink-2);width:max-content}
.delta.up{color:var(--warn)} .delta.down{color:var(--ink)}
.delta small{font-weight:500;color:var(--ink-3);font-size:.8rem}
.hero-side{flex:1 1 auto;min-width:0;display:flex;flex-direction:column;justify-content:flex-end;gap:1.4vh}
.split-bar{display:flex;height:.7rem;gap:3px}
.split-bar i{display:block;height:100%;border-radius:3px;background:var(--c);transition:flex-grow .6s cubic-bezier(.2,.7,.2,1);min-width:3px}
.split-legend{display:grid;grid-template-columns:repeat(3,1fr);gap:1vw}
.split-legend div{display:flex;flex-direction:column;gap:.3rem;border-top:1px solid var(--line);padding-top:.9vh}
.split-legend .k{display:flex;align-items:center;gap:.45rem;font-size:.8rem;color:var(--ink-2)}
.split-legend .k::before{content:"";width:.55rem;height:.55rem;border-radius:2px;background:var(--c)}
.split-legend .v{font-size:2.1rem;line-height:1}
.split-legend .v small{font-size:.8rem;color:var(--ink-3);font-family:inherit;margin-left:.35rem}
.daily{display:flex;align-items:baseline;gap:.5rem;font-size:.85rem;color:var(--ink-2)}
.daily .num{font-size:1.25rem;color:var(--ink)}

/* ---- Resolvidos + Zeigarnik ---- */
.res{grid-area:res;justify-content:space-between}
.big{font-size:4.4rem;line-height:.9;letter-spacing:-.03em}
.big small{font-size:1.6rem;color:var(--ink-3);margin-left:.2rem}
.progress{display:flex;flex-direction:column;gap:.7vh}
.progress-track{height:.55rem;border-radius:999px;background:var(--track);overflow:hidden}
.progress-fill{height:100%;border-radius:999px;background:var(--ink);width:0;transition:width .7s cubic-bezier(.2,.7,.2,1)}
.progress-meta{display:flex;justify-content:space-between;font-size:.85rem;color:var(--ink-2)}
.progress-meta b{color:var(--ink);font-weight:600}

/* ---- SLA geral (pico-final: unico bloco com acento) ---- */
.sla{grid-area:sla;background:var(--accent);border-color:transparent;color:var(--accent-ink);justify-content:space-between}
.sla .eyebrow{color:var(--accent-ink);opacity:.6}
.sla .big small{color:var(--accent-ink);opacity:.55}
.sla .sla-sub{font-size:.85rem;opacity:.75;line-height:1.35}
.sla .sla-sub b{font-weight:700;opacity:1}
.sla.bad{background:var(--surface);border-color:var(--warn);color:var(--ink)}
.sla.bad .eyebrow,.sla.bad .big small{color:var(--warn);opacity:1}

/* ---- Tendencia diaria ---- */
.trend{grid-area:trend}
.legend{display:flex;gap:1.2rem;font-size:.8rem;color:var(--ink-2)}
.legend span{display:flex;align-items:center;gap:.45rem}
.legend span::before{content:"";width:.9rem;height:.2rem;border-radius:2px;background:var(--c)}
.chart{flex:1 1 auto;min-height:0;position:relative;margin-top:1.2vh}
.chart svg{position:absolute;inset:0;width:100%;height:100%;overflow:visible}
.chart .grid-l{stroke:var(--line);stroke-width:1}
.chart .ax{fill:var(--ink-3);font-size:11px;font-family:Bahnschrift,"Roboto Condensed",sans-serif}
.chart .area{fill:var(--track)}
.chart .l-open{fill:none;stroke:var(--ink-3);stroke-width:1.5;stroke-dasharray:3 4}
.chart .l-res{fill:none;stroke:var(--accent);stroke-width:2.5;stroke-linejoin:round;stroke-linecap:round}
.theme-light .chart .l-res{stroke:var(--accent)}
.chart .l-res.draw{stroke-dasharray:var(--len);stroke-dashoffset:var(--len);animation:draw 1.1s cubic-bezier(.3,.6,.2,1) forwards}
@keyframes draw{to{stroke-dashoffset:0}}
.chart .end-dot{fill:var(--accent);stroke:var(--surface);stroke-width:3}
.chart .end-lbl{fill:var(--ink);font-size:13px;font-weight:600;font-family:Bahnschrift,"Roboto Condensed",sans-serif}

/* ---- Matriz por criticidade (substitui 6 gauges) ---- */
.matrix{grid-area:matrix}
.mx{flex:1 1 auto;display:grid;grid-template-rows:auto repeat(3,1fr);margin-top:1vh;min-height:0}
.mx-row{display:grid;grid-template-columns:5.6rem 1fr 1fr;gap:1vw;align-items:center;border-top:1px solid var(--line)}
.mx-row.h{border-top:0;padding-bottom:.6vh}
.mx-row.h span{font-size:.68rem;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--ink-3)}
.mx-name{display:flex;flex-direction:column;gap:.25rem}
.mx-name b{display:flex;align-items:center;gap:.5rem;font-size:1rem;font-weight:600}
.mx-name b::before{content:"";width:.25rem;height:1.1rem;border-radius:2px;background:var(--c)}
.mx-name small{font-size:.75rem;color:var(--ink-3);padding-left:.75rem}
.cell{display:flex;flex-direction:column;gap:.55vh}
.cell .top{display:flex;justify-content:space-between;align-items:baseline}
.cell .pct{font-size:1.75rem;line-height:1}
.cell .frac{font-size:.75rem;color:var(--ink-3)}
.bar{height:.4rem;border-radius:999px;background:var(--track);overflow:hidden}
.bar i{display:block;height:100%;width:0;border-radius:999px;background:var(--ink-2);transition:width .7s cubic-bezier(.2,.7,.2,1)}
.cell.low .pct{color:var(--warn)} .cell.low .bar i{background:var(--warn)}

/* ---- Categorias (lista que se ajusta a altura, sem scroll) ---- */
.cats{grid-area:cats}
.cat-list{flex:1 1 auto;min-height:0;margin-top:1vh;display:flex;flex-direction:column;overflow:hidden}
.cat{display:grid;grid-template-columns:1.6rem 1fr auto;align-items:center;gap:.6rem;padding:.7vh 0;
  border-top:1px solid var(--line);position:relative}
.cat:first-child{border-top:0}
.cat .rk{font-size:.8rem;color:var(--ink-3)}
.cat .nm{font-size:.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--ink-2)}
.cat .ct{font-size:1.1rem}
.cat .ct .rs{font-size:.75rem;color:var(--ink-3);font-family:inherit}
.cat .fill{position:absolute;left:2.2rem;bottom:-1px;height:2px;background:var(--ink-3);border-radius:2px;transition:width .7s}
.cat:first-child .nm{color:var(--ink);font-weight:600}
.cat:first-child .fill{background:var(--accent)}
.cat-more{font-size:.78rem;color:var(--ink-3);padding-top:.8vh;border-top:1px solid var(--line);flex:0 0 auto}
.empty{color:var(--ink-3);font-size:.9rem;margin:auto}

/* ===== Footer ===== */
footer{display:flex;justify-content:space-between;align-items:center;padding:0 2vw 1.4vh;font-size:.78rem;color:var(--ink-3);gap:2vw}
footer #footer-entity{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
footer kbd{font-family:inherit;border:1px solid var(--line);border-radius:4px;padding:0 .3rem;margin:0 .15rem}

/* Skeleton enquanto o primeiro dado nao chega (Doherty) */
body.loading .num{color:transparent;background:var(--track);border-radius:6px;animation:pulse 1.2s ease-in-out infinite}
@keyframes pulse{50%{opacity:.5}}

@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}.tile{opacity:1;transform:none}}
@media (max-aspect-ratio:4/3){
  main{grid-template-columns:1fr 1fr;grid-template-rows:repeat(4,minmax(0,1fr));
    grid-template-areas:"hero hero" "res sla" "trend trend" "matrix cats"}
  .hero-value{font-size:5rem}
}
</style>
</head>
<body class="theme-<?php echo $theme; ?> loading" style="--alta:<?php echo htmlspecialchars($prio_alta); ?>;--media:<?php echo htmlspecialchars($prio_media); ?>;--baixa:<?php echo htmlspecialchars($prio_baixa); ?>;--cycle:<?php echo (int) $refresh_gestao; ?>s">

<header>
  <div class="brand"><b>Gestão de Chamados</b><span>TI · indicadores do mês</span></div>
  <nav class="month-nav" aria-label="Navegar entre meses">
    <button id="btn-prev" title="Mês anterior (←)" aria-label="Mês anterior">&#8592;</button>
    <div class="month-label" id="month-label">--</div>
    <button id="btn-next" title="Próximo mês (→)" aria-label="Próximo mês">&#8594;</button>
    <button id="btn-today" class="today-btn" title="Voltar ao mês atual (Home)" hidden>Hoje</button>
  </nav>
  <div class="clock">
    <div class="live" id="live"><i></i><span id="live-text">Ao vivo</span></div>
    <div class="time num" id="clock">--:--:--</div>
  </div>
  <div class="cycle" id="cycle"><i></i></div>
</header>

<main>
  <!-- 1. Heroi: total do mes -->
  <section class="tile hero">
    <div class="hero-main">
      <div class="eyebrow">Chamados abertos no mês</div>
      <div class="hero-value num" data-count id="kpi-total">0</div>
      <div class="delta" id="kpi-delta">—</div>
    </div>
    <div class="hero-side">
      <div class="daily"><span class="num" data-count data-dec="1" id="kpi-diaria">0</span>por dia, em média</div>
      <div class="split-bar" id="split-bar">
        <i style="--c:var(--alta);flex-grow:1"></i><i style="--c:var(--media);flex-grow:1"></i><i style="--c:var(--baixa);flex-grow:1"></i>
      </div>
      <div class="split-legend">
        <div style="--c:var(--alta)"><span class="k">Alta</span><span class="v num"><span data-count id="kpi-alta">0</span><small id="pc-alta"></small></span></div>
        <div style="--c:var(--media)"><span class="k">Média</span><span class="v num"><span data-count id="kpi-media">0</span><small id="pc-media"></small></span></div>
        <div style="--c:var(--baixa)"><span class="k">Baixa</span><span class="v num"><span data-count id="kpi-baixa">0</span><small id="pc-baixa"></small></span></div>
      </div>
    </div>
  </section>

  <!-- 2. Resolvidos + pendentes (Zeigarnik) -->
  <section class="tile res">
    <div class="eyebrow">Resolvidos</div>
    <div class="big num"><span data-count id="kpi-resolvidos">0</span></div>
    <div class="progress">
      <div class="progress-track"><div class="progress-fill" id="res-fill"></div></div>
      <div class="progress-meta"><span><b id="kpi-eficiencia">0%</b> de eficiência</span><span><b id="kpi-pendentes">0</b> pendentes</span></div>
    </div>
  </section>

  <!-- 3. SLA geral (fechamento / pico-final) -->
  <section class="tile sla" id="sla-tile">
    <div class="eyebrow">Atendidos dentro do SLA</div>
    <div class="big num"><span data-count data-dec="1" id="kpi-sla">0</span><small>%</small></div>
    <div class="sla-sub" id="sla-sub">—</div>
  </section>

  <!-- 4. Tendencia diaria -->
  <section class="tile trend">
    <div class="tile-head">
      <div class="eyebrow">Ritmo diário</div>
      <div class="legend"><span style="--c:var(--ink-3)">Abertos</span><span style="--c:var(--accent)">Resolvidos</span></div>
    </div>
    <div class="chart" id="chart"></div>
  </section>

  <!-- 5. Matriz por criticidade -->
  <section class="tile matrix">
    <div class="eyebrow">Por criticidade</div>
    <div class="mx" id="matrix"></div>
  </section>

  <!-- 6. Tecnicos -->
  <section class="tile cats">
    <div class="tile-head"><div class="eyebrow">Técnicos · atendidos</div><div class="eyebrow" id="cat-count"></div></div>
    <div class="cat-list" id="categorias-list"></div>
  </section>
</main>

<footer>
  <div id="footer-entity"><?php echo htmlspecialchars($entity_label); ?></div>
  <div><span id="footer-status-text">Carregando…</span> · <kbd>←</kbd><kbd>→</kbd> navegar</div>
</footer>

<script>
(function () {
  "use strict";
  var DATA_URL   = <?php echo json_encode($data_url); ?>;
  var REFRESH_MS = <?php echo (int) $refresh_gestao; ?> * 1000;
  var MONTHS = ['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'];
  var SLA_META = { ALTA: '15 min', MEDIA: '30 min', BAIXA: '1 h' };
  var LOW = 80; // abaixo disso o percentual ganha cor de alerta

  var $ = function (id) { return document.getElementById(id); };
  function pad(n) { return String(n).padStart(2, '0'); }
  function currentMonthStr() { var d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1); }
  function shiftMonth(m, delta) { var p = m.split('-'); var d = new Date(+p[0], +p[1] - 1 + delta, 1); return d.getFullYear() + '-' + pad(d.getMonth() + 1); }
  function monthLabel(m) { var p = m.split('-'); return MONTHS[+p[1] - 1] + ' ' + p[0]; }
  function fmt(v, dec) { return Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: dec || 0 }); }
  function fmtPct(v) { return fmt(v, 1) + '%'; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  var params = new URLSearchParams(location.search);
  var state = { month: params.get('month') || currentMonthStr(), last: null };

  // ---------- Count-up (referência: React Bits "CountUp") ----------
  function countTo(el, to) {
    to = Number(to || 0);
    var dec = +(el.getAttribute('data-dec') || 0);
    var from = Number(el.dataset.v || 0);
    el.dataset.v = to;
    if (from === to) { el.textContent = fmt(to, dec); return; }
    var t0 = performance.now(), dur = 700;
    (function step(t) {
      var k = Math.min(1, (t - t0) / dur); k = 1 - Math.pow(1 - k, 3);
      el.textContent = fmt(from + (to - from) * k, dec);
      if (k < 1) requestAnimationFrame(step);
    })(t0);
  }

  // ---------- Relogio ----------
  function tickClock() { var d = new Date(); $('clock').textContent = pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()); }
  tickClock(); setInterval(tickClock, 1000);

  // ---------- Grafico de tendencia ----------
  var lastChartKey = '';
  function renderChart(series) {
    var box = $('chart');
    var W = box.clientWidth, H = box.clientHeight;
    var s = (series && series.total) || {};
    var days = (series && series.days) || [];
    var a = (s.abertos || []).map(Number), r = (s.resolvidos || []).map(Number);
    if (!days.length || W < 10 || H < 10) { box.innerHTML = '<div class="empty">Sem dados no período</div>'; return; }

    var padL = 28, padR = 40, padT = 10, padB = 20;
    var max = Math.max(1, Math.max.apply(null, a.concat(r)));
    var step = Math.pow(10, Math.floor(Math.log10(max))); var top = Math.ceil(max / step) * step;
    var daysInMonth = Math.max(days.length, new Date(+state.month.slice(0, 4), +state.month.slice(5), 0).getDate());
    var x = function (i) { return padL + (W - padL - padR) * (daysInMonth > 1 ? i / (daysInMonth - 1) : 0); };
    var y = function (v) { return padT + (H - padT - padB) * (1 - v / top); };
    function path(vals) { return vals.map(function (v, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1); }).join(''); }

    var g = '';
    [0, .5, 1].forEach(function (f) {
      var yy = y(top * f).toFixed(1);
      g += '<line class="grid-l" x1="' + padL + '" x2="' + (W - padR) + '" y1="' + yy + '" y2="' + yy + '"/>' +
           '<text class="ax" x="' + (padL - 8) + '" y="' + yy + '" text-anchor="end" dominant-baseline="middle">' + fmt(top * f) + '</text>';
    });
    [1, 8, 15, 22, daysInMonth].forEach(function (d) {
      if (d > daysInMonth) return;
      g += '<text class="ax" x="' + x(d - 1).toFixed(1) + '" y="' + (H - 4) + '" text-anchor="middle">' + pad(d) + '</text>';
    });
    var areaD = path(a) + 'L' + x(a.length - 1).toFixed(1) + ' ' + y(0) + 'L' + x(0) + ' ' + y(0) + 'Z';
    var li = r.length - 1;
    var key = state.month + W + 'x' + H;
    var draw = key !== lastChartKey; lastChartKey = key;

    box.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '">' + g +
      '<path class="area" d="' + areaD + '"/>' +
      '<path class="l-open" d="' + path(a) + '"/>' +
      '<path class="l-res' + (draw ? ' draw' : '') + '" d="' + path(r) + '"/>' +
      '<circle class="end-dot" cx="' + x(li).toFixed(1) + '" cy="' + y(r[li]).toFixed(1) + '" r="5"/>' +
      '<text class="end-lbl" x="' + (x(li) + 9).toFixed(1) + '" y="' + y(r[li]).toFixed(1) + '" dominant-baseline="middle">' + fmt(r[li]) + '</text>' +
      '</svg>';
    var p = box.querySelector('.l-res');
    if (p && p.getTotalLength) p.style.setProperty('--len', Math.ceil(p.getTotalLength()));
  }

  // ---------- Matriz ----------
  function renderMatrix(res, sla) {
    var rows = [['ALTA', 'Alta', 'var(--alta)'], ['MEDIA', 'Média', 'var(--media)'], ['BAIXA', 'Baixa', 'var(--baixa)']];
    function cell(num, den, pct) {
      pct = Math.max(0, Math.min(100, Number(pct || 0)));
      var low = den > 0 && pct < LOW;
      return '<div class="cell' + (low ? ' low' : '') + '"><div class="top"><span class="pct num">' + (den ? fmtPct(pct) : '—') + '</span>' +
        '<span class="frac num">' + fmt(num) + '/' + fmt(den) + '</span></div><div class="bar"><i data-w="' + pct + '"></i></div></div>';
    }
    var html = '<div class="mx-row h"><span></span><span>Resolução</span><span>SLA de 1º atendimento</span></div>';
    rows.forEach(function (rw) {
      var a = (res && res[rw[0]]) || {}, b = (sla && sla[rw[0]]) || {};
      html += '<div class="mx-row" style="--c:' + rw[2] + '"><div class="mx-name"><b>' + rw[1] + '</b><small>meta ' + SLA_META[rw[0]] + '</small></div>' +
        cell(a.total_resolvidos, Number(a.total_chamados || 0), a.taxa_resolutividade) +
        cell(b.atendidos_no_sla, Number(b.total_chamados || 0), b.percentual_tto) + '</div>';
    });
    var el = $('matrix');
    var prev = {}; el.querySelectorAll('.bar i').forEach(function (i, k) { prev[k] = i.style.width; });
    el.innerHTML = html;
    var bars = el.querySelectorAll('.bar i');
    bars.forEach(function (i, k) { i.style.width = prev[k] || '0'; });
    requestAnimationFrame(function () { requestAnimationFrame(function () { bars.forEach(function (i) { i.style.width = i.dataset.w + '%'; }); }); });
  }

  // ---------- Categorias (cabe na altura, sem scroll) ----------
  function renderCats(list) {
    var el = $('categorias-list');
    list = list || [];
    $('cat-count').textContent = list.length ? list.length + (list.length > 1 ? ' técnicos' : ' técnico') : '';
    if (!list.length) { el.innerHTML = '<div class="empty">Nenhum chamado atribuído no período</div>'; return; }
    var max = Number(list[0].total) || 1;
    function row(c, i) {
      var w = Math.max(2, Math.round((Number(c.total) / max) * 100));
      return '<div class="cat"><span class="rk num">' + pad(i + 1) + '</span><span class="nm" title="' + esc(c.name) + '">' + esc(c.name) +
        '</span><span class="ct num" title="' + fmt(c.resolvidos) + ' resolvidos">' + fmt(c.total) + '<small class="rs"> / ' + fmt(c.resolvidos) + '</small></span><span class="fill" style="width:calc((100% - 2.2rem) * ' + (w / 100) + ')"></span></div>';
    }
    // mede a altura de uma linha e mostra so as que cabem (Miller: limite de 7)
    el.innerHTML = row(list[0], 0);
    var rowH = el.firstChild.getBoundingClientRect().height || 30;
    var fit = Math.max(1, Math.floor((el.clientHeight - rowH) / rowH));
    var n = Math.min(list.length, 7, fit);
    var html = list.slice(0, n).map(row).join('');
    var rest = list.slice(n);
    el.innerHTML = html;
    if (rest.length) {
      var sum = rest.reduce(function (s, c) { return s + (Number(c.total) || 0); }, 0);
      el.insertAdjacentHTML('beforeend', '<div class="cat-more">+ ' + rest.length + ' outros técnicos · ' + fmt(sum) + ' chamados</div>');
    }
  }

  // ---------- Render geral ----------
  function render(d) {
    state.last = d;
    document.body.classList.remove('loading');
    var t = d.totais || {};
    var total = Number(t.total_periodo || 0), alta = Number(t.total_alta || 0), media = Number(t.total_media || 0), baixa = Number(t.total_baixa || 0);
    var resolv = Number(t.total_resolvidos || 0), efic = Number(t.taxa_eficiencia || 0);

    countTo($('kpi-total'), total);
    countTo($('kpi-diaria'), t.media_diaria);
    countTo($('kpi-alta'), alta); countTo($('kpi-media'), media); countTo($('kpi-baixa'), baixa);
    [['pc-alta', alta], ['pc-media', media], ['pc-baixa', baixa]].forEach(function (p) { $(p[0]).textContent = total ? Math.round(p[1] / total * 100) + '%' : ''; });
    var bars = $('split-bar').children;
    bars[0].style.flexGrow = alta || .001; bars[1].style.flexGrow = media || .001; bars[2].style.flexGrow = baixa || .001;

    var v = Number(t.variacao_percentual || 0), prevN = Number(t.total_anterior || 0);
    var dl = $('kpi-delta');
    dl.className = 'delta' + (v > 0 ? ' up' : v < 0 ? ' down' : '');
    dl.innerHTML = prevN ? (v > 0 ? '↑ ' : v < 0 ? '↓ ' : '= ') + fmtPct(Math.abs(v)) + ' <small>vs. ' + fmt(prevN) + ' no mês anterior</small>'
                         : '<small>sem base no mês anterior</small>';

    countTo($('kpi-resolvidos'), resolv);
    $('kpi-eficiencia').textContent = fmtPct(efic);
    $('kpi-pendentes').textContent = fmt(Math.max(0, total - resolv));
    $('res-fill').style.width = Math.min(100, efic) + '%';

    // SLA geral ponderado
    var sla = d.sla || {}, num = 0, den = 0;
    ['ALTA', 'MEDIA', 'BAIXA'].forEach(function (k) { if (sla[k]) { num += Number(sla[k].atendidos_no_sla || 0); den += Number(sla[k].total_chamados || 0); } });
    var slaPct = den ? num / den * 100 : 0;
    countTo($('kpi-sla'), slaPct);
    $('sla-tile').classList.toggle('bad', den > 0 && slaPct < LOW);
    $('sla-sub').innerHTML = den ? '<b>' + fmt(num) + '</b> de ' + fmt(den) + ' chamados atendidos dentro da meta de primeiro atendimento.' : 'Sem chamados no período.';

    renderChart(d.volumetria_series);
    renderMatrix(d.resolutividade, d.sla);
    renderCats(d.tecnicos);
  }

  // ---------- Fetch / status ----------
  var failCount = 0, lastTime = null;
  function setStatus(kind) {
    var live = $('live'), txt = $('live-text'), isCur = state.month === currentMonthStr();
    live.className = 'live' + (kind === 'stale' ? ' stale' : !isCur ? ' past' : '');
    txt.textContent = kind === 'stale' ? 'Sem conexão' : isCur ? 'Ao vivo' : 'Histórico';
    $('footer-status-text').textContent = kind === 'stale'
      ? 'Falha ao atualizar · último dado às ' + (lastTime || '--:--:--')
      : 'Atualizado às ' + (lastTime || '--:--:--') + (isCur ? ' · a cada ' + (REFRESH_MS / 1000) + 's' : '');
  }
  function restartCycle() {
    var c = $('cycle'); c.classList.remove('run');
    if (state.month === currentMonthStr()) { void c.offsetWidth; c.classList.add('run'); }
  }

  var reqId = 0;
  function refresh() {
    $('month-label').textContent = monthLabel(state.month);
    $('btn-today').hidden = state.month === currentMonthStr();
    var url = new URL(location.href); url.searchParams.set('month', state.month); history.replaceState({}, '', url);
    var my = ++reqId;
    fetch(DATA_URL + '?month=' + encodeURIComponent(state.month), { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) {
        var ct = r.headers.get('content-type') || '';
        if (!r.ok || ct.indexOf('application/json') === -1) throw new Error('HTTP ' + r.status + ' / ' + ct);
        return r.json();
      })
      .then(function (data) {
        if (my !== reqId) return;
        failCount = 0; lastTime = (data.server_time || new Date().toLocaleTimeString('pt-BR')).slice(0, 8);
        render(data); setStatus('ok'); restartCycle();
      })
      .catch(function (err) {
        console.error('Painel de Gestão: falha ao atualizar', err);
        if (++failCount >= 2) setStatus('stale');
        restartCycle();
      });
  }

  function go(delta) { state.month = delta === 0 ? currentMonthStr() : shiftMonth(state.month, delta); lastChartKey = ''; refresh(); }
  $('btn-prev').addEventListener('click', function () { go(-1); });
  $('btn-next').addEventListener('click', function () { go(1); });
  $('btn-today').addEventListener('click', function () { go(0); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowLeft') go(-1); else if (e.key === 'ArrowRight') go(1); else if (e.key === 'Home') go(0);
  });

  var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { if (state.last) { renderChart(state.last.volumetria_series); renderCats(state.last.tecnicos); } }, 150); });

  refresh();
  setInterval(function () { if (state.month === currentMonthStr()) refresh(); }, REFRESH_MS);
})();
</script>
</body>
</html>

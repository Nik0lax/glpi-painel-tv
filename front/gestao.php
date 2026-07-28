<?php
/**
 * Painel de Gestao (tela cheia para TV/monitor).
 * Indicadores mensais: volumetria, resolutividade e SLA de atendimento.
 * HTML + CSS + JavaScript puro, sem dependencias externas (sem CDN).
 */

include('../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight('ticket', Ticket::READALL);

$refresh_gestao = 10;
$theme = PluginPainelConfig::get('theme', 'dark') === 'light' ? 'light' : 'dark';

$data_url = $CFG_GLPI['root_doc'] . '/plugins/painel/ajax/gestao_data.php';

// ---- Cores de prioridade (mesma fonte do Painel de Chamados: cores reais
// configuradas no GLPI), para os dois paineis ficarem visualmente consistentes.
// ALTA agrupa prioridades 4+5 -> usa a cor de "Alta" (4); MEDIA = 3; BAIXA agrupa 1+2 -> usa a cor de "Baixa" (2).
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
    <title>GLPI - Painel de Gestão</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html {
            /* Escala com largura e altura da tela, para caber inteiro na TV sem precisar de zoom. */
            font-size: clamp(11px, min(1.55vh, 1.05vw), 26px);
        }

        /* ---- Temas ---- */
        /* --alta/--media/--baixa nao ficam aqui: vem do PHP (cores de prioridade
           reais do GLPI, mesma fonte do Painel de Chamados), definidas inline no <body>. */
        body.theme-dark {
            --bg: #12161c; --bg-panel: #0a0d12; --bg-card: #171b22;
            --text: #ffffff; --text-soft: #d6dbe6; --text-dim: #9ba2b4; --text-faint: #666;
            --border-soft: rgba(255,255,255,0.08);
            --link: #4fc3f7;
            --total: #ab47bc; --resolvidos: #26c6a2; --diaria: #29b6f6; --vsmes: #ec407a;
            --vol-base: rgba(255,255,255,.3);
        }
        body.theme-light {
            --bg: #f2f4f7; --bg-panel: #ffffff; --bg-card: #ffffff;
            --text: #1a222c; --text-soft: #4a5568; --text-dim: #5a6472; --text-faint: #8b95a3;
            --border-soft: rgba(0,0,0,0.08);
            --link: #0277bd;
            --total: #8e24aa; --resolvidos: #00897b; --diaria: #0288d1; --vsmes: #d81b60;
            --vol-base: rgba(26,34,44,.22);
        }

        html, body {
            background: var(--bg); color: var(--text);
            font-family: 'Segoe UI', Roboto, Arial, sans-serif;
            height: 100%; overflow: hidden;
        }
        body {
            display: flex; flex-direction: column;
        }
        body.theme-dark {
            background: radial-gradient(circle at 18% -10%, #1b2433 0%, #12161c 45%, #05070a 100%);
        }
        header {
            display: flex; align-items: center; justify-content: space-between;
            padding: 1.1vh 1.6vw; background: var(--bg-panel);
            border-bottom: 1px solid var(--border-soft);
            flex: 0 0 auto; gap: 20px;
        }
        .brand { display: flex; align-items: center; gap: 12px; font-size: 1.125rem; font-weight: 700; letter-spacing: .8px; white-space: nowrap; }
        .brand .dot {
            width: 10px; height: 10px; border-radius: 50%; background: var(--resolvidos);
            box-shadow: 0 0 0 0 rgba(38,198,162,.6);
            animation: brand-pulse 2s infinite;
        }
        @keyframes brand-pulse {
            0%   { box-shadow: 0 0 0 0 rgba(38,198,162,.55); }
            70%  { box-shadow: 0 0 0 7px rgba(38,198,162,0); }
            100% { box-shadow: 0 0 0 0 rgba(38,198,162,0); }
        }

        .month-nav { display: flex; align-items: center; gap: 10px; margin-left: auto; }
        .month-nav button {
            background: var(--bg-card); border: 1px solid var(--border-soft); color: var(--text);
            width: 34px; height: 34px; border-radius: 8px; font-size: 1rem; cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: background .15s ease, border-color .15s ease;
        }
        .month-nav button:hover { background: rgba(255,255,255,0.08); border-color: rgba(255,255,255,0.18); }
        .month-nav .month-label {
            min-width: 190px; text-align: center; font-weight: 700; font-size: 1rem;
            text-transform: capitalize; padding: 6px 14px; background: var(--bg-card);
            border: 1px solid var(--border-soft); border-radius: 8px;
        }
        .month-nav .today-btn {
            width: auto; padding: 0 14px; font-size: 0.75rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: .5px;
            color: var(--resolvidos); border-color: rgba(38,198,162,.35);
        }

        main {
            flex: 1 1 auto; min-height: 0; overflow: hidden;
            display: flex; flex-direction: column;
            padding: 1.4vh 1.6vw; gap: 1.2vh;
        }

        .section-header {
            font-size: 0.8125rem; font-weight: 700; color: var(--text-dim);
            text-transform: uppercase; letter-spacing: 1px;
            flex: 0 0 auto;
            display: flex; align-items: center; gap: 8px;
        }
        .section-header::before {
            content: ''; width: 3px; height: 0.9rem; border-radius: 2px;
            background: var(--link); flex: 0 0 auto;
        }

        .grid { display: grid; gap: 0.9vw; }
        .kpi-row-a { grid-template-columns: repeat(4, 1fr); flex: 0 0 auto; }
        .kpi-row-b { grid-template-columns: repeat(3, 1fr); flex: 0 0 auto; }
        .grid-4 { grid-template-columns: repeat(4, 1fr); flex: 0 0 auto; }

        /* Linha inferior (resolutividade + SLA) ocupa todo o espaco restante da tela,
           e os gauges dentro dela se ajustam ao espaco disponivel sem virar um
           bloco solido esticado. */
        .bottom-row { flex: 1 1 auto; min-height: 0; display: flex; gap: 1vw; }
        .bottom-col { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; gap: 0.8vh; }
        .grid-3 { flex: 1 1 auto; min-height: 0; display: flex; gap: 0.9vw; }
        .grid-3 .card { flex: 1 1 0; min-width: 0; }

        .kpi {
            background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 12px;
            padding: 1vh 1vw 0.8vh; border-bottom: 3px solid var(--kpi-color, #888);
            box-shadow: 0 4px 14px rgba(0,0,0,0.18);
        }
        .kpi .label { font-size: 0.6875rem; font-weight: 700; color: var(--text-dim); text-transform: uppercase; letter-spacing: .5px; }
        .kpi .value { font-size: 2rem; font-weight: 800; margin: 4px 0 2px; line-height: 1; font-variant-numeric: tabular-nums; }
        .kpi .sub { font-size: 0.6875rem; color: var(--text-faint); }

        .card {
            background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 12px;
            padding: 1.1vh 1.1vw; border-left: 4px solid var(--card-color, #888);
            display: flex; flex-direction: column;
            box-shadow: 0 4px 14px rgba(0,0,0,0.18);
        }
        .card .card-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.8vh; flex: 0 0 auto; }
        .card .card-title { font-size: 0.8125rem; font-weight: 700; letter-spacing: .5px; }
        .card .card-pct { font-size: 1.125rem; font-weight: 800; color: var(--card-color, #888); font-variant-numeric: tabular-nums; }

        /* Mini grafico de tendencia (Volumetria): Abertos (linha cinza, contexto)
           x Resolvidos (linha na cor da criticidade, destaque) dia a dia no mes
           selecionado. Sem eixos/grade — e um sparkline, o traçado e o ponto. */
        .vol-chart { position: relative; flex: 1 1 auto; min-height: 34px; }
        .vol-spark { display: block; width: 100%; height: 100%; overflow: visible; }
        .vol-line { fill: none; stroke-width: 2px; stroke-linecap: round; stroke-linejoin: round; }
        .vol-line-accent { stroke-width: 2.5px; }
        .vol-grid { stroke: var(--border-soft); stroke-width: 1px; }
        .vol-dot { position: absolute; width: 8px; height: 8px; border-radius: 50%; transform: translate(-50%, -50%); box-shadow: 0 0 0 2px var(--bg-card); }
        /* Eixo de dias: so o primeiro e o ultimo rotulo (o resto da leitura
           de tempo vem das linhas de grade semanais dentro do svg). */
        .vol-axis { position: relative; height: 11px; flex: 0 0 auto; margin-top: 3px; }
        .vol-axis-tick { position: absolute; top: 0; font-size: 0.5625rem; color: var(--text-faint); font-variant-numeric: tabular-nums; letter-spacing: .2px; white-space: nowrap; }
        .vol-axis-first { left: 0; }
        .vol-axis-last { right: 0; }
        .vol-legend { display: flex; justify-content: space-between; gap: 10px; margin-top: 5px; flex: 0 0 auto; }
        .vol-legend-item { display: flex; align-items: center; gap: 5px; font-size: 0.625rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: .3px; white-space: nowrap; }
        .vol-legend-item b { color: var(--text); font-weight: 800; font-variant-numeric: tabular-nums; margin-left: 2px; }
        .vol-dot-swatch { width: 8px; height: 8px; border-radius: 50%; flex: 0 0 auto; }

        /* Cards de estatistica (resolutividade / SLA): gauge circular centralizado,
           com tamanho limitado (nunca vira um bloco gigante esticado). */
        .res-card { justify-content: center; align-items: center; gap: 0.6vh; text-align: center; }
        .res-card .card-head { width: 100%; }
        .res-card .card-frac { font-size: 0.75rem; color: var(--text-dim); font-variant-numeric: tabular-nums; }

        .gauge-wrap { flex: 1 1 auto; min-height: 0; width: 100%; display: flex; align-items: center; justify-content: center; }
        .gauge {
            --pct: 0;
            /* Resolutividade e SLA ficam empilhados (metade da altura de antes),
               entao o teto em vh e menor do que quando cada um tinha a linha inteira. */
            width: min(62%, 7.5vh); aspect-ratio: 1 / 1;
            border-radius: 50%;
            background: conic-gradient(var(--card-color) calc(var(--pct) * 1%), rgba(255,255,255,0.09) 0);
            display: flex; align-items: center; justify-content: center;
            position: relative;
            filter: drop-shadow(0 2px 8px rgba(0,0,0,.25));
        }
        .gauge .gauge-hole {
            position: absolute; inset: 15%; border-radius: 50%; background: var(--bg-card);
            display: flex; align-items: center; justify-content: center;
        }
        .gauge .gauge-value {
            /* Proporcional ao novo teto do gauge (7.5vh, era 15vh antes do
               empilhamento de Resolutividade + SLA) — senao o numero estoura o circulo. */
            font-size: clamp(0.7rem, 1.15vh, 1.05rem); font-weight: 800; color: var(--text);
            line-height: 1; font-variant-numeric: tabular-nums;
        }

        /* Card de Categorias: lista vertical (nome + total + barra), ocupa
           todo o espaco da coluna direita liberado pelo empilhamento de
           Resolutividade + SLA na coluna esquerda. */
        .categorias-card { flex: 1 1 auto; min-height: 0; overflow-y: auto; gap: 0; }
        .cat-list { display: flex; flex-direction: column; gap: 0.6vh; }
        .cat-row { flex: 0 0 auto; }
        .cat-row .cat-top { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; margin-bottom: 3px; }
        .cat-row .cat-name { font-size: 0.75rem; font-weight: 600; color: var(--text-soft); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .cat-row .cat-count { font-size: 0.75rem; font-weight: 800; color: var(--total); flex: 0 0 auto; font-variant-numeric: tabular-nums; }
        .cat-row .cat-bar-track { background: rgba(255,255,255,0.06); border-radius: 6px; height: 0.6vh; min-height: 4px; overflow: hidden; }
        .cat-row .cat-bar-fill { height: 100%; border-radius: 6px; background: var(--total); }
        .cat-empty { color: var(--text-dim); font-size: 0.8125rem; text-align: center; padding: 12px 0; }

        footer {
            display: flex; align-items: center; justify-content: space-between;
            padding: 0.7vh 1.6vw; background: var(--bg-panel);
            border-top: 1px solid var(--border-soft);
            flex: 0 0 auto; font-size: 0.8125rem; color: var(--text-dim);
        }
        #footer-status { display: flex; align-items: center; gap: 8px; }
        #footer-status .footer-dot { width: 8px; height: 8px; border-radius: 50%; background: #81c784; flex: none; }
        #footer-status.stale { color: #ff5252; }
        #footer-status.stale .footer-dot { background: #ff5252; }

        @media (max-width: 900px) {
            .kpi-row-a, .kpi-row-b, .grid-4 { grid-template-columns: repeat(2, 1fr); }
            .grid-3 { flex-direction: column; }
            .bottom-row { flex-direction: column; }
        }
    </style>
</head>
<body class="theme-<?php echo $theme; ?>" style="--alta:<?php echo htmlspecialchars($prio_alta); ?>; --media:<?php echo htmlspecialchars($prio_media); ?>; --baixa:<?php echo htmlspecialchars($prio_baixa); ?>;">
    <header>
        <div class="brand"><span class="dot"></span>PAINEL DE GESTÃO</div>
        <div class="month-nav">
            <button id="btn-prev" title="Mês anterior">&#8249;</button>
            <div class="month-label" id="month-label">--</div>
            <button id="btn-next" title="Próximo mês">&#8250;</button>
            <button id="btn-today" class="today-btn">Mês atual</button>
        </div>
    </header>

    <main>
        <div class="grid kpi-row-a">
            <div class="kpi" style="--kpi-color:var(--alta)">
                <div class="label">Alta Criticidade</div>
                <div class="value" id="kpi-alta">0</div>
                <div class="sub">No Período</div>
            </div>
            <div class="kpi" style="--kpi-color:var(--media)">
                <div class="label">Média Criticidade</div>
                <div class="value" id="kpi-media">0</div>
                <div class="sub">No Período</div>
            </div>
            <div class="kpi" style="--kpi-color:var(--baixa)">
                <div class="label">Baixa Criticidade</div>
                <div class="value" id="kpi-baixa">0</div>
                <div class="sub">No Período</div>
            </div>
            <div class="kpi" style="--kpi-color:var(--total)">
                <div class="label">Total Geral</div>
                <div class="value" id="kpi-total">0</div>
                <div class="sub">Abertos no Período</div>
            </div>
        </div>
        <div class="grid kpi-row-b">
            <div class="kpi" style="--kpi-color:var(--resolvidos)">
                <div class="label">Resolvidos</div>
                <div class="value" id="kpi-resolvidos">0</div>
                <div class="sub" id="kpi-eficiencia">Eficiência: 0%</div>
            </div>
            <div class="kpi" style="--kpi-color:var(--diaria)">
                <div class="label">Média Diária</div>
                <div class="value" id="kpi-diaria">0</div>
                <div class="sub">Chamados / Dia</div>
            </div>
            <div class="kpi" style="--kpi-color:var(--vsmes)">
                <div class="label">Vs. Mês Anterior</div>
                <div class="value" id="kpi-variacao">0%</div>
                <div class="sub" id="kpi-anterior">Anterior: 0 chamados</div>
            </div>
        </div>

        <div class="section-header">Volumetria: Abertos vs Resolvidos por Criticidade</div>
        <div class="grid grid-4" id="volumetria-grid"></div>

        <div class="bottom-row">
            <div class="bottom-col">
                <div class="section-header">Taxa de Resolutividade por Criticidade</div>
                <div class="grid-3" id="resolutividade-grid"></div>
                <div class="section-header">Chamados Atendidos Dentro do SLA</div>
                <div class="grid-3" id="sla-grid"></div>
            </div>
            <div class="bottom-col">
                <div class="section-header">Categorias</div>
                <div class="card categorias-card" style="--card-color:var(--total)">
                    <div class="cat-list" id="categorias-list"></div>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div id="footer-status">
            <span class="footer-dot"></span>
            <span id="footer-status-text">Atualização automática a cada <?php echo (int) $refresh_gestao; ?> segundos</span>
        </div>
        <div id="footer-entity"><?php echo htmlspecialchars($entity_label); ?></div>
    </footer>

    <script>
    (function () {
        "use strict";

        var DATA_URL   = <?php echo json_encode($data_url); ?>;
        var REFRESH_MS = <?php echo (int) $refresh_gestao; ?> * 1000;

        var MONTHS = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];

        function currentMonthStr() {
            var d = new Date();
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
        }

        var params = new URLSearchParams(window.location.search);
        var state = { month: params.get('month') || currentMonthStr() };

        function shiftMonth(monthStr, delta) {
            var parts = monthStr.split('-');
            var d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1 + delta, 1);
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
        }

        function monthLabel(monthStr) {
            var parts = monthStr.split('-');
            return MONTHS[parseInt(parts[1], 10) - 1] + ' de ' + parts[0];
        }

        function fmtPct(v) {
            v = Number(v || 0);
            return v.toFixed(1).replace('.0', '') + '%';
        }

        function esc(s) {
            if (s === null || s === undefined) return '';
            return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;')
                .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        // Lista completa de categorias, da mais para a menos selecionada no
        // periodo, com barra proporcional ao maior total (leaderboard).
        function renderCategorias(list) {
            var el = document.getElementById('categorias-list');
            if (!list || !list.length) {
                el.innerHTML = '<div class="cat-empty">Nenhum chamado categorizado no período.</div>';
                return;
            }
            var max = list.reduce(function (m, c) { return Math.max(m, Number(c.total) || 0); }, 0);
            var html = '';
            list.forEach(function (c) {
                var total = Number(c.total) || 0;
                var pct = max > 0 ? Math.max(3, Math.round((total / max) * 100)) : 0;
                html += '<div class="cat-row">' +
                    '<div class="cat-top">' +
                        '<span class="cat-name" title="' + esc(c.name) + '">' + esc(c.name) + '</span>' +
                        '<span class="cat-count">' + total + '</span>' +
                    '</div>' +
                    '<div class="cat-bar-track"><div class="cat-bar-fill" style="width:' + pct + '%;"></div></div>' +
                '</div>';
            });
            el.innerHTML = html;
        }

        // Converte uma serie de valores diarios em pontos de polyline (SVG,
        // viewBox 0..W / 0..H), com uma folga (PAD) no topo/base pro ponto
        // final e a linha nao ficarem colados na borda.
        function sparklinePoints(values, max, w, h, pad) {
            var n = values.length;
            if (!n) return { points: '', last: null };
            var stepX = n > 1 ? w / (n - 1) : 0;
            var pts = [];
            var last = null;
            for (var i = 0; i < n; i++) {
                var x = i * stepX;
                var y = max > 0 ? (pad + (h - 2 * pad) * (1 - (values[i] / max))) : (h - pad);
                pts.push(x.toFixed(1) + ',' + y.toFixed(1));
                last = { x: x, y: y };
            }
            return { points: pts.join(' '), last: last };
        }

        function renderVolumetria(v, series) {
            if (!v) { v = {}; }
            series = series || {};
            var items = [
                { key: 'alta',  label: 'Alta',  color: 'var(--alta)' },
                { key: 'media', label: 'Média', color: 'var(--media)' },
                { key: 'baixa', label: 'Baixa', color: 'var(--baixa)' },
                { key: 'total', label: 'Total Geral', color: 'var(--total)' }
            ];
            var W = 100, H = 40, PAD = 5;

            // Guias de tempo (dias do mes), iguais pros 4 cards: linhas de
            // grade semanais (dia 8, 15, 22...) + rotulo do primeiro e do
            // ultimo dia da serie — sem isso o sparkline nao se le como uma
            // linha do tempo.
            var seriesDays = series.days || [];
            var n = seriesDays.length;
            var stepX = n > 1 ? W / (n - 1) : 0;
            var gridLines = '';
            seriesDays.forEach(function (day, i) {
                if (i > 0 && (day - 1) % 7 === 0) {
                    var gx = (i * stepX).toFixed(1);
                    gridLines += '<line class="vol-grid" x1="' + gx + '" x2="' + gx + '" y1="0" y2="' + H + '" vector-effect="non-scaling-stroke"></line>';
                }
            });
            var axisHtml = n
                ? '<div class="vol-axis">' +
                    '<span class="vol-axis-tick vol-axis-first">Dia ' + seriesDays[0] + '</span>' +
                    '<span class="vol-axis-tick vol-axis-last">Dia ' + seriesDays[n - 1] + '</span>' +
                  '</div>'
                : '';

            var html = '';
            items.forEach(function (it) {
                var abertos    = Number(v[it.key + '_abertos'] || 0);
                var resolvidos = Number(v[it.key + '_resolvidos'] || 0);
                var pct        = Number(v[it.key + '_pct'] || 0);

                var s     = series[it.key] || {};
                var aVals = (s.abertos || []).map(Number);
                var rVals = (s.resolvidos || []).map(Number);
                // Uma unica escala pra ambas as linhas do card (nunca dois eixos).
                var max = aVals.reduce(function (m, x) { return Math.max(m, x); }, 0);

                var aLine = sparklinePoints(aVals, max, W, H, PAD);
                var rLine = sparklinePoints(rVals, max, W, H, PAD);
                var dot   = rLine.last
                    ? '<span class="vol-dot" style="left:' + rLine.last.x + '%; top:' + ((rLine.last.y / H) * 100) + '%; background:' + it.color + ';"></span>'
                    : '';

                html += '<div class="card" style="--card-color:' + it.color + '">' +
                    '<div class="card-head">' +
                        '<span class="card-title">' + it.label + '</span>' +
                        '<span class="card-pct">' + fmtPct(pct) + '</span>' +
                    '</div>' +
                    '<div class="vol-chart">' +
                        '<svg class="vol-spark" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none">' +
                            gridLines +
                            '<polyline class="vol-line" points="' + aLine.points + '" style="stroke:var(--vol-base);" vector-effect="non-scaling-stroke"></polyline>' +
                            '<polyline class="vol-line vol-line-accent" points="' + rLine.points + '" style="stroke:' + it.color + ';" vector-effect="non-scaling-stroke"></polyline>' +
                        '</svg>' +
                        dot +
                    '</div>' +
                    axisHtml +
                    '<div class="vol-legend">' +
                        '<span class="vol-legend-item"><i class="vol-dot-swatch" style="background:var(--vol-base);"></i>Abertos<b>' + abertos + '</b></span>' +
                        '<span class="vol-legend-item"><i class="vol-dot-swatch" style="background:' + it.color + ';"></i>Resolvidos<b>' + resolvidos + '</b></span>' +
                    '</div>' +
                '</div>';
            });
            document.getElementById('volumetria-grid').innerHTML = html;
        }

        function renderCriticidadeGrid(elId, data, fracKeys, pctKey) {
            var items = [
                { key: 'ALTA',  label: 'Alta',  color: 'var(--alta)' },
                { key: 'MEDIA', label: 'Média', color: 'var(--media)' },
                { key: 'BAIXA', label: 'Baixa', color: 'var(--baixa)' }
            ];
            var html = '';
            items.forEach(function (it) {
                var row  = (data && data[it.key]) || {};
                var num  = Number(row[fracKeys[0]] || 0);
                var den  = Number(row[fracKeys[1]] || 0);
                var pct  = Math.max(0, Math.min(100, Number(row[pctKey] || 0)));
                html += '<div class="card res-card" style="--card-color:' + it.color + '">' +
                    '<div class="card-head">' +
                        '<span class="card-title">' + it.label + '</span>' +
                        '<span class="card-frac">' + num + ' / ' + den + '</span>' +
                    '</div>' +
                    '<div class="gauge-wrap"><div class="gauge" style="--pct:' + pct + '">' +
                        '<div class="gauge-hole"><span class="gauge-value">' + fmtPct(pct) + '</span></div>' +
                    '</div></div>' +
                '</div>';
            });
            document.getElementById(elId).innerHTML = html;
        }

        function render(data) {
            var t = data.totais || {};
            document.getElementById('kpi-alta').textContent       = t.total_alta || 0;
            document.getElementById('kpi-media').textContent      = t.total_media || 0;
            document.getElementById('kpi-baixa').textContent      = t.total_baixa || 0;
            document.getElementById('kpi-total').textContent      = t.total_periodo || 0;
            document.getElementById('kpi-resolvidos').textContent = t.total_resolvidos || 0;
            document.getElementById('kpi-eficiencia').textContent = 'Eficiência: ' + fmtPct(t.taxa_eficiencia);
            document.getElementById('kpi-diaria').textContent     = t.media_diaria || 0;

            var variacao = Number(t.variacao_percentual || 0);
            var arrow = variacao > 0 ? '▲ ' : (variacao < 0 ? '▼ ' : '');
            document.getElementById('kpi-variacao').textContent = arrow + fmtPct(Math.abs(variacao));
            document.getElementById('kpi-anterior').textContent = 'Anterior: ' + (t.total_anterior || 0) + ' chamados';

            renderVolumetria(data.volumetria, data.volumetria_series);
            renderCriticidadeGrid('resolutividade-grid', data.resolutividade, ['total_resolvidos', 'total_chamados'], 'taxa_resolutividade');
            renderCriticidadeGrid('sla-grid', data.sla, ['atendidos_no_sla', 'total_chamados'], 'percentual_tto');
            renderCategorias(data.categorias);
        }

        // ---------- Fetch ----------
        var failCount = 0;
        var lastUpdateTime = null;
        var footerStatus     = document.getElementById('footer-status');
        var footerStatusText = document.getElementById('footer-status-text');

        function setFooterStatus(stale) {
            if (stale) {
                footerStatus.classList.add('stale');
                footerStatusText.textContent = 'Falha ao atualizar — última atualização bem-sucedida: '
                    + (lastUpdateTime || '--:--:--');
            } else {
                footerStatus.classList.remove('stale');
                footerStatusText.textContent = 'Última atualização: ' + (lastUpdateTime || '--:--:--');
            }
        }

        function refresh() {
            document.getElementById('month-label').textContent = monthLabel(state.month);
            var url = new URL(window.location.href);
            url.searchParams.set('month', state.month);
            window.history.replaceState({}, '', url);

            fetch(DATA_URL + '?month=' + encodeURIComponent(state.month), { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) {
                    var ct = r.headers.get('content-type') || '';
                    if (!r.ok || ct.indexOf('application/json') === -1) {
                        throw new Error('HTTP ' + r.status + ' / ' + ct);
                    }
                    return r.json();
                })
                .then(function (data) {
                    failCount = 0;
                    lastUpdateTime = data.server_time || new Date().toLocaleTimeString('pt-BR');
                    setFooterStatus(false);
                    render(data);
                })
                .catch(function (err) {
                    console.error('Painel de Gestão: falha ao atualizar', err);
                    failCount++;
                    if (failCount >= 2) {
                        setFooterStatus(true);
                    }
                });
        }

        document.getElementById('btn-prev').addEventListener('click', function () {
            state.month = shiftMonth(state.month, -1);
            refresh();
        });
        document.getElementById('btn-next').addEventListener('click', function () {
            state.month = shiftMonth(state.month, 1);
            refresh();
        });
        document.getElementById('btn-today').addEventListener('click', function () {
            state.month = currentMonthStr();
            refresh();
        });

        // Meses passados nao mudam mais: o auto-refresh so tem efeito util
        // enquanto o mes exibido for o mes atual.
        function autoRefreshTick() {
            if (state.month === currentMonthStr()) {
                refresh();
            }
        }

        refresh();
        setInterval(autoRefreshTick, REFRESH_MS);
    })();
    </script>
</body>
</html>

<?php
/**
 * Painel de Chamados em tempo real (tela cheia para TV/monitor).
 * HTML + CSS + JavaScript puro, sem dependencias externas (sem CDN).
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
// Sem coluna 'title' (flexivel por natureza), a ultima coluna habilitada
// absorve o espaco restante da linha, pra tabela sempre preencher a tela
// independente de quantas colunas estiverem marcadas.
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
    <title>GLPI - Painel de Chamados</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html {
            /* A altura da linha e sempre 1/5 da tela (ver .ticket-body .ticket-row),
               entao a fonte escala com a altura da tela pra aproveitar bem esse espaco. */
            font-size: clamp(14px, 2.4vh, 30px);
        }

        /* ---- Temas ---- */
        body.theme-dark {
            --bg: #12161c; --bg-panel: #0a0d12; --bg-thead: #1c222b;
            --text: #ffffff; --text-soft: #d6dbe6; --text-dim: #9ba2b4; --text-faint: #666;
            --divider: #ffffff; --border-soft: rgba(255,255,255,0.08);
            --counter-bg: rgba(255,255,255,0.03);
            --row-border: #232a33; --row-even: #171b22; --row-hover: #202632; --thead-border: #2f3946;
            --link: #4fc3f7;
            --accent-total: #ffffff; --accent-dia: #62bdf7; --accent-pend: #ffb74d;
            --accent-plan: #c795ff; --accent-mes: #7dd08a;
        }
        body.theme-light {
            --bg: #f2f4f7; --bg-panel: #ffffff; --bg-thead: #eef1f5;
            --text: #1a222c; --text-soft: #4a5568; --text-dim: #5a6472; --text-faint: #8b95a3;
            --divider: #1a222c; --border-soft: rgba(0,0,0,0.08);
            --counter-bg: rgba(0,0,0,0.03);
            --row-border: #e3e7ec; --row-even: #eceff3; --row-hover: #e2e7ee; --thead-border: #d7dce3;
            --link: #0277bd;
            --accent-total: #1a222c; --accent-dia: #1976d2; --accent-pend: #ef6c00;
            --accent-plan: #7b1fa2; --accent-mes: #2e7d32;
        }

        html, body {
            background: var(--bg); color: var(--text);
            font-family: 'Segoe UI', Roboto, Arial, sans-serif;
            height: 100%; overflow: hidden;
        }
        body {
            display: flex; flex-direction: column;
        }
        header {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 28px; background: var(--bg-panel);
            border-bottom: 1px solid var(--border-soft);
            min-height: 72px; flex: 0 0 auto;
        }
        .top-left {
            display: flex; align-items: center; gap: 18px;
        }
        #clock {
            font-size: 2.5rem; font-weight: 800;
            font-variant-numeric: tabular-nums; letter-spacing: 1px;
            color: var(--text);
            line-height: 1;
        }
        .date-line {
            display: flex; align-items: center; gap: 12px; color: var(--text-soft);
            font-size: 0.8125rem; text-transform: capitalize;
        }
        .date-line .separator {
            width: 1px; height: 18px; background: var(--divider);
            opacity: 0.35;
            margin: 0;
        }
        #counters {
            display: flex; align-items: center; gap: 10px;
            margin-left: auto;
        }
        .counter {
            background: var(--counter-bg); border: 1px solid var(--border-soft);
            border-radius: 14px; padding: 8px 12px; width: fit-content;
            box-shadow: 0 12px 28px rgba(0,0,0,0.08);
            text-align: right;
        }
        .counter .label { display: block; color: var(--text-dim); font-size: 0.625rem; text-transform: uppercase; letter-spacing: .6px; margin-bottom: 4px; }
        .counter .value { font-size: 1.5rem; font-weight: 700; color: var(--text); line-height: 1.05; }
        .counter.total .value   { color: var(--accent-total); }
        .counter.dia .value     { color: var(--accent-dia); }
        .counter.pend .value    { color: var(--accent-pend); }
        .counter.plan .value    { color: var(--accent-plan); }
        .counter.mes .value     { color: var(--accent-mes); }
        .arrow { font-size: 1rem; vertical-align: middle; }
        .arrow.up { color: #81c784; } .arrow.down { color: #e57373; } .arrow.eq { color: var(--text-faint); }
        .counter .value small { font-size: 0.875rem; display: block; color: var(--text-dim); margin-top: 2px; }

        /* main vira uma coluna flex: section-header (auto) + tabela (preenche o resto). */
        main {
            flex: 1 1 auto; min-height: 0; overflow: hidden;
            display: flex; flex-direction: column;
        }

        /* Lista de chamados em flexbox puro (divs, sem <table>): thead fixo +
           corpo com exatamente PAGE_SIZE linhas de altura igual, preenchendo
           100% do espaco restante sem scroll. */
        .ticket-table { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; width: 100%; font-size: 1.0625rem; }
        .ticket-body { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; width: 100%; }
        .ticket-row { display: flex; align-items: stretch; width: 100%; }
        /* Altura fixa em 1/5 do corpo (PAGE_SIZE=5 no JS), sempre a mesma
           independente de quantos chamados existirem na pagina atual — assim
           uma pagina com menos de 5 chamados nao estica as linhas restantes. */
        .ticket-body .ticket-row { flex: 0 0 20%; min-height: 0; border-bottom: 1px solid var(--row-border); }
        .ticket-body .ticket-row:nth-child(even) { background: var(--row-even); }
        .ticket-body .ticket-row:hover { background: var(--row-hover); }
        /* Cor da linha reflete o estado do SLA (sem coluna dedicada): amarelo
           perto de expirar, vermelho ja expirado. */
        .ticket-body .ticket-row.row-urgent { background: rgba(255,193,7,.14); border-left: 4px solid #ffc107; animation: pulse-urgent 1.1s infinite; }
        .ticket-body .ticket-row.row-late { background: rgba(198,40,40,.18); border-left: 4px solid #e53935; }
        @keyframes pulse-urgent {
            0%, 100% { box-shadow: inset 0 0 0 0 rgba(255, 193, 7, 0.35); }
            50% { box-shadow: inset 0 0 0 2px rgba(255, 193, 7, 0.55); }
        }

        .ticket-head {
            flex: 0 0 auto; background: var(--bg-thead); color: var(--text);
            border-bottom: 2px solid var(--thead-border);
            font-size: 0.9375rem; font-weight: 700; text-transform: uppercase; letter-spacing: .3px;
        }
        .ticket-head .col { padding: 0.9vh 0.7vw; }
        /* So o titulo das colunas (cabecalho) ganha respiro nas pontas —
           as linhas de dados continuam coladas nas bordas, como antes.
           Generico (first/last-child) porque as colunas exibidas sao
           configuraveis, entao a primeira/ultima pode variar. */
        .ticket-head .col:first-child { padding-left: 24px; }
        .ticket-head .col:last-child  { padding-right: 10px; }

        .col { display: flex; align-items: center; min-width: 0; padding: 0.4vh 0.7vw; overflow: hidden; }

        /* Larguras de coluna: ID, Status, Titulo, Categoria, Tecnico,
           Requerente, Localizacao, Prioridade. Titulo cresce, o resto e fixo. */
        .col-id       { flex: 0 0 4.5rem; justify-content: center; font-weight: 700; }
        .col-status   { flex: 0 0 9.5rem; }
        .col-title    { flex: 1 1 auto; white-space: normal; overflow-wrap: break-word; line-height: 1.2; }
        .col-category { flex: 0 0 9.5rem; }
        /* Mais de uma pessoa (tecnico/requerente) empilha em linhas, uma
           embaixo da outra, sem alterar a altura/espacamento da linha. */
        .col-tech, .col-req { flex: 0 0 10.5rem; flex-direction: column; align-items: stretch; justify-content: center; gap: 1px; }
        .col-loc   { flex: 0 0 9.5rem; }
        .col-prio  { flex: 0 0 7.8rem; justify-content: center; }

        /* Colunas sao configuraveis (menu Configuracao): quando a coluna
           Titulo esta desabilitada, a ultima coluna habilitada assume essa
           classe pra continuar preenchendo o espaco da linha inteira. */
        .col-fill { flex: 1 1 auto; }

        /* Texto longo (titulo/tecnico/requerente/localizacao) trunca em 1 linha
           em vez de quebrar e estourar a altura da linha. */
        .truncate { display: block; width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .col-id a { color: var(--link); text-decoration: none; }

        .status-badge { display: inline-block; max-width: 100%; padding: 3px 10px; border-radius: 12px; font-size: 0.9375rem; font-weight: 600; color: #fff; background: #546e7a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .prio { display: inline-block; padding: 3px 12px; border-radius: 4px; color: #000; font-weight: 600; font-size: 1rem; text-align: center; }
        .muted { color: var(--text-dim); }

        .ticket-row.empty { text-align: center; padding: 60px; font-size: 1.5rem; color: var(--text-dim); flex: 1 1 auto; justify-content: center; }

        #sound-enable {
            position: fixed; bottom: 16px; right: 16px; background: #2d7d46; color: #fff;
            border: none; padding: 10px 16px; border-radius: 6px; font-size: 1rem; cursor: pointer; z-index: 100;
        }
        #sound-enable.hidden { display: none; }

        footer {
            display: flex; align-items: center; justify-content: space-between;
            padding: 8px 28px 14px; background: var(--bg-panel);
            border-top: 1px solid var(--border-soft);
            min-height: 44px; font-size: 0.8125rem; color: var(--text-dim);
            flex: 0 0 auto;
        }
        #footer-status { display: flex; align-items: center; gap: 8px; }
        #footer-status .footer-dot {
            width: 8px; height: 8px; border-radius: 50%; background: #81c784; flex: none;
        }
        #footer-status.stale { color: #ff5252; }
        #footer-status.stale .footer-dot { background: #ff5252; }
        #footer-entity { text-align: right; }

        /* Section header */
        .section-header {
            flex: 0 0 auto;
            width: 100%; padding: 16px 20px; font-size: 1rem; font-weight: 700;
            color: var(--text-dim); text-transform: uppercase; letter-spacing: 1px;
            border-top: 2px solid var(--divider); border-bottom: 2px solid var(--divider); margin: 0;
            text-align: center;
        }
        /* Empty state - Monitoring widget */
        #empty-state {
            display: none; flex: 1 1 auto; min-height: 0; overflow: hidden;
        }
        #empty-state.visible {
            display: flex; align-items: center; justify-content: center;
        }
        .monitoring-widget {
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 16px; color: var(--text-dim); text-align: center;
        }
        .monitoring-dot {
            width: 14px; height: 14px; border-radius: 50%; background: #81c784; box-shadow: 0 0 0 0 rgba(129, 199, 132, 0.6);
            animation: pulse-monitor 1.6s infinite;
        }
        @keyframes pulse-monitor {
            0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(129, 199, 132, 0.7); }
            50% { transform: scale(1.0); box-shadow: 0 0 0 8px rgba(129, 199, 132, 0); }
            100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(129, 199, 132, 0.7); }
        }
        .monitoring-text {
            display: flex; align-items: center; gap: 10px; font-size: 0.875rem; letter-spacing: 0.4px; text-transform: uppercase; color: var(--text); font-weight: 500;
        }
        .monitoring-message {
            font-size: 1.375rem; color: var(--text-soft); font-weight: 300; margin-bottom: 24px;
        }
    </style>
</head>
<body class="theme-<?php echo $theme; ?>">
    <header>
        <div class="top-left">
            <div id="clock">--:--:--</div>
            <div class="date-line">
                <span id="weekday">--</span>
                <span class="separator">|</span>
                <span id="date">--</span>
            </div>
        </div>
        <div id="counters">
            <div class="counter total">
                <span class="label">Abertos no Momento</span>
                <span class="value" id="open-count">0</span>
            </div>
            <div class="counter dia">
                <span class="label">Abertos no Dia</span>
                <span class="value"><span id="today-count">0</span>
                    <span class="arrow eq" id="today-arrow">&#8212;</span></span>
            </div>
            <div class="counter pend">
                <span class="label">Pendentes</span>
                <span class="value" id="pending-count">0</span>
            </div>
            <div class="counter plan">
                <span class="label">Atend. Planejado</span>
                <span class="value" id="planned-count">0</span>
            </div>
            <div class="counter mes">
                <span class="label">Chamados abertos no mês</span>
                <span class="value" id="month-open-count">0</span>
            </div>
        </div>
    </header>

    <main>
        <div class="section-header">CHAMADOS</div>
        <div class="ticket-table" id="tickets-table">
            <div class="ticket-row ticket-head">
                <?php foreach ($cfg_columns as $col_key):
                    $col_class = 'col col-' . $col_key . ($col_key === $fill_col ? ' col-fill' : '');
                ?>
                    <div class="<?php echo htmlspecialchars($col_class); ?>"><?php echo htmlspecialchars($cfg_col_labels[$col_key] ?? $col_key); ?></div>
                <?php endforeach; ?>
            </div>
            <div class="ticket-body" id="tickets-body">
                <div class="ticket-row empty">Carregando...</div>
            </div>
        </div>
        <div id="empty-state">
            <div class="monitoring-widget">
                <div class="monitoring-message">Não há chamados abertos no momento.</div>
                <div class="monitoring-text">
                    <div class="monitoring-dot"></div>
                    MONITORAMENTO EM TEMPO REAL
                </div>
            </div>
        </div>
    </main>

    <footer>
        <div id="footer-status">
            <span class="footer-dot"></span>
            <span id="footer-status-text">Atualização automática a cada <?php echo (int) $refresh; ?> segundos</span>
        </div>
        <div id="footer-entity"><?php echo htmlspecialchars($entity_label); ?></div>
    </footer>

    <button id="sound-enable" class="hidden">&#128266; Clique para habilitar o som</button>

    <script>
    (function () {
        "use strict";

        var DATA_URL   = <?php echo json_encode($data_url); ?>;
        var TICKET_URL = <?php echo json_encode($ticket_form_url); ?>;
        var REFRESH_MS = <?php echo (int) $refresh; ?> * 1000;
        var SOUND_ON   = <?php echo $sound ? 'true' : 'false'; ?>;
        var COLUMNS    = <?php echo json_encode(array_values($cfg_columns)); ?>;
        var FILL_COL   = <?php echo json_encode($fill_col); ?>;

        var audioCtx = null, audioReady = false;
        var speechReady = false;
        var lastTicketIds = null;

        // ---------- Paginacao ----------
        var PAGE_SIZE  = 5;
        var ROTATE_MS  = 8000;
        var allTickets = [];
        var currentPage = 0;

        function totalPages() {
            return Math.max(1, Math.ceil(allTickets.length / PAGE_SIZE));
        }

        // ---------- Relogio ----------
        var WEEKDAYS = ['Domingo','Segunda-feira','Terça-feira','Quarta-feira','Quinta-feira','Sexta-feira','Sábado'];
        var MONTHS = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
        var lastDateKey = null;

        function tick() {
            var d = new Date();
            document.getElementById('clock').textContent =
                String(d.getHours()).padStart(2,'0') + ':' +
                String(d.getMinutes()).padStart(2,'0') + ':' +
                String(d.getSeconds()).padStart(2,'0');

            var dateKey = d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate();
            if (dateKey !== lastDateKey) {
                lastDateKey = dateKey;
                document.getElementById('weekday').textContent = WEEKDAYS[d.getDay()];
                document.getElementById('date').textContent =
                    d.getDate() + ' de ' + MONTHS[d.getMonth()] + ' de ' + d.getFullYear();
            }
        }
        setInterval(tick, 1000); tick();

        // ---------- Som (WebAudio) ----------
        function initAudio() {
            try {
                if (!audioCtx) {
                    audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                }
                if (audioCtx.state === 'suspended') {
                    audioCtx.resume();
                }
                audioReady = true;
                speechReady = (typeof window.speechSynthesis !== 'undefined');
                document.getElementById('sound-enable').classList.add('hidden');
            } catch (e) {
                audioReady = false;
            }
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
            if (!SOUND_ON || !text || !speechReady || typeof window.speechSynthesis === 'undefined') return;
            try {
                window.speechSynthesis.cancel();
                var utter = new SpeechSynthesisUtterance(text);
                utter.lang = 'pt-BR';
                utter.rate = 1.0;
                utter.pitch = 1.0;
                window.speechSynthesis.speak(utter);
            } catch (e) {}
        }
        function alertNewTicket(id, priority) {
            if (!SOUND_ON) return;
            initAudio();
            playTone(880, 0, 0.18); playTone(1175, 0.2, 0.25);
            var text = 'Novo chamado';
            if (priority) {
                text = 'Novo chamado — prioridade ' + priority;
            }
            speakAlert(text);
        }
        if (SOUND_ON) {
            var btn = document.getElementById('sound-enable');
            btn.classList.remove('hidden');
            btn.addEventListener('click', initAudio);
            document.addEventListener('click', function () { if (!audioReady) initAudio(); });
            initAudio();
        }

        // ---------- Helpers ----------
        function esc(s) {
            if (s === null || s === undefined) return '';
            return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;')
                .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }
        // Uma pessoa por linha (tecnico/requerente podem ter mais de um nome,
        // separados por virgula pelo backend) — cada uma trunca por conta propria.
        function renderPeople(namesStr) {
            if (!namesStr) return '<span class="muted">—</span>';
            var names = namesStr.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
            return names.map(function (n) {
                return '<span class="truncate" title="' + esc(n) + '">' + esc(n) + '</span>';
            }).join('');
        }

        // Uma funcao de render por coluna disponivel — o layout final e
        // montado dinamicamente a partir de COLUMNS (config do admin).
        var COLUMN_RENDERERS = {
            id: function (t) {
                return '<a href="' + TICKET_URL + '?id=' + t.id + '" target="_blank">#' + t.id + '</a>';
            },
            status: function (t) {
                return '<span class="status-badge truncate">' + esc(t.status_name) + '</span>';
            },
            title: function (t) {
                return esc(t.title);
            },
            category: function (t) {
                return t.category ? '<span class="truncate" title="' + esc(t.category) + '">' + esc(t.category) + '</span>' : '<span class="muted">—</span>';
            },
            tech: function (t) {
                return renderPeople(t.technician);
            },
            req: function (t) {
                return renderPeople(t.requester);
            },
            loc: function (t) {
                return t.location ? '<span class="truncate" title="' + esc(t.location) + '">' + esc(t.location) + '</span>' : '<span class="muted">—</span>';
            },
            prio: function (t) {
                return '<span class="prio" style="background:' + esc(t.priority_color) + ';">' + esc(t.priority_name) + '</span>';
            }
        };

        function renderTicketRow(t) {
            // Sem coluna dedicada de SLA: o estado vira cor na propria linha
            // (amarelo perto de expirar, vermelho ja expirado).
            var rowClass = '';
            if (t.sla_state === 'atrasado') {
                rowClass = 'row-late';
            } else if (t.sla_state === 'andamento' && t.sla_percent >= 80) {
                rowClass = 'row-urgent';
            }

            var cols = '';
            COLUMNS.forEach(function (key) {
                var renderer = COLUMN_RENDERERS[key];
                if (!renderer) return;
                var cls = 'col col-' + key + (key === FILL_COL ? ' col-fill' : '');
                cols += '<div class="' + cls + '">' + renderer(t) + '</div>';
            });

            return '<div class="ticket-row ' + rowClass + '">' + cols + '</div>';
        }

        function render(data) {
            document.getElementById('open-count').textContent    = data.open_count;
            document.getElementById('today-count').textContent   = data.today_count;
            document.getElementById('pending-count').textContent = data.pending_count;
            document.getElementById('planned-count').textContent = data.planned_count;
            document.getElementById('month-open-count').textContent = data.month_open_count;

            var arrow = document.getElementById('today-arrow');
            if (data.today_count > data.yesterday_count) { arrow.textContent='\u25B2'; arrow.className='arrow up'; }
            else if (data.today_count < data.yesterday_count) { arrow.textContent='\u25BC'; arrow.className='arrow down'; }
            else { arrow.textContent='\u2014'; arrow.className='arrow eq'; }
            arrow.title = 'Ontem: ' + data.yesterday_count;

            var curIds = (data.tickets || []).map(function(t){ return t.id; });
            if (lastTicketIds === null) {
                // first load: do not announce existing tickets — only announce new ones
            } else {
                var newIds = curIds.filter(function(id){ return !lastTicketIds.has(id); });
                if (newIds.length > 0) {
                    newIds.slice(0,3).forEach(function(id){
                        var tk = data.tickets.find(function(x){ return x.id === id; });
                        alertNewTicket(tk ? tk.id : null, tk ? tk.priority_name : null);
                    });
                }
            }
            lastTicketIds = new Set(curIds);

            allTickets = data.tickets || [];
            currentPage = Math.min(currentPage, totalPages() - 1);
            renderCurrentPage();
        }

        function renderCurrentPage() {
            var body = document.getElementById('tickets-body');
            var table = document.getElementById('tickets-table');
            var emptyState = document.getElementById('empty-state');

            if (!allTickets.length) {
                table.style.display = 'none';
                emptyState.classList.add('visible');
                return;
            }

            table.style.display = 'flex';
            emptyState.classList.remove('visible');

            var start = currentPage * PAGE_SIZE;
            var pageItems = allTickets.slice(start, start + PAGE_SIZE);

            var html = '';
            pageItems.forEach(function (t) {
                html += renderTicketRow(t);
            });
            body.innerHTML = html;
        }

        function rotatePage() {
            if (totalPages() <= 1) return;
            currentPage = (currentPage + 1) % totalPages();
            renderCurrentPage();
        }

        // ---------- Fetch ----------
        var failCount = 0;
        var lastUpdateTime = null;
        var REFRESH_SECONDS  = REFRESH_MS / 1000;
        var footerStatus     = document.getElementById('footer-status');
        var footerStatusText = document.getElementById('footer-status-text');

        function setFooterStatus(stale) {
            if (stale) {
                footerStatus.classList.add('stale');
                footerStatusText.textContent = 'Falha ao atualizar — última atualização bem-sucedida: '
                    + (lastUpdateTime || '--:--:--');
            } else {
                footerStatus.classList.remove('stale');
                footerStatusText.textContent = 'Atualização automática a cada ' + REFRESH_SECONDS
                    + ' segundos · Última atualização: ' + (lastUpdateTime || '--:--:--');
            }
        }

        function refresh() {
            fetch(DATA_URL, { credentials: 'same-origin', cache: 'no-store' })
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
                    console.error('Painel: falha ao atualizar', err);
                    failCount++;
                    if (failCount >= 2) {
                        setFooterStatus(true);
                    }
                });
        }
        // Initial empty state setup
        document.getElementById('empty-state').classList.remove('visible');
        
        refresh();
        setInterval(refresh, REFRESH_MS);
        setInterval(rotatePage, ROTATE_MS);
    })();
    </script>
</body>
</html>

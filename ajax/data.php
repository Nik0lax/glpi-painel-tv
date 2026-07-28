<?php
/**
 * Endpoint de dados do Painel (JSON).
 * Contadores + lista de chamados + SLA de primeiro atendimento.
 * Consulta unica com JOINs (sem N+1).
 */

include('../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight('ticket', Ticket::READALL);

header('Content-Type: application/json; charset=UTF-8');

global $DB;

// ---- Configuracao ----
$entities = PluginPainelConfig::getEntities();
$statuses = PluginPainelConfig::getStatuses();
$sla_map  = PluginPainelConfig::getSla();   // [pid => minutos]
$max_overdue_seconds = PluginPainelConfig::getOverdueLimit() * 60;

if (empty($entities)) {
    $entities = [0];
}
if (empty($statuses)) {
    $statuses = [1, 2, 3, 4];
}

$ent_in    = implode(',', array_map('intval', $entities));
$status_in = implode(',', array_map('intval', $statuses));

$today     = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));

// Helper: contagem simples
function painel_count($sql) {
    global $DB;
    return (int) ($DB->request($sql)->current()['total'] ?? 0);
}

// ---- Contadores ----
// Abertos (status configurados) - usado para o alerta sonoro
$open_count = painel_count(
    "SELECT COUNT(DISTINCT t.id) AS total FROM glpi_tickets t
     WHERE t.is_deleted = 0 AND t.status IN ($status_in) AND t.entities_id IN ($ent_in)"
);

// Abertos no dia (criados hoje, qualquer status)
$today_count = painel_count(
    "SELECT COUNT(*) AS total FROM glpi_tickets t
     WHERE t.is_deleted = 0 AND t.date LIKE '$today%' AND t.entities_id IN ($ent_in)"
);

// Criados ontem (para a seta comparativa)
$yesterday_count = painel_count(
    "SELECT COUNT(*) AS total FROM glpi_tickets t
     WHERE t.is_deleted = 0 AND t.date LIKE '$yesterday%' AND t.entities_id IN ($ent_in)"
);

// Pendentes (status 4)
$pending_count = painel_count(
    "SELECT COUNT(*) AS total FROM glpi_tickets t
     WHERE t.is_deleted = 0 AND t.status = 4 AND t.entities_id IN ($ent_in)"
);

// Em atendimento planejado (status 3)
$planned_count = painel_count(
    "SELECT COUNT(*) AS total FROM glpi_tickets t
     WHERE t.is_deleted = 0 AND t.status = 3 AND t.entities_id IN ($ent_in)"
);

// Chamados abertos no mês (qualquer status, criados no mês atual)
$month_start = date('Y-m-01');
$month_open_count = painel_count(
    "SELECT COUNT(*) AS total FROM glpi_tickets t
     WHERE t.is_deleted = 0 AND t.date >= '$month_start' AND t.entities_id IN ($ent_in)"
);

// ---- Lista de chamados (query unica com LEFT JOINs) ----
// Tecnicos e requerentes sao pre-agregados em subqueries (1 linha por chamado)
// para evitar produto cartesiano quando ha mais de um tecnico/requerente no
// mesmo chamado. O atendimento (para o SLA) usa o log real de atribuicao de
// tecnico (id_search_option 12), em vez de t.date_mod, que muda a qualquer
// edicao do chamado e nao reflete especificamente a atribuicao.
$sql = "SELECT
            t.id,
            t.name        AS title,
            t.status      AS status,
            t.priority    AS priority,
            t.date        AS init_date,
            loc.name      AS location,
            ent.completename AS entity_name,
            cat.name      AS category_name,
            techs.tech_names AS tech_names,
            reqs.req_names   AS req_names,
            assign_log.data_atendimento AS assign_date
        FROM glpi_tickets t
        LEFT JOIN glpi_locations loc ON loc.id = t.locations_id
        LEFT JOIN glpi_entities  ent ON ent.id = t.entities_id
        LEFT JOIN glpi_itilcategories cat ON cat.id = t.itilcategories_id
        LEFT JOIN (
            SELECT tu.tickets_id,
                   GROUP_CONCAT(DISTINCT u.name SEPARATOR ', ') AS tech_names
            FROM glpi_tickets_users tu
            INNER JOIN glpi_users u ON u.id = tu.users_id
            WHERE tu.type = 2
            GROUP BY tu.tickets_id
        ) techs ON techs.tickets_id = t.id
        LEFT JOIN (
            SELECT tu.tickets_id,
                   GROUP_CONCAT(DISTINCT u.name SEPARATOR ', ') AS req_names
            FROM glpi_tickets_users tu
            INNER JOIN glpi_users u ON u.id = tu.users_id
            WHERE tu.type = 1
            GROUP BY tu.tickets_id
        ) reqs ON reqs.tickets_id = t.id
        LEFT JOIN (
            SELECT items_id, MIN(date_mod) AS data_atendimento
            FROM glpi_logs
            WHERE itemtype = 'Ticket'
              AND id_search_option = 12
              AND old_value = 1
            GROUP BY items_id
        ) assign_log ON assign_log.items_id = t.id
        WHERE t.is_deleted = 0
          AND t.status IN ($status_in)
          AND t.entities_id IN ($ent_in)
        ORDER BY t.date DESC, t.priority DESC, t.id DESC";

// Decodifica entidades HTML (ex.: &#62; -> >) e limpa
function painel_clean($s) {
    if ($s === null) return '';
    return html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

$tickets = [];
$now_ts  = time();

foreach ($DB->request($sql) as $row) {
    $pid = (int) $row['priority'];

    $prio_name  = painel_clean(Ticket::getPriorityName($pid));
    $prio_color = $_SESSION['glpipriority_' . $pid] ?? '#cccccc';

    $tech = (string) ($row['tech_names'] ?? '');
    $req  = (string) ($row['req_names'] ?? '');
    $has_tech = !empty($row['tech_names']);

    // ---- SLA de primeiro atendimento ----
    $limit_min = $sla_map[$pid] ?? 30;
    $limit_sec = $limit_min * 60;
    $init_ts   = strtotime($row['init_date']);
    $assign_ts = !empty($row['assign_date']) ? strtotime($row['assign_date']) : null;

    $base_ts = $now_ts;
    if ($has_tech && $assign_ts !== null && $assign_ts > $init_ts) {
        $base_ts = min($now_ts, $assign_ts);
    }

    $elapsed   = $base_ts - $init_ts;
    $remaining = $limit_sec - $elapsed;

    if ($remaining <= 0) {
        // O prazo expirou: mesmo com tecnico atribuido, o chamado deve ser marcado
        // como não atendido no prazo, e não como atendido.
        $sla_state   = 'atrasado';
        $sla_seconds = max(0, $elapsed - $limit_sec);
        $sla_percent = 100;
        $sla_attended_after = $has_tech ? (int) $sla_seconds : null;
        $sla_attended_seconds = null;
    } elseif ($has_tech) {
        // Tecnico atribuido antes do prazo -> cronometro parado e exibido como
        // atendido no prazo, com o tempo efetivo de atendimento.
        $sla_state   = 'atendido';
        $sla_seconds = 0;
        $sla_percent = 100;
        $sla_attended_after = null;
        $sla_attended_seconds = (int) $elapsed;
    } else {
        $sla_state   = 'andamento';
        $sla_seconds = $remaining;
        $sla_percent = min(100, (int) round($elapsed * 100 / $limit_sec));
        $sla_attended_after = null;
        $sla_attended_seconds = null;
    }

    if ($sla_state === 'atrasado' && $sla_seconds > $max_overdue_seconds) {
        continue;
    }

    if ($sla_state === 'atrasado') {
        $sla_seconds = min($sla_seconds, $max_overdue_seconds);
    }

    $tickets[] = [
        'id'          => (int) $row['id'],
        'title'       => painel_clean($row['title']),
        'status_id'   => (int) $row['status'],
        'status_name' => painel_clean(Ticket::getStatus((int) $row['status'])),
        'technician'  => painel_clean($tech),
        'requester'   => painel_clean($req),
        'location'    => painel_clean($row['location'] ?? ''),
        'entity'      => painel_clean($row['entity_name'] ?? ''),
        'category'    => painel_clean($row['category_name'] ?? ''),
        'priority_id'    => $pid,
        'priority_name'  => $prio_name,
        'priority_color' => $prio_color,
        'sla_state'            => $sla_state,
        'sla_seconds'          => (int) $sla_seconds,
        'sla_percent'          => (int) $sla_percent,
        'sla_limit'            => (int) $limit_min,
        'sla_attended_after'   => $sla_attended_after,
        'sla_attended_seconds' => $sla_attended_seconds,
    ];
}

echo json_encode([
    'open_count'      => $open_count,
    'today_count'     => $today_count,
    'yesterday_count' => $yesterday_count,
    'pending_count'   => $pending_count,
    'planned_count'   => $planned_count,
    'month_open_count'=> $month_open_count,
    'server_time'     => date('H:i:s'),
    'tickets'         => $tickets,
], JSON_UNESCAPED_UNICODE);

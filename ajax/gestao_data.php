<?php
/**
 * Endpoint de dados do Painel de Gestao (JSON).
 * Totais, volumetria, resolutividade e SLA de atendimento, por mes.
 */

include('../../../inc/includes.php');

Session::checkLoginUser();
Session::checkRight('ticket', Ticket::READALL);

header('Content-Type: application/json; charset=UTF-8');

global $DB;

// ---- Periodo (mes) ----
$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}

$from      = $month . '-01 00:00:00';
$to        = date('Y-m-t 23:59:59', strtotime($from));
$prev_ts   = strtotime('-1 month', strtotime($from));
$prev_from = date('Y-m-01 00:00:00', $prev_ts);
$prev_to   = date('Y-m-t 23:59:59', $prev_ts);

// ---- Entidades (reaproveita a config do painel de chamados) ----
$entities = PluginPainelConfig::getEntities();
if (empty($entities)) {
    $entities = [0];
}
$ent_in = implode(',', array_map('intval', $entities));

function gestao_row($sql) {
    global $DB;
    $res = $DB->query($sql);
    return $res ? $DB->fetchAssoc($res) : [];
}

function gestao_rows_by_key($sql, $key) {
    global $DB;
    $res = $DB->query($sql);
    $out = [];
    if ($res) {
        while ($row = $DB->fetchAssoc($res)) {
            $out[$row[$key]] = $row;
        }
    }
    return $out;
}

// ---- 1) Totais ----
$totais = gestao_row("
    SELECT
        COUNT(CASE WHEN priority IN (5, 4) AND date BETWEEN '$from' AND '$to' THEN 1 END) as total_alta,
        COUNT(CASE WHEN priority = 3      AND date BETWEEN '$from' AND '$to' THEN 1 END) as total_media,
        COUNT(CASE WHEN priority < 3      AND date BETWEEN '$from' AND '$to' THEN 1 END) as total_baixa,
        COUNT(CASE WHEN date BETWEEN '$from' AND '$to' THEN 1 END) as total_periodo,
        ROUND(
            COUNT(CASE WHEN date BETWEEN '$from' AND '$to' THEN 1 END) /
            GREATEST(DATEDIFF('$to', '$from'), 1),
            1
        ) as media_diaria,
        COUNT(CASE WHEN status IN (5, 6) AND date BETWEEN '$from' AND '$to' THEN 1 END) as total_resolvidos,
        ROUND(
            (COUNT(CASE WHEN status IN (5, 6) AND date BETWEEN '$from' AND '$to' THEN 1 END) /
            NULLIF(COUNT(CASE WHEN date BETWEEN '$from' AND '$to' THEN 1 END), 0)) * 100,
            1
        ) as taxa_eficiencia,
        COUNT(CASE WHEN date BETWEEN '$prev_from' AND '$prev_to' THEN 1 END) as total_anterior,
        ROUND(
            ((COUNT(CASE WHEN date BETWEEN '$from' AND '$to' THEN 1 END) -
              COUNT(CASE WHEN date BETWEEN '$prev_from' AND '$prev_to' THEN 1 END)) /
              NULLIF(COUNT(CASE WHEN date BETWEEN '$prev_from' AND '$prev_to' THEN 1 END), 0)) * 100,
            2
        ) as variacao_percentual
    FROM glpi_tickets
    WHERE is_deleted = 0 AND entities_id IN ($ent_in)
");

// ---- 2) Volumetria ----
$volumetria = gestao_row("
    SELECT
        COUNT(CASE WHEN t.priority IN (5, 4) THEN 1 END) as alta_abertos,
        SUM(CASE WHEN t.priority IN (5, 4) AND t.status IN (5, 6) THEN 1 ELSE 0 END) as alta_resolvidos,
        COALESCE(ROUND((SUM(CASE WHEN t.priority IN (5, 4) AND t.status IN (5, 6) THEN 1 ELSE 0 END) / NULLIF(COUNT(CASE WHEN t.priority IN (5, 4) THEN 1 END), 0)) * 100, 1), 0) as alta_pct,

        COUNT(CASE WHEN t.priority = 3 THEN 1 END) as media_abertos,
        SUM(CASE WHEN t.priority = 3 AND t.status IN (5, 6) THEN 1 ELSE 0 END) as media_resolvidos,
        COALESCE(ROUND((SUM(CASE WHEN t.priority = 3 AND t.status IN (5, 6) THEN 1 ELSE 0 END) / NULLIF(COUNT(CASE WHEN t.priority = 3 THEN 1 END), 0)) * 100, 1), 0) as media_pct,

        COUNT(CASE WHEN t.priority < 3 THEN 1 END) as baixa_abertos,
        SUM(CASE WHEN t.priority < 3 AND t.status IN (5, 6) THEN 1 ELSE 0 END) as baixa_resolvidos,
        COALESCE(ROUND((SUM(CASE WHEN t.priority < 3 AND t.status IN (5, 6) THEN 1 ELSE 0 END) / NULLIF(COUNT(CASE WHEN t.priority < 3 THEN 1 END), 0)) * 100, 1), 0) as baixa_pct,

        COUNT(t.id) as total_abertos,
        SUM(CASE WHEN t.status IN (5, 6) THEN 1 ELSE 0 END) as total_resolvidos,
        COALESCE(ROUND((SUM(CASE WHEN t.status IN (5, 6) THEN 1 ELSE 0 END) / NULLIF(COUNT(t.id), 0)) * 100, 1), 0) as total_pct
    FROM glpi_tickets t
    WHERE t.is_deleted = 0
      AND t.entities_id IN ($ent_in)
      AND t.date BETWEEN '$from' AND '$to'
");

// ---- 2b) Serie diaria de Volumetria (Abertos x Resolvidos, por dia e criticidade) ----
// Usada pelo mini grafico de tendencia (sparkline) de cada card. Mesma semantica
// dos totais acima: "resolvido" = status atual do chamado, nao data de resolucao.
function gestao_zero_serie($n) {
    return array_fill(0, $n, 0);
}

$days_in_month = (int) date('t', strtotime($from));
// No mes corrente, os dias futuros ainda nao aconteceram (nao sao "zero
// chamados", sao "ainda nao chegaram la") — sem isso, a linha despenca pra
// zero no fim do mes e o ultimo ponto do sparkline fica errado. Em meses
// ja encerrados, mostra o mes inteiro normalmente.
$series_len = ($month === date('Y-m')) ? min((int) date('j'), $days_in_month) : $days_in_month;

$vol_series = [
    'days'  => range(1, $series_len),
    'alta'  => ['abertos' => gestao_zero_serie($series_len), 'resolvidos' => gestao_zero_serie($series_len)],
    'media' => ['abertos' => gestao_zero_serie($series_len), 'resolvidos' => gestao_zero_serie($series_len)],
    'baixa' => ['abertos' => gestao_zero_serie($series_len), 'resolvidos' => gestao_zero_serie($series_len)],
    'total' => ['abertos' => gestao_zero_serie($series_len), 'resolvidos' => gestao_zero_serie($series_len)],
];

$res = $DB->query("
    SELECT
        DAY(t.date) AS dia,
        CASE
            WHEN t.priority IN (5, 4) THEN 'alta'
            WHEN t.priority = 3      THEN 'media'
            ELSE 'baixa'
        END AS criticidade,
        COUNT(t.id) AS abertos,
        SUM(CASE WHEN t.status IN (5, 6) THEN 1 ELSE 0 END) AS resolvidos
    FROM glpi_tickets t
    WHERE t.is_deleted = 0
      AND t.entities_id IN ($ent_in)
      AND t.date BETWEEN '$from' AND '$to'
    GROUP BY dia, criticidade
");
if ($res) {
    while ($row = $DB->fetchAssoc($res)) {
        $dia  = (int) $row['dia'];
        $crit = $row['criticidade'];
        if ($dia >= 1 && $dia <= $series_len && isset($vol_series[$crit])) {
            $idx = $dia - 1;
            $vol_series[$crit]['abertos'][$idx]    = (int) $row['abertos'];
            $vol_series[$crit]['resolvidos'][$idx] = (int) $row['resolvidos'];
            $vol_series['total']['abertos'][$idx]    += (int) $row['abertos'];
            $vol_series['total']['resolvidos'][$idx] += (int) $row['resolvidos'];
        }
    }
}

// ---- 3) Resolutividade por criticidade ----
$resolutividade = gestao_rows_by_key("
    SELECT
        CASE
            WHEN t.priority IN (5, 4) THEN 'ALTA'
            WHEN t.priority = 3      THEN 'MEDIA'
            ELSE 'BAIXA'
        END AS criticidade,
        COUNT(t.id) AS total_chamados,
        SUM(CASE WHEN t.status IN (5, 6) THEN 1 ELSE 0 END) AS total_resolvidos,
        ROUND(
            (SUM(CASE WHEN t.status IN (5, 6) THEN 1 ELSE 0 END) / COUNT(t.id)) * 100, 1
        ) AS taxa_resolutividade
    FROM glpi_tickets t
    WHERE t.is_deleted = 0
      AND t.entities_id IN ($ent_in)
      AND t.date BETWEEN '$from' AND '$to'
    GROUP BY criticidade
", 'criticidade');

// ---- 4) Atendidos dentro do SLA ----
$sla = gestao_rows_by_key("
    SELECT
        CASE
            WHEN t.priority IN (5, 4) THEN 'ALTA'
            WHEN t.priority = 3      THEN 'MEDIA'
            ELSE 'BAIXA'
        END AS criticidade,
        COUNT(t.id) AS total_chamados,
        SUM(
            CASE
                WHEN t.priority IN (5, 4) AND TIMEDIFF(l.data_atendimento, t.date) <= '00:15:00' THEN 1
                WHEN t.priority = 3      AND TIMEDIFF(l.data_atendimento, t.date) <= '00:30:00' THEN 1
                WHEN t.priority < 3      AND TIMEDIFF(l.data_atendimento, t.date) <= '01:00:00' THEN 1
                ELSE 0
            END
        ) AS atendidos_no_sla,
        ROUND(
            (SUM(CASE
                WHEN t.priority IN (5, 4) AND TIMEDIFF(l.data_atendimento, t.date) <= '00:15:00' THEN 1
                WHEN t.priority = 3      AND TIMEDIFF(l.data_atendimento, t.date) <= '00:30:00' THEN 1
                WHEN t.priority < 3      AND TIMEDIFF(l.data_atendimento, t.date) <= '01:00:00' THEN 1
                ELSE 0
            END) / COUNT(t.id)) * 100, 1
        ) AS percentual_tto
    FROM glpi_tickets t
    LEFT JOIN (
        SELECT items_id, MIN(date_mod) as data_atendimento
        FROM glpi_logs
        WHERE itemtype = 'Ticket'
          AND id_search_option = 12
          AND old_value = 1
        GROUP BY items_id
    ) l ON t.id = l.items_id
    WHERE t.is_deleted = 0
      AND t.entities_id IN ($ent_in)
      AND t.date BETWEEN '$from' AND '$to'
    GROUP BY criticidade
", 'criticidade');

// ---- 5) Chamados por categoria (todas, da mais para a menos selecionada) ----
$categorias = [];
$res = $DB->query("
    SELECT
        COALESCE(cat.name, 'Sem categoria') AS categoria,
        COUNT(t.id) AS total
    FROM glpi_tickets t
    LEFT JOIN glpi_itilcategories cat ON cat.id = t.itilcategories_id
    WHERE t.is_deleted = 0
      AND t.entities_id IN ($ent_in)
      AND t.date BETWEEN '$from' AND '$to'
    GROUP BY COALESCE(cat.id, 0)
    ORDER BY total DESC, categoria ASC
");
if ($res) {
    while ($row = $DB->fetchAssoc($res)) {
        $categorias[] = [
            'name'  => $row['categoria'],
            'total' => (int) $row['total'],
        ];
    }
}

// ---- 6) Chamados atendidos por tecnico (atribuidos no mes) ----
// Tecnico = usuario vinculado ao chamado como "atribuido" (glpi_tickets_users.type = 2).
$tecnicos = [];
$res = $DB->query("
    SELECT
        u.id,
        TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.realname, ''))) AS nome,
        u.name AS login,
        COUNT(DISTINCT t.id) AS total,
        COUNT(DISTINCT CASE WHEN t.status IN (5, 6) THEN t.id END) AS resolvidos
    FROM glpi_tickets t
    INNER JOIN glpi_tickets_users tu ON tu.tickets_id = t.id AND tu.type = 2
    INNER JOIN glpi_users u ON u.id = tu.users_id
    WHERE t.is_deleted = 0
      AND t.entities_id IN ($ent_in)
      AND t.date BETWEEN '$from' AND '$to'
    GROUP BY u.id, nome, login
    ORDER BY total DESC, nome ASC
");
if ($res) {
    while ($row = $DB->fetchAssoc($res)) {
        $tecnicos[] = [
            'name'       => $row['nome'] !== '' ? $row['nome'] : $row['login'],
            'total'      => (int) $row['total'],
            'resolvidos' => (int) $row['resolvidos'],
        ];
    }
}

echo json_encode([
    'tecnicos'       => $tecnicos,
    'month'          => $month,
    'from'           => $from,
    'to'             => $to,
    'totais'         => $totais,
    'volumetria'     => $volumetria,
    'volumetria_series' => $vol_series,
    'resolutividade' => $resolutividade,
    'sla'            => $sla,
    'categorias'     => $categorias,
    'server_time'    => date('H:i:s'),
], JSON_UNESCAPED_UNICODE);

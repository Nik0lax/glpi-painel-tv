<?php
/**
 * Tela de configuracao do Painel de Chamados.
 * Entidades, status, SLA por prioridade, intervalo e som.
 */

include('../../../inc/includes.php');

Session::checkRight('config', READ);

$valid_subtabs = ['geral', 'chamados', 'gestao'];

// ---- Salvar ----
if (isset($_POST['update_painel'])) {
    Session::checkRight('config', UPDATE);

    $entities = isset($_POST['entities']) && is_array($_POST['entities'])
        ? implode(',', array_map('intval', $_POST['entities']))
        : '';

    $statuses = isset($_POST['statuses']) && is_array($_POST['statuses'])
        ? implode(',', array_map('intval', $_POST['statuses']))
        : '';

    $available_cols = array_keys(PluginPainelConfig::getAvailableColumns());
    $columns = isset($_POST['columns']) && is_array($_POST['columns'])
        ? implode(',', array_values(array_intersect($available_cols, $_POST['columns'])))
        : '';

    $refresh = isset($_POST['refresh']) ? max(10, intval($_POST['refresh'])) : 30;
    $sound   = isset($_POST['sound']) ? 1 : 0;
    $overdue = isset($_POST['max_overdue_minutes']) ? max(30, intval($_POST['max_overdue_minutes'])) : 240;
    $theme   = (($_POST['theme'] ?? 'dark') === 'light') ? 'light' : 'dark';

    PluginPainelConfig::set('entities', $entities);
    PluginPainelConfig::set('statuses', $statuses);
    PluginPainelConfig::set('columns', $columns);
    PluginPainelConfig::set('refresh', (string) $refresh);
    PluginPainelConfig::set('sound', (string) $sound);
    PluginPainelConfig::set('max_overdue_minutes', (string) $overdue);
    PluginPainelConfig::set('theme', $theme);

    // SLA por prioridade
    if (isset($_POST['sla']) && is_array($_POST['sla'])) {
        foreach ($_POST['sla'] as $pid => $min) {
            $pid = (int) $pid;
            $min = max(1, (int) $min);
            PluginPainelConfig::set('sla_' . $pid, (string) $min);
        }
    }

    $post_subtab = in_array($_POST['active_subtab'] ?? '', $valid_subtabs, true) ? $_POST['active_subtab'] : 'geral';

    Session::addMessageAfterRedirect('Configuracao do painel salva com sucesso.', true, INFO);
    Html::redirect($_SERVER['PHP_SELF'] . '?tab=config&subtab=' . $post_subtab);
}

Html::header('Painel TV', $_SERVER['PHP_SELF'], 'tools', 'PluginPainelMenu');

// ---- Carregar config atual ----
$cfg_entities = PluginPainelConfig::get('entities', '');
$cfg_statuses = PluginPainelConfig::get('statuses', '1,2,3,4');
$cfg_refresh  = (int) PluginPainelConfig::get('refresh', 30);
$cfg_sound    = (int) PluginPainelConfig::get('sound', 1);
$cfg_overdue  = PluginPainelConfig::getOverdueLimit();
$cfg_sla      = PluginPainelConfig::getSla();
$cfg_theme    = PluginPainelConfig::get('theme', 'dark') === 'light' ? 'light' : 'dark';
$cfg_columns  = PluginPainelConfig::getColumns();

$sel_entities = array_map('intval', array_filter(explode(',', (string) $cfg_entities), 'strlen'));
$sel_statuses = array_map('intval', array_filter(explode(',', (string) $cfg_statuses), 'strlen'));

$panel_url  = $CFG_GLPI['root_doc'] . '/plugins/painel/front/panel.php';
$gestao_url = $CFG_GLPI['root_doc'] . '/plugins/painel/front/gestao.php';

$active_tab = (($_GET['tab'] ?? '') === 'config') ? 'config' : 'paineis';
$active_subtab = in_array($_GET['subtab'] ?? '', $valid_subtabs, true) ? $_GET['subtab'] : 'geral';
?>
<div style="max-width:1000px; margin:15px auto;">

    <ul class="nav nav-tabs mb-3" data-bs-toggle="tabs">
        <li class="nav-item">
            <a class="nav-link <?php echo $active_tab === 'paineis' ? 'active' : ''; ?>"
               data-bs-toggle="tab" data-bs-target="#tab-paineis" href="#">
                <i class="ti ti-device-tv me-1"></i> Painéis
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $active_tab === 'config' ? 'active' : ''; ?>"
               data-bs-toggle="tab" data-bs-target="#tab-config" href="#">
                <i class="ti ti-settings me-1"></i> Configuração
            </a>
        </li>
    </ul>

    <div class="tab-content">

        <!-- ================= TAB: PAINEIS ================= -->
        <div class="tab-pane <?php echo $active_tab === 'paineis' ? 'show active' : ''; ?>" id="tab-paineis">
            <div class="row row-cards">
                <div class="col-md-5">
                    <div class="card card-sm">
                        <div class="card-body text-center">
                            <div class="mb-2">
                                <i class="ti ti-device-tv" style="font-size:2.75rem; color:#4fc3f7;"></i>
                            </div>
                            <h3 class="card-title mb-1">Painel de Chamados</h3>
                            <p class="text-muted small mb-3" style="width:100%; writing-mode:horizontal-tb; word-break:normal; white-space:normal;">Painel em tempo real de chamados abertos, para exibição em TV/monitor.</p>
                            <a href="<?php echo htmlspecialchars($panel_url); ?>" target="_blank" class="btn btn-primary w-100">
                                <i class="ti ti-external-link"></i> Abrir painel em nova aba
                            </a>
                        </div>
                    </div>
                </div>
                <div class="col-md-5">
                    <div class="card card-sm">
                        <div class="card-body text-center">
                            <div class="mb-2">
                                <i class="ti ti-chart-bar" style="font-size:2.75rem; color:#26c6a2;"></i>
                            </div>
                            <h3 class="card-title mb-1">Painel de Gestão</h3>
                            <p class="text-muted small mb-3" style="width:100%; writing-mode:horizontal-tb; word-break:normal; white-space:normal;">Indicadores mensais de volumetria, resolutividade e SLA de atendimento, para exibição em TV/monitor.</p>
                            <a href="<?php echo htmlspecialchars($gestao_url); ?>" target="_blank" class="btn btn-primary w-100">
                                <i class="ti ti-external-link"></i> Abrir painel em nova aba
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ================= TAB: CONFIGURACAO ================= -->
        <div class="tab-pane <?php echo $active_tab === 'config' ? 'show active' : ''; ?>" id="tab-config">

            <ul class="nav nav-pills mb-3" data-bs-toggle="tabs">
                <li class="nav-item">
                    <a class="nav-link <?php echo $active_subtab === 'geral' ? 'active' : ''; ?>"
                       data-bs-toggle="tab" data-bs-target="#sub-geral" href="#">
                        <i class="ti ti-adjustments me-1"></i> Geral
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $active_subtab === 'chamados' ? 'active' : ''; ?>"
                       data-bs-toggle="tab" data-bs-target="#sub-chamados" href="#">
                        <i class="ti ti-device-tv me-1"></i> Painel de Chamados
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $active_subtab === 'gestao' ? 'active' : ''; ?>"
                       data-bs-toggle="tab" data-bs-target="#sub-gestao" href="#">
                        <i class="ti ti-chart-bar me-1"></i> Painel de Gestão
                    </a>
                </li>
            </ul>

            <form method='post' action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>?tab=config">
            <div class="tab-content">

                <?php // ============ SUB-ABA: GERAL (afeta os dois paineis) ============ ?>
                <div class="tab-pane <?php echo $active_subtab === 'geral' ? 'show active' : ''; ?>" id="sub-geral">
                <div class='card'><div class='card-body'>
                    <p class='text-muted'>Configurações compartilhadas pelos dois painéis (Chamados e Gestão).</p>

                    <?php // ---------- ENTIDADES ---------- ?>
                    <h3>Entidades exibidas</h3>
                    <p class='text-muted'>Marque quais entidades os painéis devem exibir.
                        Se nenhuma for marcada, usa as entidades ativas de quem estiver logado na TV.</p>
                    <div style='columns:2; -webkit-columns:2; margin-bottom:20px;'>
                        <?php foreach ($DB->request(['FROM' => 'glpi_entities', 'ORDER' => 'completename']) as $ent):
                            $id      = (int) $ent['id'];
                            $label   = $ent['completename'] !== '' ? $ent['completename'] : $ent['name'];
                            $checked = in_array($id, $sel_entities, true) ? 'checked' : '';
                        ?>
                            <div style='break-inside:avoid; padding:2px 0;'><label style='cursor:pointer;'>
                                <input type='checkbox' name='entities[]' value='<?php echo $id; ?>' <?php echo $checked; ?>>
                                <?php echo htmlspecialchars($label); ?> <span class='text-muted'>(#<?php echo $id; ?>)</span>
                            </label></div>
                        <?php endforeach; ?>
                    </div>

                    <?php // ---------- TEMA ---------- ?>
                    <h3>Tema dos painéis</h3>
                    <p class='text-muted'>Escolha a paleta de cores usada na tela dos painéis (TV/monitor).</p>
                    <div class='d-flex gap-3 mb-3'>
                        <label style='cursor:pointer; display:flex; align-items:center; gap:6px;'>
                            <input type='radio' name='theme' value='dark' <?php echo $cfg_theme === 'dark' ? 'checked' : ''; ?>>
                            Escuro (padrão)
                        </label>
                        <label style='cursor:pointer; display:flex; align-items:center; gap:6px;'>
                            <input type='radio' name='theme' value='light' <?php echo $cfg_theme === 'light' ? 'checked' : ''; ?>>
                            Claro
                        </label>
                    </div>
                </div></div>
                </div>

                <?php // ============ SUB-ABA: PAINEL DE CHAMADOS ============ ?>
                <div class="tab-pane <?php echo $active_subtab === 'chamados' ? 'show active' : ''; ?>" id="sub-chamados">
                <div class='card'><div class='card-body'>
                    <p class='text-muted'>Configurações específicas da tabela de chamados em tempo real.</p>

                    <?php // ---------- STATUS ---------- ?>
                    <h3>Status exibidos no painel</h3>
                    <p class='text-muted'>Marque quais status devem aparecer na tabela do painel.</p>
                    <div style='columns:2; -webkit-columns:2; margin-bottom:20px;'>
                        <?php foreach (Ticket::getAllStatusArray() as $sid => $slabel):
                            $sid     = (int) $sid;
                            $checked = in_array($sid, $sel_statuses, true) ? 'checked' : '';
                        ?>
                            <div style='break-inside:avoid; padding:2px 0;'><label style='cursor:pointer;'>
                                <input type='checkbox' name='statuses[]' value='<?php echo $sid; ?>' <?php echo $checked; ?>>
                                <?php echo htmlspecialchars($slabel); ?> <span class='text-muted'>(#<?php echo $sid; ?>)</span>
                            </label></div>
                        <?php endforeach; ?>
                    </div>

                    <?php // ---------- COLUNAS ---------- ?>
                    <h3>Colunas exibidas no painel</h3>
                    <p class='text-muted'>Marque quais colunas devem aparecer na tabela do painel.
                        O painel se ajusta automaticamente à quantidade de colunas escolhidas.</p>
                    <div style='columns:2; -webkit-columns:2; margin-bottom:20px;'>
                        <?php foreach (PluginPainelConfig::getAvailableColumns() as $col_key => $col_label):
                            $checked = in_array($col_key, $cfg_columns, true) ? 'checked' : '';
                        ?>
                            <div style='break-inside:avoid; padding:2px 0;'><label style='cursor:pointer;'>
                                <input type='checkbox' name='columns[]' value='<?php echo $col_key; ?>' <?php echo $checked; ?>>
                                <?php echo htmlspecialchars($col_label); ?>
                            </label></div>
                        <?php endforeach; ?>
                    </div>

                    <?php // ---------- SLA ---------- ?>
                    <h3>SLA de primeiro atendimento (minutos)</h3>
                    <p class='text-muted'>Tempo maximo para um tecnico assumir o chamado, por prioridade.
                        O cronometro para quando um tecnico e atribuido. Ao estourar, o painel sinaliza em vermelho.</p>
                    <table style='margin-bottom:20px;'>
                        <?php foreach (PluginPainelConfig::getSlaDefaults() as $pid => $def):
                            $pid   = (int) $pid;
                            $pname = Ticket::getPriorityName($pid);
                            $val   = isset($cfg_sla[$pid]) ? (int) $cfg_sla[$pid] : $def;
                            $color = $_SESSION['glpipriority_' . $pid] ?? '#ccc';
                        ?>
                            <tr>
                                <td style='padding:4px 12px 4px 0;'>
                                    <span style='display:inline-block; width:14px; height:14px; border-radius:3px;
                                        background:<?php echo htmlspecialchars($color); ?>; vertical-align:middle; margin-right:6px;'></span>
                                    <?php echo htmlspecialchars($pname); ?>
                                </td>
                                <td style='padding:4px 0;'>
                                    <input type='number' name='sla[<?php echo $pid; ?>]' min='1' max='1440' value='<?php echo $val; ?>' style='width:90px;'> min
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>

                    <?php // ---------- REFRESH ---------- ?>
                    <h3>Atualizacao automatica</h3>
                    <p><label>Intervalo (segundos, minimo 10):
                        <input type='number' name='refresh' min='10' max='600' value='<?php echo $cfg_refresh; ?>' style='width:100px;'></label></p>

                    <?php // ---------- ATRASADOS ---------- ?>
                    <h3>Exibicao de atrasados</h3>
                    <p><label>Ocultar chamados atrasados sem tecnico por mais de
                        <input type='number' name='max_overdue_minutes' min='30' max='2880' value='<?php echo $cfg_overdue; ?>' style='width:100px;'> minutos</label></p>

                    <?php // ---------- SOM ---------- ?>
                    <h3>Som</h3>
                    <p><label style='cursor:pointer;'>
                        <input type='checkbox' name='sound' value='1' <?php echo $cfg_sound ? 'checked' : ''; ?>>
                        Tocar alerta sonoro quando entrar um novo chamado</label></p>
                </div></div>
                </div>

                <?php // ============ SUB-ABA: PAINEL DE GESTAO ============ ?>
                <div class="tab-pane <?php echo $active_subtab === 'gestao' ? 'show active' : ''; ?>" id="sub-gestao">
                <div class='card'><div class='card-body'>
                    <h3>Painel de Gestão</h3>
                    <p class='text-muted'>Este painel usa apenas as configurações da aba <strong>Geral</strong>
                        (entidades e tema). Ele exibe indicadores mensais de volumetria, resolutividade e SLA,
                        atualizados automaticamente a cada 10 segundos, sem opções adicionais no momento.</p>
                </div></div>
                </div>

            </div>

            <hr>
            <div style='text-align:center;'>
                <button type='submit' name='update_painel' value='1' class='btn btn-primary btn-lg'>
                    <i class='ti ti-device-floppy'></i> Salvar configuração
                </button>
            </div>

            <input type='hidden' name='active_subtab' id='active_subtab' value='<?php echo htmlspecialchars($active_subtab); ?>'>
            <?php echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]); ?>
            </form>
        </div>

    </div>
</div>
<script>
    // Guarda qual sub-aba de Configuracao esta ativa, pra reabrir a mesma
    // apos salvar (o form faz um unico POST com os campos das 3 sub-abas).
    document.querySelectorAll('#tab-config [data-bs-toggle="tab"]').forEach(function (link) {
        link.addEventListener('shown.bs.tab', function (e) {
            var target = e.target.getAttribute('data-bs-target') || '';
            document.getElementById('active_subtab').value = target.replace('#sub-', '');
        });
    });
</script>
<?php
Html::footer();

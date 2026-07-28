<?php
/**
 * Plugin Painel de Chamados - GLPI 10
 * Painel em tempo real de chamados abertos para exibicao em TV/monitor.
 *
 * Reescrito do zero, compativel com GLPI 10, sem dependencias de CDN.
 */

define('PLUGIN_PAINEL_VERSION', '1.3.0');
define('PLUGIN_PAINEL_MIN_GLPI', '10.0.0');

/**
 * Inicializacao do plugin (hooks e menu).
 */
function plugin_init_painel() {
    global $PLUGIN_HOOKS;

    // Plugin em conformidade com CSRF do GLPI
    $PLUGIN_HOOKS['csrf_compliant']['painel'] = true;

    // Link de configuracao na lista de plugins (icone de engrenagem)
    $PLUGIN_HOOKS['config_page']['painel'] = 'front/config.php';

    // Menu (aparece em Ferramentas) apenas para quem esta logado
    if (Session::getLoginUserID()) {
        $PLUGIN_HOOKS['menu_toadd']['painel'] = [
            'tools' => 'PluginPainelMenu',
        ];
    }
}

/**
 * Informacoes de versao do plugin.
 */
function plugin_version_painel() {
    return [
        'name'         => 'Painel TV',
        'version'      => PLUGIN_PAINEL_VERSION,
        'author'       => 'TI - PSRM',
        'license'      => 'GPLv2+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_PAINEL_MIN_GLPI,
            ],
        ],
    ];
}

/**
 * Checagem de pre-requisitos.
 */
function plugin_painel_check_prerequisites() {
    if (version_compare(GLPI_VERSION, PLUGIN_PAINEL_MIN_GLPI, '<')) {
        echo "Este plugin requer GLPI >= " . PLUGIN_PAINEL_MIN_GLPI;
        return false;
    }
    return true;
}

/**
 * Checagem de configuracao.
 */
function plugin_painel_check_config($verbose = false) {
    return true;
}

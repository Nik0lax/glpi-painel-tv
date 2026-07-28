<?php
/**
 * Entrada de menu do plugin Painel (aparece em Ferramentas).
 */

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

class PluginPainelMenu extends CommonGLPI {

    static $rightname = 'config';

    static function getMenuName() {
        return 'Painel TV';
    }

    static function getMenuContent() {
        $menu = [];
        $menu['title'] = self::getMenuName();
        $menu['page']  = '/plugins/painel/front/config.php';
        $menu['icon']  = 'ti ti-device-tv';

        // Links do submenu
        $menu['links']['config'] = '/plugins/painel/front/config.php';
        $menu['links']['<i class="ti ti-device-desktop-analytics"></i>'] =
            '/plugins/painel/front/panel.php';
        $menu['links']['<i class="ti ti-chart-bar"></i>'] =
            '/plugins/painel/front/gestao.php';

        return $menu;
    }

    static function getIcon() {
        return 'ti ti-device-tv';
    }
}

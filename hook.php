<?php
/**
 * Instalacao e desinstalacao do plugin Painel.
 */

/**
 * Cria a tabela de configuracao e insere valores padrao.
 */
function plugin_painel_install() {
    global $DB;

    $table = 'glpi_plugin_painel_configs';

    if (!$DB->tableExists($table)) {
        $query = "CREATE TABLE `$table` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `config_key` VARCHAR(100) NOT NULL,
            `config_value` TEXT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `config_key` (`config_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $DB->doQuery($query);

        // Valores padrao:
        // entities vazio  = usa as entidades ativas do usuario logado
        // statuses 1,2,3,4 = Novo, Em atendimento (atribuido), Em atendimento (planejado), Pendente
        // refresh 30      = atualiza a cada 30 segundos
        // sound 1         = som ligado ao entrar chamado novo
        $defaults = [
            'entities' => '',
            'statuses' => '1,2,3,4',
            'refresh'  => '30',
            'sound'    => '1',
            'theme'    => 'dark',
            'columns'  => '',
            'max_overdue_minutes' => '240',
            // SLA de primeiro atendimento (minutos) por prioridade
            'sla_1'    => '60',   // Muito baixa
            'sla_2'    => '60',   // Baixa
            'sla_3'    => '30',   // Media
            'sla_4'    => '15',   // Alta
            'sla_5'    => '15',   // Muito alta
            'sla_6'    => '15',   // Maior
        ];

        foreach ($defaults as $k => $v) {
            $DB->insert($table, [
                'config_key'   => $k,
                'config_value' => $v,
            ]);
        }
    }

    return true;
}

/**
 * Remove a tabela de configuracao.
 */
function plugin_painel_uninstall() {
    global $DB;

    $table = 'glpi_plugin_painel_configs';

    if ($DB->tableExists($table)) {
        $DB->doQuery("DROP TABLE `$table`");
    }

    return true;
}

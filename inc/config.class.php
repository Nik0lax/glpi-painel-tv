<?php
/**
 * Helper de configuracao do Painel.
 * Armazena pares chave/valor na tabela glpi_plugin_painel_configs.
 */

if (!defined('GLPI_ROOT')) {
    die("Sorry. You can't access this file directly");
}

class PluginPainelConfig extends CommonGLPI {

    static $rightname = 'config';

    const TABLE = 'glpi_plugin_painel_configs';

    // SLA de primeiro atendimento padrao (minutos) por nivel de prioridade GLPI.
    // 1=Muito baixa 2=Baixa 3=Media 4=Alta 5=Muito alta 6=Maior
    static function getSlaDefaults() {
        return [1 => 60, 2 => 60, 3 => 30, 4 => 15, 5 => 15, 6 => 15];
    }

    /**
     * Retorna todas as configuracoes como array associativo chave => valor.
     */
    static function getAll() {
        global $DB;

        $out = [];
        if (!$DB->tableExists(self::TABLE)) {
            return $out;
        }

        foreach ($DB->request(['FROM' => self::TABLE]) as $row) {
            $out[$row['config_key']] = $row['config_value'];
        }
        return $out;
    }

    /**
     * Retorna o valor de uma chave (ou o default).
     */
    static function get($key, $default = null) {
        $all = self::getAll();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * Grava (insere ou atualiza) o valor de uma chave.
     */
    static function set($key, $value) {
        global $DB;

        $exists = $DB->request([
            'FROM'  => self::TABLE,
            'WHERE' => ['config_key' => $key],
        ]);

        if (count($exists)) {
            $DB->update(self::TABLE,
                ['config_value' => $value],
                ['config_key'   => $key]
            );
        } else {
            $DB->insert(self::TABLE, [
                'config_key'   => $key,
                'config_value' => $value,
            ]);
        }
    }

    /**
     * Lista de entidades configuradas (array de ints).
     * Se vazio, usa as entidades ativas do usuario logado.
     */
    static function getEntities() {
        $raw = trim((string) self::get('entities', ''));

        if ($raw === '') {
            $active = $_SESSION['glpiactiveentities'] ?? [];
            return array_map('intval', (array) $active);
        }

        $ids = array_filter(array_map('intval', explode(',', $raw)), function ($v) {
            return $v >= 0;
        });
        return array_values($ids);
    }

    /**
     * Lista de status configurados (array de ints).
     * Se vazio, retorna o padrao (1,2,3,4).
     */
    static function getStatuses() {
        $raw = trim((string) self::get('statuses', '1,2,3,4'));

        if ($raw === '') {
            return [1, 2, 3, 4];
        }

        $ids = array_filter(array_map('intval', explode(',', $raw)), function ($v) {
            return $v > 0;
        });
        return $ids ? array_values($ids) : [1, 2, 3, 4];
    }

    /**
     * SLA de primeiro atendimento por prioridade: [pid => minutos].
     * Usa defaults no codigo, entao funciona mesmo sem reinstalar o plugin.
     */
    static function getSla() {
        $defaults = self::getSlaDefaults();
        $out = [];
        foreach ($defaults as $pid => $def) {
            $v = self::get('sla_' . $pid, null);
            $out[$pid] = ($v === null || $v === '') ? $def : max(1, (int) $v);
        }
        return $out;
    }

    /**
     * Limite maximo de atraso exibido para tickets sem tecnico.
     * Tickets com atraso superior a esse valor sao ocultados do painel.
     */
    static function getOverdueLimit() {
        return max(30, (int) self::get('max_overdue_minutes', 240));
    }

    /**
     * Colunas disponiveis para exibicao no painel: chave => rotulo.
     * A ordem do array define a ordem de exibicao das colunas.
     */
    static function getAvailableColumns() {
        return [
            'id'       => 'ID',
            'status'   => 'Status',
            'title'    => 'Título',
            'category' => 'Categoria',
            'tech'     => 'Técnico',
            'req'      => 'Requerente',
            'loc'      => 'Localização',
            'prio'     => 'Prioridade',
        ];
    }

    /**
     * Colunas habilitadas no painel (array de chaves, na ordem de exibicao).
     * Se nenhuma configuracao existir (ou nenhuma coluna valida foi salva),
     * exibe todas as colunas disponiveis.
     */
    static function getColumns() {
        $available = array_keys(self::getAvailableColumns());
        $raw = trim((string) self::get('columns', ''));

        if ($raw === '') {
            return $available;
        }

        $selected = array_filter(explode(',', $raw), 'strlen');
        $cols = array_values(array_intersect($available, $selected));

        return $cols ? $cols : $available;
    }
}

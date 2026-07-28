# Painel TV - Plugin GLPI 10

Dois paineis em tela cheia para exibicao em TV/monitor na sala de TI, compativeis
com GLPI 10 e sem dependencias de CDN (HTML + CSS + JavaScript puro).

## Painel de Chamados
<img width="1912" height="859" alt="Group 3" src="https://github.com/user-attachments/assets/61039bd7-7d48-4a70-adbd-ee67adb605fb" />

- Chamados abertos em tempo real, paginado (5 por vez, com rotacao automatica entre paginas).
- Contador de chamados abertos + chamados de hoje (com seta hoje vs. ontem)
- Relogio em tempo real
- Tabela de chamados: ID, status, titulo, tecnico(s), requerente(s), localizacao, prazo (barra de SLA) e prioridade
- Alerta sonoro ao entrar chamado novo (som gerado via navegador, sem arquivo externo)
- Atualizacao suave a cada X segundos (a pagina nao recarrega)
- Abrir: `/plugins/painel/front/panel.php`

## Painel de Gestão
<img width="1917" height="866" alt="Group 4" src="https://github.com/user-attachments/assets/09dc75a3-4ac1-4e5e-950a-583a5566932e" />

- Indicadores mensais de volumetria, resolutividade e SLA de atendimento, com navegacao por mes.
- KPIs do periodo: chamados por criticidade, total, resolvidos, media diaria e variacao vs. mes anterior
- Volumetria: abertos vs. resolvidos por criticidade
- Taxa de resolutividade e chamados atendidos dentro do SLA, por criticidade (gauges)
- Cores de prioridade sincronizadas com as configuradas no GLPI (mesma fonte do Painel de Chamados)
- Auto-refresh a cada 10s, mas só enquanto o mes exibido for o mes atual (meses passados nao mudam mais)
- Abrir: `/plugins/painel/front/gestao.php`

## Configuracao (comum aos dois paineis)
<img width="1623" height="462" alt="Group 1" src="https://github.com/user-attachments/assets/5a410d06-951d-498e-bc2d-d3b1cae8114e" />
- Escolha de entidades e status exibidos
- SLA de primeiro atendimento por prioridade, tema (claro/escuro), som e intervalo de atualizacao

## Instalacao
1. Copie a pasta `painel` para `/var/www/html/glpi/plugins/`
2. Ajuste o dono dos arquivos:
   sudo chown -R www-data:www-data /var/www/html/glpi/plugins/painel
3. No GLPI: Configurar > Plugins > instalar e ativar "Painel TV"
4. Clique na engrenagem (config) ou acesse Ferramentas > Painel TV
5. Marque as entidades e status desejados, salve
6. Abra o painel desejado (veja os links acima)

## Requisitos
- GLPI >= 10.0
- Usuario logado (a TV mantem a sessao aberta)

## Estrutura
- setup.php              registro, versao, hooks
- hook.php               instalacao/desinstalacao (tabela de config)
- inc/config.class.php   leitura/gravacao das configuracoes
- inc/menu.class.php     entrada de menu
- front/config.php       tela de configuracao (paineis + config)
- front/panel.php        Painel de Chamados (tela cheia)
- front/gestao.php       Painel de Gestão (tela cheia)
- ajax/data.php          endpoint JSON do Painel de Chamados
- ajax/gestao_data.php   endpoint JSON do Painel de Gestão

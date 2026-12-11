# Painel TV - Plugin GLPI 10

Dois paineis em tela cheia para exibicao em TV/monitor na sala de TI, compativeis
com GLPI 10 e sem dependencias de CDN (HTML + CSS + JavaScript puro).

## Design

Os dois paineis seguem o mesmo sistema visual, pensado para TV: one-page, sem scroll,
legivel a distancia e sem cara de template.

- **Paleta 60/30/10**: 60% base (fundo grafite), 30% superficies, linhas e texto de apoio,
  10% um unico acento (verde-limao no tema escuro, azul no claro). Laranja fica reservado
  para alertas. As cores de prioridade do GLPI aparecem so como marcadores pequenos.
- **Tipografia**: numeros em fonte condensada (Bahnschrift / DIN / Roboto Condensed),
  texto em Segoe UI / system-ui. Nada carregado de CDN.
- **Leis de UX aplicadas**: Von Restorff (um unico destaque por tela), Hick e Miller
  (poucos blocos, listas de no maximo 7 itens), posicao serial e pico-final (o mais
  importante no inicio e no fim da leitura), Doherty (barras de ciclo de atualizacao e
  transicoes curtas), Zeigarnik (pendentes com barra incompleta), Tesler (metas e
  calculos de SLA feitos pelo sistema), Fitts e Jakob (botoes grandes, navegacao por setas),
  proximidade e estetica-usabilidade.
- **Animacoes** (inspiradas em React Bits / 21st.dev, reescritas em JS puro): contadores
  animados, entrada escalonada dos blocos e linha do grafico que se desenha. Respeita
  `prefers-reduced-motion`.
- Tema claro e escuro, escolhido na configuracao.

## Painel de Chamados
<!-- TODO: substituir pelo print do novo design -->

- Topo com relogio (com segundos), data e status "Ao vivo" / "Sem conexao"; barra fina mostra o tempo ate a proxima atualizacao
- Contadores: **Abertos agora** (destaque), abertos hoje (vs. ontem), pendentes, atendimento planejado e abertos no mes
- Fila de chamados paginada (5 por vez, rotacao automatica a cada 8s), com indicador de pagina e barra de rotacao
- Colunas configuraveis: ID, status, titulo, categoria, tecnico(s), requerente(s), localizacao e prioridade
- Faixa lateral na cor da prioridade do GLPI; localizacao, tecnico e requerente aparecem por extenso (quebram linha, sem abreviar)
- SLA de primeiro atendimento por chamado: barra + tempo restante, atraso (`+9min`) ou tempo de atendimento (`em 12min`); linha amarela perto do prazo e laranja quando expirado
- Alerta sonoro e por voz ao entrar chamado novo (gerado no navegador, sem arquivo externo)
- Estado vazio "Fila zerada" quando nao ha chamados
- Abrir: `/plugins/painel/front/panel.php`

## Painel de Gestão
<!-- TODO: substituir pelo print do novo design -->

- Indicadores mensais com navegacao por mes (botoes ou setas do teclado; `Home` volta ao mes atual)
- **Total do mes** em destaque, variacao vs. mes anterior, media diaria e divisao Alta / Media / Baixa
- Resolvidos, eficiencia e pendentes do mes
- **SLA geral** de primeiro atendimento (fica laranja abaixo de 80%)
- Grafico de ritmo diario: abertos x resolvidos no mes
- Matriz por criticidade: taxa de resolucao e SLA de 1o atendimento, com a meta de cada uma (15 min / 30 min / 1 h)
- Ranking de tecnicos: chamados atribuidos e resolvidos no mes (ate 7, demais agrupados)
- Auto-refresh a cada 10s, so enquanto o mes exibido for o mes atual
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

<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';

check_login();

$user_area = $_SESSION['user_area_name'];
$is_gerencia = ($user_area === 'Gerência');

$stmt_areas = $pdo->query("SELECT nome_area FROM areas WHERE nome_area LIKE 'Executiva de %'");
$todas_as_executivas = $stmt_areas->fetchAll(PDO::FETCH_COLUMN);

$stats_gerencia = [];
foreach ($todas_as_executivas as $executiva) {
    $stats_gerencia[$executiva] = ['total' => 0, 'atrasadas' => 0, 'concluidas_prazo' => 0, 'concluidas_fora' => 0, 'no_prazo' => 0, 'aguardando_aprovacao' => 0];
}

$stats_executiva = [];
foreach ($todas_as_executivas as $executiva) {
    $stats_executiva[$executiva]['Recebidas'] = ['total' => 0, 'atrasadas' => 0, 'concluidas_prazo' => 0, 'concluidas_fora' => 0, 'no_prazo' => 0, 'aguardando_aprovacao' => 0];
    $stats_executiva[$executiva]['Enviadas'] = ['total' => 0, 'atrasadas' => 0, 'concluidas_prazo' => 0, 'concluidas_fora' => 0, 'no_prazo' => 0, 'aguardando_aprovacao' => 0];
}

$sql = "SELECT d.status, d.data_entrega, d.data_conclusao, a_destino.nome_area AS nome_area_destino, a_origem.nome_area AS nome_area_origem
        FROM demandas d
        JOIN areas a_destino ON d.id_area_destino = a_destino.id
        JOIN usuarios u_origem ON d.id_usuario_solicitante = u_origem.id
        JOIN areas a_origem ON u_origem.id_area = a_origem.id";

$stmt_demandas = $pdo->query($sql);
$todas_demandas = $stmt_demandas->fetchAll(PDO::FETCH_ASSOC);

$data_atual_str = (new DateTime())->format('Y-m-d');
$stmt_anos = $pdo->query("SELECT DISTINCT strftime('%Y', data_entrega) as ano FROM demandas ORDER BY ano DESC");
$anos_disponiveis = $stmt_anos->fetchAll(PDO::FETCH_COLUMN);
if (empty($anos_disponiveis)) { $anos_disponiveis[] = date('Y'); }
$ano_selecionado = $_GET['ano'] ?? date('Y');

$stats_mensais = [];
foreach ($todas_as_executivas as $executiva) {
    $stats_mensais[$executiva] = array_fill(1, 12, ['previstas' => 0, 'realizadas' => 0]);
}

foreach ($todas_demandas as $demanda) {
    $nome_area_destino = $demanda['nome_area_destino'];
    $nome_area_origem = $demanda['nome_area_origem'];
    
    $status_key = '';
    $status_db = trim($demanda['status']);

    if (strcasecmp($status_db, 'Concluída') == 0) {
        $data_conclusao_valida = !empty($demanda['data_conclusao']) ? $demanda['data_conclusao'] : $data_atual_str;
        $status_key = $data_conclusao_valida <= $demanda['data_entrega'] ? 'concluidas_prazo' : 'concluidas_fora';
    } elseif (strcasecmp($status_db, 'Aguardando Aprovação') == 0) {
        $status_key = 'aguardando_aprovacao';
    } elseif ($demanda['data_entrega'] < $data_atual_str) {
        $status_key = 'atrasadas';
    } else {
        $status_key = 'no_prazo';
    }

    // Contabiliza para a visão da Gerência
    $area_a_contabilizar_gerencia = null;
    if (in_array($nome_area_destino, $todas_as_executivas)) {
        $area_a_contabilizar_gerencia = $nome_area_destino;
    } elseif (in_array($nome_area_origem, $todas_as_executivas) && !in_array($nome_area_destino, $todas_as_executivas)) {
        $area_a_contabilizar_gerencia = $nome_area_origem;
    }
    if ($area_a_contabilizar_gerencia && $status_key) {
        $stats_gerencia[$area_a_contabilizar_gerencia]['total']++;
        $stats_gerencia[$area_a_contabilizar_gerencia][$status_key]++;
    }

    // --- LÓGICA DE CONTAGEM UNIFICADA E CORRIGIDA ---
    if ($status_key) {
        // Contabiliza as demandas ENVIADAS por cada executiva
        if (in_array($nome_area_origem, $todas_as_executivas)) {
            $stats_executiva[$nome_area_origem]['Enviadas']['total']++;
            $stats_executiva[$nome_area_origem]['Enviadas'][$status_key]++;
        }

        // Contabiliza as demandas RECEBIDAS por cada executiva
        if (in_array($nome_area_destino, $todas_as_executivas)) {
            $stats_executiva[$nome_area_destino]['Recebidas']['total']++;
            $stats_executiva[$nome_area_destino]['Recebidas'][$status_key]++;
        }
    }

    // Contabiliza para os gráficos mensais
    if ($area_a_contabilizar_gerencia) {
        $data_demanda = new DateTime($demanda['data_entrega']);
        if ($data_demanda->format('Y') == $ano_selecionado) {
            $mes_demanda = (int)$data_demanda->format('n');
            $stats_mensais[$area_a_contabilizar_gerencia][$mes_demanda]['previstas']++;
            if (strcasecmp($status_db, 'Concluída') == 0) {
                $stats_mensais[$area_a_contabilizar_gerencia][$mes_demanda]['realizadas']++;
            }
        }
    }
}

$stats_para_exibir = $is_gerencia ? $stats_gerencia : $stats_executiva[$user_area];
$executivas_para_graficos = $is_gerencia ? $todas_as_executivas : [$user_area];

$chart_labels = [];
$chart_data_atrasadas = [];
$chart_data_concluidas_prazo = [];
$chart_data_concluidas_fora = [];
$chart_data_no_prazo = [];
$chart_data_aguardando = [];
$dados_pie_charts = [];
$dados_graficos_mensais = [];
$meses_nomes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

foreach ($executivas_para_graficos as $executiva) {
    if (!isset($stats_gerencia[$executiva])) continue;
    
    $dados_grafico = $is_gerencia ? $stats_gerencia[$executiva] : $stats_executiva[$executiva]['Recebidas'];
    
    $nome_curto = str_replace('Executiva de ', '', $executiva);
    $chart_labels[] = $nome_curto;
    
    $chart_data_atrasadas[] = $dados_grafico['atrasadas'];
    $chart_data_concluidas_prazo[] = $dados_grafico['concluidas_prazo'];
    $chart_data_concluidas_fora[] = $dados_grafico['concluidas_fora'];
    $chart_data_no_prazo[] = $dados_grafico['no_prazo'];
    $chart_data_aguardando[] = $dados_grafico['aguardando_aprovacao'];

    $id_pie_canvas = 'pie' . preg_replace('/\s+/', '', $nome_curto);
    $total_concluidas = $stats_gerencia[$executiva]['concluidas_prazo'] + $stats_gerencia[$executiva]['concluidas_fora'];
    $pendentes = $stats_gerencia[$executiva]['total'] - $total_concluidas;
    $dados_pie_charts[$id_pie_canvas] = ['nome' => $nome_curto, 'data' => [$total_concluidas, $pendentes]];

    $id_canvas = 'chart' . preg_replace('/\s+/', '', $nome_curto);
    $dados_graficos_mensais[$id_canvas] = [
        'nome' => $nome_curto,
        'previstas' => array_values(array_map(function($m) { return $m['previstas']; }, $stats_mensais[$executiva])),
        'realizadas' => array_values(array_map(function($m) { return $m['realizadas']; }, $stats_mensais[$executiva]))
    ];
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Análise de Gráficos</title>
    <link rel="stylesheet" href="css/graficos.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://unpkg.com/feather-icons"></script>
</head>
<body>
<?php require 'includes/header.php'; ?>
    <main class="container">
        <section class="card">
            <div class="card-header"><i data-feather="check-square"></i><h2>Balanço de Status</h2></div>
            <div class="card-body">
                <div class="table-wrapper">
                    <table class="stats-table">
                        <thead>
                            <tr>
                                <th class="<?php echo $is_gerencia ? 'col-executiva' : 'col-tipo-header'; ?>"><?php echo $is_gerencia ? 'Executiva' : 'Tipo'; ?></th>
                                <th class="col-total">Total</th>
                                <th class="status-atrasada">Atrasadas</th>
                                <th class="status-concluida-prazo">Concluídas (Prazo)</th>
                                <th class="status-concluida-fora">Concluídas (Fora)</th>
                                <th class="status-no-prazo">No Prazo</th>
                                <th class="status-aguardando">Aguardando Aprovação</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($is_gerencia): ?>
                                <?php foreach ($stats_para_exibir as $executiva => $dados): ?>
                                <tr>
                                    <td class="col-executiva"><?php echo htmlspecialchars($executiva); ?></td>
                                    <td><?php echo $dados['total']; ?></td>
                                    <td class="status-atrasada clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Atrasada')"><?php echo $dados['atrasadas']; ?></td>
                                    <td class="status-concluida-prazo clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Concluída Dentro do Prazo')"><?php echo $dados['concluidas_prazo']; ?></td>
                                    <td class="status-concluida-fora clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Concluída Fora do Prazo')"><?php echo $dados['concluidas_fora']; ?></td>
                                    <td class="status-no-prazo clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Em andamento')"><?php echo $dados['no_prazo']; ?></td>
                                    <td class="status-aguardando clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Aguardando Aprovação')"><?php echo $dados['aguardando_aprovacao']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php else: ?>
                                    <?php // Linha para as demandas RECEBIDAS ?>
                                    <tr class="recebidas-row">
                                        <td class="col-tipo-cell">Recebidas</td>
                                        <td class="col-total"><?php echo $stats_para_exibir['Recebidas']['total']; ?></td>
                                        <td class="status-atrasada clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Atrasada')"><?php echo $stats_para_exibir['Recebidas']['atrasadas']; ?></td>
                                        <td class="status-concluida-prazo clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Concluída Dentro do Prazo')"><?php echo $stats_para_exibir['Recebidas']['concluidas_prazo']; ?></td>
                                        <td class="status-concluida-fora clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Concluída Fora do Prazo')"><?php echo $stats_para_exibir['Recebidas']['concluidas_fora']; ?></td>
                                        <td class="status-no-prazo clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Em andamento')"><?php echo $stats_para_exibir['Recebidas']['no_prazo']; ?></td>
                                        <td class="status-aguardando clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Aguardando Aprovação')"><?php echo $stats_para_exibir['Recebidas']['aguardando_aprovacao']; ?></td>
                                    </tr>
                                    <?php // Linha para as demandas ENVIADAS ?>
                                    <tr class="enviadas-row">
                                        <td class="col-tipo-cell">Enviadas</td>
                                        <td class="col-total"><?php echo $stats_para_exibir['Enviadas']['total']; ?></td>
                                        <td class="status-atrasada clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Atrasada', true)"><?php echo $stats_para_exibir['Enviadas']['atrasadas']; ?></td>
                                        <td class="status-concluida-prazo clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Concluída Dentro do Prazo', true)"><?php echo $stats_para_exibir['Enviadas']['concluidas_prazo']; ?></td>
                                        <td class="status-concluida-fora clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Concluída Fora do Prazo', true)"><?php echo $stats_para_exibir['Enviadas']['concluidas_fora']; ?></td>
                                        <td class="status-no-prazo clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Em andamento', true)"><?php echo $stats_para_exibir['Enviadas']['no_prazo']; ?></td>
                                        <td class="status-aguardando clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($user_area); ?>', 'Aguardando Aprovação', true)"><?php echo $stats_para_exibir['Enviadas']['aguardando_aprovacao']; ?></td>
                                    </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="chart-container"><canvas id="balancoStatusChart"></canvas></div>
            </div>
        </section>
        
        <section class="card">
            <div class="card-header"><i data-feather="pie-chart"></i><h2>Balanço Entregas - Realizadas x Pendentes</h2></div>
             <div class="card-body">
                <div class="monthly-charts-grid">
                    <?php foreach($dados_pie_charts as $id => $dados): ?>
                    <div class="chart-wrapper">
                        <h3><?php echo htmlspecialchars($dados['nome']); ?></h3>
                        <div class="chart-container"><canvas id="<?php echo $id; ?>"></canvas></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><i data-feather="calendar"></i><h2>Balanço Mensal - Ano: <?php echo htmlspecialchars($ano_selecionado); ?></h2></div>
            <div class="card-body">
                <form method="GET" class="filter-form">
                    <label for="ano-select">Selecionar Ano:</label>
                    <select name="ano" id="ano-select" onchange="this.form.submit()">
                        <?php foreach ($anos_disponiveis as $ano): ?>
                            <option value="<?php echo $ano; ?>" <?php if ($ano == $ano_selecionado) echo 'selected'; ?>><?php echo $ano; ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <div class="monthly-charts-grid">
                    <?php foreach($dados_graficos_mensais as $id => $dados): ?>
                    <div class="chart-wrapper">
                        <h3><?php echo htmlspecialchars($dados['nome']); ?></h3>
                        <div class="chart-container"><canvas id="<?php echo $id; ?>"></canvas></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

    </main>
    
    <div id="parchment-modal" class="modal-pergaminho">
        <div class="pergaminho-content">
            <div class="pergaminho-header">
                <h2 id="parchment-title">Detalhes</h2>
                <button class="close-btn" onclick="closeModal('parchment-modal')">&times;</button>
            </div>
            <div class="pergaminho-body">
                <table class="drilldown-table">
                    <thead>
                        <tr>
                            <th>Tema</th>
                            <th>Entrega</th>
                            <th>Data de Entrega</th>
                            <th>Área de Destino</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="drilldown-table-body"></tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        feather.replace();

        function closeModal(modalId) { document.getElementById(modalId).style.display = 'none'; }

        function openParchmentModal(executiva, status) {
            const modal = document.getElementById('parchment-modal');
            const title = document.getElementById('parchment-title');
            const tbody = document.getElementById('drilldown-table-body');
            let statusText = status.replace(/_/g, ' ');
            if (status === 'Em andamento') { statusText = 'No Prazo'; }
            title.textContent = `Demandas: ${executiva} (${statusText})`;
            tbody.innerHTML = '<tr><td colspan="5">Carregando...</td></tr>';
            modal.style.display = 'flex';
            fetch(`demandas.php?action=get_filtered_demands_html&executiva=${encodeURIComponent(executiva)}&status=${encodeURIComponent(status)}`)
                .then(response => response.text())
                .then(html => { tbody.innerHTML = html; })
                .catch(error => { tbody.innerHTML = '<tr><td colspan="5">Erro ao carregar dados.</td></tr>'; });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const chartOptions = { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, plugins: { legend: { position: 'top' } } };

            const ctxStatus = document.getElementById('balancoStatusChart').getContext('2d');
            new Chart(ctxStatus, {
                type: 'bar', data: { labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [
                        { label: 'Atrasadas', data: <?php echo json_encode($chart_data_atrasadas); ?>, backgroundColor: '#d9534f' },
                        { label: 'Concluídas (Prazo)', data: <?php echo json_encode($chart_data_concluidas_prazo); ?>, backgroundColor: '#28a745' },
                        { label: 'Concluídas (Fora)', data: <?php echo json_encode($chart_data_concluidas_fora); ?>, backgroundColor: '#1e7e34' },
                        { label: 'No Prazo', data: <?php echo json_encode($chart_data_no_prazo); ?>, backgroundColor: '#1A4075' },
                        { label: 'Aguardando Aprovação', data: <?php echo json_encode($chart_data_aguardando); ?>, backgroundColor: '#f0ad4e' }
                    ]
                },
                options: { ...chartOptions, plugins: { ...chartOptions.plugins, title: { display: true, text: 'Distribuição de Status das Demandas' } } }
            });
            
            const pieChartData = <?php echo json_encode($dados_pie_charts); ?>;
            for (const canvasId in pieChartData) {
                const data = pieChartData[canvasId];
                const ctx = document.getElementById(canvasId).getContext('2d');
                new Chart(ctx, {
                    type: 'pie',
                    data: {
                        labels: ['Realizadas', 'Pendentes'],
                        datasets: [{ data: data.data, backgroundColor: ['#5cb85c', '#d9534f'], borderColor: '#ffffff', borderWidth: 2 }]
                    },
                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'top' } } }
                });
            }

            const monthlyChartData = <?php echo json_encode($dados_graficos_mensais); ?>;
            const monthLabels = <?php echo json_encode($meses_nomes); ?>;
            for (const canvasId in monthlyChartData) {
                const data = monthlyChartData[canvasId];
                const ctx = document.getElementById(canvasId).getContext('2d');
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: monthLabels,
                        datasets: [
                            { label: 'Previstas', data: data.previstas, backgroundColor: '#1A4075' },
                            { label: 'Realizadas', data: data.realizadas, backgroundColor: '#FF7043' }
                        ]
                    },
                    options: chartOptions
                });
            }
        });
    </script>
</body>
</html>


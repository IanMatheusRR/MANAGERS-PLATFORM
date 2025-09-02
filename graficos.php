<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';

check_login();

// Proteção extra: Apenas gerentes podem ver esta página.
if ($_SESSION['user_area_name'] !== 'Gerência') {
    die("Acesso negado. Você não pertence a esta área.");
}

// Inicializa o array de estatísticas para todas as executivas
$stats = [];
$stmt_areas = $pdo->query("SELECT nome_area FROM areas WHERE nome_area LIKE 'Executiva de %'");
$executivas = $stmt_areas->fetchAll(PDO::FETCH_COLUMN);

foreach ($executivas as $executiva) {
    $stats[$executiva] = [
        'total' => 0,
        'atrasadas' => 0,
        'concluidas' => 0,
        'no_prazo' => 0,
    ];
}

// Busca todas as demandas, juntando com a área de destino E a área de origem
$stmt_demandas = $pdo->query(
    "SELECT 
        d.status, 
        d.data_entrega, 
        a_destino.nome_area AS nome_area_destino,
        a_origem.nome_area AS nome_area_origem
     FROM demandas d
     JOIN areas a_destino ON d.id_area_destino = a_destino.id
     JOIN usuarios u_origem ON d.id_usuario_solicitante = u_origem.id
     JOIN areas a_origem ON u_origem.id_area = a_origem.id"
);
$todas_demandas = $stmt_demandas->fetchAll(PDO::FETCH_ASSOC);

$data_atual_str = (new DateTime())->format('Y-m-d');

// --- Lógica para Gráficos Mensais ---
$stmt_anos = $pdo->query("SELECT DISTINCT strftime('%Y', data_entrega) as ano FROM demandas ORDER BY ano DESC");
$anos_disponiveis = $stmt_anos->fetchAll(PDO::FETCH_COLUMN);
if (empty($anos_disponiveis)) { $anos_disponiveis[] = date('Y'); }
$ano_selecionado = $_GET['ano'] ?? date('Y');

$stats_mensais = [];
foreach ($executivas as $executiva) {
    $stats_mensais[$executiva] = array_fill(1, 12, ['previstas' => 0, 'realizadas' => 0]);
}
// ------------------------------------

foreach ($todas_demandas as $demanda) {
    $nome_area_destino = $demanda['nome_area_destino'];
    $nome_area_origem = $demanda['nome_area_origem'];
    
    $area_a_contabilizar = null;
    if (in_array($nome_area_destino, $executivas)) {
        $area_a_contabilizar = $nome_area_destino;
    } elseif (in_array($nome_area_origem, $executivas)) {
        $area_a_contabilizar = $nome_area_origem;
    }

    if ($area_a_contabilizar) {
        $status_calculado = '';
        if ($demanda['status'] === 'Concluída') {
            $status_calculado = 'concluidas';
        } elseif ($demanda['data_entrega'] < $data_atual_str) {
            $status_calculado = 'atrasadas';
        } else {
            $status_calculado = 'no_prazo';
        }
        
        $stats[$area_a_contabilizar]['total']++;
        $stats[$area_a_contabilizar][$status_calculado]++;

        $data_demanda = new DateTime($demanda['data_entrega']);
        $ano_demanda = $data_demanda->format('Y');
        $mes_demanda = (int)$data_demanda->format('n');

        if ($ano_demanda == $ano_selecionado) {
            $stats_mensais[$area_a_contabilizar][$mes_demanda]['previstas']++;
            if ($demanda['status'] === 'Concluída') {
                $stats_mensais[$area_a_contabilizar][$mes_demanda]['realizadas']++;
            }
        }
    }
}

// Prepara dados para JS
$chart_labels = [];
$chart_data_atrasadas = [];
$chart_data_concluidas = [];
$chart_data_no_prazo = [];
$chart_data_previstas = [];
$chart_data_realizadas = [];
$dados_graficos_mensais = [];
$meses_nomes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];

foreach ($stats as $executiva => $dados) {
    $nome_curto = str_replace('Executiva de ', '', $executiva);
    $chart_labels[] = $nome_curto;
    
    $chart_data_atrasadas[] = $dados['atrasadas'];
    $chart_data_concluidas[] = $dados['concluidas'];
    $chart_data_no_prazo[] = $dados['no_prazo'];
    $chart_data_previstas[] = $dados['total'];
    $chart_data_realizadas[] = $dados['concluidas'];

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
    <title>Análise de Gráficos - Plataforma de Demandas</title>
    <link rel="stylesheet" href="css/graficos.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://unpkg.com/feather-icons"></script>
</head>
<body>
    <?php require 'includes/header.php'; ?>

    <main class="container">
        <section class="card">
            <div class="card-header">
                <i data-feather="check-square"></i>
                <h2>Balanço de Status por Executiva</h2>
            </div>
            <div class="card-body">
                <div class="table-wrapper">
                    <table class="stats-table">
                        <thead>
                            <tr>
                                <th class="col-executiva">Executiva</th>
                                <th class="col-total">Total de Entregas</th>
                                <th class="status-atrasada">Atrasadas</th>
                                <th class="status-concluida">Concluídas</th>
                                <th class="status-no-prazo">No Prazo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats as $executiva => $dados): ?>
                            <tr>
                                <td class="col-executiva"><?php echo htmlspecialchars($executiva); ?></td>
                                <td class="col-total"><?php echo $dados['total']; ?></td>
                                <td class="status-atrasada clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Atrasada')"><?php echo $dados['atrasadas']; ?></td>
                                <td class="status-concluida clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Concluída')"><?php echo $dados['concluidas']; ?></td>
                                <td class="status-no-prazo clickable" onclick="openParchmentModal('<?php echo htmlspecialchars($executiva); ?>', 'Em andamento')"><?php echo $dados['no_prazo']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="chart-container">
                    <canvas id="balancoStatusChart"></canvas>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <i data-feather="bar-chart-2"></i>
                <h2>Balanço Entregas - Previstas x Realizadas</h2>
            </div>
             <div class="card-body">
                <div class="table-wrapper">
                     <table class="stats-table">
                        <thead>
                            <tr>
                                <th class="col-executiva">Executiva</th>
                                <th class="col-total">Previstas</th>
                                <th class="status-concluida">Realizadas</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats as $executiva => $dados): ?>
                            <tr>
                                <td class="col-executiva"><?php echo htmlspecialchars($executiva); ?></td>
                                <td class="col-total"><?php echo $dados['total']; ?></td>
                                <td class="status-concluida"><?php echo $dados['concluidas']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="chart-container">
                    <canvas id="previstasRealizadasChart"></canvas>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <i data-feather="calendar"></i>
                <h2>Balanço Mensal por Executiva - Ano: <?php echo htmlspecialchars($ano_selecionado); ?></h2>
            </div>
            <div class="card-body">
                <form method="GET" class="filter-form">
                    <label for="ano-select">Selecionar Ano:</label>
                    <select name="ano" id="ano-select" onchange="this.form.submit()">
                        <?php foreach ($anos_disponiveis as $ano): ?>
                            <option value="<?php echo $ano; ?>" <?php if ($ano == $ano_selecionado) echo 'selected'; ?>>
                                <?php echo $ano; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <div class="monthly-charts-grid">
                    <?php foreach($dados_graficos_mensais as $id => $dados): ?>
                    <div class="chart-wrapper">
                        <h3><?php echo htmlspecialchars($dados['nome']); ?></h3>
                        <div class="chart-container">
                            <canvas id="<?php echo $id; ?>"></canvas>
                        </div>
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
                <table id="drilldown-table" class="drilldown-table">
                    <thead>
                        <tr>
                            <th>Tema</th>
                            <th>Texto Breve</th>
                            <th>Data de Entrega</th>
                            <th>Área de Destino</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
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
            const tbody = document.querySelector('#drilldown-table tbody');

            let statusText = status === 'Em andamento' ? 'No Prazo' : status;
            title.textContent = `Demandas: ${executiva} (${statusText})`;
            tbody.innerHTML = '<tr><td colspan="5">Carregando...</td></tr>';
            modal.style.display = 'flex';

            fetch(`demandas.php?action=get_filtered_demands_html&executiva=${encodeURIComponent(executiva)}&status=${encodeURIComponent(status)}`)
                .then(response => response.text())
                .then(html => {
                    tbody.innerHTML = html;
                })
                .catch(error => {
                    tbody.innerHTML = '<tr><td colspan="5">Erro ao carregar os dados.</td></tr>';
                    console.error('Error fetching drilldown data:', error);
                });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const chartOptions = {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } },
                plugins: { legend: { position: 'top' } }
            };

            const ctxStatus = document.getElementById('balancoStatusChart').getContext('2d');
            new Chart(ctxStatus, {
                type: 'bar', data: { labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [
                    { label: 'Atrasadas', data: <?php echo json_encode($chart_data_atrasadas); ?>, backgroundColor: '#d9534f' },
                    { label: 'Concluídas', data: <?php echo json_encode($chart_data_concluidas); ?>, backgroundColor: '#5cb85c' },
                    { label: 'No Prazo', data: <?php echo json_encode($chart_data_no_prazo); ?>, backgroundColor: '#183C6F' }
                    ]
                },
                options: { ...chartOptions, plugins: { ...chartOptions.plugins, title: { display: true, text: 'Distribuição de Status das Demandas por Executiva' } } }
            });

            const ctxPrevistas = document.getElementById('previstasRealizadasChart').getContext('2d');
            new Chart(ctxPrevistas, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [
                        { label: 'Previstas', data: <?php echo json_encode($chart_data_previstas); ?>, backgroundColor: '#183C6F' },
                        { label: 'Realizadas', data: <?php echo json_encode($chart_data_realizadas); ?>, backgroundColor: '#FF7043' }
                    ]
                },
                options: { ...chartOptions, plugins: { ...chartOptions.plugins, title: { display: true, text: 'Demandas Previstas vs. Demandas Realizadas' } } }
            });

            // Gráficos Mensais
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
                            { label: 'Previstas', data: data.previstas, backgroundColor: '#183C6F' },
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


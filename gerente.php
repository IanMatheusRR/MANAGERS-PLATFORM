<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';

check_login();

// --- VARIÁVEIS DA PÁGINA ---
$area_nome_pagina = 'Gerência';
$arquivo_css = 'css/gerente.css';
// -------------------------

// Proteção da página
if ($_SESSION['user_area_name'] !== $area_nome_pagina) {
    die("Acesso negado. Você não pertence a esta área.");
}

$success_message = $_SESSION['success_message'] ?? null;
$error_message = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Busca todas as áreas para os filtros
$stmt_areas_all = $pdo->query("SELECT id, nome_area FROM areas ORDER BY nome_area");
$todas_as_areas = $stmt_areas_all->fetchAll(PDO::FETCH_ASSOC);

// Busca a lista de executivas para a lógica de filtro
$stmt_executivas = $pdo->query("SELECT nome_area FROM areas WHERE nome_area LIKE 'Executiva de %'");
$nomes_executivas = $stmt_executivas->fetchAll(PDO::FETCH_COLUMN);


// Busca TODAS as demandas de TODAS as áreas
$stmt_demandas = $pdo->prepare(
    "SELECT d.*, a_destino.nome_area AS nome_area_destino, a_origem.nome_area AS nome_area_origem
     FROM demandas d
     JOIN areas a_destino ON d.id_area_destino = a_destino.id
     JOIN usuarios u_origem ON d.id_usuario_solicitante = u_origem.id
     JOIN areas a_origem ON u_origem.id_area = a_origem.id
     ORDER BY d.data_entrega ASC"
);
$stmt_demandas->execute();
$todas_as_demandas = $stmt_demandas->fetchAll(PDO::FETCH_ASSOC);

// Filtra para remover as demandas internas
$demandas_para_exibir = array_filter($todas_demandas, function($demanda) use ($nomes_executivas) {
    $is_internal = in_array($demanda['nome_area_origem'], $nomes_executivas) && !in_array($demanda['nome_area_destino'], $nomes_executivas);
    return !$is_internal;
});


$data_atual_str = (new DateTime())->format('Y-m-d');

foreach ($demandas_para_exibir as &$demanda) {
    if ($demanda['status'] === 'Concluída') {
        if (!empty($demanda['data_conclusao'])) {
            $demanda['status_calculado'] = (new DateTime($demanda['data_conclusao']) <= new DateTime($demanda['data_entrega'] . ' 23:59:59')) ? 'Concluída Dentro do Prazo' : 'Concluída Fora do Prazo';
        } else {
             $demanda['status_calculado'] = 'Concluída Dentro do Prazo';
        }
    } elseif ($demanda['status'] === 'Aguardando Aprovação') {
        $demanda['status_calculado'] = 'Aguardando Aprovação';
    } elseif ($demanda['data_entrega'] < $data_atual_str) {
        $demanda['status_calculado'] = 'Atrasada';
    } else {
        $demanda['status_calculado'] = 'Em andamento';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($area_nome_pagina); ?> - Visão Geral</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="<?php echo $arquivo_css; ?>">
    <script src="https://unpkg.com/feather-icons"></script>
</head>
<body>

    <?php require 'includes/header.php'; ?>

    <main class="container">
        <section class="card">
             <div class="card-header">
                <i data-feather="trello"></i>
                <h2>Visão Geral de Todas as Demandas</h2>
            </div>
            <div class="card-body">
                <div class="filters">
                    <input type="text" id="search-input" placeholder="Pesquisar por tema...">
                    <input type="date" id="date-start-filter" title="Data de início">
                    <input type="date" id="date-end-filter" title="Data de fim">
                    <select id="area-origem-filter">
                        <option value="">Toda Origem</option>
                         <?php foreach($todas_as_areas as $area): ?>
                            <option value="<?php echo htmlspecialchars($area['nome_area']); ?>"><?php echo htmlspecialchars($area['nome_area']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="area-destino-filter">
                        <option value="">Toda Área Destino</option>
                         <?php foreach($todas_as_areas as $area): ?>
                            <option value="<?php echo htmlspecialchars($area['nome_area']); ?>"><?php echo htmlspecialchars($area['nome_area']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="status-filter">
                        <option value="">Todos os Status</option>
                        <option value="Em andamento">Em andamento</option>
                        <option value="Atrasada">Atrasada</option>
                        <option value="Aguardando Aprovação">Aguardando Aprovação</option>
                        <option value="Concluída Dentro do Prazo">Concluída (Prazo)</option>
                        <option value="Concluída Fora do Prazo">Concluída (Fora)</option>
                    </select>
                </div>
                <div class="table-wrapper">
                    <table id="demandas-table">
                        <thead>
                            <tr>
                                <th>Tema</th>
                                <th>Entrega</th>
                                <th>Área de Origem</th>
                                <th>Área de Destino</th>
                                <th>Data de Entrega</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($demandas_para_exibir)): ?>
                                <tr>
                                    <td colspan="7">Nenhuma demanda encontrada.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($demandas_para_exibir as $demanda): ?>
                                    <?php
                                        $status_class_map = ['Em andamento' => 'em-andamento', 'Atrasada' => 'atrasada', 'Concluída Dentro do Prazo' => 'concluida-dentro-do-prazo', 'Concluída Fora do Prazo' => 'concluida-fora-do-prazo', 'Aguardando Aprovação' => 'aguardando-aprovacao'];
                                        $status_class = $status_class_map[$demanda['status_calculado']] ?? '';
                                    ?>
                                    <tr data-tema="<?php echo htmlspecialchars($demanda['tema']); ?>" 
                                        data-status="<?php echo htmlspecialchars($demanda['status_calculado']); ?>"
                                        data-data="<?php echo htmlspecialchars($demanda['data_entrega']); ?>"
                                        data-area-origem="<?php echo htmlspecialchars($demanda['nome_area_origem']); ?>"
                                        data-area-destino="<?php echo htmlspecialchars($demanda['nome_area_destino']); ?>">
                                        <td><?php echo htmlspecialchars($demanda['tema']); ?></td>
                                        <td><?php echo htmlspecialchars($demanda['texto_breve'] ?: '-'); ?></td>
                                        <td><?php echo htmlspecialchars($demanda['nome_area_origem']); ?></td>
                                        <td><?php echo htmlspecialchars($demanda['nome_area_destino']); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($demanda['data_entrega'])); ?></td>
                                        <td><span class="status <?php echo $status_class; ?>"><?php echo htmlspecialchars($demanda['status_calculado']); ?></span></td>
                                        <td class="actions">
                                            <button class="action-btn" onclick='openDetailsModal(<?php echo json_encode($demanda['batch_id']); ?>)' title="Ver Detalhes"><i data-feather="eye"></i></button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
    
    <div id="details-modal" class="modal"><div class="modal-content"><div class="modal-header"><h2>Detalhes da Demanda</h2><button class="close-btn" onclick="closeModal('details-modal')">&times;</button></div><div id="details-modal-body" class="modal-body"></div></div></div>
    <div id="toast-container"></div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            feather.replace();

            const searchInput = document.getElementById('search-input');
            const statusFilter = document.getElementById('status-filter');
            const dateStartFilter = document.getElementById('date-start-filter');
            const dateEndFilter = document.getElementById('date-end-filter');
            const areaOrigemFilter = document.getElementById('area-origem-filter');
            const areaDestinoFilter = document.getElementById('area-destino-filter');
            const tableRows = document.querySelectorAll('#demandas-table tbody tr');

            function filterTable() {
                const searchTerm = searchInput.value.toLowerCase();
                const statusTerm = statusFilter.value;
                const dateStartTerm = dateStartFilter.value;
                const dateEndTerm = dateEndFilter.value;
                const areaOrigemTerm = areaOrigemFilter.value;
                const areaDestinoTerm = areaDestinoFilter.value;

                tableRows.forEach(row => {
                    if (row.querySelector('td').colSpan === 7) return;

                    const tema = row.dataset.tema.toLowerCase();
                    const status = row.dataset.status;
                    const data = row.dataset.data;
                    const areaOrigem = row.dataset.areaOrigem;
                    const areaDestino = row.dataset.areaDestino;

                    const matchesSearch = tema.includes(searchTerm);
                    const matchesStatus = statusTerm === '' || status === statusTerm;
                    const matchesAreaOrigem = areaOrigemTerm === '' || areaOrigem === areaOrigemTerm;
                    const matchesAreaDestino = areaDestinoTerm === '' || areaDestino === areaDestinoTerm;
                    
                    let matchesDate = true;
                    if (dateStartTerm && dateEndTerm) {
                        matchesDate = data >= dateStartTerm && data <= dateEndTerm;
                    } else if (dateStartTerm) {
                        matchesDate = data >= dateStartTerm;
                    } else if (dateEndTerm) {
                        matchesDate = data <= dateEndTerm;
                    }
                    
                    row.style.display = (matchesSearch && matchesStatus && matchesDate && matchesAreaOrigem && matchesAreaDestino) ? '' : 'none';
                });
            }
            [searchInput, statusFilter, dateStartFilter, dateEndFilter, areaOrigemFilter, areaDestinoFilter].forEach(el => {
                el.addEventListener('input', filterTable);
                el.addEventListener('change', filterTable);
            });
        });

        function closeModal(modalId) { document.getElementById(modalId).style.display = 'none'; }
        
        function openDetailsModal(batchId) {
             fetch(`demandas.php?action=get_details&batch_id=${encodeURIComponent(batchId)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const demanda = data.details;
                        const body = document.getElementById('details-modal-body');
                        let historicoHtml = '';
                        if(data.history && data.history.length > 0) {
                            const statusMap = {'Em andamento': 'em-andamento', 'Atrasada': 'atrasada', 'Concluída Dentro do Prazo': 'concluida-dentro-do-prazo', 'Concluída Fora do Prazo': 'concluida-fora-do-prazo', 'Aguardando Aprovação': 'aguardando-aprovacao'};
                             data.history.forEach(item => {
                                const dataObj = new Date(item.data_entrega + 'T12:00:00');
                                const statusClass = statusMap[item.status_calculado] || '';
                                historicoHtml += `<li><span>${dataObj.toLocaleDateString('pt-BR')}</span><span class="status ${statusClass}">${item.status_calculado}</span></li>`;
                            });
                        }
                        body.innerHTML = `<div class="detail-grid"><div class="detail-item"><strong>Tema:</strong><span>${demanda.tema}</span></div><div class="detail-item"><strong>Área de Origem:</strong><span>${demanda.nome_area_origem}</span></div><div class="detail-item"><strong>Frequência:</strong><span>${demanda.frequencia}</span></div><div class="detail-item"><strong>Área de Destino:</strong><span>${demanda.nome_area_destino}</span></div><div class="detail-item span-2"><strong>Entrega:</strong><span>${demanda.texto_breve || 'N/A'}</span></div><div class="detail-item span-2"><strong>Observação:</strong><span>${demanda.observacao || 'N/A'}</span></div></div><div class="detail-history"><h3>Histórico de Entregas</h3><ul>${historicoHtml}</ul></div>`;
                        document.getElementById('details-modal').style.display = 'flex';
                    } else { showToast(data.message || 'Erro ao buscar detalhes.', 'error'); }
                });
        }
        
        function showToast(message, type = 'success') {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.textContent = message;
            container.appendChild(toast);
            setTimeout(() => toast.classList.add('show'), 100);
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => container.removeChild(toast), 500);
            }, 10000);
        }
    </script>
</body>
</html>


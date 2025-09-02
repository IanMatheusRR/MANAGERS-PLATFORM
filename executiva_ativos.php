<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';

check_login();

// Helper function to adjust date to the next weekday
function ajustarParaProximoDiaUtil(DateTime $data) {
    $dia_semana = (int) $data->format('w');
    if ($dia_semana === 0) { // Sunday
        $data->modify('next monday');
    } elseif ($dia_semana === 6) { // Saturday
        $data->modify('next monday');
    }
    return $data;
}

// --- VARIÁVEIS DA PÁGINA ---
$area_nome_pagina = 'Executiva de Ativos Imobilizados';
$arquivo_css = 'css/executiva_ativos.css';
$arquivo_php = 'executiva_ativos.php';
// -------------------------

// Proteção da página
if ($_SESSION['user_area_name'] !== $area_nome_pagina) {
    die("Acesso negado. Você não pertence a esta área.");
}

$success_message = $_SESSION['success_message'] ?? null;
$error_message = $_SESSION['error_message'] ?? null;
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Busca todas as áreas para os dropdowns
$stmt_areas_all = $pdo->query("SELECT id, nome_area FROM areas ORDER BY nome_area");
$todas_as_areas = $stmt_areas_all->fetchAll(PDO::FETCH_ASSOC);

$areas_destino_form = array_filter($todas_as_areas, function($area) {
    return $area['id'] != $_SESSION['user_area_id'];
});

// Pega a lista de nomes das executivas principais para a lógica de "demanda própria"
$stmt_executivas = $pdo->query("SELECT nome_area FROM areas WHERE nome_area LIKE 'Executiva de %'");
$nomes_executivas = $stmt_executivas->fetchAll(PDO::FETCH_COLUMN);


// Lógica para cadastrar nova(s) demanda(s)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cadastrar_demanda'])) {
    try {
        $pdo->beginTransaction();
        
        $batch_id = uniqid('dem_', true);
        $tema = $_POST['tema'];
        $texto_breve = $_POST['texto_breve'];
        $frequencia = $_POST['frequencia'];
        $observacao = $_POST['observacao'];
        $id_usuario_solicitante = $_SESSION['user_id'];
        
        $area_destino_customizada = $_POST['area_destino_customizada'] ?? '';
        $id_area_destino = $_POST['id_area_destino'];

        if ($id_area_destino === 'outro' && !empty($area_destino_customizada)) {
            $stmt_check = $pdo->prepare("SELECT id FROM areas WHERE nome_area = ?");
            $stmt_check->execute([$area_destino_customizada]);
            $area_existente = $stmt_check->fetch();

            if ($area_existente) {
                $id_area_destino = $area_existente['id'];
            } else {
                $stmt_insert = $pdo->prepare("INSERT INTO areas (nome_area) VALUES (?)");
                $stmt_insert->execute([$area_destino_customizada]);
                $id_area_destino = $pdo->lastInsertId();
            }
        }
        
        $datas_entrega = [];
        if (isset($_POST['inserir_datas_manualmente'])) {
            $datas_entrega = $_POST['datas_manuais'] ?? [];
        } else {
            $data_inicio_str = $_POST['data_entrega'];
            if (!empty($data_inicio_str)) {
                $data_inicio = new DateTime($data_inicio_str);
                
                $data_inicio = ajustarParaProximoDiaUtil($data_inicio);
                $datas_entrega[] = $data_inicio->format('Y-m-d');
                
                $intervalo = '';
                $repeticoes = 0;

                switch ($frequencia) {
                    case 'Mensal': $intervalo = 'P1M'; $repeticoes = 11; break;
                    case 'Bimestral': $intervalo = 'P2M'; $repeticoes = 5; break;
                    case 'Trimestral': $intervalo = 'P3M'; $repeticoes = 3; break;
                    case 'Anual': $intervalo = 'P1Y'; $repeticoes = 4; break;
                }

                if ($intervalo && $repeticoes > 0) {
                    for ($i = 0; $i < $repeticoes; $i++) {
                        $data_inicio->add(new DateInterval($intervalo));
                        $data_inicio = ajustarParaProximoDiaUtil($data_inicio);
                        $datas_entrega[] = $data_inicio->format('Y-m-d');
                    }
                }
            }
        }

        if (empty($datas_entrega) || empty($datas_entrega[0])) {
            throw new Exception("Pelo menos uma data de entrega deve ser fornecida.");
        }

        foreach ($datas_entrega as $data) {
            if (!empty($data)) {
                $date_obj = new DateTime($data);
                $day_of_week = $date_obj->format('w');
                if ($day_of_week == 0 || $day_of_week == 6) {
                    throw new Exception("A data " . $date_obj->format('d/m/Y') . " não é um dia útil.");
                }
            }
        }

        $stmt_insert = $pdo->prepare(
            "INSERT INTO demandas (batch_id, tema, texto_breve, data_entrega, id_area_destino, frequencia, observacao, id_usuario_solicitante, status) 
             VALUES (:batch_id, :tema, :texto_breve, :data_entrega, :id_area_destino, :frequencia, :observacao, :id_usuario_solicitante, 'Em andamento')"
        );

        foreach ($datas_entrega as $data) {
            if (!empty($data)) {
                 $stmt_insert->execute([
                    ':batch_id' => $batch_id,
                    ':tema' => $tema,
                    ':texto_breve' => $texto_breve,
                    ':data_entrega' => $data,
                    ':id_area_destino' => $id_area_destino,
                    ':frequencia' => $frequencia,
                    ':observacao' => $observacao,
                    ':id_usuario_solicitante' => $id_usuario_solicitante
                ]);
            }
        }
        
        $pdo->commit();
        $_SESSION['success_message'] = "Demanda(s) cadastrada(s) com sucesso!";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Erro ao cadastrar demanda: " . $e->getMessage();
    }
    
    $pdo = null;
    header("Location: " . $arquivo_php);
    exit();
}

$stmt_demandas = $pdo->prepare(
    "SELECT d.*, a_destino.nome_area AS nome_area_destino
     FROM demandas d
     JOIN areas a_destino ON d.id_area_destino = a_destino.id
     WHERE (d.id_usuario_solicitante = :user_id OR d.id_area_destino = :area_id)
     ORDER BY d.batch_id, d.data_entrega"
);
$stmt_demandas->execute([':user_id' => $_SESSION['user_id'], ':area_id' => $_SESSION['user_area_id']]);
$todas_demandas = $stmt_demandas->fetchAll(PDO::FETCH_ASSOC);

$demandas_agrupadas = [];
$data_atual = new DateTime();
$data_atual_str = $data_atual->format('Y-m-d');

foreach ($todas_demandas as $demanda) {
    $batch_id = $demanda['batch_id'];
    
    if ($demanda['status'] === 'Concluída') {
        $status = 'Concluída';
    } elseif ($demanda['data_entrega'] < $data_atual_str) {
        $status = 'Atrasada';
    } else {
        $status = 'Em andamento';
    }
    $demanda['status_calculado'] = $status;
    
    if (!isset($demandas_agrupadas[$batch_id])) {
        $demandas_agrupadas[$batch_id] = [];
    }
    $demandas_agrupadas[$batch_id][] = $demanda;
}

$demandas_para_exibir = [];
foreach ($demandas_agrupadas as $batch_id => $entregas) {
    $entregas_nao_concluidas = array_filter($entregas, function($e) {
        return $e['status'] !== 'Concluída';
    });

    if (empty($entregas_nao_concluidas)) {
        $ultima_entrega = end($entregas);
        $ultima_entrega['status_calculado'] = 'Concluída';
        $demandas_para_exibir[] = $ultima_entrega;
    } else {
        $proxima_entrega = null;
        foreach ($entregas_nao_concluidas as $entrega) {
            if (!$proxima_entrega || 
                ($proxima_entrega['status_calculado'] !== 'Atrasada' && $entrega['status_calculado'] === 'Atrasada') ||
                ($proxima_entrega['status_calculado'] !== 'Atrasada' && $entrega['status_calculado'] === 'Em andamento' && new DateTime($entrega['data_entrega']) < new DateTime($proxima_entrega['data_entrega']))
            ) {
                $proxima_entrega = $entrega;
            }
        }
        $demandas_para_exibir[] = $proxima_entrega;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($area_nome_pagina); ?> - Plataforma de Demandas</title>
    <link rel="stylesheet" href="<?php echo $arquivo_css; ?>"> <!-- Link para o CSS Específico -->
    <script src="https://unpkg.com/feather-icons"></script>
</head>
<body>

    <?php require 'includes/header.php'; ?>

    <main class="container">
        <section class="card">
            <div class="card-header">
                <i data-feather="plus-circle"></i>
                <h2>Cadastrar Nova Demanda</h2>
            </div>
            <div class="card-body">
                <form id="form-demanda" action="<?php echo $arquivo_php; ?>" method="POST">
                    <input type="hidden" name="cadastrar_demanda" value="1">
                    <div class="form-grid">
                        <div class="form-group span-2">
                            <label for="tema">Tema:</label>
                            <input type="text" id="tema" name="tema" required>
                        </div>
                        <div class="form-group">
                            <label for="id_area_destino">Área Destinada:</label>
                            <select id="id_area_destino" name="id_area_destino" required>
                                <option value="" disabled selected>Selecione uma área...</option>
                                <?php foreach($areas_destino_form as $area): ?>
                                    <option value="<?php echo $area['id']; ?>"><?php echo htmlspecialchars($area['nome_area']); ?></option>
                                <?php endforeach; ?>
                                <option value="outro">Outro...</option>
                            </select>
                        </div>
                         <div class="form-group">
                            <label for="frequencia">Frequência:</label>
                            <select id="frequencia" name="frequencia" required>
                                <option value="Única">Única</option>
                                <option value="Mensal">Mensal</option>
                                <option value="Bimestral">Bimestral</option>
                                <option value="Trimestral">Trimestral</option>
                                <option value="Anual">Anual</option>
                            </select>
                        </div>
                        <div class="form-group span-2">
                            <label for="texto_breve">Texto Breve:</label>
                            <input type="text" id="texto_breve" name="texto_breve">
                        </div>
                        <div class="form-group span-2">
                            <label for="observacao">Observação:</label>
                            <textarea id="observacao" name="observacao" rows="3"></textarea>
                        </div>
                        <div class="form-group">
                            <label for="data_entrega">Data de Entrega (ou Início):</label>
                            <input type="date" id="data_entrega" name="data_entrega" required>
                        </div>
                    </div>

                    <div id="container-opcoes-data" style="display: none;">
                        <div class="form-group-checkbox">
                             <input type="checkbox" id="inserir_datas_manualmente" name="inserir_datas_manualmente">
                             <label for="inserir_datas_manualmente">Inserir datas manualmente</label>
                        </div>
                        <div id="container-datas-manuais" class="datas-manuais-container" style="display: none;"></div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="submit" class="button-primary">Cadastrar</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="card">
             <div class="card-header">
                <i data-feather="list"></i>
                <h2>Demandas</h2>
            </div>
            <div class="card-body">
                <div class="filters">
                    <input type="text" id="search-input" placeholder="Pesquisar por tema...">
                    <input type="date" id="date-filter">
                    <select id="origem-filter">
                        <option value="">Toda Origem</option>
                        <option value="recebida">Recebidas</option>
                        <option value="enviada">Enviadas</option>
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
                        <option value="Concluída">Concluída</option>
                    </select>
                </div>
                <div class="table-wrapper">
                    <table id="demandas-table">
                        <thead>
                            <tr>
                                <th class="col-tipo">Origem</th>
                                <th>Tema</th>
                                <th>Próxima Entrega</th>
                                <th>Área Destino</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($demandas_para_exibir)): ?>
                                <tr>
                                    <td colspan="6">Nenhuma demanda encontrada.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($demandas_para_exibir as $demanda): ?>
                                    <?php
                                        // LOGICA DE ORIGEM ATUALIZADA
                                        $is_recebida = false;
                                        if ($demanda['id_area_destino'] == $_SESSION['user_area_id']) {
                                            $is_recebida = true;
                                        } elseif ($demanda['id_usuario_solicitante'] == $_SESSION['user_id'] && !in_array($demanda['nome_area_destino'], $nomes_executivas)) {
                                            $is_recebida = true;
                                        }

                                        $tipo_classe = $is_recebida ? 'recebida' : 'enviada';
                                        $tipo_demanda = $is_recebida ? 'Recebida' : 'Enviada';
                                        $icone_tipo = $is_recebida ? 'arrow-down-circle' : 'arrow-up-circle';
                                        
                                        $status_class_map = ['Em andamento' => 'em-andamento', 'Atrasada' => 'atrasada', 'Concluída' => 'concluida'];
                                        $status_class = $status_class_map[$demanda['status_calculado']] ?? '';
                                    ?>
                                    <tr data-tema="<?php echo htmlspecialchars($demanda['tema']); ?>" 
                                        data-status="<?php echo htmlspecialchars($demanda['status_calculado']); ?>"
                                        data-data="<?php echo htmlspecialchars($demanda['data_entrega']); ?>"
                                        data-origem="<?php echo $tipo_classe; ?>"
                                        data-area-destino="<?php echo htmlspecialchars($demanda['nome_area_destino']); ?>">
                                        <td>
                                            <span class="tipo-demanda <?php echo $tipo_classe; ?>">
                                                <i data-feather="<?php echo $icone_tipo; ?>"></i>
                                                <?php echo $tipo_demanda; ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($demanda['tema']); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($demanda['data_entrega'])); ?></td>
                                        <td><?php echo htmlspecialchars($demanda['nome_area_destino']); ?></td>
                                        <td><span class="status <?php echo $status_class; ?>"><?php echo htmlspecialchars($demanda['status_calculado']); ?></span></td>
                                        <td class="actions">
                                            <button class="action-btn" onclick="openDetailsModal('<?php echo htmlspecialchars($demanda['batch_id'], ENT_QUOTES); ?>')" title="Ver Detalhes"><i data-feather="eye"></i></button>
                                            <button class="action-btn" onclick="openEditModal(<?php echo $demanda['id']; ?>)" title="Editar"><i data-feather="edit-2"></i></button>
                                            <?php if ($demanda['status_calculado'] !== 'Concluída'): ?>
                                            <button class="action-btn" onclick="openConfirmationModal('Concluir', <?php echo $demanda['id']; ?>, '<?php echo htmlspecialchars($demanda['tema'], ENT_QUOTES); ?>')" title="Marcar como Concluída"><i data-feather="check-circle"></i></button>
                                            <?php endif; ?>
                                            <button class="action-btn" onclick="openConfirmationModal('Excluir', '<?php echo htmlspecialchars($demanda['batch_id'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($demanda['tema'], ENT_QUOTES); ?>')" title="Excluir"><i data-feather="trash-2"></i></button>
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
    <div id="edit-modal" class="modal"><div class="modal-content"><div class="modal-header"><h2>Editar Demanda</h2><button class="close-btn" onclick="closeModal('edit-modal')">&times;</button></div><div id="edit-modal-body" class="modal-body"></div></div></div>
    <div id="confirmation-modal" class="modal"><div class="modal-content small"><div class="modal-header"><h2 id="confirmation-title"></h2><button class="close-btn" onclick="closeModal('confirmation-modal')">&times;</button></div><div class="modal-body"><p id="confirmation-text"></p><div class="form-actions"><button id="confirm-btn" class="button-danger">Confirmar</button><button class="button-secondary" onclick="closeModal('confirmation-modal')">Cancelar</button></div></div></div></div>
    <div id="toast-container"></div>
    
    <script>
        function isWeekend(dateString) {
            const date = new Date(dateString + 'T12:00:00');
            const day = date.getDay();
            return day === 6 || day === 0;
        }

        document.addEventListener('DOMContentLoaded', function() {
            feather.replace();
            const successToast = <?php echo json_encode($success_message); ?>;
            const errorToast = <?php echo json_encode($error_message); ?>;
            if (successToast) showToast(successToast, 'success');
            if (errorToast) showToast(errorToast, 'error');

            const areaDestinoSelect = document.getElementById('id_area_destino');
            const formGroupArea = areaDestinoSelect.parentNode;

            areaDestinoSelect.addEventListener('change', function() {
                if (this.value === 'outro') {
                    this.style.display = 'none';
                    const oldContainer = formGroupArea.querySelector('.area-customizada-container');
                    if(oldContainer) oldContainer.remove();

                    const container = document.createElement('div');
                    container.className = 'area-customizada-container';
                    const input = document.createElement('input');
                    input.type = 'text';
                    input.name = 'area_destino_customizada';
                    input.placeholder = 'Digite o nome da nova área';
                    input.required = true;
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = 'Alterar';
                    button.className = 'alterar-area-btn';
                    
                    button.onclick = function() {
                        formGroupArea.removeChild(container);
                        areaDestinoSelect.style.display = 'block';
                        areaDestinoSelect.value = '';
                    };

                    container.appendChild(input);
                    container.appendChild(button);
                    formGroupArea.appendChild(container);
                    input.focus();
                }
            });

            const frequenciaSelect = document.getElementById('frequencia');
            const dataContainer = document.getElementById('container-opcoes-data');
            const datasManuaisContainer = document.getElementById('container-datas-manuais');
            const chkInserirManualmente = document.getElementById('inserir_datas_manualmente');
            const dataEntregaInput = document.getElementById('data_entrega');

            dataEntregaInput.addEventListener('change', function() {
                if (this.value && isWeekend(this.value)) {
                    showToast('Por favor, selecione um dia útil. Sábados e Domingos não são permitidos.', 'error');
                    this.value = '';
                }
            });

            datasManuaisContainer.addEventListener('change', function(event) {
                if (event.target && event.target.type === 'date') {
                    const dateInput = event.target;
                    if (dateInput.value && isWeekend(dateInput.value)) {
                        showToast('Por favor, selecione um dia útil. Sábados e Domingos não são permitidos.', 'error');
                        dateInput.value = '';
                    }
                }
            });

            frequenciaSelect.addEventListener('change', function() {
                const isRepetivel = ['Mensal', 'Bimestral', 'Trimestral', 'Anual'].includes(this.value);
                dataContainer.style.display = isRepetivel ? 'block' : 'none';
                if (!isRepetivel) {
                    chkInserirManualmente.checked = false;
                    chkInserirManualmente.dispatchEvent(new Event('change'));
                }
            });
            chkInserirManualmente.addEventListener('change', function() {
                datasManuaisContainer.innerHTML = '';
                if (this.checked) {
                    dataEntregaInput.disabled = true;
                    dataEntregaInput.value = '';
                    datasManuaisContainer.style.display = 'flex';
                    const repeticoes = { 'Mensal': 12, 'Bimestral': 6, 'Trimestral': 4, 'Anual': 5 };
                    const numCampos = repeticoes[frequenciaSelect.value] || 0;
                    for (let i = 1; i <= numCampos; i++) {
                        const div = document.createElement('div');
                        div.className = 'data-manual-item';
                        div.innerHTML = `<label>${i}ª Data:</label><input type="date" name="datas_manuais[]" required>`;
                        datasManuaisContainer.appendChild(div);
                    }
                } else {
                    dataEntregaInput.disabled = false;
                    datasManuaisContainer.style.display = 'none';
                }
            });

            // Filtros
            const searchInput = document.getElementById('search-input');
            const statusFilter = document.getElementById('status-filter');
            const dateFilter = document.getElementById('date-filter');
            const origemFilter = document.getElementById('origem-filter');
            const areaDestinoFilter = document.getElementById('area-destino-filter');
            const tableRows = document.querySelectorAll('#demandas-table tbody tr');

            function filterTable() {
                const searchTerm = searchInput.value.toLowerCase();
                const statusTerm = statusFilter.value;
                const dateTerm = dateFilter.value;
                const origemTerm = origemFilter.value;
                const areaDestinoTerm = areaDestinoFilter.value;

                tableRows.forEach(row => {
                    if (row.querySelector('td').colSpan === 6) return;

                    const tema = row.dataset.tema.toLowerCase();
                    const status = row.dataset.status;
                    const data = row.dataset.data;
                    const origem = row.dataset.origem;
                    const areaDestino = row.dataset.areaDestino;

                    const matchesSearch = tema.includes(searchTerm);
                    const matchesStatus = statusTerm === '' || status === statusTerm;
                    const matchesDate = dateTerm === '' || data === dateTerm;
                    const matchesOrigem = origemTerm === '' || origem === origemTerm;
                    const matchesAreaDestino = areaDestinoTerm === '' || areaDestino === areaDestinoTerm;
                    
                    row.style.display = (matchesSearch && matchesStatus && matchesDate && matchesOrigem && matchesAreaDestino) ? '' : 'none';
                });
            }

            [searchInput, statusFilter, dateFilter, origemFilter, areaDestinoFilter].forEach(el => {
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
                            const statusMap = {'Em andamento': 'em-andamento', 'Atrasada': 'atrasada', 'Concluída': 'concluida'};
                             data.history.forEach(item => {
                                const dataObj = new Date(item.data_entrega + 'T12:00:00');
                                const statusClass = statusMap[item.status_calculado] || '';
                                historicoHtml += `<li><span>${dataObj.toLocaleDateString('pt-BR')}</span><span class="status ${statusClass}">${item.status_calculado}</span></li>`;
                            });
                        }
                        body.innerHTML = `<div class="detail-grid"><div class="detail-item"><strong>Tema:</strong><span>${demanda.tema}</span></div><div class="detail-item"><strong>Área Destino:</strong><span>${demanda.nome_area_destino}</span></div><div class="detail-item"><strong>Frequência:</strong><span>${demanda.frequencia}</span></div><div class="detail-item"><strong>Criado por:</strong><span>${demanda.nome_solicitante}</span></div><div class="detail-item span-2"><strong>Texto Breve:</strong><span>${demanda.texto_breve || 'N/A'}</span></div><div class="detail-item span-2"><strong>Observação:</strong><span>${demanda.observacao || 'N/A'}</span></div></div><div class="detail-history"><h3>Histórico de Entregas</h3><ul>${historicoHtml}</ul></div>`;
                        document.getElementById('details-modal').style.display = 'flex';
                    } else { showToast(data.message || 'Erro ao buscar detalhes.', 'error'); }
                });
        }
        function openEditModal(demandaId) {
             fetch(`demandas.php?action=get_form&id=${demandaId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('edit-modal-body').innerHTML = html;
                    document.getElementById('edit-modal').style.display = 'flex';
                    feather.replace();
                });
        }
        function openConfirmationModal(action, id, tema_for_msg = null) {
            const modal = document.getElementById('confirmation-modal');
            const title = document.getElementById('confirmation-title');
            const text = document.getElementById('confirmation-text');
            const confirmBtn = document.getElementById('confirm-btn');
            
            if (action === 'Concluir') {
                title.textContent = 'Confirmar Conclusão';
                text.textContent = `Tem certeza que deseja marcar esta entrega do tema "${tema_for_msg}" como "Concluída"?`;
                confirmBtn.onclick = () => location.href = `demandas.php?action=update_status&id=${id}&status=Concluída`;
            } else if (action === 'Excluir') {
                title.textContent = 'Confirmar Exclusão';
                text.textContent = `Tem certeza que deseja excluir todas as entregas com o tema "${tema_for_msg}" deste lote?`;
                confirmBtn.onclick = () => location.href = `demandas.php?action=delete&batch_id=${encodeURIComponent(id)}`;
            }
            modal.style.display = 'flex';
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


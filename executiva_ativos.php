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

// --- LÓGICA ATUALIZADA E CORRIGIDA PARA O DROPDOWN 'ÁREA DESTINADA' ---

// 1. Inicia a lista de opções com a "Ação Interna"
$areas_destino_form = [
    [
        'id' => $_SESSION['user_area_id'], 
        'nome_area' => 'Ação Interna'
    ]
];

// 2. Define a lista de TODAS as executivas que podem ser destino
$nomes_todas_executivas = [
    'Executiva de BRR',
    'Executiva de Ativos Imobilizados',
    'Executiva de BDGD',
    'Executiva de Encerramento de Obras'
];

// 3. Filtra a lista para remover a área da executiva logada, evitando duplicados
$outras_executivas_nomes = array_filter(
    $nomes_todas_executivas,
    function($nome_area) {
        return $nome_area !== $_SESSION['user_area_name'];
    }
);

// 4. Busca os dados das OUTRAS executivas no banco
if (!empty($outras_executivas_nomes)) {
    $placeholders = implode(',', array_fill(0, count($outras_executivas_nomes), '?'));
    $sql_executivas = "SELECT id, nome_area FROM areas WHERE nome_area IN ($placeholders) ORDER BY nome_area";
    $stmt_executivas_destino = $pdo->prepare($sql_executivas);
    // array_values é necessário para re-indexar o array após o filtro
    $stmt_executivas_destino->execute(array_values($outras_executivas_nomes)); 
    $outras_executivas_dados = $stmt_executivas_destino->fetchAll(PDO::FETCH_ASSOC);
    
    // 5. Combina a "Ação Interna" com as outras executivas
    $areas_destino_form = array_merge($areas_destino_form, $outras_executivas_dados);
}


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
        
        // A lógica para 'outro' e 'area_destino_customizada' foi removida
        $id_area_destino = $_POST['id_area_destino'];
        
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
        $_SESSION['error_message'] = "Erro: " . $e->getMessage();
    }
    header("Location: " . $arquivo_php);
    exit();
}

$stmt_demandas = $pdo->prepare("SELECT d.*, a_destino.nome_area AS nome_area_destino, u_solicitante.id_area AS id_area_solicitante, a_origem.nome_area AS nome_area_origem FROM demandas d JOIN areas a_destino ON d.id_area_destino = a_destino.id JOIN usuarios u_solicitante ON d.id_usuario_solicitante = u_solicitante.id JOIN areas a_origem ON u_solicitante.id_area = a_origem.id WHERE (d.id_usuario_solicitante = :user_id OR d.id_area_destino = :area_id) ORDER BY d.batch_id, d.data_entrega");
$stmt_demandas->execute([':user_id' => $_SESSION['user_id'], ':area_id' => $_SESSION['user_area_id']]);
$todas_demandas = $stmt_demandas->fetchAll(PDO::FETCH_ASSOC);

$areas_destino_filtro = [];
foreach ($todas_demandas as $demanda) {
    $areas_destino_filtro[$demanda['nome_area_destino']] = true;
}
ksort($areas_destino_filtro);
$areas_destino_filtro = array_keys($areas_destino_filtro);

$demandas_agrupadas = [];
$data_atual_str = (new DateTime())->format('Y-m-d');
foreach ($todas_demandas as $demanda) {
    $batch_id = $demanda['batch_id'];
    if ($demanda['status'] === 'Concluída') {
        if (!empty($demanda['data_conclusao'])) {
            $status = (new DateTime($demanda['data_conclusao']) <= new DateTime($demanda['data_entrega'] . ' 23:59:59')) ? 'Concluída Dentro do Prazo' : 'Concluída Fora do Prazo';
        } else {
            $status = 'Concluída Dentro do Prazo'; // Fallback para dados antigos
        }
    } elseif ($demanda['status'] === 'Aguardando Aprovação') {
        $status = 'Aguardando Aprovação';
    } elseif ($demanda['data_entrega'] < $data_atual_str) {
        $status = 'Atrasada';
    } else {
        $status = 'Em andamento';
    }
    $demanda['status_calculado'] = $status;
    if (!isset($demandas_agrupadas[$batch_id])) { $demandas_agrupadas[$batch_id] = []; }
    $demandas_agrupadas[$batch_id][] = $demanda;
}

$demandas_para_exibir = [];
foreach ($demandas_agrupadas as $batch_id => $entregas) {
    $entregas_nao_concluidas = array_filter($entregas, function($e) { return $e['status'] !== 'Concluída Dentro do Prazo' && $e['status'] !== 'Concluída Fora do Prazo'; });
    if (empty($entregas_nao_concluidas)) {
        $ultima_entrega = end($entregas);
        if (!empty($ultima_entrega['data_conclusao'])) {
            $ultima_entrega['status_calculado'] = (new DateTime($ultima_entrega['data_conclusao']) <= new DateTime($ultima_entrega['data_entrega'] . ' 23:59:59')) ? 'Concluída Dentro do Prazo' : 'Concluída Fora do Prazo';
        } else {
            $ultima_entrega['status_calculado'] = 'Concluída Dentro do Prazo'; // Fallback
        }
        $demandas_para_exibir[] = $ultima_entrega;
    } else {
        $proxima_entrega = null;
        foreach ($entregas_nao_concluidas as $entrega) {
            if (!$proxima_entrega || ($proxima_entrega['status_calculado'] !== 'Atrasada' && $entrega['status_calculado'] === 'Atrasada') || ($proxima_entrega['status_calculado'] !== 'Atrasada' && $entrega['status_calculado'] === 'Em andamento' && new DateTime($entrega['data_entrega']) < new DateTime($proxima_entrega['data_entrega'])) || ($proxima_entrega['status_calculado'] !== 'Aguardando Aprovação' && $entrega['status_calculado'] === 'Aguardando Aprovação' && new DateTime($entrega['data_entrega']) < new DateTime($proxima_entrega['data_entrega']))) {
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
    <title><?php echo htmlspecialchars($area_nome_pagina); ?></title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="<?php echo $arquivo_css; ?>">
    <script src="https://unpkg.com/feather-icons"></script>
</head>
<body>
    <?php require 'includes/header.php'; ?>
    <main class="container">
        <section class="card">
            <div class="card-header"><i data-feather="plus-circle"></i><h2>Cadastrar Nova Demanda</h2></div>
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
                            <label for="texto_breve">Entrega:</label>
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
                <div class="header-content">
                    <i data-feather="list"></i>
                    <h2>Demandas</h2>
                </div>
                <button id="export-btn" class="button-export"><i data-feather="download"></i>Exportar Histórico</button>
             </div>
            <div class="card-body">
                <div class="filters">
                    <input type="text" id="search-input" placeholder="Pesquisar por tema...">
                    <div class="multiselect-container" id="month-multiselect">
                        <div class="select-box">Todos os Meses</div>
                        <div class="checkbox-options">
                            <label><input type="checkbox" value="01" /> Janeiro</label>
                            <label><input type="checkbox" value="02" /> Fevereiro</label>
                            <label><input type="checkbox" value="03" /> Março</label>
                            <label><input type="checkbox" value="04" /> Abril</label>
                            <label><input type="checkbox" value="05" /> Maio</label>
                            <label><input type="checkbox" value="06" /> Junho</label>
                            <label><input type="checkbox" value="07" /> Julho</label>
                            <label><input type="checkbox" value="08" /> Agosto</label>
                            <label><input type="checkbox" value="09" /> Setembro</label>
                            <label><input type="checkbox" value="10" /> Outubro</label>
                            <label><input type="checkbox" value="11" /> Novembro</label>
                            <label><input type="checkbox" value="12" /> Dezembro</label>
                        </div>
                    </div>
                    <select id="origem-filter">
                        <option value="">Toda Origem</option>
                        <option value="recebida">Recebidas</option>
                        <option value="enviada">Enviadas</option>
                    </select>
                    <div class="multiselect-container" id="area-destino-multiselect">
                        <div class="select-box">Toda Área Destino</div>
                        <div class="checkbox-options">
                             <?php foreach($areas_destino_filtro as $area_nome): ?>
                                <label><input type="checkbox" value="<?php echo htmlspecialchars($area_nome); ?>" /><?php echo htmlspecialchars($area_nome); ?></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="multiselect-container" id="status-multiselect">
                        <div class="select-box">Todos os Status</div>
                        <div class="checkbox-options">
                            <label><input type="checkbox" value="Em andamento" /> Em andamento</label>
                            <label><input type="checkbox" value="Atrasada" /> Atrasada</label>
                            <label><input type="checkbox" value="Aguardando Aprovação" /> Aguardando Aprovação</label>
                            <label><input type="checkbox" value="Concluída Dentro do Prazo" /> Concluída (Prazo)</label>
                            <label><input type="checkbox" value="Concluída Fora do Prazo" /> Concluída (Fora)</label>
                        </div>
                    </div>
                </div>
                <div class="table-wrapper">
                    <table id="demandas-table">
                        <thead>
                            <tr>
                                <th class="col-tipo">Origem</th><th>Tema</th><th>Entrega</th><th>Área de Origem</th><th>Próxima Entrega</th><th>Status</th><th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($demandas_para_exibir as $demanda): ?>
                                <?php
                                    if ($_SESSION['user_area_id'] == $demanda['id_area_solicitante']) {
                                        $tipo_classe = 'enviada';
                                        $tipo_demanda = 'Enviada';
                                        $icone_tipo = 'arrow-up-circle';
                                    } else {
                                        $tipo_classe = 'recebida';
                                        $tipo_demanda = 'Recebida';
                                        $icone_tipo = 'arrow-down-circle';
                                    }
                                    
                                    $status_class_map = ['Em andamento' => 'em-andamento', 'Atrasada' => 'atrasada', 'Concluída Dentro do Prazo' => 'concluida-dentro-do-prazo', 'Concluída Fora do Prazo' => 'concluida-fora-do-prazo', 'Aguardando Aprovação' => 'aguardando-aprovacao'];
                                    $status_class = $status_class_map[$demanda['status_calculado']] ?? '';
                                ?>
                                <tr data-tema="<?php echo htmlspecialchars($demanda['tema']); ?>" 
                                    data-status="<?php echo htmlspecialchars($demanda['status_calculado']); ?>"
                                    data-data="<?php echo htmlspecialchars($demanda['data_entrega']); ?>"
                                    data-origem="<?php echo $tipo_classe; ?>"
                                    data-area-destino="<?php echo htmlspecialchars($demanda['nome_area_destino']); ?>">
                                    <td><span class="tipo-demanda <?php echo $tipo_classe; ?>"><i data-feather="<?php echo $icone_tipo; ?>"></i><?php echo $tipo_demanda; ?></span></td>
                                    <td><?php echo htmlspecialchars($demanda['tema']); ?></td>
                                    <td><?php echo htmlspecialchars($demanda['texto_breve'] ?: '-'); ?></td>
                                    <td><?php echo htmlspecialchars($demanda['nome_area_origem']); ?></td>
                                    <td><?php echo date('d/m/Y', strtotime($demanda['data_entrega'])); ?></td>
                                    <td><span class="status <?php echo $status_class; ?>"><?php echo htmlspecialchars($demanda['status_calculado']); ?></span></td>
                                    <td>
                                        <div class="actions">
                                            <button class="action-btn" onclick='openDetailsModal(<?php echo json_encode($demanda['batch_id']); ?>)' title="Ver Detalhes"><i data-feather="eye"></i></button>
                                            <button class="action-btn" onclick="openEditModal(<?php echo $demanda['id']; ?>)" title="Editar"><i data-feather="edit-2"></i></button>
                                            <?php if ($demanda['status_calculado'] === 'Aguardando Aprovação' && $_SESSION['user_area_id'] == $demanda['id_area_solicitante']): ?>
                                                <button class="action-btn approve-btn" onclick='openConfirmationModal("Aprovar", <?php echo $demanda['id']; ?>, <?php echo json_encode($demanda['tema']); ?>)' title="Aprovar Conclusão"><i data-feather="user-check"></i></button>
                                            <?php elseif (!in_array($demanda['status_calculado'], ['Concluída Dentro do Prazo', 'Concluída Fora do Prazo', 'Aguardando Aprovação'])): ?>
                                                <button class="action-btn" onclick='openConfirmationModal("Concluir", <?php echo $demanda['id']; ?>, <?php echo json_encode($demanda['tema']); ?>)' title="Concluir / Enviar para Aprovação"><i data-feather="check-circle"></i></button>
                                            <?php endif; ?>
                                            <button class="action-btn" onclick='openConfirmationModal("Excluir", <?php echo json_encode($demanda['batch_id']); ?>, <?php echo json_encode($demanda['tema']); ?>)' title="Excluir"><i data-feather="trash-2"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
    
    <!-- Modais -->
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


            const frequenciaSelect = document.getElementById('frequencia');
            const dataContainer = document.getElementById('container-opcoes-data');
            const datasManuaisContainer = document.getElementById('container-datas-manuais');
            const chkInserirManualmente = document.getElementById('inserir_datas_manualmente');
            const dataEntregaInput = document.getElementById('data_entrega');

            dataEntregaInput.addEventListener('change', function() {
                if (this.value && isWeekend(this.value)) {
                    showToast('Selecione um dia útil.', 'error');
                    this.value = '';
                }
            });

            datasManuaisContainer.addEventListener('change', function(event) {
                if (event.target && event.target.type === 'date') {
                    const dateInput = event.target;
                    if (dateInput.value && isWeekend(dateInput.value)) {
                        showToast('Selecione um dia útil.', 'error');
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

        const searchInput = document.getElementById('search-input');
        // 1. Removemos a variável do filtro de data antigo (dateFilter)
        const origemFilter = document.getElementById('origem-filter');
        const tableRows = document.querySelectorAll('#demandas-table tbody tr');
        
        // Setup para os filtros multi-select
        const statusMultiselect = document.getElementById('status-multiselect');
        const areaDestinoMultiselect = document.getElementById('area-destino-multiselect');
        // 2. Adicionamos a referência para o novo filtro de mês.
        const monthMultiselect = document.getElementById('month-multiselect');

        function setupMultiselect(container) {
            const selectBox = container.querySelector('.select-box');
            const checkboxOptions = container.querySelector('.checkbox-options');
            const checkboxes = checkboxOptions.querySelectorAll('input[type="checkbox"]');

            selectBox.addEventListener('click', function(e) {
                e.stopPropagation(); // Impede que o clique no "select-box" feche o menu imediatamente
                const wasActive = checkboxOptions.classList.contains('active');
                closeAllMultiselects(); // Fecha todos os outros menus abertos
                if (!wasActive) {      // Se o menu atual não estava ativo, abre ele
                    checkboxOptions.classList.add('active');
                    container.classList.add('open');
                }
            });

            // --- LINHA ADICIONADA ---
            // Impede que cliques DENTRO da lista de opções fechem o menu
            checkboxOptions.addEventListener('click', function(e) {
                e.stopPropagation();
            });
            // -------------------------

            checkboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    updateSelectBoxText(container);
                    filterTable(); // O filtro continua sendo aplicado instantaneamente
                });
            });
        }

        function updateSelectBoxText(container) {
            const selectBox = container.querySelector('.select-box');
            const checkboxes = container.querySelectorAll('input[type="checkbox"]:checked');
            let defaultText = 'Selecionar';
            if (container.id === 'status-multiselect') defaultText = 'Todos os Status';
            if (container.id === 'area-destino-multiselect') defaultText = 'Toda Área Destino';
            if (container.id === 'month-multiselect') defaultText = 'Todos os Meses';

            if (checkboxes.length === 0) {
                selectBox.textContent = defaultText;
            } else if (checkboxes.length === 1) {
                selectBox.textContent = checkboxes[0].parentElement.textContent.trim();
            } else {
                selectBox.textContent = `${checkboxes.length} selecionados`;
            }
        }
        
        function closeAllMultiselects(exceptThisOne = null) {
             document.querySelectorAll('.multiselect-container').forEach(container => {
                if (container !== exceptThisOne) {
                    container.querySelector('.checkbox-options').classList.remove('active');
                    container.classList.remove('open');
                }
            });
        }
        
        // 3. Inicializamos o novo filtro de mês junto com os outros.
        setupMultiselect(statusMultiselect);
        setupMultiselect(areaDestinoMultiselect);
        setupMultiselect(monthMultiselect);
        
        window.addEventListener('click', function() {
            closeAllMultiselects();
        });

        // FUNÇÃO filterTable ATUALIZADA PARA USAR O FILTRO DE MÊS
        function filterTable() {
            const searchTerm = searchInput.value.toLowerCase();
            const origemTerm = origemFilter.value;

            const selectedStatuses = Array.from(statusMultiselect.querySelectorAll('input:checked')).map(cb => cb.value);
            const selectedAreas = Array.from(areaDestinoMultiselect.querySelectorAll('input:checked')).map(cb => cb.value);
            // Coleta os meses selecionados (ex: ['01', '03', '05'])
            const selectedMonths = Array.from(monthMultiselect.querySelectorAll('input:checked')).map(cb => cb.value);

            tableRows.forEach(row => {
                if (row.querySelector('td').colSpan === 7) return;

                const tema = row.dataset.tema.toLowerCase();
                const status = row.dataset.status;
                const data = row.dataset.data; // Formato YYYY-MM-DD
                const origem = row.dataset.origem;
                const areaDestino = row.dataset.areaDestino;

                // Extrai o mês da data da demanda (formato MM)
                const demandMonth = data.substring(5, 7);

                const matchesSearch = tema.includes(searchTerm);
                const matchesOrigem = origemTerm === '' || origem === origemTerm;
                const matchesStatus = selectedStatuses.length === 0 || selectedStatuses.includes(status);
                const matchesAreaDestino = selectedAreas.length === 0 || selectedAreas.includes(areaDestino);
                // Nova lógica de verificação para o mês
                const matchesMonth = selectedMonths.length === 0 || selectedMonths.includes(demandMonth);
                
                row.style.display = (matchesSearch && matchesStatus && matchesMonth && matchesOrigem && matchesAreaDestino) ? '' : 'none';
            });
        }
        
        // 4. Removemos o dateFilter do array de gatilhos
        [searchInput, origemFilter].forEach(el => {
            el.addEventListener('input', filterTable);
            el.addEventListener('change', filterTable);
        });

        // --- FIM DA LÓGICA DE FILTROS ---
        // CÓDIGO ATUALIZADO PARA O BOTÃO DE EXPORTAR (SERVER-SIDE)
        const exportBtn = document.getElementById('export-btn');
            exportBtn.addEventListener('click', function() {
                // Pega os valores dos filtros, como antes
                const searchTerm = document.getElementById('search-input').value;
                const origemTerm = document.getElementById('origem-filter').value;
                const selectedMonths = Array.from(document.querySelectorAll('#month-multiselect input:checked')).map(cb => cb.value);
                const selectedAreas = Array.from(document.querySelectorAll('#area-destino-multiselect input:checked')).map(cb => cb.value);
                const selectedStatuses = Array.from(document.querySelectorAll('#status-multiselect input:checked')).map(cb => cb.value);

                // Constrói a URL com os parâmetros para o novo script
                const params = new URLSearchParams();
                if (searchTerm) params.append('search', searchTerm);
                if (origemTerm) params.append('origem', origemTerm);
                selectedMonths.forEach(mes => params.append('mes[]', mes));
                selectedAreas.forEach(area => params.append('area_destino[]', area));
                selectedStatuses.forEach(status => params.append('status[]', status));

                // APONTA PARA O NOVO SCRIPT DE EXPORTAÇÃO
                const url = `exportar_historico_demandas.php?${params.toString()}`;
                
                // Redireciona o navegador para a URL, o que vai iniciar o download
                window.location.href = url;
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
                        body.innerHTML = `<div class="detail-grid">
                            <div class="detail-item"><strong>Tema:</strong><span>${demanda.tema}</span></div>
                            <div class="detail-item"><strong>Área de Origem:</strong><span>${demanda.nome_area_origem}</span></div>
                            <div class="detail-item"><strong>Frequência:</strong><span>${demanda.frequencia}</span></div>
                            <div class="detail-item"><strong>Área de Destino:</strong><span>${demanda.nome_area_destino}</span></div>
                            <div class="detail-item span-2"><strong>Entrega:</strong><span>${demanda.texto_breve || 'N/A'}</span></div>
                            <div class="detail-item span-2"><strong>Observação:</strong><span>${demanda.observacao || 'N/A'}</span></div>
                        </div><div class="detail-history"><h3>Histórico de Entregas</h3><ul>${historicoHtml}</ul></div>`;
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
                text.textContent = `Tem certeza que deseja concluir ou enviar esta entrega do tema "${tema_for_msg}" para aprovação?`;
                confirmBtn.onclick = () => location.href = `demandas.php?action=update_status&id=${id}&trigger=concluir`;
            } else if (action === 'Aprovar') {
                title.textContent = 'Aprovar Conclusão';
                text.textContent = `Aprovar a conclusão da entrega do tema "${tema_for_msg}"?`;
                confirmBtn.onclick = () => location.href = `demandas.php?action=update_status&id=${id}&trigger=aprovar`;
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






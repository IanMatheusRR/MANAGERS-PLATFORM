<?php
session_start();
// Usaremos a mesma biblioteca leve de antes
require_once 'libs/SimpleXLSXGen.php'; 
require_once 'includes/db.php';
require_once 'includes/auth.php';

use Shuchkin\SimpleXLSXGen;

// Proteção: Apenas usuários logados podem exportar
check_login();

// --- 1. Capturar filtros da URL ---
$search = $_GET['search'] ?? '';
$origem = $_GET['origem'] ?? '';
$meses = $_GET['mes'] ?? [];
$areas_destino = $_GET['area_destino'] ?? [];
$status_filtros = $_GET['status'] ?? [];

// --- 2. Construir a consulta SQL com base nos filtros ---
$stmt_executivas = $pdo->query("SELECT nome_area FROM areas WHERE nome_area LIKE 'Executiva de %'");
$nomes_executivas = $stmt_executivas->fetchAll(PDO::FETCH_COLUMN);

// Query base que busca TODAS as instâncias de demandas
$sql = "SELECT d.tema, d.texto_breve, a_origem.nome_area AS nome_area_origem, d.data_entrega, d.status, d.data_conclusao,
               a_destino.nome_area AS nome_area_destino, u_solicitante.id_area AS id_area_solicitante
        FROM demandas d 
        JOIN areas a_destino ON d.id_area_destino = a_destino.id 
        JOIN usuarios u_solicitante ON d.id_usuario_solicitante = u_solicitante.id 
        JOIN areas a_origem ON u_solicitante.id_area = a_origem.id 
        WHERE (d.id_usuario_solicitante = :user_id OR d.id_area_destino = :area_id)";

$params = [':user_id' => $_SESSION['user_id'], ':area_id' => $_SESSION['user_area_id']];

// Adiciona os filtros SQL
if (!empty($search)) {
    $sql .= " AND d.tema LIKE :search";
    $params[':search'] = '%' . $search . '%';
}
if (!empty($meses)) {
    $placeholders = implode(',', array_fill(0, count($meses), '?'));
    $sql .= " AND strftime('%m', d.data_entrega) IN ($placeholders)";
    // Mescla os parâmetros de forma segura
    foreach ($meses as $mes) { $params[] = $mes; }
}
if (!empty($areas_destino)) {
    $placeholders = implode(',', array_fill(0, count($areas_destino), '?'));
    $sql .= " AND a_destino.nome_area IN ($placeholders)";
    foreach ($areas_destino as $area) { $params[] = $area; }
}

// Prepara e executa a query principal
$stmt = $pdo->prepare($sql);
$final_params = [];
foreach ($params as $key => $value) {
    if (is_string($key)) { $final_params[$key] = $value; } else { $final_params[] = $value; }
}
$stmt->execute($final_params);
$todas_demandas_filtradas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- 3. Preparar os dados para a planilha ---
$data_atual_str = (new DateTime())->format('Y-m-d');

// Cabeçalho da planilha
$dados_para_excel = [
    ['<style bgcolor="#173b6e" color="#ffffff">Origem</style>', '<style bgcolor="#173b6e" color="#ffffff">Tema</style>', '<style bgcolor="#173b6e" color="#ffffff">Entrega</style>', '<style bgcolor="#173b6e" color="#ffffff">Área de Origem</style>', '<style bgcolor="#173b6e" color="#ffffff">Data de Entrega</style>', '<style bgcolor="#173b6e" color="#ffffff">Status</style>', '<style bgcolor="#173b6e" color="#ffffff">Área de Destino</style>']
];

foreach ($todas_demandas_filtradas as $demanda) {
    // Calcula o status para CADA entrega individual
    $status_calculado = '';
    if ($demanda['status'] === 'Concluída') {
        $status_calculado = (!empty($demanda['data_conclusao']) && $demanda['data_conclusao'] <= $demanda['data_entrega']) ? 'Concluída Dentro do Prazo' : 'Concluída Fora do Prazo';
    } elseif ($demanda['status'] === 'Aguardando Aprovação') {
        $status_calculado = 'Aguardando Aprovação';
    } elseif ($demanda['data_entrega'] < $data_atual_str) {
        $status_calculado = 'Atrasada';
    } else {
        $status_calculado = 'Em andamento';
    }

    // Calcula a origem para CADA entrega
    $is_originator = ($_SESSION['user_area_id'] == $demanda['id_area_solicitante']);
    $is_recebida = $is_originator || !in_array($demanda['nome_area_origem'], $nomes_executivas);
    $tipo_demanda = $is_recebida ? 'recebida' : 'enviada';

    // Filtra por status e origem (que são calculados em PHP)
    $status_ok = empty($status_filtros) || in_array($status_calculado, $status_filtros);
    $origem_ok = empty($origem) || $tipo_demanda === $origem;

    if ($status_ok && $origem_ok) {
        // Adiciona a linha à planilha
        $dados_para_excel[] = [
            $is_recebida ? 'Recebida' : 'Enviada',
            $demanda['tema'],
            $demanda['texto_breve'],
            $demanda['nome_area_origem'],
            date('d/m/Y', strtotime($demanda['data_entrega'])),
            $status_calculado,
            $demanda['nome_area_destino']
        ];
    }
}

// --- 4. Gerar e descarregar o ficheiro Excel ---
$nome_ficheiro = 'historico_demandas_' . date('Y-m-d') . '.xlsx';
// Substituímos o método setColWidths() por chamadas individuais a setColWidth()
SimpleXLSXGen::fromArray($dados_para_excel)
    ->setDefaultFont('Segoe UI')
    ->setDefaultFontSize(11)
    ->setColWidth(1, 15)  // Coluna 1 (Origem) com largura 15
    ->setColWidth(2, 45)  // Coluna 2 (Tema) com largura 45
    ->setColWidth(3, 45)  // Coluna 3 (Entrega) com largura 45
    ->setColWidth(4, 25)  // Coluna 4 (Área de Origem) com largura 25
    ->setColWidth(5, 18)  // Coluna 5 (Data de Entrega) com largura 18
    ->setColWidth(6, 25)  // Coluna 6 (Status) com largura 25
    ->setColWidth(7, 25)  // Coluna 7 (Área de Destino) com largura 25
    ->downloadAs($nome_ficheiro);

exit;

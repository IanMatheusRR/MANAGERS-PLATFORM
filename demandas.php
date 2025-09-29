<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Sessão expirada.']);
        exit();
    }
    header('Location: login.php');
    exit();
}

$action = $_GET['action'] ?? 'invalid';

function redirect_with_message($message, $type = 'error') {
    $_SESSION["{$type}_message"] = $message;
    $location = $_SERVER['HTTP_REFERER'] ?? 'dashboard.php';
    header("Location: " . $location);
    exit();
}

switch ($action) {

    case 'get_details':
        header('Content-Type: application/json');
        $batch_id = $_GET['batch_id'] ?? null;
        if (!$batch_id) { echo json_encode(['success' => false, 'message' => 'ID do lote не fornecido.']); exit(); }

        try {
            $stmt_details = $pdo->prepare( "SELECT d.*, a_destino.nome_area as nome_area_destino, a_origem.nome_area as nome_area_origem FROM demandas d JOIN areas a_destino ON d.id_area_destino = a_destino.id JOIN usuarios u ON d.id_usuario_solicitante = u.id JOIN areas a_origem ON u.id_area = a_origem.id WHERE d.batch_id = ? LIMIT 1");
            $stmt_details->execute([$batch_id]);
            $details = $stmt_details->fetch(PDO::FETCH_ASSOC);

            $stmt_history = $pdo->prepare("SELECT * FROM demandas WHERE batch_id = ? ORDER BY data_entrega");
            $stmt_history->execute([$batch_id]);
            $history = $stmt_history->fetchAll(PDO::FETCH_ASSOC);
            
            $data_atual_str = (new DateTime())->format('Y-m-d');
            foreach ($history as &$item) {
                if ($item['status'] === 'Concluída') {
                    if (!empty($item['data_conclusao'])) {
                        $item['status_calculado'] = (new DateTime($item['data_conclusao']) <= new DateTime($item['data_entrega'] . ' 23:59:59')) ? 'Concluída Dentro do Prazo' : 'Concluída Fora do Prazo';
                    } else {
                        $item['status_calculado'] = 'Concluída Dentro do Prazo';
                    }
                } elseif ($item['status'] === 'Aguardando Aprovação') {
                    $item['status_calculado'] = 'Aguardando Aprovação';
                } elseif ($item['data_entrega'] < $data_atual_str) {
                    $item['status_calculado'] = 'Atrasada';
                } else {
                    $item['status_calculado'] = 'Em andamento';
                }
            }

            if ($details) {
                echo json_encode(['success' => true, 'details' => $details, 'history' => $history]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Nenhum detalhe encontrado.']);
            }
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Erro no banco de dados.']);
        }
        exit();

    case 'get_form':
        $demanda_id = $_GET['id'] ?? null;
        if (!$demanda_id) { echo '<p>ID da demanda não fornecido.</p>'; exit(); }
        
        $stmt = $pdo->prepare("SELECT * FROM demandas WHERE id = ?");
        $stmt->execute([$demanda_id]);
        $demanda = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$demanda) { echo '<p>Demanda não encontrada.</p>'; exit(); }
        ?>
        <form action="demandas.php?action=update" method="POST">
            <input type="hidden" name="demanda_id" value="<?php echo htmlspecialchars($demanda['id']); ?>">
            <div class="form-group"><label>Tema:</label><input type="text" value="<?php echo htmlspecialchars($demanda['tema']); ?>" disabled></div>
            <div class="form-group"><label for="edit_data_entrega">Data de Entrega:</label><input type="date" id="edit_data_entrega" name="data_entrega" value="<?php echo htmlspecialchars($demanda['data_entrega']); ?>" required></div>
            <div class="form-group"><label for="edit_observacao">Observação:</label><textarea id="edit_observacao" name="observacao" rows="4"><?php echo htmlspecialchars($demanda['observacao']); ?></textarea></div>
            <div class="form-actions"><button type="submit" class="button-primary">Salvar Alterações</button></div>
        </form>
        <?php
        exit();

    case 'update':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect_with_message('Método inválido.'); }
        $demanda_id = $_POST['demanda_id'] ?? null;
        $data_entrega = $_POST['data_entrega'] ?? null;
        $observacao = $_POST['observacao'] ?? null;
        if (!$demanda_id || !$data_entrega) { redirect_with_message('Dados insuficientes para atualizar.'); }
        $stmt = $pdo->prepare("UPDATE demandas SET data_entrega = ?, observacao = ? WHERE id = ?");
        $stmt->execute([$data_entrega, $observacao, $demanda_id]);
        redirect_with_message('Demanda atualizada com sucesso!', 'success');
        break;

    case 'update_status':
        $demanda_id = $_GET['id'] ?? null;
        $trigger = $_GET['trigger'] ?? null;
        if (!$demanda_id || !$trigger) { redirect_with_message('Dados insuficientes.'); }

        $stmt = $pdo->prepare("SELECT d.status, d.id_area_destino, u.id_area as id_area_origem FROM demandas d JOIN usuarios u ON d.id_usuario_solicitante = u.id WHERE d.id = ?");
        $stmt->execute([$demanda_id]);
        $demanda = $stmt->fetch();

        if (!$demanda) { redirect_with_message('Demanda não encontrada.'); }

        $current_user_area_id = $_SESSION['user_area_id'];
        $new_status = $demanda['status'];
        $set_data_conclusao = false;
        $message = '';

        if ($trigger === 'concluir') {
            if ($current_user_area_id == $demanda['id_area_origem']) {
                $new_status = 'Concluída';
                $set_data_conclusao = true;
                $message = 'Demanda concluída diretamente!';
            } elseif ($current_user_area_id == $demanda['id_area_destino']) {
                $new_status = 'Aguardando Aprovação';
                $message = 'Demanda enviada para aprovação!';
            } else {
                redirect_with_message('Você não tem permissão para esta ação.');
            }
        } elseif ($trigger === 'aprovar') {
            if ($current_user_area_id == $demanda['id_area_origem'] && $demanda['status'] === 'Aguardando Aprovação') {
                $new_status = 'Concluída';
                $set_data_conclusao = true;
                $message = 'Conclusão da demanda aprovada!';
            } else {
                redirect_with_message('Você não tem permissão para aprovar esta demanda.');
            }
        } else {
            redirect_with_message('Ação de status desconhecida.');
        }

        $sql = "UPDATE demandas SET status = :status" . ($set_data_conclusao ? ", data_conclusao = :data_conclusao" : "") . " WHERE id = :id";
        $stmt_update = $pdo->prepare($sql);
        $params = [':status' => $new_status, ':id' => $demanda_id];
        if ($set_data_conclusao) {
            $params[':data_conclusao'] = date('Y-m-d H:i:s');
        }
        $stmt_update->execute($params);
        
        redirect_with_message($message, 'success');
        break;

    case 'delete':
        $batch_id = $_GET['batch_id'] ?? null;
        if (!$batch_id) { redirect_with_message('ID do lote não especificado para exclusão.'); }
        $stmt = $pdo->prepare("DELETE FROM demandas WHERE batch_id = ?");
        $stmt->execute([$batch_id]);
        redirect_with_message('Todas as demandas do lote foram excluídas!', 'success');
        break;

    case 'get_filtered_demands_html':
        $executiva_nome = $_GET['executiva'] ?? null;
        $status_filtro = $_GET['status'] ?? null;
    
        if (!$executiva_nome || !$status_filtro) {
            echo '<tr><td colspan="5">Parâmetros inválidos.</td></tr>';
            exit();
        }
        
        $stmt = $pdo->query("SELECT d.tema, d.texto_breve, d.data_entrega, d.data_conclusao, d.status, a_destino.nome_area AS nome_area_destino, a_origem.nome_area AS nome_area_origem FROM demandas d JOIN areas a_destino ON d.id_area_destino = a_destino.id JOIN usuarios u_origem ON d.id_usuario_solicitante = u_origem.id JOIN areas a_origem ON u_origem.id_area = a_origem.id");
        $todas_demandas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
        $data_atual_str = (new DateTime())->format('Y-m-d');
        $executivas = $pdo->query("SELECT nome_area FROM areas WHERE nome_area LIKE 'Executiva de %'")->fetchAll(PDO::FETCH_COLUMN);
    
        $demandas_filtradas = [];
        foreach($todas_demandas as $demanda) {
            $is_internal = in_array($demanda['nome_area_origem'], $executivas) && !in_array($demanda['nome_area_destino'], $executivas);
            if ($is_internal) {
                continue;
            }

            $area_a_contabilizar = null;
            if (in_array($demanda['nome_area_destino'], $executivas)) {
                $area_a_contabilizar = $demanda['nome_area_destino'];
            } elseif (in_array($demanda['nome_area_origem'], $executivas)) {
                $area_a_contabilizar = $demanda['nome_area_origem'];
            }
    
            if ($area_a_contabilizar !== $executiva_nome) {
                continue;
            }
    
            $status_calculado = '';
            if ($demanda['status'] === 'Concluída') {
                if (!empty($demanda['data_conclusao'])) {
                    $status_calculado = (new DateTime($demanda['data_conclusao']) <= new DateTime($demanda['data_entrega'] . ' 23:59:59')) ? 'Concluída Dentro do Prazo' : 'Concluída Fora do Prazo';
                } else {
                    $status_calculado = 'Concluída Dentro do Prazo';
                }
            } elseif ($demanda['status'] === 'Aguardando Aprovação') {
                $status_calculado = 'Aguardando Aprovação';
            } elseif ($demanda['data_entrega'] < $data_atual_str) {
                $status_calculado = 'Atrasada';
            } else {
                $status_calculado = 'Em andamento';
            }
    
            if ($status_calculado === $status_filtro) {
                $demandas_filtradas[] = $demanda;
            }
        }
    
        if (empty($demandas_filtradas)) {
            echo '<tr><td colspan="5">Nenhuma demanda encontrada para estes critérios.</td></tr>';
            exit();
        }
    
        foreach($demandas_filtradas as $demanda):
            $status_class_map = ['Em andamento' => 'em-andamento', 'Atrasada' => 'atrasada', 'Concluída Dentro do Prazo' => 'concluida-dentro-do-prazo', 'Concluída Fora do Prazo' => 'concluida-fora-do-prazo', 'Aguardando Aprovação' => 'aguardando-aprovacao'];
            $status_class = $status_class_map[$status_filtro] ?? '';
        ?>
        <tr>
            <td><?php echo htmlspecialchars($demanda['tema']); ?></td>
            <td><?php echo htmlspecialchars($demanda['texto_breve'] ?: '-'); ?></td>
            <td><?php echo date('d/m/Y', strtotime($demanda['data_entrega'])); ?></td>
            <td><?php echo htmlspecialchars($demanda['nome_area_destino']); ?></td>
            <td><span class="status <?php echo $status_class; ?>"><?php echo htmlspecialchars($status_filtro); ?></span></td>
        </tr>
        <?php
        endforeach;
        exit();

    default:
        redirect_with_message('Ação inválida.');
        break;
}


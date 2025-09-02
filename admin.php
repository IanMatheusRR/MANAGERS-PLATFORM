<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

// Apenas administradores podem acessar esta página
check_admin();

$feedback_message = '';

// Lógica para cadastrar novo usuário
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nome = $_POST['nome'];
    $matricula = $_POST['matricula'];
    $senha = password_hash($_POST['senha'], PASSWORD_ARGON2ID);
    $id_area = $_POST['id_area'];
    $is_admin = isset($_POST['is_admin']) ? 1 : 0;

    // Verifica se a matrícula já existe
    $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE matricula = ?");
    $stmt->execute([$matricula]);
    if ($stmt->fetch()) {
        $feedback_message = "<p class='error'>Erro: A matrícula '{$matricula}' já está cadastrada.</p>";
    } else {
        $stmt = $pdo->prepare("INSERT INTO usuarios (nome, matricula, senha, id_area, is_admin) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$nome, $matricula, $senha, $id_area, $is_admin]);
        $feedback_message = "<p class='success'>Usuário cadastrado com sucesso!</p>";
    }
}

// Busca todas as áreas para o dropdown e usuários para a lista
$areas = $pdo->query("SELECT * FROM areas ORDER BY nome_area")->fetchAll(PDO::FETCH_ASSOC);
$usuarios = $pdo->query("SELECT u.*, a.nome_area FROM usuarios u JOIN areas a ON u.id_area = a.id ORDER BY u.nome")->fetchAll(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>

<title>Admin - Gerenciar Usuários</title>
<link rel="stylesheet" href="/css/admin.css"> <!-- CSS específico para a página de admin -->

<div class="page-content admin-page">
    <h2>Painel do Administrador</h2>

    <div class="admin-section">
        <h3>Cadastrar Novo Usuário</h3>
        <?php echo $feedback_message; ?>
        <form class="admin-form" method="POST" action="admin.php">
            <div class="form-group">
                <label for="nome">Nome Completo:</label>
                <input type="text" id="nome" name="nome" required>
            </div>
            <div class="form-group">
                <label for="matricula">Matrícula:</label>
                <input type="text" id="matricula" name="matricula" required>
            </div>
            <div class="form-group">
                <label for="senha">Senha Provisória:</label>
                <input type="password" id="senha" name="senha" required>
            </div>
            <div class="form-group">
                <label for="id_area">Executiva / Área:</label>
                <select id="id_area" name="id_area" required>
                    <option value="">-- Selecione uma área --</option>
                    <?php foreach ($areas as $area): ?>
                        <option value="<?php echo $area['id']; ?>"><?php echo htmlspecialchars($area['nome_area']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group-checkbox">
                <input type="checkbox" id="is_admin" name="is_admin" value="1">
                <label for="is_admin">Conceder privilégios de Administrador</label>
            </div>
            <button type="submit">Cadastrar Usuário</button>
        </form>
    </div>

    <div class="admin-section">
        <h3>Usuários Cadastrados</h3>
        <table class="demandas-table">
            <thead>
                <tr>
                    <th>Nome</th>
                    <th>Matrícula</th>
                    <th>Área</th>
                    <th>Admin</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios as $usuario): ?>
                <tr>
                    <td><?php echo htmlspecialchars($usuario['nome']); ?></td>
                    <td><?php echo htmlspecialchars($usuario['matricula']); ?></td>
                    <td><?php echo htmlspecialchars($usuario['nome_area']); ?></td>
                    <td><?php echo $usuario['is_admin'] ? 'Sim' : 'Não'; ?></td>
                    <td><a href="#">Editar</a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

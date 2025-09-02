<?php
session_start();
require_once 'includes/db.php';

// Se o usuário já estiver logado, redireciona para o dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $matricula = $_POST['matricula'];
    $senha = $_POST['senha'];

    $stmt = $pdo->prepare("SELECT u.*, a.nome_area FROM usuarios u JOIN areas a ON u.id_area = a.id WHERE u.matricula = ?");
    $stmt->execute([$matricula]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($senha, $user['senha'])) {
        // Inicia a sessão
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['nome'];
        $_SESSION['user_area_id'] = $user['id_area'];
        $_SESSION['user_area_name'] = $user['nome_area'];
        $_SESSION['is_admin'] = $user['is_admin'];

        header("Location: dashboard.php");
        exit();
    } else {
        $error_message = "Matrícula ou senha inválida!";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Plataforma de Demandas</title>
    <!-- Link para o novo arquivo de estilo -->
    <link rel="stylesheet" href="/css/login.css">
</head>
<body>
    <div class="login-container">
        
        <div class="logo-area">
            <!-- Para adicionar uma imagem, troque a linha abaixo por: -->
            <img src="GRUPO-EQUATORIAL-ENERGIA-LOGO_PADRAO_COR.png" alt="Logo da Empresa" height="120"> 
        </div>
        <h1>Gerenciamento de Demandas</h1>
        <h2>Acesse sua Conta</h2>
        
        <?php if ($error_message): ?>
            <p class="error-message"><?php echo $error_message; ?></p>
        <?php endif; ?>
        
        <form action="login.php" method="post">
            <div class="form-group">
                <label for="matricula">Matrícula:</label>
                <input type="text" id="matricula" name="matricula" required>
            </div>
            <div class="form-group">
                <label for="senha">Senha:</label>
                <input type="password" id="senha" name="senha" required>
            </div>
            <button type="submit" class="login-button">Entrar</button>
        </form>
    </div>
</body>
</html>

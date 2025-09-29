<?php
session_start();
require_once 'includes/db.php';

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
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['nome'];
        $_SESSION['user_area_id'] = $user['id_area'];
        $_SESSION['user_area_name'] = $user['nome_area'];
        $_SESSION['is_admin'] = $user['is_admin'];

        header("Location: dashboard.php");
        exit();
    } else {
        $error_message = "Matrícula ou senha inválidos!";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Plataforma de Demandas</title>
    <link rel="stylesheet" href="css/login.css">
</head>
<body>
    <div class="login-page">
        <div class="login-container">
            <div class="logo-section">
                <img src="includes\logo-branco.12a7b411.png" alt="Logo da Empresa">
                <h1>Plataforma Gerenciamento de Demandas</h1>
            </div>
            <div class="form-section">
                <h2>Acessar Plataforma</h2>
                <?php if ($error_message): ?>
                    <div class="error-message"><?php echo $error_message; ?></div>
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
        </div>
    </div>
</body>
</html>


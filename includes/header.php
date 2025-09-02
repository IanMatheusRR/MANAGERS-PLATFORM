<?php
// includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .main-header {
            background: linear-gradient(135deg, var(--cor-primaria, #173b6e), var(--cor-primaria-gradiente, #215194));
            color: #ffffff;
            padding: 15px 30px;
            margin-bottom: 30px;
            box-shadow: 0 8px 16px rgba(0,0,0,0.15);
        }
        .main-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .logo-area {
            font-size: 1.5rem;
            font-weight: 700;
        }
        .logo-area a {
            color: #ffffff;
            text-decoration: none;
        }
        .nav-right {
            display: flex;
            align-items: center;
            gap: 25px;
        }
        .user-info {
            text-align: right;
            font-size: 0.95rem;
            line-height: 1.5;
        }
        .user-info span {
            display: block;
        }
        .user-info strong {
            font-weight: 600;
        }
        /* Estilo unificado para os botões do cabeçalho */
        .header-button {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
            text-decoration: none;
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 8px;
            font-weight: 500;
            transition: background-color 0.3s, transform 0.2s;
        }
        .header-button:hover {
            background-color: rgba(255, 255, 255, 0.2);
            transform: translateY(-2px);
        }
        /* Variação de cor para o botão de ação (Gráficos/Voltar) */
        .header-button.action {
            background-color: rgba(255, 255, 255, 0.15);
             border: 1px solid rgba(255, 255, 255, 0.3);
        }
    </style>
</head>
<body>
    <header class="main-header">
        <nav class="main-nav">
            
            <div class="logo-area">
                <a href="/dashboard.php"><img src="includes\logo-branco.12a7b411.png" alt="Logo" height="90"></a>
            </div>

            <div class="nav-right">
                <div class="user-info">
                    <span>Olá, <strong><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Usuário'); ?></strong></span>
                    <span>Área: <strong><?php echo htmlspecialchars($_SESSION['user_area_name'] ?? 'N/A'); ?></strong></span>
                </div>
                
                <?php if (isset($_SESSION['user_area_name']) && $_SESSION['user_area_name'] === 'Gerência'): ?>
                    <?php if ($current_page === 'gerente.php'): ?>
                        <a href="/graficos.php" class="header-button action">
                            <i data-feather="bar-chart-2" style="width:18px; height:18px;"></i> Ver Gráficos
                        </a>
                    <?php elseif ($current_page === 'graficos.php'): ?>
                        <a href="/gerente.php" class="header-button action">
                            <i data-feather="arrow-left-circle" style="width:18px; height:18px;"></i> Voltar
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
                
                <a href="/logout.php" class="header-button">
                    <i data-feather="log-out" style="width:18px; height:18px;"></i> Sair
                </a>
            </div>

        </nav>
    </header>
</body>
</html>


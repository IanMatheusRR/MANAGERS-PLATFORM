<?php
session_start();
require_once 'includes/auth.php';

check_login();

// Primeiro, verifica se o usuário é um administrador.
if (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) {
    header("Location: admin.php");
    exit();
}

// Se não for admin, todos os outros perfis (Gerência e Executivas) irão para a página de gráficos.
$area_name = $_SESSION['user_area_name'];

// A página de gráficos agora é a padrão para todos.
$redirect_page = 'graficos.php';

header("Location: " . $redirect_page);
exit();


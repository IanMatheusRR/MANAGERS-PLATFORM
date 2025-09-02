<?php
session_start();
require_once 'includes/auth.php';

check_login();

// Primeiro, verifica se o usuário é um administrador.
if (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) {
    header("Location: admin.php");
    exit();
}

// Se não for admin, continua com a lógica de redirecionamento por área.
$area_name = $_SESSION['user_area_name'];
$redirect_page = 'login.php'; // Página padrão caso algo dê errado

switch ($area_name) {
    case 'Executiva de BRR':
        $redirect_page = 'executiva_brr.php';
        break;
    case 'Executiva de Ativos Imobilizados':
        $redirect_page = 'executiva_ativos.php';
        break;
    case 'Executiva de BDGD':
        $redirect_page = 'executiva_bdgd.php';
        break;
    case 'Executiva de Encerramento de Obras':
        $redirect_page = 'executiva_obras.php';
        break;
    case 'Gerência':
        $redirect_page = 'gerente.php';
        break;
}

header("Location: " . $redirect_page);
exit();


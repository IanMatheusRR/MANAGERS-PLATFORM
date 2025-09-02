<?php
// includes/auth.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Verifica se o usuário está logado, senão redireciona para o login
function check_login() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: /login.php");
        exit();
    }
}

// Verifica se o usuário é administrador
function check_admin() {
    check_login();
    if (!isset($_SESSION['is_admin']) || $_SESSION['is_admin'] != 1) {
        die("Acesso negado. Esta área é restrita para administradores.");
    }
}
?>
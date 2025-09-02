<?php
// Inicia a sessão para poder acessá-la
session_start();

// Limpa todas as variáveis da sessão
session_unset();

// Destrói a sessão
session_destroy();

// Redireciona o usuário para a página de login
header("Location: /login.php");
exit();
?>
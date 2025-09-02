<?php
// includes/db.php

try {
    // Caminho para o arquivo do banco de dados SQLite
    $db_path = __DIR__ . '/../db/demandas.sqlite';

    // Cria uma nova instância de PDO para se conectar ao SQLite
    $pdo = new PDO('sqlite:' . $db_path);

    // Configura o PDO para lançar exceções em caso de erro
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Habilita chaves estrangeiras (importante para integridade dos dados)
    $pdo->exec('PRAGMA foreign_keys = ON;');

} catch (PDOException $e) {
    // Em caso de falha na conexão, exibe o erro e encerra a execução
    die("Erro fatal: Não foi possível conectar ao banco de dados. " . $e->getMessage());
}
?>
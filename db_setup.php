<?php
// Silencia erros para evitar saídas indesejadas, mas lida com exceções
error_reporting(0);
ini_set('display_errors', 0);

try {
    // Define o caminho do banco de dados
    $db_path = __DIR__ . '/db/demandas.sqlite';
    $db_dir = __DIR__ . '/db';

    // Se o diretório não existir, cria
    if (!is_dir($db_dir)) {
        mkdir($db_dir, 0755, true);
    }

    // Cria uma nova conexão PDO
    $pdo = new PDO('sqlite:' . $db_path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Conexão com o banco de dados estabelecida com sucesso.<br>";

    // Remove tabelas existentes para garantir uma instalação limpa
    $pdo->exec("DROP TABLE IF EXISTS demandas");
    $pdo->exec("DROP TABLE IF EXISTS usuarios");
    $pdo->exec("DROP TABLE IF EXISTS areas");
    echo "Tabelas antigas removidas (se existiam).<br>";

    // Cria a tabela 'areas'
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS areas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome_area TEXT NOT NULL UNIQUE
        )
    ");
    echo "Tabela 'areas' criada com sucesso.<br>";

    // Insere as áreas padrão
    $areas = [
        'Executiva de BRR',
        'Executiva de Ativos Imobilizados',
        'Executiva de BDGD',
        'Executiva de Encerramento de Obras',
        'Gerência'
    ];
    $stmt_area = $pdo->prepare("INSERT OR IGNORE INTO areas (nome_area) VALUES (?)");
    foreach ($areas as $area) {
        $stmt_area->execute([$area]);
    }
    echo "Áreas padrão inseridas com sucesso.<br>";

    // Cria a tabela 'usuarios' com a coluna 'matricula'
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS usuarios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL,
            matricula TEXT NOT NULL UNIQUE,
            senha TEXT NOT NULL,
            id_area INTEGER NOT NULL,
            is_admin INTEGER DEFAULT 0,
            FOREIGN KEY (id_area) REFERENCES areas (id)
        )
    ");
    echo "Tabela 'usuarios' criada com sucesso.<br>";

    // Insere o usuário administrador padrão
    $admin_nome = 'Administrador';
    $admin_matricula = 'E3719';
    $admin_senha = password_hash('admin123', PASSWORD_ARGON2ID);
    
    // Pega o ID da área 'Executiva de BRR' para o admin
    $stmt_get_area = $pdo->prepare("SELECT id FROM areas WHERE nome_area = ?");
    $stmt_get_area->execute(['Executiva de BRR']);
    $admin_area_id = $stmt_get_area->fetchColumn();

    if ($admin_area_id) {
        $stmt_admin = $pdo->prepare("INSERT OR IGNORE INTO usuarios (nome, matricula, senha, id_area, is_admin) VALUES (?, ?, ?, ?, 1)");
        $stmt_admin->execute([$admin_nome, $admin_matricula, $admin_senha, $admin_area_id]);
        echo "Usuário administrador padrão criado com sucesso.<br>";
    } else {
        echo "<b>Atenção:</b> Área 'Executiva de BRR' não encontrada para associar ao admin.<br>";
    }


    // Cria a tabela 'demandas' com todas as colunas necessárias
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS demandas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            batch_id TEXT NOT NULL,
            tema TEXT NOT NULL,
            texto_breve TEXT,
            data_entrega DATE NOT NULL,
            id_area_destino INTEGER NOT NULL,
            frequencia TEXT NOT NULL,
            observacao TEXT,
            id_usuario_solicitante INTEGER NOT NULL,
            status TEXT NOT NULL DEFAULT 'Em andamento',
            FOREIGN KEY (id_area_destino) REFERENCES areas (id),
            FOREIGN KEY (id_usuario_solicitante) REFERENCES usuarios (id)
        );
    ");
    echo "Tabela 'demandas' criada com sucesso.<br>";

    echo "<hr><strong>Setup do banco de dados concluído!</strong><br>Por segurança, delete este arquivo (<code>db_setup.php</code>) do seu servidor.";

} catch (PDOException $e) {
    // Em caso de erro, exibe uma mensagem clara
    header('Content-Type: text/plain');
    die("Ocorreu um erro durante o setup do banco de dados: " . $e->getMessage());
}
?>

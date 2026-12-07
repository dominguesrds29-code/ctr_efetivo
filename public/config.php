<?php
// config.php
// Configurações globais e conexão com o banco MySQL

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Sao_Paulo');

// Carregar variáveis de ambiente do .env (idêntico ao SGP)
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            $value = trim($value, "\"'");
            putenv("$name=$value");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

loadEnv(__DIR__ . '/.env');

$db_host = getenv('DB_HOST') ?: '127.0.0.1';
$db_port = getenv('DB_PORT') ?: '3306';
$db_name = getenv('DB_DATABASE') ?: 'efetivosj';
$db_user = getenv('DB_USERNAME') ?: 'root';
$db_pass = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '';

try {
    $db = new PDO("mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erro de conexão com o banco de dados MySQL: " . $e->getMessage());
}

// Lista de status válidos
$statusList = [
    'P' => 'Presente',
    'A' => 'Ausente',
    'F' => 'Férias',
    'DM' => 'Dispensa Médica',
    'LPM' => 'Licença',
    'SV' => 'Serviço',
    'SSV' => 'Saindo de Serviço',
    'C' => 'Curso',
    'M' => 'Missão',
    'D' => 'Dispensado',
    'EA' => 'Expediente Admin',
    'HO' => 'Home Office',
    'O' => 'Operacional',
    'FR' => 'Feriado',
    'PB' => 'Falert B',
    'PA' => 'Falert A',
    'FM' => 'Formatura',
    'FS' => 'Folga Sobreaviso',
    'DP' => 'Dispensa Parcial',
    'INS' => 'Instalação',
    'TWR' => 'Torre de Controle'
];

function sanitize($data) {
    return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8');
}

function formatarNomeMilitar($m) {
    if (!$m) return '';
    $posto = '';
    $gradeField = $m['grade'] ?? $m['posto_grad'] ?? '';
    if (!empty($gradeField) && strtoupper(trim($gradeField)) !== 'MILITAR') {
        $posto = trim($gradeField) . ' ';
    }
    
    $nomeGuerra = $m['war_name'] ?? $m['nome_guerra'] ?? '';
    if (!empty($nomeGuerra) && trim($nomeGuerra) !== '-' && trim($nomeGuerra) !== '') {
        $nomeStr = trim($nomeGuerra);
    } else {
        $nomeStr = trim($m['name'] ?? $m['nome'] ?? '');
    }
    return trim($posto . $nomeStr);
}

function getSecaoInfo($db) {
    static $info = null;
    if ($info !== null) return $info;

    $table = 'sections';
    $nameCol = 'name';
    $codeCol = 'code';

    try {
        $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('sections', $tables)) {
            $table = 'sections';
        } elseif (in_array('secoes', $tables)) {
            $table = 'secoes';
        }

        $cols = $db->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('name', $cols)) {
            $nameCol = 'name';
        } elseif (in_array('nome', $cols)) {
            $nameCol = 'nome';
        } elseif (in_array('sigla', $cols)) {
            $nameCol = 'sigla';
        }

        if (in_array('code', $cols)) {
            $codeCol = 'code';
        } elseif (in_array('sigla', $cols)) {
            $codeCol = 'sigla';
        }
    } catch (Exception $e) {}

    $info = ['table' => $table, 'name_col' => $nameCol, 'code_col' => $codeCol];
    return $info;
}

function getSecoesTableName($db) {
    $info = getSecaoInfo($db);
    return $info['table'];
}

function ensureTarefasTable($db) {
    static $checked = false;
    if ($checked) return;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `tarefas_prazos` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `titulo` VARCHAR(255) NOT NULL,
            `descricao` TEXT NULL,
            `data_limite` DATE NOT NULL,
            `hora_limite` TIME NULL DEFAULT '23:59:00',
            `is_periodica` TINYINT(1) NOT NULL DEFAULT 0,
            `periodicidade` ENUM('nenhuma', 'semanal', 'quinzenal', 'mensal', 'anual') NOT NULL DEFAULT 'nenhuma',
            `dia_lembrete` VARCHAR(100) NULL,
            `lembrete_antecedencia_dias` INT NOT NULL DEFAULT 3,
            `prioridade` ENUM('baixa', 'media', 'alta', 'critica') NOT NULL DEFAULT 'media',
            `status` ENUM('pendente', 'em_andamento', 'concluida', 'cancelada') NOT NULL DEFAULT 'pendente',
            `categoria` VARCHAR(100) NULL DEFAULT 'Geral',
            `secao_id` BIGINT UNSIGNED NULL,
            `responsavel_id` BIGINT UNSIGNED NULL,
            `criado_por` BIGINT UNSIGNED NULL,
            `concluido_em` DATETIME NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_data_limite (`data_limite`),
            INDEX idx_status (`status`),
            INDEX idx_prioridade (`prioridade`),
            INDEX idx_periodicidade (`periodicidade`),
            INDEX idx_secao (`secao_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $checked = true;
    } catch (Exception $e) {}
}

ensureTarefasTable($db);

function ensureFichasApresentacaoTable($db) {
    static $checked = false;
    if ($checked) return;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `fichas_apresentacao` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `data_apresentacao` DATE NOT NULL,
            `nome_completo` VARCHAR(255) NOT NULL,
            `nome_guerra` VARCHAR(100) NULL,
            `posto_grad` VARCHAR(50) NULL,
            `especialidade` VARCHAR(50) NULL,
            `endereco` VARCHAR(255) NULL,
            `cidade` VARCHAR(100) NULL,
            `cep` VARCHAR(20) NULL,
            `tel_fixo` VARCHAR(30) NULL,
            `tel_celular` VARCHAR(30) NULL,
            `tel_recado` VARCHAR(30) NULL,
            `responsavel_recado` VARCHAR(150) NULL,
            `identidade` VARCHAR(50) NULL,
            `cpf` VARCHAR(20) NULL,
            `emails` VARCHAR(255) NULL,
            `saram` VARCHAR(30) NULL,
            `banco_nome` VARCHAR(100) NULL,
            `banco_numero` VARCHAR(20) NULL,
            `agencia` VARCHAR(30) NULL,
            `conta_corrente` VARCHAR(40) NULL,
            `dependentes` TEXT NULL,
            `rc_ra` VARCHAR(60) NULL,
            `vacina_covid` VARCHAR(10) NULL DEFAULT '',
            `vacina_covid_doses` VARCHAR(20) NULL,
            `pis_pasep` VARCHAR(40) NULL,
            `tipo_sanguineo` VARCHAR(15) NULL,
            `antiga_om` VARCHAR(120) NULL,
            `arranchado` VARCHAR(10) NULL DEFAULT '',
            `telefone_antiga_om` VARCHAR(30) NULL,
            `data_nascimento` DATE NULL,
            `data_praca` DATE NULL,
            `ult_promocao` DATE NULL,
            `acidente_avisar_nome` VARCHAR(255) NULL,
            `acidente_parentesco` VARCHAR(80) NULL,
            `acidente_endereco` VARCHAR(255) NULL,
            `acidente_tel_fixo` VARCHAR(30) NULL,
            `acidente_tel_celular` VARCHAR(30) NULL,
            `restricao_medicamento` VARCHAR(10) NULL DEFAULT '',
            `restricao_medicamento_qual` VARCHAR(255) NULL,
            `registrado_por` BIGINT UNSIGNED NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_data_apresentacao (`data_apresentacao`),
            INDEX idx_nome_completo (`nome_completo`),
            INDEX idx_saram (`saram`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $checked = true;
    } catch (Exception $e) {}
}

ensureFichasApresentacaoTable($db);


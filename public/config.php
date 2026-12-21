<?php
// config.php
// Configurações globais e conexão com o banco MySQL

if (!defined('SESSION_TIMEOUT_SECONDS')) {
    define('SESSION_TIMEOUT_SECONDS', 7200); // 2 horas de inatividade
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string)SESSION_TIMEOUT_SECONDS);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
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
    'FA' => 'Falert A',
    'FB' => 'Falert B',
    'FM' => 'Formatura',
    'FS' => 'Folga Sobreaviso',
    'DP' => 'Dispensa Parcial',
    'INS' => 'Instalação',
    'TWR' => 'Escala TWR'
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

function ensureDiasSemExpedienteTable($db) {
    static $checked = false;
    if ($checked) return;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `dias_sem_expediente` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `data` DATE NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'FR',
            `descricao` VARCHAR(255) NULL,
            `created_by` BIGINT UNSIGNED NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_data (`data`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $checked = true;
    } catch (Exception $e) {}
}

ensureDiasSemExpedienteTable($db);

function ensureFichasApresentacaoTable($db) {
    static $checked = false;
    if ($checked) return;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `fichas_apresentacao` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `user_id` BIGINT UNSIGNED NULL,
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
            INDEX idx_user_id (`user_id`),
            INDEX idx_data_apresentacao (`data_apresentacao`),
            INDEX idx_nome_completo (`nome_completo`),
            INDEX idx_saram (`saram`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $colCheck = $db->query("SHOW COLUMNS FROM `fichas_apresentacao` LIKE 'user_id'")->fetch();
        if (!$colCheck) {
            $db->exec("ALTER TABLE `fichas_apresentacao` ADD COLUMN `user_id` BIGINT UNSIGNED NULL AFTER `id`, ADD INDEX `idx_user_id` (`user_id`)");
        }
        $checked = true;
    } catch (Exception $e) {}
}

ensureFichasApresentacaoTable($db);

function syncMilitaresComFichas($db) {
    try {
        // 1. Vincular fichas existentes sem user_id a usuários correspondentes (SARAM ou Nome)
        $db->exec("
            UPDATE fichas_apresentacao f
            JOIN users u ON (
                (TRIM(COALESCE(f.saram, '')) != '' AND REPLACE(REPLACE(REPLACE(f.saram, '.', ''), '-', ''), ' ', '') = REPLACE(REPLACE(REPLACE(u.saram, '.', ''), '-', ''), ' ', ''))
                OR (TRIM(COALESCE(f.nome_completo, '')) != '' AND UPPER(TRIM(f.nome_completo)) = UPPER(TRIM(u.name)))
            )
            SET f.user_id = u.id
            WHERE f.user_id IS NULL AND u.deleted_at IS NULL
        ");

        // 2. Criar ficha de apresentação pré-preenchida para todo militar ativo que ainda não possui ficha
        $db->exec("
            INSERT INTO fichas_apresentacao (
                user_id, data_apresentacao, nome_completo, nome_guerra, posto_grad, especialidade,
                identidade, cpf, emails, saram, data_nascimento, data_praca, ult_promocao
            )
            SELECT
                u.id,
                COALESCE(u.apresentacao_dtcea, DATE(u.created_at), CURDATE()),
                UPPER(TRIM(u.name)),
                UPPER(TRIM(COALESCE(u.war_name, ''))),
                UPPER(TRIM(COALESCE(u.grade, ''))),
                UPPER(TRIM(COALESCE(u.specialty, ''))),
                COALESCE(u.identidade, ''),
                COALESCE(u.cpf, ''),
                COALESCE(u.email, ''),
                COALESCE(u.saram, ''),
                u.birth_date,
                u.praca,
                u.ult_promocao
            FROM users u
            LEFT JOIN fichas_apresentacao f ON f.user_id = u.id
            WHERE u.deleted_at IS NULL
              AND TRIM(COALESCE(u.name, '')) != ''
              AND f.id IS NULL
        ");
    } catch (Exception $e) {}
}

function upsertMilitarFromFicha($db, array $data, int $existingUserId = 0): ?int {
    $nome = mb_strtoupper(trim((string)($data['nome_completo'] ?? '')), 'UTF-8');
    if ($nome === '') return null;

    $saram = trim((string)($data['saram'] ?? ''));
    $cpf = trim((string)($data['cpf'] ?? ''));
    $cleanSaram = preg_replace('/[\.\-\s\/]/', '', $saram);
    $cleanCpf = preg_replace('/[\.\-\s\/]/', '', $cpf);

    // Extrair primeiro e-mail válido da string de e-mails
    $email = '';
    $rawEmails = preg_split('/[\s,;\/]+/', trim((string)($data['emails'] ?? '')));
    foreach ($rawEmails as $candidate) {
        if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
            $email = strtolower($candidate);
            break;
        }
    }
    if ($email === '') {
        $base = $cleanSaram !== '' ? $cleanSaram : ($cleanCpf !== '' ? $cleanCpf : 'mil_' . time());
        $email = $base . '@fab.mil.br';
    }

    $foundId = 0;
    if ($existingUserId > 0) {
        $st = $db->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
        $st->execute([$existingUserId]);
        $foundId = (int)$st->fetchColumn();
    }

    if ($foundId === 0) {
        $st = $db->prepare("
            SELECT id FROM users
            WHERE (? != '' AND REPLACE(REPLACE(REPLACE(saram, '.', ''), '-', ''), ' ', '') = ?)
               OR (? != '' AND REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ?)
               OR UPPER(TRIM(name)) = ?
               OR email = ?
            LIMIT 1
        ");
        $st->execute([$cleanSaram, $cleanSaram, $cleanCpf, $cleanCpf, $nome, $email]);
        $foundId = (int)$st->fetchColumn();
    }

    $warName = mb_strtoupper(trim((string)($data['nome_guerra'] ?? '')), 'UTF-8');
    $grade = mb_strtoupper(trim((string)($data['posto_grad'] ?? '')), 'UTF-8');
    $specialty = mb_strtoupper(trim((string)($data['especialidade'] ?? '')), 'UTF-8');
    $identidade = trim((string)($data['identidade'] ?? ''));
    $birthDate = $data['data_nascimento'] ?? null;
    $praca = $data['data_praca'] ?? null;
    $ultPromocao = $data['ult_promocao'] ?? null;
    $apresentacao = $data['data_apresentacao'] ?? date('Y-m-d');

    if ($foundId > 0) {
        $upd = $db->prepare("
            UPDATE users SET
                saram = CASE WHEN ? != '' THEN ? ELSE saram END,
                name = ?,
                war_name = CASE WHEN ? != '' THEN ? ELSE war_name END,
                grade = CASE WHEN ? != '' THEN ? ELSE grade END,
                specialty = CASE WHEN ? != '' THEN ? ELSE specialty END,
                identidade = CASE WHEN ? != '' THEN ? ELSE identidade END,
                cpf = CASE WHEN ? != '' THEN ? ELSE cpf END,
                birth_date = COALESCE(?, birth_date),
                praca = COALESCE(?, praca),
                ult_promocao = COALESCE(?, ult_promocao),
                apresentacao_dtcea = COALESCE(?, apresentacao_dtcea),
                deleted_at = NULL,
                updated_at = NOW()
            WHERE id = ?
        ");
        $upd->execute([
            $saram, $saram,
            $nome,
            $warName, $warName,
            $grade, $grade,
            $specialty, $specialty,
            $identidade, $identidade,
            $cpf, $cpf,
            $birthDate,
            $praca,
            $ultPromocao,
            $apresentacao,
            $foundId
        ]);
        return $foundId;
    }

    // Garantir e-mail único antes de inserir novo militar no efetivo
    $baseEmail = $email;
    $suffix = 1;
    while (true) {
        $chk = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $chk->execute([$email]);
        if (!$chk->fetch()) break;
        $parts = explode('@', $baseEmail, 2);
        $email = $parts[0] . '_' . $suffix . '@' . ($parts[1] ?? 'fab.mil.br');
        $suffix++;
    }

    $hash = password_hash('123456', PASSWORD_DEFAULT);
    $ins = $db->prepare("
        INSERT INTO users (
            saram, name, war_name, grade, section_id, birth_date, specialty, email,
            password, is_admin, identidade, cpf, praca, ult_promocao, apresentacao_dtcea,
            escala, person_type, created_at, updated_at
        ) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, 0, 'MILITAR', NOW(), NOW())
    ");
    $ins->execute([
        $saram !== '' ? $saram : $cleanCpf,
        $nome,
        $warName,
        $grade !== '' ? $grade : 'MILITAR',
        $birthDate,
        $specialty,
        $email,
        $hash,
        $identidade,
        $cpf,
        $praca,
        $ultPromocao,
        $apresentacao
    ]);
    return (int)$db->lastInsertId();
}


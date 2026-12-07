<?php
// ficha_apresentacao.php
// Formulário Digital de Apresentação de Militar Recém-Chegado & Painel da Secretaria

require_once __DIR__ . '/auth.php';
requireSecretariaOrAdmin();

$user = getCurrentUser();
$isAuxiliarSecretaria = ($user['perfil'] === 'auxiliar');
$mode = $_GET['mode'] ?? 'panel'; // 'panel', 'kiosk', 'edit'
$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$savedId = isset($_GET['saved_id']) ? (int)$_GET['saved_id'] : 0;
$msg = $_GET['msg'] ?? '';
$highlightId = isset($_GET['highlight']) ? (int)$_GET['highlight'] : 0;
$errorMsg = '';

// Helper para converter data vazia em NULL
function parseNullableDate($val) {
    $val = trim((string)$val);
    if ($val === '') return null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) return $val;
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $val, $m)) {
        return "{$m[3]}-{$m[2]}-{$m[1]}";
    }
    return null;
}

// Processar ações POST (salvar, atualizar, excluir)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete' && isset($_POST['id'])) {
        $delId = (int)$_POST['id'];
        try {
            $stmt = $db->prepare("DELETE FROM fichas_apresentacao WHERE id = ?");
            $stmt->execute([$delId]);
            header("Location: ficha_apresentacao.php?msg=deleted");
            exit;
        } catch (PDOException $e) {
            $errorMsg = "Erro ao excluir ficha: " . $e->getMessage();
        }
    } elseif ($action === 'save' || $action === 'update') {
        $postId = (int)($_POST['id'] ?? 0);
        $returnMode = $_POST['return_mode'] ?? 'panel';

        $dataApresentacao = parseNullableDate($_POST['data_apresentacao'] ?? '') ?: date('Y-m-d');
        $nomeCompleto = trim((string)($_POST['nome_completo'] ?? ''));

        if ($nomeCompleto === '') {
            $errorMsg = "O campo Nome Completo é obrigatório.";
        } else {
            // Montar array de dependentes
            $depNomes = $_POST['dep_nome'] ?? [];
            $depParentescos = $_POST['dep_parentesco'] ?? [];
            $depNascimentos = $_POST['dep_nascimento'] ?? [];
            $dependentes = [];
            $maxDeps = max(count($depNomes), count($depParentescos), count($depNascimentos));
            for ($i = 0; $i < $maxDeps; $i++) {
                $dn = trim((string)($depNomes[$i] ?? ''));
                $dp = trim((string)($depParentescos[$i] ?? ''));
                $dd = trim((string)($depNascimentos[$i] ?? ''));
                if ($dn !== '' || $dp !== '' || $dd !== '') {
                    $dependentes[] = [
                        'nome' => $dn,
                        'parentesco' => $dp,
                        'data_nascimento' => $dd
                    ];
                }
            }

            $params = [
                $dataApresentacao,
                mb_strtoupper($nomeCompleto, 'UTF-8'),
                mb_strtoupper(trim((string)($_POST['nome_guerra'] ?? '')), 'UTF-8'),
                mb_strtoupper(trim((string)($_POST['posto_grad'] ?? '')), 'UTF-8'),
                mb_strtoupper(trim((string)($_POST['especialidade'] ?? '')), 'UTF-8'),
                trim((string)($_POST['endereco'] ?? '')),
                trim((string)($_POST['cidade'] ?? '')),
                trim((string)($_POST['cep'] ?? '')),
                trim((string)($_POST['tel_fixo'] ?? '')),
                trim((string)($_POST['tel_celular'] ?? '')),
                trim((string)($_POST['tel_recado'] ?? '')),
                trim((string)($_POST['responsavel_recado'] ?? '')),
                trim((string)($_POST['identidade'] ?? '')),
                trim((string)($_POST['cpf'] ?? '')),
                trim((string)($_POST['emails'] ?? '')),
                trim((string)($_POST['saram'] ?? '')),
                trim((string)($_POST['banco_nome'] ?? '')),
                trim((string)($_POST['banco_numero'] ?? '')),
                trim((string)($_POST['agencia'] ?? '')),
                trim((string)($_POST['conta_corrente'] ?? '')),
                json_encode($dependentes, JSON_UNESCAPED_UNICODE),
                trim((string)($_POST['rc_ra'] ?? '')),
                in_array($_POST['vacina_covid'] ?? '', ['Sim', 'Não']) ? $_POST['vacina_covid'] : '',
                trim((string)($_POST['vacina_covid_doses'] ?? '')),
                trim((string)($_POST['pis_pasep'] ?? '')),
                mb_strtoupper(trim((string)($_POST['tipo_sanguineo'] ?? '')), 'UTF-8'),
                mb_strtoupper(trim((string)($_POST['antiga_om'] ?? '')), 'UTF-8'),
                in_array($_POST['arranchado'] ?? '', ['Sim', 'Não']) ? $_POST['arranchado'] : '',
                trim((string)($_POST['telefone_antiga_om'] ?? '')),
                parseNullableDate($_POST['data_nascimento'] ?? ''),
                parseNullableDate($_POST['data_praca'] ?? ''),
                parseNullableDate($_POST['ult_promocao'] ?? ''),
                trim((string)($_POST['acidente_avisar_nome'] ?? '')),
                trim((string)($_POST['acidente_parentesco'] ?? '')),
                trim((string)($_POST['acidente_endereco'] ?? '')),
                trim((string)($_POST['acidente_tel_fixo'] ?? '')),
                trim((string)($_POST['acidente_tel_celular'] ?? '')),
                in_array($_POST['restricao_medicamento'] ?? '', ['Sim', 'Não']) ? $_POST['restricao_medicamento'] : '',
                trim((string)($_POST['restricao_medicamento_qual'] ?? '')),
            ];

            $fichaDataForSync = [
                'data_apresentacao' => $dataApresentacao,
                'nome_completo'     => mb_strtoupper($nomeCompleto, 'UTF-8'),
                'nome_guerra'       => mb_strtoupper(trim((string)($_POST['nome_guerra'] ?? '')), 'UTF-8'),
                'posto_grad'        => mb_strtoupper(trim((string)($_POST['posto_grad'] ?? '')), 'UTF-8'),
                'especialidade'     => mb_strtoupper(trim((string)($_POST['especialidade'] ?? '')), 'UTF-8'),
                'identidade'        => trim((string)($_POST['identidade'] ?? '')),
                'cpf'               => trim((string)($_POST['cpf'] ?? '')),
                'emails'            => trim((string)($_POST['emails'] ?? '')),
                'saram'             => trim((string)($_POST['saram'] ?? '')),
                'data_nascimento'   => parseNullableDate($_POST['data_nascimento'] ?? ''),
                'data_praca'        => parseNullableDate($_POST['data_praca'] ?? ''),
                'ult_promocao'      => parseNullableDate($_POST['ult_promocao'] ?? ''),
            ];

            try {
                if ($action === 'update' && $postId > 0) {
                    $stUid = $db->prepare("SELECT user_id FROM fichas_apresentacao WHERE id = ?");
                    $stUid->execute([$postId]);
                    $existingUid = (int)$stUid->fetchColumn();
                    $linkedUserId = upsertMilitarFromFicha($db, $fichaDataForSync, $existingUid);

                    $params[] = $linkedUserId;
                    $params[] = $postId;
                    $stmt = $db->prepare("UPDATE fichas_apresentacao SET
                        data_apresentacao = ?, nome_completo = ?, nome_guerra = ?, posto_grad = ?, especialidade = ?,
                        endereco = ?, cidade = ?, cep = ?, tel_fixo = ?, tel_celular = ?, tel_recado = ?, responsavel_recado = ?,
                        identidade = ?, cpf = ?, emails = ?, saram = ?, banco_nome = ?, banco_numero = ?, agencia = ?, conta_corrente = ?,
                        dependentes = ?, rc_ra = ?, vacina_covid = ?, vacina_covid_doses = ?, pis_pasep = ?, tipo_sanguineo = ?,
                        antiga_om = ?, arranchado = ?, telefone_antiga_om = ?, data_nascimento = ?, data_praca = ?, ult_promocao = ?,
                        acidente_avisar_nome = ?, acidente_parentesco = ?, acidente_endereco = ?, acidente_tel_fixo = ?, acidente_tel_celular = ?,
                        restricao_medicamento = ?, restricao_medicamento_qual = ?, user_id = ?
                        WHERE id = ?");
                    $stmt->execute($params);
                    header("Location: ficha_apresentacao.php?msg=updated&highlight=" . $postId);
                    exit;
                } else {
                    $linkedUserId = upsertMilitarFromFicha($db, $fichaDataForSync, 0);
                    $params[] = $user['id'];
                    $params[] = $linkedUserId;
                    $stmt = $db->prepare("INSERT INTO fichas_apresentacao (
                        data_apresentacao, nome_completo, nome_guerra, posto_grad, especialidade,
                        endereco, cidade, cep, tel_fixo, tel_celular, tel_recado, responsavel_recado,
                        identidade, cpf, emails, saram, banco_nome, banco_numero, agencia, conta_corrente,
                        dependentes, rc_ra, vacina_covid, vacina_covid_doses, pis_pasep, tipo_sanguineo,
                        antiga_om, arranchado, telefone_antiga_om, data_nascimento, data_praca, ult_promocao,
                        acidente_avisar_nome, acidente_parentesco, acidente_endereco, acidente_tel_fixo, acidente_tel_celular,
                        restricao_medicamento, restricao_medicamento_qual, registrado_por, user_id
                    ) VALUES (" . implode(',', array_fill(0, 41, '?')) . ")");
                    $stmt->execute($params);
                    $newId = (int)$db->lastInsertId();
                    if ($returnMode === 'kiosk') {
                        header("Location: ficha_apresentacao.php?mode=kiosk&saved_id=" . $newId);
                    } else {
                        header("Location: ficha_apresentacao.php?msg=created&highlight=" . $newId);
                    }
                    exit;
                }
            } catch (PDOException $e) {
                $errorMsg = "Erro ao salvar ficha: " . $e->getMessage();
            }
        }
    }
}

// Carregar ficha para edição se necessário
$fichaEdit = null;
$dependentesEdit = [];
if ($mode === 'edit' && $editId > 0) {
    $stmt = $db->prepare("SELECT * FROM fichas_apresentacao WHERE id = ?");
    $stmt->execute([$editId]);
    $fichaEdit = $stmt->fetch();
    if (!$fichaEdit) {
        header("Location: ficha_apresentacao.php?msg=notfound");
        exit;
    }
    if (!empty($fichaEdit['dependentes'])) {
        $decoded = json_decode($fichaEdit['dependentes'], true);
        if (is_array($decoded)) $dependentesEdit = $decoded;
    }
}

// Carregar ficha recém-salva no modo quiosque (apenas para exibir o nome na confirmação)
$fichaSaved = null;
if ($mode === 'kiosk' && $savedId > 0) {
    $stmt = $db->prepare("SELECT id, nome_completo, nome_guerra, posto_grad, data_apresentacao FROM fichas_apresentacao WHERE id = ?");
    $stmt->execute([$savedId]);
    $fichaSaved = $stmt->fetch();
}

// Buscar lista de fichas para o Painel da Secretaria
$search = trim((string)($_GET['q'] ?? ''));
$fichas = [];
if ($mode === 'panel') {
    syncMilitaresComFichas($db);

    if ($search !== '') {
        $like = '%' . $search . '%';
        $stmt = $db->prepare("
            SELECT f.*, u.war_name AS reg_war_name, u.grade AS reg_grade
            FROM fichas_apresentacao f
            LEFT JOIN users u ON f.registrado_por = u.id
            WHERE f.nome_completo LIKE ? OR f.nome_guerra LIKE ? OR f.saram LIKE ? OR f.posto_grad LIKE ?
            ORDER BY f.nome_completo ASC, f.id DESC
        ");
        $stmt->execute([$like, $like, $like, $like]);
    } else {
        $stmt = $db->query("
            SELECT f.*, u.war_name AS reg_war_name, u.grade AS reg_grade
            FROM fichas_apresentacao f
            LEFT JOIN users u ON f.registrado_por = u.id
            ORDER BY f.created_at DESC, f.nome_completo ASC
            LIMIT 500
        ");
    }
    $fichas = $stmt->fetchAll();
}

function fval($arr, $key, $default = '') {
    return htmlspecialchars((string)($arr[$key] ?? $default), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="favicon-96x96.png" sizes="96x96" />
    <link rel="shortcut icon" href="favicon.ico" />
    <title>Ficha de Apresentação - DTCEA-SJ</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .ssti-container {
            max-width: 1180px;
            margin: 28px auto;
            padding: 0 20px 50px;
        }
        .ssti-hero {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            color: #fff;
            border-radius: 14px;
            padding: 24px 28px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            box-shadow: var(--shadow-lg);
            margin-bottom: 24px;
            border-bottom: 4px solid var(--accent);
        }
        .ssti-hero h2 {
            font-size: 1.45rem;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .ssti-hero p {
            font-size: 0.92rem;
            color: rgba(255,255,255,0.86);
        }
        .ssti-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .btn-gold {
            background: linear-gradient(135deg, var(--accent) 0%, #E5AE0F 100%);
            color: var(--primary-dark);
            font-weight: 700;
            padding: 11px 20px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95rem;
            box-shadow: 0 4px 12px rgba(254, 193, 17, 0.35);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-gold:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(254, 193, 17, 0.45);
        }
        .btn-outline-light {
            background: rgba(255,255,255,0.12);
            color: #fff;
            border: 1px solid rgba(255,255,255,0.35);
            padding: 10px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-outline-light:hover {
            background: rgba(255,255,255,0.22);
        }
        .card-panel {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }
        .panel-toolbar {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #F8FAFC;
        }
        .search-form {
            display: flex;
            gap: 8px;
            flex: 1;
            max-width: 480px;
        }
        .search-form input {
            flex: 1;
            padding: 9px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.92rem;
        }
        .btn-sm {
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 0.84rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: opacity 0.2s;
        }
        .btn-sm:hover { opacity: 0.9; }
        .btn-pdf { background: #C53030; color: #fff; }
        .btn-edit { background: #2B6CB0; color: #fff; }
        .btn-del { background: #EDF2F7; color: #C53030; border: 1px solid #FED7D7; }
        .btn-secondary-solid { background: var(--primary); color: #fff; padding: 9px 16px; border-radius: 8px; border: none; cursor: pointer; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .table-wrap { overflow-x: auto; }
        table.fichas-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.92rem;
        }
        table.fichas-table th {
            background: #F1F5F9;
            color: var(--primary-dark);
            text-align: left;
            padding: 12px 16px;
            font-weight: 700;
            border-bottom: 2px solid var(--border);
            white-space: nowrap;
        }
        table.fichas-table td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }
        table.fichas-table tr.row-highlight {
            background-color: #FEFCE8;
        }
        .badge-posto {
            display: inline-block;
            background: #EBF8FF;
            color: var(--primary);
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 6px;
            font-size: 0.82rem;
        }

        /* Formulário Digital */
        .kiosk-topbar {
            background: var(--primary);
            color: #fff;
            border-bottom: 4px solid var(--accent);
            padding: 14px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .kiosk-topbar .brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .kiosk-topbar img { height: 46px; }
        .kiosk-topbar h1 { font-size: 1.15rem; text-transform: uppercase; letter-spacing: 0.4px; }
        .kiosk-topbar p { font-size: 0.82rem; color: var(--accent); }

        .form-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 26px 28px;
            box-shadow: var(--shadow);
            margin-bottom: 22px;
        }
        .section-heading {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--primary);
            border-bottom: 2px solid var(--accent);
            padding-bottom: 6px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .grid-form {
            display: grid;
            grid-template-columns: repeat(12, 1fr);
            gap: 14px 16px;
        }
        .col-12 { grid-column: span 12; }
        .col-8 { grid-column: span 8; }
        .col-6 { grid-column: span 6; }
        .col-4 { grid-column: span 4; }
        .col-3 { grid-column: span 3; }
        .col-2 { grid-column: span 2; }
        @media (max-width: 768px) {
            .col-8, .col-6, .col-4, .col-3, .col-2 { grid-column: span 12; }
        }
        .field-box label {
            display: block;
            font-size: 0.84rem;
            font-weight: 600;
            color: #334155;
            margin-bottom: 5px;
        }
        .field-box input[type="text"],
        .field-box input[type="email"],
        .field-box input[type="date"],
        .field-box select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #CBD5E1;
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.94rem;
            background: #fff;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .field-box input:focus, .field-box select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(0, 47, 108, 0.12);
        }
        .radio-group {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 9px 12px;
            border: 1px solid #CBD5E1;
            border-radius: 8px;
            background: #F8FAFC;
        }
        .radio-group label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin: 0;
            cursor: pointer;
            font-weight: 500;
        }
        .dep-row {
            display: grid;
            grid-template-columns: 5fr 3fr 3fr 1fr;
            gap: 10px;
            align-items: end;
            margin-bottom: 10px;
            padding: 10px;
            background: #F8FAFC;
            border: 1px solid var(--border);
            border-radius: 8px;
        }
        @media (max-width: 768px) {
            .dep-row { grid-template-columns: 1fr; }
        }
        .alert-banner {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .alert-success { background: #F0FFF4; border: 1px solid #9AE6B4; color: #22543D; }
        .alert-error { background: #FFF5F5; border: 1px solid #FEB2B2; color: #822727; }
        .kiosk-success-box {
            background: #fff;
            border: 2px solid #38A169;
            border-radius: 16px;
            padding: 36px 28px;
            text-align: center;
            max-width: 680px;
            margin: 40px auto;
            box-shadow: var(--shadow-lg);
        }
        .kiosk-success-box h2 { color: #22543D; margin-bottom: 10px; font-size: 1.5rem; }
        .kiosk-success-box p { color: #4A5568; margin-bottom: 24px; }
        .kiosk-success-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
        }
    </style>
</head>
<body>

<?php if ($mode === 'kiosk'): ?>
    <!-- Barra limpa do Modo Quiosque (Preenchimento pelo Militar) -->
    <header class="kiosk-topbar">
        <div class="brand">
            <img src="dtcea_sj_logo.png" alt="Logo DTCEA-SJ">
            <div>
                <h1>DTCEA-SJ — Dados Pessoais de Apresentação</h1>
                <p>Preenchimento digital do militar recém-chegado à Unidade</p>
            </div>
        </div>
        <a href="ficha_apresentacao.php" class="btn-outline-light" title="Área da Secretaria">
            ← Painel da Secretaria
        </a>
    </header>
<?php else: ?>
    <!-- Navbar Padrão do Sistema -->
    <header class="navbar">
        <div class="nav-brand">
            <img src="dtcea_sj_logo.png" alt="Logo DTCEA-SJ" class="nav-logo">
            <div class="nav-title">
                <h1>DTCEA-SJ</h1>
                <p>Força Aérea Brasileira</p>
            </div>
        </div>
        <nav class="nav-menu">
            <?php if (!$isAuxiliarSecretaria): ?>
                <?php if ($user['perfil'] === 'admin'): ?>
                    <a href="visaogeral.php" class="nav-link">Visão Geral</a>
                <?php endif; ?>
                <?php if (in_array($user['perfil'], ['encarregado', 'admin'])): ?>
                    <a href="index.php" class="nav-link">Lançar Chamada</a>
                <?php endif; ?>
                <?php if (in_array($user['perfil'], ['chefia', 'admin'])): ?>
                    <a href="dashboard.php" class="nav-link">Painel da Chefia</a>
                <?php endif; ?>
                <a href="tarefas.php" class="nav-link">Prazos e Entregas</a>
                <?php if ($user['perfil'] === 'admin'): ?>
                    <a href="admin.php" class="nav-link">Administração</a>
                <?php endif; ?>
            <?php endif; ?>
            <a href="ficha_apresentacao.php" class="nav-link active">Ficha de Apresentação</a>
            <div class="user-info" style="display:flex; align-items:center; gap:10px; margin-left:10px; font-size:0.88rem;">
                <span><?= sanitize($user['nome']) ?> (<?= sanitize($user['secao'] ?: strtoupper($user['perfil'])) ?>)</span>
                <a href="logout.php" class="nav-link" style="background: rgba(255,255,255,0.12); padding:6px 12px;">Sair</a>
            </div>
        </nav>
    </header>
<?php endif; ?>

<main class="ssti-container">

    <?php if ($errorMsg): ?>
        <div class="alert-banner alert-error">
            <span><?= sanitize($errorMsg) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($mode === 'kiosk' && $savedId > 0 && $fichaSaved): ?>
        <!-- Tela de Confirmação pós-preenchimento no Quiosque -->
        <div class="kiosk-success-box">
            <div style="font-size: 3rem; margin-bottom: 10px;">✅</div>
            <h2>Ficha de Apresentação Registrada!</h2>
            <p>
                Obrigado, <strong><?= sanitize(trim(($fichaSaved['posto_grad'] ? $fichaSaved['posto_grad'] . ' ' : '') . ($fichaSaved['nome_guerra'] ?: $fichaSaved['nome_completo']))) ?></strong>.<br>
                Seus dados foram salvos com sucesso. Por favor, informe à <strong>Secretaria</strong> para impressão ou emissão do PDF.
            </p>
            <div class="kiosk-success-actions">
                <a href="ficha_apresentacao_pdf.php?id=<?= (int)$fichaSaved['id'] ?>&print=1" target="_blank" class="btn-sm btn-secondary-solid" style="padding:12px 22px; font-size:1rem;">
                    🖨️ Imprimir Ficha
                </a>
                <a href="ficha_apresentacao_pdf.php?id=<?= (int)$fichaSaved['id'] ?>" target="_blank" class="btn-sm btn-pdf" style="padding:12px 22px; font-size:1rem;">
                    📄 Gerar PDF da Ficha
                </a>
                <a href="ficha_apresentacao.php?mode=kiosk" class="btn-gold">
                    + Preencher Outra Ficha
                </a>
                <a href="ficha_apresentacao.php" class="btn-secondary-solid">
                    Ir para Painel da Secretaria
                </a>
            </div>
        </div>

    <?php elseif ($mode === 'kiosk' || $mode === 'edit'): ?>
        <!-- Formulário Digital de Apresentação -->
        <?php
            $isEdit = ($mode === 'edit' && $fichaEdit);
            $f = $isEdit ? $fichaEdit : [];
            $deps = $isEdit && !empty($dependentesEdit) ? $dependentesEdit : [['nome' => '', 'parentesco' => '', 'data_nascimento' => '']];
        ?>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; flex-wrap:wrap; gap:10px;">
            <div>
                <h2 style="color:var(--primary); font-size:1.35rem;">
                    <?= $isEdit ? 'Editar Ficha de Apresentação #' . (int)$f['id'] : 'Formulário Digital — Dados Pessoais de Apresentação' ?>
                </h2>
                <p style="color:var(--text-muted); font-size:0.9rem;">
                    Preencha todos os campos aplicáveis com atenção. Ao finalizar, clique em <strong>Salvar Ficha</strong>.
                </p>
            </div>
            <?php if ($isEdit): ?>
                <a href="ficha_apresentacao_pdf.php?id=<?= (int)$f['id'] ?>" target="_blank" class="btn-sm btn-pdf" style="padding:10px 18px; font-size:0.92rem;">
                    📄 Gerar PDF
                </a>
            <?php endif; ?>
        </div>

        <form method="POST" action="ficha_apresentacao.php<?= $mode === 'kiosk' ? '?mode=kiosk' : '' ?>">
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'save' ?>">
            <input type="hidden" name="return_mode" value="<?= $mode === 'kiosk' ? 'kiosk' : 'panel' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
            <?php endif; ?>

            <!-- Seção 1: Dados Militares e Apresentação -->
            <div class="form-card">
                <div class="section-heading">1. Dados Militares e Apresentação na OM</div>
                <div class="grid-form">
                    <div class="field-box col-3">
                        <label for="data_apresentacao">Data de Apresentação na OM *</label>
                        <input type="date" id="data_apresentacao" name="data_apresentacao" value="<?= fval($f, 'data_apresentacao', date('Y-m-d')) ?>" required>
                    </div>
                    <div class="field-box col-3">
                        <label for="posto_grad">Posto / Graduação</label>
                        <input type="text" id="posto_grad" name="posto_grad" list="lista_postos" placeholder="Ex: 3S, CB, S1, 1T" value="<?= fval($f, 'posto_grad') ?>">
                        <datalist id="lista_postos">
                            <option value="TB"><option value="MB"><option value="BG">
                            <option value="CL"><option value="TC"><option value="MJ">
                            <option value="CP"><option value="1T"><option value="2T"><option value="AP">
                            <option value="SO"><option value="1S"><option value="2S"><option value="3S">
                            <option value="CB"><option value="S1"><option value="S2">
                        </datalist>
                    </div>
                    <div class="field-box col-3">
                        <label for="especialidade">Especialidade</label>
                        <input type="text" id="especialidade" name="especialidade" placeholder="Ex: SIN, BCT, SAI, SAD" value="<?= fval($f, 'especialidade') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="saram">SARAM</label>
                        <input type="text" id="saram" name="saram" placeholder="Ex: 123.456-7" value="<?= fval($f, 'saram') ?>">
                    </div>

                    <div class="field-box col-8">
                        <label for="nome_completo">Nome Completo *</label>
                        <input type="text" id="nome_completo" name="nome_completo" placeholder="Nome completo sem abreviações" value="<?= fval($f, 'nome_completo') ?>" required>
                    </div>
                    <div class="field-box col-4">
                        <label for="nome_guerra">Nome de Guerra</label>
                        <input type="text" id="nome_guerra" name="nome_guerra" placeholder="Nome de Guerra" value="<?= fval($f, 'nome_guerra') ?>">
                    </div>

                    <div class="field-box col-4">
                        <label for="antiga_om">Antiga OM</label>
                        <input type="text" id="antiga_om" name="antiga_om" placeholder="Ex: CINDACTA I, EEAR, BASP" value="<?= fval($f, 'antiga_om') ?>">
                    </div>
                    <div class="field-box col-4">
                        <label for="telefone_antiga_om">Telefone (Antiga OM)</label>
                        <input type="text" id="telefone_antiga_om" name="telefone_antiga_om" class="mask-phone" placeholder="(00) 0000-0000" value="<?= fval($f, 'telefone_antiga_om') ?>">
                    </div>
                    <div class="field-box col-4">
                        <label>Arranchado</label>
                        <div class="radio-group">
                            <label><input type="radio" name="arranchado" value="Sim" <?= (($f['arranchado'] ?? '') === 'Sim') ? 'checked' : '' ?>> Sim</label>
                            <label><input type="radio" name="arranchado" value="Não" <?= (($f['arranchado'] ?? '') === 'Não') ? 'checked' : '' ?>> Não</label>
                        </div>
                    </div>

                    <div class="field-box col-4">
                        <label for="data_nascimento">Data de Nascimento</label>
                        <input type="date" id="data_nascimento" name="data_nascimento" value="<?= fval($f, 'data_nascimento') ?>">
                    </div>
                    <div class="field-box col-4">
                        <label for="data_praca">Data de Praça</label>
                        <input type="date" id="data_praca" name="data_praca" value="<?= fval($f, 'data_praca') ?>">
                    </div>
                    <div class="field-box col-4">
                        <label for="ult_promocao">Última Promoção</label>
                        <input type="date" id="ult_promocao" name="ult_promocao" value="<?= fval($f, 'ult_promocao') ?>">
                    </div>
                </div>
            </div>

            <!-- Seção 2: Endereço e Contatos -->
            <div class="form-card">
                <div class="section-heading">2. Endereço e Contatos Pessoais</div>
                <div class="grid-form">
                    <div class="field-box col-12">
                        <label for="endereco">Endereço Completo</label>
                        <input type="text" id="endereco" name="endereco" placeholder="Rua, número, complemento, bairro" value="<?= fval($f, 'endereco') ?>">
                    </div>
                    <div class="field-box col-8">
                        <label for="cidade">Cidade / UF</label>
                        <input type="text" id="cidade" name="cidade" placeholder="Ex: São José dos Campos - SP" value="<?= fval($f, 'cidade') ?>">
                    </div>
                    <div class="field-box col-4">
                        <label for="cep">CEP</label>
                        <input type="text" id="cep" name="cep" class="mask-cep" placeholder="00000-000" value="<?= fval($f, 'cep') ?>">
                    </div>

                    <div class="field-box col-3">
                        <label for="tel_fixo">Tel. Fixo</label>
                        <input type="text" id="tel_fixo" name="tel_fixo" class="mask-phone" placeholder="(00) 0000-0000" value="<?= fval($f, 'tel_fixo') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="tel_celular">Tel. Celular</label>
                        <input type="text" id="tel_celular" name="tel_celular" class="mask-phone" placeholder="(00) 00000-0000" value="<?= fval($f, 'tel_celular') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="tel_recado">Tel. P/ Recado</label>
                        <input type="text" id="tel_recado" name="tel_recado" class="mask-phone" placeholder="(00) 00000-0000" value="<?= fval($f, 'tel_recado') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="responsavel_recado">Responsável (Recado)</label>
                        <input type="text" id="responsavel_recado" name="responsavel_recado" placeholder="Nome do contato" value="<?= fval($f, 'responsavel_recado') ?>">
                    </div>

                    <div class="field-box col-12">
                        <label for="emails">E-mails (FAB e/ou Pessoal)</label>
                        <input type="text" id="emails" name="emails" placeholder="Ex: fulano@fab.mil.br / fulano@gmail.com" value="<?= fval($f, 'emails') ?>">
                    </div>
                </div>
            </div>

            <!-- Seção 3: Documentos, Dados Bancários e Saúde -->
            <div class="form-card">
                <div class="section-heading">3. Documentos, Dados Bancários e Saúde</div>
                <div class="grid-form">
                    <div class="field-box col-3">
                        <label for="identidade">Identidade (RG / Mil.)</label>
                        <input type="text" id="identidade" name="identidade" value="<?= fval($f, 'identidade') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="cpf">CPF</label>
                        <input type="text" id="cpf" name="cpf" class="mask-cpf" placeholder="000.000.000-00" value="<?= fval($f, 'cpf') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="pis_pasep">PIS / PASEP</label>
                        <input type="text" id="pis_pasep" name="pis_pasep" value="<?= fval($f, 'pis_pasep') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="rc_ra">RC / RA</label>
                        <input type="text" id="rc_ra" name="rc_ra" value="<?= fval($f, 'rc_ra') ?>">
                    </div>

                    <div class="field-box col-3">
                        <label for="banco_nome">Banco Nome</label>
                        <input type="text" id="banco_nome" name="banco_nome" placeholder="Ex: Banco do Brasil" value="<?= fval($f, 'banco_nome') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="banco_numero">Banco nº</label>
                        <input type="text" id="banco_numero" name="banco_numero" placeholder="Ex: 001" value="<?= fval($f, 'banco_numero') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="agencia">Agência</label>
                        <input type="text" id="agencia" name="agencia" placeholder="Ex: 1234-5" value="<?= fval($f, 'agencia') ?>">
                    </div>
                    <div class="field-box col-3">
                        <label for="conta_corrente">C/C (Conta Corrente)</label>
                        <input type="text" id="conta_corrente" name="conta_corrente" placeholder="Ex: 12345-6" value="<?= fval($f, 'conta_corrente') ?>">
                    </div>

                    <div class="field-box col-3">
                        <label for="tipo_sanguineo">Tipo Sanguíneo</label>
                        <select id="tipo_sanguineo" name="tipo_sanguineo">
                            <option value="">Selecione...</option>
                            <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $ts): ?>
                                <option value="<?= $ts ?>" <?= (($f['tipo_sanguineo'] ?? '') === $ts) ? 'selected' : '' ?>><?= $ts ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field-box col-5">
                        <label>Vacina COVID</label>
                        <div class="radio-group">
                            <label><input type="radio" name="vacina_covid" value="Sim" <?= (($f['vacina_covid'] ?? '') === 'Sim') ? 'checked' : '' ?>> Sim</label>
                            <label><input type="radio" name="vacina_covid" value="Não" <?= (($f['vacina_covid'] ?? '') === 'Não') ? 'checked' : '' ?>> Não</label>
                        </div>
                    </div>
                    <div class="field-box col-4">
                        <label for="vacina_covid_doses">Quantas doses?</label>
                        <input type="text" id="vacina_covid_doses" name="vacina_covid_doses" placeholder="Ex: 3 doses" value="<?= fval($f, 'vacina_covid_doses') ?>">
                    </div>

                    <div class="field-box col-4">
                        <label>Possui alguma restrição a medicamentos?</label>
                        <div class="radio-group">
                            <label><input type="radio" name="restricao_medicamento" value="Sim" <?= (($f['restricao_medicamento'] ?? '') === 'Sim') ? 'checked' : '' ?>> Sim</label>
                            <label><input type="radio" name="restricao_medicamento" value="Não" <?= (($f['restricao_medicamento'] ?? '') === 'Não') ? 'checked' : '' ?>> Não</label>
                        </div>
                    </div>
                    <div class="field-box col-8">
                        <label for="restricao_medicamento_qual">Qual?</label>
                        <input type="text" id="restricao_medicamento_qual" name="restricao_medicamento_qual" placeholder="Especifique caso tenha marcado Sim" value="<?= fval($f, 'restricao_medicamento_qual') ?>">
                    </div>
                </div>
            </div>

            <!-- Seção 4: Dependentes -->
            <div class="form-card">
                <div class="section-heading" style="justify-content:space-between;">
                    <span>4. Dependentes</span>
                    <button type="button" id="btn-add-dep" class="btn-sm btn-secondary-solid" style="padding:6px 12px; font-size:0.82rem;">+ Adicionar Dependente</button>
                </div>
                <div id="dependentes-list">
                    <?php foreach ($deps as $dep): ?>
                        <div class="dep-row">
                            <div class="field-box">
                                <label>Nome Completo do Dependente</label>
                                <input type="text" name="dep_nome[]" placeholder="Nome do dependente" value="<?= htmlspecialchars($dep['nome'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field-box">
                                <label>Parentesco</label>
                                <input type="text" name="dep_parentesco[]" list="lista_parentescos" placeholder="Ex: Cônjuge, Filho(a)" value="<?= htmlspecialchars($dep['parentesco'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="field-box">
                                <label>Data Nascimento</label>
                                <input type="date" name="dep_nascimento[]" value="<?= htmlspecialchars($dep['data_nascimento'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div style="text-align:right;">
                                <button type="button" class="btn-sm btn-del btn-rem-dep" title="Remover linha">✕</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <datalist id="lista_parentescos">
                    <option value="Cônjuge"><option value="Companheiro(a)"><option value="Filho(a)">
                    <option value="Enteado(a)"><option value="Mãe"><option value="Pai">
                </datalist>
            </div>

            <!-- Seção 5: Em caso de ACIDENTE -->
            <div class="form-card">
                <div class="section-heading">5. Em caso de ACIDENTE avisar a</div>
                <div class="grid-form">
                    <div class="field-box col-8">
                        <label for="acidente_avisar_nome">Nome completo do contato de emergência</label>
                        <input type="text" id="acidente_avisar_nome" name="acidente_avisar_nome" value="<?= fval($f, 'acidente_avisar_nome') ?>">
                    </div>
                    <div class="field-box col-4">
                        <label for="acidente_parentesco">Grau de Parentesco</label>
                        <input type="text" id="acidente_parentesco" name="acidente_parentesco" placeholder="Ex: Esposa, Pai, Mãe" value="<?= fval($f, 'acidente_parentesco') ?>">
                    </div>
                    <div class="field-box col-12">
                        <label for="acidente_endereco">Endereço</label>
                        <input type="text" id="acidente_endereco" name="acidente_endereco" value="<?= fval($f, 'acidente_endereco') ?>">
                    </div>
                    <div class="field-box col-6">
                        <label for="acidente_tel_fixo">Telefone Fixo</label>
                        <input type="text" id="acidente_tel_fixo" name="acidente_tel_fixo" class="mask-phone" placeholder="(00) 0000-0000" value="<?= fval($f, 'acidente_tel_fixo') ?>">
                    </div>
                    <div class="field-box col-6">
                        <label for="acidente_tel_celular">Tel. Celular</label>
                        <input type="text" id="acidente_tel_celular" name="acidente_tel_celular" class="mask-phone" placeholder="(00) 00000-0000" value="<?= fval($f, 'acidente_tel_celular') ?>">
                    </div>
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:12px;">
                <a href="ficha_apresentacao.php" class="btn-sm" style="background:#E2E8F0; color:#2D3748; padding:12px 20px; font-size:0.95rem;">Cancelar</a>
                <button type="submit" class="btn-gold" style="padding:12px 28px; font-size:1rem;">
                    💾 <?= $isEdit ? 'Atualizar Ficha' : 'Enviar Ficha de Apresentação' ?>
                </button>
            </div>
        </form>

    <?php else: ?>
        <!-- Painel da Secretaria -->
        <div class="ssti-hero">
            <div>
                <h2>📋 Ficha Digital de Apresentação — Secretaria</h2>
                <p>Gerencie as fichas preenchidas pelos militares recém-chegados ou abra o modo quiosque para o usuário preencher.</p>
            </div>
            <div class="ssti-actions">
                <a href="ficha_apresentacao.php?mode=kiosk" class="btn-gold">
                    🖥️ Abrir Formulário para Preenchimento (Modo Quiosque)
                </a>
            </div>
        </div>

        <?php if ($msg === 'created'): ?>
            <div class="alert-banner alert-success">
                <span>Ficha salva com sucesso! Clique em <strong>Gerar PDF</strong> na linha destacada abaixo.</span>
            </div>
        <?php elseif ($msg === 'updated'): ?>
            <div class="alert-banner alert-success">
                <span>Ficha atualizada com sucesso!</span>
            </div>
        <?php elseif ($msg === 'deleted'): ?>
            <div class="alert-banner alert-success">
                <span>Ficha removida com sucesso.</span>
            </div>
        <?php endif; ?>

        <div class="card-panel">
            <div class="panel-toolbar">
                <form method="GET" action="ficha_apresentacao.php" class="search-form">
                    <input type="text" name="q" placeholder="Buscar por nome, nome de guerra, SARAM ou posto..." value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn-secondary-solid">Buscar</button>
                    <?php if ($search !== ''): ?>
                        <a href="ficha_apresentacao.php" class="btn-sm" style="background:#E2E8F0; color:#2D3748; padding:9px 14px;">Limpar</a>
                    <?php endif; ?>
                </form>
                <span style="font-size:0.88rem; color:var(--text-muted); font-weight:600;">
                    Total listado: <?= count($fichas) ?> ficha(s)
                </span>
            </div>

            <div class="table-wrap">
                <table class="fichas-table">
                    <thead>
                        <tr>
                            <th>Apres. na OM</th>
                            <th>Posto / Esp.</th>
                            <th>Nome de Guerra / Completo</th>
                            <th>SARAM</th>
                            <th>Celular</th>
                            <th>Registrado em</th>
                            <th style="text-align:right;">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($fichas)): ?>
                            <tr>
                                <td colspan="7" style="text-align:center; padding:36px; color:var(--text-muted);">
                                    Nenhuma ficha de apresentação cadastrada ainda.<br>
                                    Clique em <strong>"Abrir Formulário para Preenchimento (Modo Quiosque)"</strong> para iniciar um teste.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($fichas as $item): ?>
                                <tr class="<?= ($highlightId === (int)$item['id']) ? 'row-highlight' : '' ?>">
                                    <td style="white-space:nowrap;">
                                        <?= $item['data_apresentacao'] ? date('d/m/Y', strtotime($item['data_apresentacao'])) : '-' ?>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <span class="badge-posto">
                                            <?= sanitize(trim($item['posto_grad'] . ' ' . $item['especialidade'])) ?: '-' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($item['nome_guerra'])): ?>
                                            <strong><?= sanitize($item['nome_guerra']) ?></strong><br>
                                            <span style="font-size:0.82rem; color:var(--text-muted);"><?= sanitize($item['nome_completo']) ?></span>
                                        <?php else: ?>
                                            <strong><?= sanitize($item['nome_completo']) ?></strong>
                                        <?php endif; ?>
                                    </td>
                                    <td style="white-space:nowrap;"><?= sanitize($item['saram'] ?: '-') ?></td>
                                    <td style="white-space:nowrap;"><?= sanitize($item['tel_celular'] ?: '-') ?></td>
                                    <td style="white-space:nowrap; font-size:0.82rem; color:var(--text-muted);">
                                        <?= $item['created_at'] ? date('d/m/Y H:i', strtotime($item['created_at'])) : '-' ?>
                                    </td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <a href="ficha_apresentacao_pdf.php?id=<?= (int)$item['id'] ?>&print=1" target="_blank" class="btn-sm btn-secondary-solid" style="padding:7px 12px; font-size:0.84rem;">
                                            🖨️ Imprimir
                                        </a>
                                        <a href="ficha_apresentacao_pdf.php?id=<?= (int)$item['id'] ?>" target="_blank" class="btn-sm btn-pdf">
                                            📄 Gerar PDF
                                        </a>
                                        <a href="ficha_apresentacao.php?mode=edit&id=<?= (int)$item['id'] ?>" class="btn-sm btn-edit">
                                            ✏️ Editar
                                        </a>
                                        <form method="POST" action="ficha_apresentacao.php" style="display:inline;" onsubmit="return confirm('Confirma a exclusão desta ficha de apresentação?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                            <button type="submit" class="btn-sm btn-del">🗑️</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</main>

<script>
// Adicionar/Remover linhas de dependentes
document.addEventListener('DOMContentLoaded', function() {
    const depList = document.getElementById('dependentes-list');
    const btnAddDep = document.getElementById('btn-add-dep');
    if (btnAddDep && depList) {
        btnAddDep.addEventListener('click', function() {
            const row = document.createElement('div');
            row.className = 'dep-row';
            row.innerHTML = `
                <div class="field-box">
                    <label>Nome Completo do Dependente</label>
                    <input type="text" name="dep_nome[]" placeholder="Nome do dependente">
                </div>
                <div class="field-box">
                    <label>Parentesco</label>
                    <input type="text" name="dep_parentesco[]" list="lista_parentescos" placeholder="Ex: Cônjuge, Filho(a)">
                </div>
                <div class="field-box">
                    <label>Data Nascimento</label>
                    <input type="date" name="dep_nascimento[]">
                </div>
                <div style="text-align:right;">
                    <button type="button" class="btn-sm btn-del btn-rem-dep" title="Remover linha">✕</button>
                </div>
            `;
            depList.appendChild(row);
        });

        depList.addEventListener('click', function(e) {
            if (e.target.classList.contains('btn-rem-dep')) {
                const rows = depList.querySelectorAll('.dep-row');
                if (rows.length > 1) {
                    e.target.closest('.dep-row').remove();
                } else {
                    rows[0].querySelectorAll('input').forEach(inp => inp.value = '');
                }
            }
        });
    }

    // Máscaras simples para CPF, CEP e Telefones
    document.querySelectorAll('.mask-cpf').forEach(el => {
        el.addEventListener('input', function() {
            let v = this.value.replace(/\D/g, '').slice(0, 11);
            v = v.replace(/(\d{3})(\d)/, '$1.$2');
            v = v.replace(/(\d{3})(\d)/, '$1.$2');
            v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
            this.value = v;
        });
    });

    document.querySelectorAll('.mask-cep').forEach(el => {
        el.addEventListener('input', function() {
            let v = this.value.replace(/\D/g, '').slice(0, 8);
            v = v.replace(/(\d{5})(\d)/, '$1-$2');
            this.value = v;
        });
    });

    document.querySelectorAll('.mask-phone').forEach(el => {
        el.addEventListener('input', function() {
            let v = this.value.replace(/\D/g, '').slice(0, 11);
            if (v.length > 10) {
                v = v.replace(/^(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
            } else if (v.length > 6) {
                v = v.replace(/^(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
            } else if (v.length > 2) {
                v = v.replace(/^(\d{2})(\d{0,5})/, '($1) $2');
            }
            this.value = v;
        });
    });
});
</script>
</body>
</html>

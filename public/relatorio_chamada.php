<?php
// relatorio_chamada.php
// Área de Relatórios da Chamada - Acesso exclusivo para Administradores

require_once __DIR__ . '/auth.php';
requireAdmin();

$user = getCurrentUser();

// Parâmetros de filtro
$mes = sanitize($_GET['mes'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) {
    $mes = date('Y-m');
}

$defaultInicio = $mes . '-01';
$defaultFim = date('Y-m-t', strtotime($defaultInicio));

$dataInicio = sanitize($_GET['data_inicio'] ?? $defaultInicio);
$dataFim = sanitize($_GET['data_fim'] ?? $defaultFim);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)) $dataInicio = $defaultInicio;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)) $dataFim = $defaultFim;
if ($dataInicio > $dataFim) {
    $tmp = $dataInicio;
    $dataInicio = $dataFim;
    $dataFim = $tmp;
}

$secaoId = isset($_GET['secao_id']) ? (int)$_GET['secao_id'] : 0;
$militarId = isset($_GET['militar_id']) ? (int)$_GET['militar_id'] : 0;
$busca = trim((string)($_GET['busca'] ?? ''));
$statusFiltro = trim((string)($_GET['status'] ?? ''));
$visao = $_GET['visao'] ?? 'pessoa';
if (!in_array($visao, ['pessoa', 'secao', 'matriz', 'detalhado'], true)) {
    $visao = 'pessoa';
}

// Grupos de status (mesma regra do Painel da Chefia)
$statusGrupos = [
    'presentes' => ['P', 'EA', 'HO', 'O', 'PA', 'PB'],
    'ausentes'  => ['A', 'FA', 'FB'],
    'ferias'    => ['F'],
    'saude'     => ['DM', 'INS', 'LPM', 'D', 'DP'],
    'afastados' => ['C', 'M'],
    'servico'   => ['SV', 'SSV', 'FR', 'FM', 'FS', 'TWR'],
];

function getStatusBadgeClass($sigla) {
    if (in_array($sigla, ['P', 'EA', 'HO', 'O', 'PA', 'PB'], true)) return 'badge-p';
    if (in_array($sigla, ['A', 'FA', 'FB'], true)) return 'badge-a';
    if ($sigla === 'F') return 'badge-f';
    if (in_array($sigla, ['DM', 'INS', 'LPM', 'D', 'DP'], true)) return 'badge-dm';
    if (in_array($sigla, ['SV', 'SSV', 'FR', 'FM', 'FS', 'TWR'], true)) return 'badge-sv';
    if (in_array($sigla, ['C', 'M'], true)) return 'badge-c';
    return 'badge-other';
}

function resolveStatusFilterList($statusFiltro, $statusGrupos, $statusList) {
    if ($statusFiltro === '') return null;
    if ($statusFiltro === '__PRESENTES__') return $statusGrupos['presentes'];
    if ($statusFiltro === '__AUSENTES__') return $statusGrupos['ausentes'];
    if ($statusFiltro === '__FERIAS__') return $statusGrupos['ferias'];
    if ($statusFiltro === '__SAUDE__') return $statusGrupos['saude'];
    if ($statusFiltro === '__AFASTADOS__') return $statusGrupos['afastados'];
    if ($statusFiltro === '__SERVICO__') return $statusGrupos['servico'];
    if (isset($statusList[$statusFiltro])) return [$statusFiltro];
    return null;
}

$statusFilterCodes = resolveStatusFilterList($statusFiltro, $statusGrupos, $statusList);

try {
    $sec = getSecaoInfo($db);
    $secTable = $sec['table'];
    $secCol = $sec['name_col'];

    $filterExpediente = "
        AND u.escala = 0 
        AND u.section_id IS NOT NULL 
        AND u.section_id > 1
        AND s.id IS NOT NULL
        AND s.id NOT IN (1, 2, 8, 10, 11)
        AND TRIM(COALESCE(s.`$secCol`, '')) NOT IN ('Comando', 'COMANDO', 'CMD', 'Torre de Controle', 'TORRE DE CONTROLE', 'TWR', 'EMS', 'EMS1', 'EMS-1 / CMA-2', 'Sala AIS', 'SALA AIS', 'AIS', 'Sem Seção', '')
    ";

    // Lista de seções para o filtro
    $secoesList = $db->query("
        SELECT DISTINCT s.id, s.`$secCol` as nome
        FROM `$secTable` s
        JOIN users u ON u.section_id = s.id
        WHERE u.deleted_at IS NULL $filterExpediente
        ORDER BY nome ASC
    ")->fetchAll();

    // Lista de militares para o filtro
    $sqlMilitaresDropdown = "
        SELECT u.id, u.name, u.war_name, u.grade, u.saram, u.section_id, s.`$secCol` as secao
        FROM users u
        JOIN `$secTable` s ON u.section_id = s.id
        WHERE u.deleted_at IS NULL $filterExpediente
        ORDER BY secao ASC, u.name ASC
    ";
    $militaresDropdown = $db->query($sqlMilitaresDropdown)->fetchAll();

    // Construir condições de filtro de militares
    $whereMilitar = "WHERE u.deleted_at IS NULL $filterExpediente";
    $paramsMilitar = [];

    if ($secaoId > 0) {
        $whereMilitar .= " AND u.section_id = ?";
        $paramsMilitar[] = $secaoId;
    }
    if ($militarId > 0) {
        $whereMilitar .= " AND u.id = ?";
        $paramsMilitar[] = $militarId;
    }
    if ($busca !== '') {
        $whereMilitar .= " AND (u.name LIKE ? OR u.war_name LIKE ? OR u.saram LIKE ? OR u.grade LIKE ?)";
        $like = '%' . $busca . '%';
        $paramsMilitar[] = $like;
        $paramsMilitar[] = $like;
        $paramsMilitar[] = $like;
        $paramsMilitar[] = $like;
    }

    // Buscar militares filtrados
    $stmtMil = $db->prepare("
        SELECT u.id, u.name, u.war_name, u.grade, u.saram, u.section_id, s.`$secCol` as secao
        FROM users u
        JOIN `$secTable` s ON u.section_id = s.id
        $whereMilitar
        ORDER BY secao ASC, u.name ASC
    ");
    $stmtMil->execute($paramsMilitar);
    $militaresFiltrados = $stmtMil->fetchAll();

    // Buscar registros de presença no período para os militares filtrados
    $wherePresenca = $whereMilitar . " AND p.data BETWEEN ? AND ?";
    $paramsPresenca = array_merge($paramsMilitar, [$dataInicio, $dataFim]);

    if ($statusFilterCodes !== null) {
        $placeholders = implode(',', array_fill(0, count($statusFilterCodes), '?'));
        $wherePresenca .= " AND p.status IN ($placeholders)";
        $paramsPresenca = array_merge($paramsPresenca, $statusFilterCodes);
    }

    $stmtReg = $db->prepare("
        SELECT p.id, p.militar_id, p.data, p.status,
               u.name, u.war_name, u.grade, u.saram, u.section_id,
               s.`$secCol` as secao
        FROM presencas p
        JOIN users u ON p.militar_id = u.id
        JOIN `$secTable` s ON u.section_id = s.id
        $wherePresenca
        ORDER BY p.data DESC, secao ASC, u.name ASC
    ");
    $stmtReg->execute($paramsPresenca);
    $registros = $stmtReg->fetchAll();

    // Agregar por pessoa e por seção
    $porPessoa = [];
    foreach ($militaresFiltrados as $m) {
        $porPessoa[$m['id']] = [
            'militar' => $m,
            'total' => 0,
            'presentes' => 0,
            'ausentes' => 0,
            'ferias' => 0,
            'saude' => 0,
            'afastados' => 0,
            'servico' => 0,
        ];
    }

    $porSecao = [];
    foreach ($militaresFiltrados as $m) {
        $sid = (int)$m['section_id'];
        if (!isset($porSecao[$sid])) {
            $porSecao[$sid] = [
                'secao_id' => $sid,
                'secao' => $m['secao'],
                'efetivo' => 0,
                'total' => 0,
                'presentes' => 0,
                'ausentes' => 0,
                'ferias' => 0,
                'saude' => 0,
                'afastados' => 0,
                'servico' => 0,
            ];
        }
        $porSecao[$sid]['efetivo']++;
    }

    $totaisGerais = [
        'registros' => 0,
        'presentes' => 0,
        'ausentes' => 0,
        'ferias' => 0,
        'saude' => 0,
        'afastados' => 0,
        'servico' => 0,
    ];

    // Mapa para a visão matriz (militar_id => [Y-m-d => status])
    $matrizPresencas = [];

    foreach ($registros as $r) {
        $mid = (int)$r['militar_id'];
        $sid = (int)$r['section_id'];
        $st = $r['status'];

        $matrizPresencas[$mid][$r['data']] = $st;
        $totaisGerais['registros']++;

        if (isset($porPessoa[$mid])) {
            $porPessoa[$mid]['total']++;
        }
        if (isset($porSecao[$sid])) {
            $porSecao[$sid]['total']++;
        }

        $cat = 'servico';
        if (in_array($st, $statusGrupos['presentes'], true)) $cat = 'presentes';
        elseif (in_array($st, $statusGrupos['ausentes'], true)) $cat = 'ausentes';
        elseif (in_array($st, $statusGrupos['ferias'], true)) $cat = 'ferias';
        elseif (in_array($st, $statusGrupos['saude'], true)) $cat = 'saude';
        elseif (in_array($st, $statusGrupos['afastados'], true)) $cat = 'afastados';

        $totaisGerais[$cat]++;
        if (isset($porPessoa[$mid])) $porPessoa[$mid][$cat]++;
        if (isset($porSecao[$sid])) $porSecao[$sid][$cat]++;
    }

    // Se houver filtro de status específico, na visão por pessoa mostrar apenas quem possui ocorrências daquele status
    if ($statusFilterCodes !== null) {
        $porPessoa = array_filter($porPessoa, function ($row) {
            return $row['total'] > 0;
        });
    }

    $taxaGeral = $totaisGerais['registros'] > 0
        ? round(($totaisGerais['presentes'] / $totaisGerais['registros']) * 100, 1)
        : 0;

    // Dias do mês selecionado para a visão Matriz Mensal
    $diasNoMes = (int)date('t', strtotime($mes . '-01'));
    $matrizRegistros = [];
    if ($visao === 'matriz') {
        $mInicio = $mes . '-01';
        $mFim = $mes . '-' . str_pad((string)$diasNoMes, 2, '0', STR_PAD_LEFT);
        $whereMat = $whereMilitar . " AND p.data BETWEEN ? AND ?";
        $paramsMat = array_merge($paramsMilitar, [$mInicio, $mFim]);
        if ($statusFilterCodes !== null) {
            $placeholders = implode(',', array_fill(0, count($statusFilterCodes), '?'));
            $whereMat .= " AND p.status IN ($placeholders)";
            $paramsMat = array_merge($paramsMat, $statusFilterCodes);
        }
        $stmtMat = $db->prepare("
            SELECT p.militar_id, p.data, p.status
            FROM presencas p
            JOIN users u ON p.militar_id = u.id
            JOIN `$secTable` s ON u.section_id = s.id
            $whereMat
        ");
        $stmtMat->execute($paramsMat);
        foreach ($stmtMat->fetchAll() as $mr) {
            $matrizRegistros[(int)$mr['militar_id']][$mr['data']] = $mr['status'];
        }
    }

} catch (PDOException $e) {
    die("Erro ao gerar relatórios da chamada: " . $e->getMessage());
}

$diasSemanaPt = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
$mesesPt = [
    '01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março', '04' => 'Abril',
    '05' => 'Maio', '06' => 'Junho', '07' => 'Julho', '08' => 'Agosto',
    '09' => 'Setembro', '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro'
];
$mesParts = explode('-', $mes);
$mesLabel = ($mesesPt[$mesParts[1]] ?? $mesParts[1]) . ' / ' . $mesParts[0];

// Helper para montar URL mantendo filtros e trocando apenas a visão
function buildVisaoUrl($novaVisao, $extra = []) {
    $params = $_GET;
    $params['visao'] = $novaVisao;
    foreach ($extra as $k => $v) {
        if ($v === null) unset($params[$k]);
        else $params[$k] = $v;
    }
    return 'relatorio_chamada.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="favicon-96x96.png" sizes="96x96" />
    <link rel="shortcut icon" href="favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png" />
    <meta name="apple-mobile-web-app-title" content="DTCEA-SJ" />
    <link rel="manifest" href="site.webmanifest" />
    <title>Relatórios da Chamada - DTCEA-SJ</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .report-actions-top {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 16px;
            border-radius: 8px;
            background: #F1F5F9;
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            border: 1px solid var(--border);
            transition: all 0.2s;
            font-size: 0.9rem;
        }
        .btn-back:hover {
            background: #E2E8F0;
        }
        .btn-print-cmd {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 8px;
            background: var(--accent);
            color: var(--primary-dark);
            font-weight: 700;
            text-decoration: none;
            border: 1.5px solid var(--accent-hover);
            box-shadow: 0 2px 6px rgba(254, 193, 17, 0.3);
            transition: all 0.2s;
            font-size: 0.92rem;
        }
        .btn-print-cmd:hover {
            background: var(--accent-hover);
            transform: translateY(-1px);
        }

        .filters-card {
            background: #FFFFFF;
            border-radius: 12px;
            padding: 20px;
            box-shadow: var(--shadow);
            margin-bottom: 24px;
            border: 1px solid var(--border);
        }
        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
            gap: 14px;
            align-items: end;
        }
        .filter-group label {
            display: block;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .filter-control {
            width: 100%;
            padding: 9px 12px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.9rem;
            color: var(--text);
            background: #FFFFFF;
            outline: none;
            transition: border-color 0.2s;
        }
        .filter-control:focus {
            border-color: var(--primary);
        }
        .filter-buttons {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .btn-filter-submit {
            flex: 1;
            padding: 10px 16px;
            background: var(--primary);
            color: #FFFFFF;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-filter-submit:hover {
            background: var(--primary-dark);
        }
        .btn-filter-clear {
            padding: 10px 14px;
            background: #F1F5F9;
            color: var(--text-muted);
            border: 1px solid var(--border);
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.88rem;
        }
        .btn-filter-clear:hover {
            background: #E2E8F0;
            color: var(--text);
        }

        /* Perspectivas (Tabs) */
        .perspectives-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .perspective-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 10px;
            background: #FFFFFF;
            color: var(--text);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.92rem;
            border: 1.5px solid var(--border);
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            transition: all 0.2s;
        }
        .perspective-tab:hover {
            border-color: var(--primary-light);
            color: var(--primary);
        }
        .perspective-tab.active {
            background: var(--primary);
            color: #FFFFFF;
            border-color: var(--primary);
            box-shadow: 0 3px 8px rgba(0, 47, 108, 0.2);
        }

        /* Status Badges */
        .sigla-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 0.78rem;
            font-weight: 700;
            min-width: 34px;
            text-align: center;
        }
        .badge-p { background: #C6F6D5; color: #22543D; }
        .badge-a { background: #FED7D7; color: #822727; }
        .badge-f { background: #FEFCBF; color: #744210; }
        .badge-dm { background: #E9D8FD; color: #44337A; }
        .badge-sv { background: #BEE3F8; color: #2A4365; }
        .badge-c { background: #FEEBC8; color: #7B341E; }
        .badge-other { background: #E2E8F0; color: #2D3748; }

        .progress-wrap {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .progress-bar-bg {
            flex: 1;
            min-width: 70px;
            height: 8px;
            background: #E2E8F0;
            border-radius: 99px;
            overflow: hidden;
        }
        .progress-bar-fill {
            height: 100%;
            background: var(--success);
            border-radius: 99px;
        }
        .progress-bar-fill.warn { background: var(--warning); }
        .progress-bar-fill.low { background: var(--danger); }

        /* Matriz Mensal */
        .matrix-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.78rem;
        }
        .matrix-table th, .matrix-table td {
            border: 1px solid var(--border);
            padding: 5px 4px;
            text-align: center;
            white-space: nowrap;
        }
        .matrix-table th {
            background: #F8FAFC;
            color: var(--primary);
            font-weight: 700;
        }
        .matrix-table th.col-name, .matrix-table td.col-name {
            text-align: left;
            padding: 6px 10px;
            position: sticky;
            left: 0;
            background: #FFFFFF;
            z-index: 2;
            min-width: 190px;
        }
        .matrix-table th.col-name {
            background: #F8FAFC;
            z-index: 3;
        }
        .matrix-table th.weekend, .matrix-table td.weekend {
            background-color: #F1F5F9;
        }
        .matrix-cell-sigla {
            display: inline-block;
            padding: 2px 4px;
            border-radius: 4px;
            font-weight: 700;
            font-size: 0.72rem;
            min-width: 24px;
        }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-muted);
        }
        .link-detail {
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            font-size: 0.85rem;
        }
        .link-detail:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <header class="navbar">
        <div class="nav-brand">
            <img src="dtcea_sj_logo.png" alt="Logo DTCEA-SJ" class="nav-logo">
            <div class="nav-title">
                <h1>DTCEA-SJ</h1>
                <p>Força Aérea Brasileira</p>
            </div>
        </div>
        <nav class="nav-menu">
            <a href="visaogeral.php" class="nav-link">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                Visão Geral
            </a>
            <a href="index.php" class="nav-link active">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                Lançar Chamada
            </a>
            <a href="dashboard.php" class="nav-link">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10a2 2 0 002 2h2a2 2 0 002-2V5a2 2 0 00-2-2h-2a2 2 0 00-2 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                Painel da Chefia
            </a>
            <a href="tarefas.php" class="nav-link">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M9 16l2 2 4-4"></path></svg>
                Prazos e Entregas
            </a>
            <a href="admin.php" class="nav-link">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"></path></svg>
                Administração
            </a>
            <a href="ficha_apresentacao.php" class="nav-link">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                Ficha de Apresentação
            </a>
            <a href="help.php" class="nav-link">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Ajuda
            </a>
            <div class="nav-user">
                <span>Olá, <strong><?= $user['nome'] ?></strong></span>
                <span class="badge-profile"><?= $user['perfil'] ?></span>
                <a href="alterarsenha.php" style="color: var(--accent); margin-left: 10px; text-decoration: underline; font-size: 0.8rem;">Alterar Senha</a>
            </div>
            <a href="logout.php" class="btn-logout">Sair</a>
        </nav>
    </header>

    <div class="container">
        <!-- Cabeçalho -->
        <div class="page-header">
            <div class="page-title">
                <h2>Relatórios de Presença da Chamada</h2>
                <p>Consulte a presença do efetivo por pessoa, seção, mapa mensal ou registros detalhados.</p>
            </div>
            <div class="report-actions-top">
                <a href="index.php" class="btn-back">
                    <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                    Voltar à Chamada
                </a>
                <a href="relatorio_chamada_print.php?mes=<?= urlencode($mes) ?>&secao_id=<?= (int)$secaoId ?>" target="_blank" class="btn-print-cmd">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                    Imprimir Relatório Mensal (Comandante)
                </a>
            </div>
        </div>

        <!-- Filtros Multiperspectiva -->
        <div class="filters-card">
            <form action="relatorio_chamada.php" method="GET" id="filterForm" class="filters-grid">
                <input type="hidden" name="visao" value="<?= sanitize($visao) ?>">

                <div class="filter-group">
                    <label for="mesInput">Mês de Referência</label>
                    <input type="month" id="mesInput" name="mes" class="filter-control" value="<?= sanitize($mes) ?>">
                </div>

                <div class="filter-group">
                    <label for="dataInicio">Data Inicial</label>
                    <input type="date" id="dataInicio" name="data_inicio" class="filter-control" value="<?= sanitize($dataInicio) ?>">
                </div>

                <div class="filter-group">
                    <label for="dataFim">Data Final</label>
                    <input type="date" id="dataFim" name="data_fim" class="filter-control" value="<?= sanitize($dataFim) ?>">
                </div>

                <div class="filter-group">
                    <label for="secaoSelect">Seção</label>
                    <select id="secaoSelect" name="secao_id" class="filter-control">
                        <option value="0">Todas as Seções</option>
                        <?php foreach ($secoesList as $secItem): ?>
                            <option value="<?= (int)$secItem['id'] ?>" <?= $secaoId === (int)$secItem['id'] ? 'selected' : '' ?>>
                                <?= sanitize($secItem['nome']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="militarSelect">Militar (Pessoa)</label>
                    <select id="militarSelect" name="militar_id" class="filter-control">
                        <option value="0">Todos os Militares</option>
                        <?php foreach ($militaresDropdown as $mItem): ?>
                            <option value="<?= (int)$mItem['id'] ?>" <?= $militarId === (int)$mItem['id'] ? 'selected' : '' ?>>
                                <?= sanitize(formatarNomeMilitar($mItem)) ?> (<?= sanitize($mItem['secao']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="statusSelect">Situação / Status</label>
                    <select id="statusSelect" name="status" class="filter-control">
                        <option value="">Todas as Situações</option>
                        <optgroup label="Grupos">
                            <option value="__PRESENTES__" <?= $statusFiltro === '__PRESENTES__' ? 'selected' : '' ?>>Presentes (P, EA, HO, PA, PB, O)</option>
                            <option value="__AUSENTES__" <?= $statusFiltro === '__AUSENTES__' ? 'selected' : '' ?>>Ausências (A, FA, FB)</option>
                            <option value="__FERIAS__" <?= $statusFiltro === '__FERIAS__' ? 'selected' : '' ?>>Férias (F)</option>
                            <option value="__SAUDE__" <?= $statusFiltro === '__SAUDE__' ? 'selected' : '' ?>>Saúde / Dispensas (DM, LPM, INS, D, DP)</option>
                            <option value="__AFASTADOS__" <?= $statusFiltro === '__AFASTADOS__' ? 'selected' : '' ?>>Curso / Missão (C, M)</option>
                            <option value="__SERVICO__" <?= $statusFiltro === '__SERVICO__' ? 'selected' : '' ?>>Serviço / Escala / Outros</option>
                        </optgroup>
                        <optgroup label="Sigla Específica">
                            <?php foreach ($statusList as $sig => $desc): ?>
                                <option value="<?= sanitize($sig) ?>" <?= $statusFiltro === $sig ? 'selected' : '' ?>>
                                    <?= sanitize($sig) ?> - <?= sanitize($desc) ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="buscaInput">Buscar Nome / SARAM</label>
                    <input type="text" id="buscaInput" name="busca" class="filter-control" placeholder="Ex: Silva ou 1234567" value="<?= sanitize($busca) ?>">
                </div>

                <div class="filter-group">
                    <label>&nbsp;</label>
                    <div class="filter-buttons">
                        <button type="submit" class="btn-filter-submit">Aplicar Filtros</button>
                        <a href="relatorio_chamada.php?visao=<?= sanitize($visao) ?>" class="btn-filter-clear">Limpar</a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Indicadores Resumidos (KPIs) -->
        <div class="dashboard-grid">
            <div class="stat-card primary">
                <span class="stat-label">Efetivo Filtrado</span>
                <div class="stat-value"><?= count($militaresFiltrados) ?></div>
                <span class="stat-footer">Militares no escopo selecionado</span>
            </div>
            <div class="stat-card success">
                <span class="stat-label">Taxa de Presença</span>
                <div class="stat-value"><?= $taxaGeral ?>%</div>
                <span class="stat-footer"><?= $totaisGerais['presentes'] ?> presenças em <?= $totaisGerais['registros'] ?> registros</span>
            </div>
            <div class="stat-card warning">
                <span class="stat-label">Férias / Saúde / Afast.</span>
                <div class="stat-value"><?= $totaisGerais['ferias'] + $totaisGerais['saude'] + $totaisGerais['afastados'] ?></div>
                <span class="stat-footer">Férias: <?= $totaisGerais['ferias'] ?> | DM/Saúde: <?= $totaisGerais['saude'] ?> | Curso/Missão: <?= $totaisGerais['afastados'] ?></span>
            </div>
            <div class="stat-card info">
                <span class="stat-label">Ausências &amp; Serviço</span>
                <div class="stat-value"><?= $totaisGerais['ausentes'] ?> <small style="font-size: 1rem; color: var(--text-muted);">aus.</small></div>
                <span class="stat-footer">Serviço / Escala / Outros: <?= $totaisGerais['servico'] ?> lançamentos</span>
            </div>
        </div>

        <!-- Seletor de Perspectiva -->
        <div class="perspectives-bar">
            <a href="<?= sanitize(buildVisaoUrl('pessoa')) ?>" class="perspective-tab <?= $visao === 'pessoa' ? 'active' : '' ?>">
                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                Por Pessoa (Consolidado)
            </a>
            <a href="<?= sanitize(buildVisaoUrl('secao')) ?>" class="perspective-tab <?= $visao === 'secao' ? 'active' : '' ?>">
                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                Por Seção
            </a>
            <a href="<?= sanitize(buildVisaoUrl('matriz')) ?>" class="perspective-tab <?= $visao === 'matriz' ? 'active' : '' ?>">
                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                Mapa Mensal (<?= sanitize($mesLabel) ?>)
            </a>
            <a href="<?= sanitize(buildVisaoUrl('detalhado')) ?>" class="perspective-tab <?= $visao === 'detalhado' ? 'active' : '' ?>">
                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"></path></svg>
                Registros Detalhados (<?= count($registros) ?>)
            </a>
        </div>

        <!-- Conteúdo da Perspectiva Selecionada -->
        <?php if ($visao === 'pessoa'): ?>
            <div class="section-card">
                <div class="section-title">
                    <span>Consolidado por Pessoa (<?= date('d/m/Y', strtotime($dataInicio)) ?> a <?= date('d/m/Y', strtotime($dataFim)) ?>)</span>
                    <span class="section-badge"><?= count($porPessoa) ?> Militares</span>
                </div>
                <div class="table-responsive">
                    <?php if (empty($porPessoa)): ?>
                        <div class="empty-state">Nenhum registro encontrado para os filtros selecionados.</div>
                    <?php else: ?>
                        <table class="efetivo-table">
                            <thead>
                                <tr>
                                    <th>Militar</th>
                                    <th>Seção</th>
                                    <th>Lançamentos</th>
                                    <th>Presentes</th>
                                    <th>Ausentes</th>
                                    <th>Férias</th>
                                    <th>Saúde / DM</th>
                                    <th>Curso / Missão</th>
                                    <th>Serviço / Outros</th>
                                    <th>Presença (%)</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($porPessoa as $row):
                                    $m = $row['militar'];
                                    $pct = $row['total'] > 0 ? round(($row['presentes'] / $row['total']) * 100, 1) : 0;
                                    $barClass = $pct >= 80 ? '' : ($pct >= 50 ? 'warn' : 'low');
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?= sanitize(formatarNomeMilitar($m)) ?></strong>
                                            <?php if (!empty($m['saram'])): ?>
                                                <small style="display:block; color: var(--text-muted); font-size: 0.78rem;">SARAM: <?= sanitize($m['saram']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= sanitize($m['secao']) ?></td>
                                        <td><strong><?= $row['total'] ?></strong></td>
                                        <td><span class="sigla-badge badge-p"><?= $row['presentes'] ?></span></td>
                                        <td><span class="sigla-badge badge-a"><?= $row['ausentes'] ?></span></td>
                                        <td><span class="sigla-badge badge-f"><?= $row['ferias'] ?></span></td>
                                        <td><span class="sigla-badge badge-dm"><?= $row['saude'] ?></span></td>
                                        <td><span class="sigla-badge badge-c"><?= $row['afastados'] ?></span></td>
                                        <td><span class="sigla-badge badge-sv"><?= $row['servico'] ?></span></td>
                                        <td style="min-width: 140px;">
                                            <div class="progress-wrap">
                                                <div class="progress-bar-bg">
                                                    <div class="progress-bar-fill <?= $barClass ?>" style="width: <?= $pct ?>%;"></div>
                                                </div>
                                                <strong><?= $pct ?>%</strong>
                                            </div>
                                        </td>
                                        <td>
                                            <a href="<?= sanitize(buildVisaoUrl('detalhado', ['militar_id' => (int)$m['id']])) ?>" class="link-detail">Ver dias</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($visao === 'secao'): ?>
            <div class="section-card">
                <div class="section-title">
                    <span>Consolidado por Seção (<?= date('d/m/Y', strtotime($dataInicio)) ?> a <?= date('d/m/Y', strtotime($dataFim)) ?>)</span>
                    <span class="section-badge"><?= count($porSecao) ?> Seções</span>
                </div>
                <div class="table-responsive">
                    <?php if (empty($porSecao)): ?>
                        <div class="empty-state">Nenhuma seção encontrada para os filtros selecionados.</div>
                    <?php else: ?>
                        <table class="efetivo-table">
                            <thead>
                                <tr>
                                    <th>Seção</th>
                                    <th>Efetivo</th>
                                    <th>Lançamentos</th>
                                    <th>Presentes</th>
                                    <th>Ausentes</th>
                                    <th>Férias</th>
                                    <th>Saúde / DM</th>
                                    <th>Curso / Missão</th>
                                    <th>Serviço / Outros</th>
                                    <th>Taxa de Presença</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($porSecao as $secRow):
                                    $pct = $secRow['total'] > 0 ? round(($secRow['presentes'] / $secRow['total']) * 100, 1) : 0;
                                    $barClass = $pct >= 80 ? '' : ($pct >= 50 ? 'warn' : 'low');
                                ?>
                                    <tr>
                                        <td><strong><?= sanitize($secRow['secao']) ?></strong></td>
                                        <td><?= $secRow['efetivo'] ?> mil.</td>
                                        <td><strong><?= $secRow['total'] ?></strong></td>
                                        <td><span class="sigla-badge badge-p"><?= $secRow['presentes'] ?></span></td>
                                        <td><span class="sigla-badge badge-a"><?= $secRow['ausentes'] ?></span></td>
                                        <td><span class="sigla-badge badge-f"><?= $secRow['ferias'] ?></span></td>
                                        <td><span class="sigla-badge badge-dm"><?= $secRow['saude'] ?></span></td>
                                        <td><span class="sigla-badge badge-c"><?= $secRow['afastados'] ?></span></td>
                                        <td><span class="sigla-badge badge-sv"><?= $secRow['servico'] ?></span></td>
                                        <td style="min-width: 150px;">
                                            <div class="progress-wrap">
                                                <div class="progress-bar-bg">
                                                    <div class="progress-bar-fill <?= $barClass ?>" style="width: <?= $pct ?>%;"></div>
                                                </div>
                                                <strong><?= $pct ?>%</strong>
                                            </div>
                                        </td>
                                        <td>
                                            <a href="<?= sanitize(buildVisaoUrl('pessoa', ['secao_id' => (int)$secRow['secao_id'], 'militar_id' => 0])) ?>" class="link-detail">Ver efetivo</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($visao === 'matriz'): ?>
            <div class="section-card">
                <div class="section-title">
                    <span>Mapa Mensal de Presença — <?= sanitize($mesLabel) ?></span>
                    <span class="section-badge"><?= count($militaresFiltrados) ?> Militares</span>
                </div>
                <div class="table-responsive">
                    <?php if (empty($militaresFiltrados)): ?>
                        <div class="empty-state">Nenhum militar encontrado para os filtros selecionados.</div>
                    <?php else: ?>
                        <table class="matrix-table">
                            <thead>
                                <tr>
                                    <th class="col-name">Militar / Seção</th>
                                    <?php for ($d = 1; $d <= $diasNoMes; $d++):
                                        $dtStr = $mes . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                                        $dow = (int)date('w', strtotime($dtStr));
                                        $isWeekend = ($dow === 0 || $dow === 6);
                                    ?>
                                        <th class="<?= $isWeekend ? 'weekend' : '' ?>" title="<?= date('d/m/Y', strtotime($dtStr)) ?> (<?= $diasSemanaPt[$dow] ?>)">
                                            <?= str_pad((string)$d, 2, '0', STR_PAD_LEFT) ?>
                                        </th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($militaresFiltrados as $m):
                                    $mid = (int)$m['id'];
                                ?>
                                    <tr>
                                        <td class="col-name">
                                            <strong><?= sanitize(formatarNomeMilitar($m)) ?></strong>
                                            <small style="display:block; color: var(--text-muted); font-size: 0.7rem;"><?= sanitize($m['secao']) ?></small>
                                        </td>
                                        <?php for ($d = 1; $d <= $diasNoMes; $d++):
                                            $dtStr = $mes . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                                            $dow = (int)date('w', strtotime($dtStr));
                                            $isWeekend = ($dow === 0 || $dow === 6);
                                            $st = $matrizRegistros[$mid][$dtStr] ?? '';
                                            $desc = $st !== '' ? ($statusList[$st] ?? $st) : 'Sem lançamento';
                                        ?>
                                            <td class="<?= $isWeekend ? 'weekend' : '' ?>" title="<?= date('d/m/Y', strtotime($dtStr)) ?>: <?= sanitize($desc) ?>">
                                                <?php if ($st !== ''): ?>
                                                    <span class="matrix-cell-sigla <?= getStatusBadgeClass($st) ?>"><?= sanitize($st) ?></span>
                                                <?php else: ?>
                                                    <span style="color: #CBD5E1;">-</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endfor; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

        <?php else: /* detalhado */ ?>
            <div class="section-card">
                <div class="section-title">
                    <span>Registros Detalhados (<?= date('d/m/Y', strtotime($dataInicio)) ?> a <?= date('d/m/Y', strtotime($dataFim)) ?>)</span>
                    <span class="section-badge"><?= count($registros) ?> Lançamentos</span>
                </div>
                <div class="table-responsive">
                    <?php if (empty($registros)): ?>
                        <div class="empty-state">Nenhum lançamento encontrado para os filtros selecionados.</div>
                    <?php else: ?>
                        <table class="efetivo-table">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Dia</th>
                                    <th>Militar</th>
                                    <th>Seção</th>
                                    <th>Sigla</th>
                                    <th>Descrição</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($registros as $reg):
                                    $ts = strtotime($reg['data']);
                                    $dow = (int)date('w', $ts);
                                    $st = $reg['status'];
                                ?>
                                    <tr>
                                        <td><strong><?= date('d/m/Y', $ts) ?></strong></td>
                                        <td><?= $diasSemanaPt[$dow] ?></td>
                                        <td>
                                            <strong><?= sanitize(formatarNomeMilitar($reg)) ?></strong>
                                            <?php if (!empty($reg['saram'])): ?>
                                                <small style="color: var(--text-muted); margin-left: 6px;">(SARAM: <?= sanitize($reg['saram']) ?>)</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= sanitize($reg['secao']) ?></td>
                                        <td><span class="sigla-badge <?= getStatusBadgeClass($st) ?>"><?= sanitize($st) ?></span></td>
                                        <td><?= sanitize($statusList[$st] ?? $st) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // Ao alterar o Mês de Referência, atualiza automaticamente Data Inicial e Data Final
        document.getElementById('mesInput').addEventListener('change', function() {
            const val = this.value;
            if (!val || !/^\d{4}-\d{2}$/.test(val)) return;
            const [year, month] = val.split('-').map(Number);
            const lastDay = new Date(year, month, 0).getDate();
            document.getElementById('dataInicio').value = `${val}-01`;
            document.getElementById('dataFim').value = `${val}-${String(lastDay).padStart(2, '0')}`;
        });
    </script>
</body>
</html>

<?php
// controle_efetivo.php
// Painel de Controle do Efetivo — Presença por Seção e Afastamentos do Dia
// Acesso exclusivo: Encarregados e Administradores

require_once __DIR__ . '/auth.php';
requireChamada(); // Apenas perfil encarregado e admin

$user = getCurrentUser();
$selectedDate = sanitize($_GET['date'] ?? date('Y-m-d'));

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

    // 1. Efetivo Total do Expediente
    $stmtGeral = $db->query("
        SELECT COUNT(u.id) AS total 
        FROM users u 
        JOIN `$secTable` s ON u.section_id = s.id 
        WHERE u.deleted_at IS NULL $filterExpediente
    ");
    $totalEfetivo = (int)($stmtGeral->fetch()['total'] ?? 0);

    // 2. Indicadores Gerais do Dia
    $stmtPresenca = $db->prepare("
        SELECT 
            SUM(CASE WHEN p.status IN ('P', 'EA', 'HO', 'O', 'PA', 'PB') THEN 1 ELSE 0 END) AS presentes,
            SUM(CASE WHEN p.status IN ('A', 'FA', 'FB') THEN 1 ELSE 0 END) AS ausentes,
            SUM(CASE WHEN p.status = 'F' THEN 1 ELSE 0 END) AS ferias,
            SUM(CASE WHEN p.status IN ('DM', 'INS', 'LPM', 'D', 'DP') THEN 1 ELSE 0 END) AS dm,
            SUM(CASE WHEN p.status IN ('C', 'M', 'SV', 'SSV', 'FS', 'FM', 'FR') THEN 1 ELSE 0 END) AS afastados_outros
        FROM presencas p
        JOIN users u ON p.militar_id = u.id
        JOIN `$secTable` s ON u.section_id = s.id
        WHERE p.data = ? 
          AND u.deleted_at IS NULL 
          $filterExpediente
    ");
    $stmtPresenca->execute([$selectedDate]);
    $stats = $stmtPresenca->fetch();

    $presentes = (int)($stats['presentes'] ?? 0);
    $ausentes = (int)($stats['ausentes'] ?? 0);
    $ferias = (int)($stats['ferias'] ?? 0);
    $dm = (int)($stats['dm'] ?? 0);
    $feriasDispTotal = $ferias + $dm;
    $afastadosOutros = (int)($stats['afastados_outros'] ?? 0);
    $pctPresentes = $totalEfetivo > 0 ? round(($presentes / $totalEfetivo) * 100) : 0;

    // 3. Presença por Seção
    $stmtSecoes = $db->prepare("
        SELECT 
            s.`$secCol` AS secao,
            COUNT(u.id) AS total_secao,
            SUM(CASE WHEN p.status IN ('P', 'EA', 'HO', 'O', 'PA', 'PB') THEN 1 ELSE 0 END) AS presentes_secao,
            SUM(CASE WHEN p.status IS NOT NULL AND p.status != '' AND p.status NOT IN ('P', 'EA', 'HO', 'O', 'PA', 'PB') THEN 1 ELSE 0 END) AS ausentes_secao
        FROM users u
        JOIN `$secTable` s ON u.section_id = s.id
        LEFT JOIN presencas p ON u.id = p.militar_id AND p.data = ?
        WHERE u.deleted_at IS NULL 
          $filterExpediente
        GROUP BY u.section_id, secao
        ORDER BY secao ASC
    ");
    $stmtSecoes->execute([$selectedDate]);
    $secoesData = $stmtSecoes->fetchAll();

    // 4. Afastamentos do Dia
    $stmtAfastados = $db->prepare("
        SELECT 
            u.id, u.name, u.war_name, u.grade, u.saram,
            s.`$secCol` AS secao, 
            p.status
        FROM users u
        JOIN presencas p ON u.id = p.militar_id
        JOIN `$secTable` s ON u.section_id = s.id
        WHERE p.data = ? 
          AND p.status IS NOT NULL
          AND p.status != ''
          AND p.status NOT IN ('P', 'EA', 'HO', 'O', 'PA', 'PB')
          AND u.deleted_at IS NULL 
          $filterExpediente
        ORDER BY p.status ASC, secao ASC, u.name ASC
    ");
    $stmtAfastados->execute([$selectedDate]);
    $listaAfastados = $stmtAfastados->fetchAll();

} catch (PDOException $e) {
    die("Erro ao carregar Controle do Efetivo: " . $e->getMessage());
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
    <title>Prontidão do Efetivo - DTCEA-SJ</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .ce-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 20px;
            padding-bottom: 14px;
            border-bottom: 1px solid var(--border);
        }
        .ce-title-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .ce-title-row h2 {
            font-size: 1.45rem;
            color: var(--primary-dark);
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .ce-badge-live {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #E6FFFA;
            color: #276749;
            border: 1px solid #9AE6B4;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .ce-badge-live .dot {
            width: 8px;
            height: 8px;
            background: #38A169;
            border-radius: 50%;
            display: inline-block;
        }
        .ce-subtitle {
            color: var(--text-muted);
            font-size: 0.88rem;
            margin-top: 4px;
        }

        .ce-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }
        @media (max-width: 960px) {
            .ce-kpi-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 540px) {
            .ce-kpi-grid { grid-template-columns: 1fr; }
        }
        .ce-kpi-card {
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 18px 20px;
            box-shadow: var(--shadow);
        }
        .ce-kpi-card.green { background: #F0FFF4; border-color: #C6F6D5; }
        .ce-kpi-card.amber { background: #FFFFF0; border-color: #FEFCBF; }
        .ce-kpi-card.blue  { background: #EBF8FF; border-color: #BEE3F8; }

        .ce-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.9rem;
            font-weight: 600;
            color: #4A5568;
            margin-bottom: 8px;
        }
        .ce-kpi-card.green .ce-kpi-top { color: #276749; }
        .ce-kpi-card.amber .ce-kpi-top { color: #975A16; }
        .ce-kpi-card.blue  .ce-kpi-top { color: #2B6CB0; }

        .ce-kpi-num {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.1;
            color: #1A202C;
            margin-bottom: 6px;
        }
        .ce-kpi-card.green .ce-kpi-num { color: #22543D; }
        .ce-kpi-card.amber .ce-kpi-num { color: #975A16; }
        .ce-kpi-card.blue  .ce-kpi-num { color: #2C5282; }

        .ce-kpi-sub {
            font-size: 0.8rem;
            color: #718096;
        }
        .ce-kpi-card.green .ce-kpi-sub { color: #2F855A; }
        .ce-kpi-card.amber .ce-kpi-sub { color: #B7791F; }
        .ce-kpi-card.blue  .ce-kpi-sub { color: #3182CE; }

        .ce-main-grid {
            display: grid;
            grid-template-columns: 1.45fr 1fr;
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 960px) {
            .ce-main-grid { grid-template-columns: 1fr; }
        }
        .ce-panel {
            background: #FFFFFF;
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }
        .ce-panel-head {
            padding: 14px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #F8FAFC;
        }
        .ce-panel-title {
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--primary-dark);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .ce-pill-count {
            background: #EDF2F7;
            color: #4A5568;
            border: 1px solid #CBD5E0;
            border-radius: 999px;
            padding: 2px 10px;
            font-size: 0.78rem;
            font-weight: 700;
        }
        .ce-pill-count.red {
            background: #FFF5F5;
            color: #C53030;
            border-color: #FEB2B2;
        }
        table.ce-sec-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }
        table.ce-sec-table th {
            text-align: left;
            padding: 11px 16px;
            font-size: 0.78rem;
            font-weight: 700;
            color: #718096;
            text-transform: uppercase;
            border-bottom: 1px solid var(--border);
            background: #FFFFFF;
        }
        table.ce-sec-table td {
            padding: 12px 16px;
            border-bottom: 1px solid #EDF2F7;
            color: #2D3748;
        }
        table.ce-sec-table tr:last-child td {
            border-bottom: none;
        }
        .num-center { text-align: center !important; font-weight: 600; }
        .num-green { color: #2F855A; font-weight: 700; }
        .num-red { color: #C53030; font-weight: 700; }

        .disp-wrap {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }
        .disp-pct {
            font-size: 0.82rem;
            font-weight: 700;
            color: #C53030;
            min-width: 34px;
            text-align: right;
        }
        .disp-pct.ok { color: #2F855A; }
        .disp-pct.mid { color: #DD6B20; }
        .disp-bar {
            width: 72px;
            height: 8px;
            background: #EDF2F7;
            border-radius: 999px;
            overflow: hidden;
        }
        .disp-bar-fill {
            height: 100%;
            background: #38A169;
            border-radius: 999px;
        }

        .ce-empty-state {
            padding: 56px 24px;
            text-align: center;
            color: var(--text-muted);
        }
        .ce-empty-state h4 {
            color: #2D3748;
            font-size: 1rem;
            margin: 12px 0 4px;
        }
        .ce-empty-state p {
            font-size: 0.86rem;
        }
        .afastado-list {
            max-height: 460px;
            overflow-y: auto;
        }
        .afastado-item {
            padding: 12px 18px;
            border-bottom: 1px solid #EDF2F7;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .afastado-item:last-child { border-bottom: none; }
        .afastado-name { font-weight: 700; color: var(--primary-dark); font-size: 0.9rem; }
        .afastado-sec { font-size: 0.78rem; color: var(--text-muted); }
        .afastado-badge {
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
            background: #FEEBC8;
            color: #7B341E;
            white-space: nowrap;
        }
        .afastado-badge.aus { background: #FED7D7; color: #822727; }
        .afastado-badge.fer { background: #BEE3F8; color: #2A4365; }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="nav-brand">
            <img src="dtcea_sj_logo.png" alt="Logo DTCEA-SJ" class="nav-logo">
            <div class="nav-title">
                <h1>DTCEA-SJ</h1>
                <p>Força Aérea Brasileira</p>
            </div>
        </div>
        <nav class="nav-menu">
            <?php if ($user['perfil'] === 'admin'): ?>
                <a href="visaogeral.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    Visão Geral
                </a>
            <?php endif; ?>
            <a href="index.php" class="nav-link">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                Lançar Chamada
            </a>
            <?php if ($user['perfil'] === 'encarregado'): ?>
                <a href="controle_efetivo.php" class="nav-link active">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    Prontidão do Efetivo
                </a>
            <?php endif; ?>
            <?php if ($user['perfil'] === 'admin'): ?>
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
            <?php endif; ?>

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
        <div class="ce-header">
            <div>
                <div class="ce-title-row">
                    <h2>
                        <svg width="24" height="24" fill="none" stroke="var(--primary)" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"></path></svg>
                        Prontidão do Efetivo
                    </h2>
                    <span class="ce-badge-live"><span class="dot"></span> Conectado ao CTR</span>
                </div>
                <div class="ce-subtitle">Lotação Geral do Expediente &bull; Atualizado às <?= date('H:i:s') ?></div>
            </div>
            <form action="controle_efetivo.php" method="GET" class="date-selector">
                <label for="dateInput">Data:</label>
                <input type="date" name="date" id="dateInput" class="date-input" value="<?= $selectedDate ?>" onchange="this.form.submit()">
            </form>
        </div>

        <!-- 4 Cards KPI -->
        <div class="ce-kpi-grid">
            <div class="ce-kpi-card">
                <div class="ce-kpi-top">
                    <span>Efetivo Total</span>
                    <svg width="18" height="18" fill="none" stroke="#718096" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                </div>
                <div class="ce-kpi-num"><?= $totalEfetivo ?></div>
                <div class="ce-kpi-sub">Lotação do expediente</div>
            </div>

            <div class="ce-kpi-card green">
                <div class="ce-kpi-top">
                    <span>Presentes</span>
                    <span style="width:10px; height:10px; border-radius:50%; background:#38A169; display:inline-block;"></span>
                </div>
                <div class="ce-kpi-num"><?= $presentes ?></div>
                <div class="ce-kpi-sub"><?= $pctPresentes ?>% do efetivo em serviço</div>
            </div>

            <div class="ce-kpi-card amber">
                <div class="ce-kpi-top">
                    <span>Férias / Disp.</span>
                    <svg width="18" height="18" fill="none" stroke="#D69E2E" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                </div>
                <div class="ce-kpi-num"><?= $feriasDispTotal ?></div>
                <div class="ce-kpi-sub"><?= $ferias ?> Férias &bull; <?= $dm ?> Disp. Méd.</div>
            </div>

            <div class="ce-kpi-card blue">
                <div class="ce-kpi-top">
                    <span>Afastados / Missão</span>
                    <svg width="18" height="18" fill="none" stroke="#3182CE" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                </div>
                <div class="ce-kpi-num"><?= $afastadosOutros + $ausentes ?></div>
                <div class="ce-kpi-sub"><?= $afastadosOutros ?> em missão/curso/outros</div>
            </div>
        </div>

        <!-- Grade Principal: Presença por Seção + Afastamentos do Dia -->
        <div class="ce-main-grid">
            <!-- Tabela Presença por Seção -->
            <div class="ce-panel">
                <div class="ce-panel-head">
                    <div class="ce-panel-title">
                        <svg width="18" height="18" fill="none" stroke="var(--primary)" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                        PRESENÇA POR SEÇÃO
                    </div>
                    <span class="ce-pill-count"><?= count($secoesData) ?> Seções</span>
                </div>
                <div class="table-responsive">
                    <table class="ce-sec-table">
                        <thead>
                            <tr>
                                <th>Seção</th>
                                <th class="num-center">Tot</th>
                                <th class="num-center" style="color:#2F855A;">Pres</th>
                                <th class="num-center" style="color:#C53030;">Aus</th>
                                <th style="text-align:right;">Disp. (%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($secoesData as $s):
                                $tot = (int)$s['total_secao'];
                                $pres = (int)$s['presentes_secao'];
                                $aus = (int)$s['ausentes_secao'];
                                $disp = $tot > 0 ? round(($pres / $tot) * 100) : 0;
                                $dispCls = $disp >= 80 ? 'ok' : ($disp >= 50 ? 'mid' : '');
                            ?>
                                <tr>
                                    <td><strong><?= sanitize($s['secao']) ?></strong></td>
                                    <td class="num-center"><?= $tot ?></td>
                                    <td class="num-center num-green"><?= $pres ?></td>
                                    <td class="num-center num-red"><?= $aus ?></td>
                                    <td>
                                        <div class="disp-wrap">
                                            <span class="disp-pct <?= $dispCls ?>"><?= $disp ?>%</span>
                                            <div class="disp-bar">
                                                <div class="disp-bar-fill" style="width: <?= $disp ?>%;"></div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Painel Afastamentos do Dia -->
            <div class="ce-panel">
                <div class="ce-panel-head">
                    <div class="ce-panel-title">
                        <svg width="18" height="18" fill="none" stroke="#C53030" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        AFASTAMENTOS DO DIA
                    </div>
                    <span class="ce-pill-count red"><?= count($listaAfastados) ?></span>
                </div>

                <?php if (empty($listaAfastados)): ?>
                    <div class="ce-empty-state">
                        <svg width="42" height="42" fill="none" stroke="#38A169" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <h4>Todos em Pronto Emprego</h4>
                        <p>Nenhum afastamento lançado <?= $selectedDate === date('Y-m-d') ? 'hoje' : 'em ' . date('d/m/Y', strtotime($selectedDate)) ?>.</p>
                    </div>
                <?php else: ?>
                    <div class="afastado-list">
                        <?php foreach ($listaAfastados as $af):
                            $st = $af['status'];
                            $desc = $statusList[$st] ?? $st;
                            $bCls = in_array($st, ['A', 'FA', 'FB'], true) ? 'aus' : ($st === 'F' ? 'fer' : '');
                        ?>
                            <div class="afastado-item">
                                <div>
                                    <div class="afastado-name"><?= formatarNomeMilitar($af) ?></div>
                                    <div class="afastado-sec"><?= sanitize($af['secao']) ?></div>
                                </div>
                                <span class="afastado-badge <?= $bCls ?>"><?= sanitize($st . ' - ' . $desc) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>

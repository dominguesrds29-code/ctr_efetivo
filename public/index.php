<?php
// index.php
// Página Principal - Chamada Diária e Lançamento de Presença

require_once __DIR__ . '/auth.php';
requireChamada();

$user = getCurrentUser();
$selectedDate = sanitize($_GET['date'] ?? date('Y-m-d'));

// Buscar todos os militares do expediente com suas respectivas presenças no dia selecionado
try {
    $sec = getSecaoInfo($db);
    $secTable = $sec['table'];
    $secCol = $sec['name_col'];

    // Filtro para incluir apenas pessoal do expediente e excluir seções operacionais / comando / sem seção
    $filterExpediente = "
        AND u.escala = 0 
        AND u.section_id IS NOT NULL 
        AND u.section_id > 1
        AND s.id IS NOT NULL
        AND s.id NOT IN (1, 2, 8, 10, 11)
        AND TRIM(COALESCE(s.`$secCol`, '')) NOT IN ('Comando', 'COMANDO', 'CMD', 'Torre de Controle', 'TORRE DE CONTROLE', 'TWR', 'EMS', 'EMS1', 'EMS-1 / CMA-2', 'Sala AIS', 'SALA AIS', 'AIS', 'Sem Seção', '')
    ";

    if ($user['perfil'] === 'encarregado') {
        $userSecId = (int)($user['secao_id'] ?? 0);
        $userSecNome = $user['secao'] ?? '';
        $stmt = $db->prepare("
            SELECT u.*, 
                   s.`$secCol` as secao, 
                   p.status 
            FROM users u 
            JOIN `$secTable` s ON u.section_id = s.id
            LEFT JOIN presencas p ON u.id = p.militar_id AND p.data = ?
            WHERE u.deleted_at IS NULL
              $filterExpediente
              AND (u.section_id = ? OR s.`$secCol` = ?)
            ORDER BY secao ASC, u.name ASC
        ");
        $stmt->execute([$selectedDate, $userSecId, $userSecNome]);
    } else {
        $stmt = $db->prepare("
            SELECT u.*, 
                   s.`$secCol` as secao, 
                   p.status 
            FROM users u 
            JOIN `$secTable` s ON u.section_id = s.id
            LEFT JOIN presencas p ON u.id = p.militar_id AND p.data = ?
            WHERE u.deleted_at IS NULL
              $filterExpediente
            ORDER BY secao ASC, u.name ASC
        ");
        $stmt->execute([$selectedDate]);
    }
    $militares = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Erro ao buscar dados do efetivo: " . $e->getMessage());
}

// Agrupar militares por seção
$secoes = [];
foreach ($militares as $m) {
    $secNome = !empty($m['secao']) ? $m['secao'] : 'Sem Seção';
    $secoes[$secNome][] = $m;
}

$holidayInfo = null;
try {
    $stmtHol = $db->prepare("SELECT * FROM dias_sem_expediente WHERE data = ? LIMIT 1");
    $stmtHol->execute([$selectedDate]);
    $holidayInfo = $stmtHol->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Exception $e) {}

$errorMsg = sanitize($_GET['error'] ?? '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="favicon-96x96.png" sizes="96x96" />
    <link rel="shortcut icon" href="favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png" />
    <meta name="apple-mobile-web-app-title" content="DTCEA-SJ" />
    <link rel="manifest" href="site.webmanifest" />
    <title>Controle de Efetivo - DTCEA-SJ</title>
    <link rel="stylesheet" href="assets/css/style.css">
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
            <?php if ($user['perfil'] === 'admin'): ?>
                <a href="visaogeral.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    Visão Geral
                </a>
            <?php endif; ?>
            <a href="index.php" class="nav-link active">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                Lançar Chamada
            </a>
            <?php if ($user['perfil'] === 'encarregado'): ?>
                <a href="controle_efetivo.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                    Prontidão do Efetivo
                </a>
            <?php endif; ?>
            <?php if ($user['perfil'] === 'admin'): ?>
                <a href="dashboard.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10a2 2 0 002 2h2a2 2 0 002-2V5a2 2 0 00-2-2h-2a2 2 0 00-2 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Painel da Chefia
                </a>
            <?php endif; ?>
            <?php if ($user['perfil'] === 'admin'): ?>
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
            <?php endif; ?>
            <?php if ($user['perfil'] === 'admin'): ?>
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
        <?php if ($errorMsg): ?>
            <div class="alert">
                <svg width="20" height="20" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"></path></svg>
                <span><?= $errorMsg ?></span>
            </div>
        <?php endif; ?>

        <!-- Cabeçalho da Página -->
        <div class="page-header">
            <div class="page-title">
                <h2>Lançamento de Presença Diária</h2>
                <p>Selecione a data para lançar ou alterar a chamada do efetivo militar.</p>
            </div>
            <div class="page-header-actions">
                <?php if ($user['perfil'] === 'admin'): ?>
                    <button type="button" id="openNoExpedienteModalBtn" class="btn-no-expediente" title="Lançar feriado ou dia sem expediente para todo o efetivo">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path><path stroke-linecap="round" stroke-linejoin="round" d="M10 14l4 4m0-4l-4 4"></path></svg>
                        <span>Sem Expediente / Feriado</span>
                    </button>
                    <a href="relatorio_chamada.php?mes=<?= substr($selectedDate, 0, 7) ?>" class="btn-relatorio-chamada" title="Acessar relatórios da chamada e impressão mensal para o Comandante">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <span>Relatórios da Chamada</span>
                    </a>
                <?php endif; ?>
                <form action="index.php" method="GET" class="date-selector">
                    <label for="dateInput">Data da Chamada:</label>
                    <input type="date" name="date" id="dateInput" class="date-input" value="<?= $selectedDate ?>" onchange="this.form.submit()">
                </form>
            </div>
        </div>

        <?php if ($holidayInfo): ?>
            <div class="holiday-banner">
                <div class="holiday-banner-info">
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    <span>
                        <strong>Dia sem expediente registrado:</strong>
                        <?= sanitize($holidayInfo['descricao'] ?: ($statusList[$holidayInfo['status']] ?? $holidayInfo['status'])) ?>
                        (<?= sanitize($holidayInfo['status']) ?> - <?= sanitize($statusList[$holidayInfo['status']] ?? $holidayInfo['status']) ?>)
                    </span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Painel de Legendas -->
        <div class="legend-box">
            <h3>Legenda de Siglas de Presença</h3>
            <div class="legend-list">
                <div class="legend-item"><span class="legend-color p">P</span> Presente</div>
                <div class="legend-item"><span class="legend-color a">A</span> Ausente</div>
                <div class="legend-item"><span class="legend-color f">F</span> Férias</div>
                <div class="legend-item"><span class="legend-color dm">DM</span> Dispensa Médica</div>
                <div class="legend-item"><span class="legend-color sv">SV</span> Serviço</div>
                <div class="legend-item"><span class="legend-color c">C</span> Curso</div>
                <div class="legend-item"><span class="legend-color c">M</span> Missão</div>
                <div class="legend-item"><span class="legend-color p">HO</span> Home Office</div>
                <div class="legend-item"><span class="legend-color p">EA</span> Expediente Admin</div>
                <div class="legend-item"><span class="legend-color p">PA</span> Falert A (Presente)</div>
                <div class="legend-item"><span class="legend-color p">PB</span> Falert B (Presente)</div>
                <div class="legend-item"><span class="legend-color a">FA</span> Falert A (Ausente)</div>
                <div class="legend-item"><span class="legend-color a">FB</span> Falert B (Ausente)</div>
                <div class="legend-item"><span class="legend-color sv">TWR</span> Escala TWR</div>
            </div>
        </div>

        <!-- Ferramenta de Lançamento de Período -->
        <div class="legend-box" style="margin-bottom: 25px;">
            <h3>Lançar Período de Indisponibilidade / Afastamento</h3>
            <form id="periodForm" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-top: 15px; align-items: end;">
                <div>
                    <label for="periodMilitar" style="display:block; font-size: 0.85rem; font-weight: 600; color: var(--primary); margin-bottom: 5px;">Militar</label>
                    <select id="periodMilitar" class="status-select" style="max-width: 100%; border-color: var(--border);" required>
                        <option value="">-- Selecione o Militar --</option>
                        <?php foreach ($militares as $membro): ?>
                            <option value="<?= $membro['id'] ?>"><?= formatarNomeMilitar($membro) ?> (<?= $membro['secao'] ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="periodStatus" style="display:block; font-size: 0.85rem; font-weight: 600; color: var(--primary); margin-bottom: 5px;">Situação / Motivo</label>
                    <select id="periodStatus" class="status-select" style="max-width: 100%; border-color: var(--border);" required>
                        <option value="">-- Selecione o Motivo --</option>
                        <?php foreach ($statusList as $sigla => $descricao): ?>
                            <option value="<?= $sigla ?>"><?= $sigla ?> - <?= $descricao ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="periodInicio" style="display:block; font-size: 0.85rem; font-weight: 600; color: var(--primary); margin-bottom: 5px;">Data de Início</label>
                    <input type="date" id="periodInicio" class="date-input" style="width: 100%; padding: 8px 12px;" required>
                </div>
                <div>
                    <label for="periodFim" style="display:block; font-size: 0.85rem; font-weight: 600; color: var(--primary); margin-bottom: 5px;">Data de Término</label>
                    <input type="date" id="periodFim" class="date-input" style="width: 100%; padding: 8px 12px;" required>
                </div>
                <div>
                    <button type="submit" id="btnLaunchPeriod" class="btn-primary" style="margin-top: 0; padding: 10px 15px; height: 42px;">Gravar Período</button>
                </div>
            </form>
        </div>

        <!-- Listagem do Efetivo por Seção -->
        <?php foreach ($secoes as $secao => $membros): ?>
            <div class="section-card">
                <div class="section-title">
                    <span>Seção: <?= $secao ?></span>
                    <span class="section-badge"><?= count($membros) ?> Militares</span>
                </div>
                <div class="table-responsive">
                    <table class="efetivo-table">
                        <thead>
                            <tr>
                                <th style="width: 80px;">Nº</th>
                                <th>Posto / Graduação / Nome</th>
                                <th style="width: 250px;">Status de Presença</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($membros as $index => $membro): 
                                // Se for escala operacional e não tiver status ainda, o padrão sugerido pode ser 'O' (Operacional) ou '-'
                                $status = $membro['status'] ?? '';
                            ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td>
                                        <strong><?= formatarNomeMilitar($membro) ?></strong>
                                        <?php if (!empty($membro['saram'])): ?>
                                            <small style="color: var(--text-muted); display: block; font-size: 0.78rem;">SARAM: <?= $membro['saram'] ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <select class="status-select" data-militar-id="<?= $membro['id'] ?>">
                                            <option value="" <?= $status === '' ? 'selected' : '' ?>>-- Selecionar --</option>
                                            <?php foreach ($statusList as $sigla => $descricao): ?>
                                                <option value="<?= $sigla ?>" <?= $status === $sigla ? 'selected' : '' ?>>
                                                    <?= $sigla ?> - <?= $descricao ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($user['perfil'] === 'admin'): ?>
    <!-- Modal: Gerenciar Dias Sem Expediente / Feriados -->
    <div id="noExpedienteModal" class="modal-overlay" aria-hidden="true">
        <div class="modal-dialog modal-large">
            <div class="modal-header">
                <h3 class="modal-title">
                    <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    Lançar Dia Sem Expediente / Feriado
                </h3>
                <button type="button" class="modal-close-btn" id="closeNoExpedienteModalBtn" title="Fechar">&times;</button>
            </div>
            <form id="noExpedienteForm">
                <div class="modal-body">
                    <p style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 16px;">
                        Aplique automaticamente o status de feriado ou dispensa coletiva para todo o efetivo do expediente em uma data ou período, sem precisar lançar militar por militar.
                    </p>

                    <div class="holiday-form-grid">
                        <div>
                            <label for="holInicio" class="holiday-label">Data Inicial</label>
                            <input type="date" id="holInicio" class="date-input" style="width: 100%;" value="<?= $selectedDate ?>" required>
                        </div>
                        <div>
                            <label for="holFim" class="holiday-label">Data Final</label>
                            <input type="date" id="holFim" class="date-input" style="width: 100%;" value="<?= $selectedDate ?>" required>
                        </div>
                        <div>
                            <label for="holStatus" class="holiday-label">Situação / Sigla</label>
                            <select id="holStatus" class="status-select" style="max-width: 100%;" required>
                                <option value="FR" selected>FR - Feriado</option>
                                <option value="D">D - Dispensado</option>
                                <option value="FM">FM - Formatura</option>
                                <?php foreach ($statusList as $sigla => $descricao): ?>
                                    <?php if (!in_array($sigla, ['FR', 'D', 'FM'], true)): ?>
                                        <option value="<?= $sigla ?>"><?= $sigla ?> - <?= $descricao ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="holDescricao" class="holiday-label">Descrição / Motivo (Opcional)</label>
                            <input type="text" id="holDescricao" class="date-input" style="width: 100%; font-weight: 500;" placeholder="Ex: Natal, Tiradentes, Ponto Facultativo">
                        </div>
                    </div>

                    <label class="holiday-checkbox-wrap">
                        <input type="checkbox" id="holPreservar" checked>
                        <span>
                            <strong>Preservar afastamentos já lançados</strong>
                            <small style="display:block; color: var(--text-muted);">Mantém Férias (F), Dispensa Médica (DM), Serviço (SV), Curso (C), Missão (M), etc. já registrados nas datas.</small>
                        </span>
                    </label>

                    <div style="margin-top: 22px; border-top: 1px solid var(--border); padding-top: 16px;">
                        <h4 style="font-size: 0.95rem; color: var(--primary); margin-bottom: 10px;">Dias Sem Expediente Registrados</h4>
                        <div id="noExpedienteList" class="holiday-list-container">
                            <div style="color: var(--text-muted); font-size: 0.88rem;">Carregando registros...</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary-modal" id="cancelNoExpedienteBtn">Fechar</button>
                    <button type="submit" id="saveNoExpedienteBtn" class="btn-primary" style="margin-top: 0;">Aplicar para Todo o Efetivo</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- Botão de Ação Flutuante para Salvar -->
    <div class="floating-actions">
        <button id="saveCallBtn" class="btn-save-call">
            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
            Salvar Chamada
        </button>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>

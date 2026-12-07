<?php
// controle_efetivo.php
// Visão consolidada de presença diária no DTCEA-SJ (Acesso exclusivo: Encarregados e Administradores)

require_once __DIR__ . '/auth.php';
requireChamada(); // Apenas perfil encarregado e admin podem acessar

$user = getCurrentUser();
$selectedDate = sanitize($_GET['date'] ?? date('Y-m-d'));
$selectedSecao = sanitize($_GET['secao'] ?? 'TODAS');
$selectedFilter = sanitize($_GET['situacao'] ?? 'TODOS');

try {
    $sec = getSecaoInfo($db);
    $secTable = $sec['table'];
    $secCol = $sec['name_col'];

    // Mesmo filtro do expediente usado na chamada diária
    $filterExpediente = "
        AND u.escala = 0 
        AND u.section_id IS NOT NULL 
        AND u.section_id > 1
        AND s.id IS NOT NULL
        AND s.id NOT IN (1, 2, 8, 10, 11)
        AND TRIM(COALESCE(s.`$secCol`, '')) NOT IN ('Comando', 'COMANDO', 'CMD', 'Torre de Controle', 'TORRE DE CONTROLE', 'TWR', 'EMS', 'EMS1', 'EMS-1 / CMA-2', 'Sala AIS', 'SALA AIS', 'AIS', 'Sem Seção', '')
    ";

    $stmt = $db->prepare("
        SELECT u.id, u.saram, u.name, u.war_name, u.grade,
               s.`$secCol` AS secao,
               p.status
        FROM users u
        JOIN `$secTable` s ON u.section_id = s.id
        LEFT JOIN presencas p ON u.id = p.militar_id AND p.data = ?
        WHERE u.deleted_at IS NULL
          $filterExpediente
        ORDER BY s.`$secCol` ASC, u.name ASC
    ");
    $stmt->execute([$selectedDate]);
    $militares = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Erro ao buscar dados do efetivo: " . $e->getMessage());
}

// Contadores e agrupamento por seção
$totalEfetivo = count($militares);
$presentes = 0;
$ausentes = 0;
$afastados = 0;
$semLancamento = 0;

$secoesDisponiveis = [];
$secoes = [];

foreach ($militares as $m) {
    $secNome = $m['secao'] ?: 'Sem Seção';
    $secoesDisponiveis[$secNome] = true;

    $st = $m['status'] ?? '';
    $categoria = 'pendente';
    if (in_array($st, ['P', 'EA', 'HO', 'O'], true)) {
        $presentes++;
        $categoria = 'presente';
    } elseif (in_array($st, ['A', 'PA', 'PB'], true)) {
        $ausentes++;
        $categoria = 'ausente';
    } elseif ($st !== '') {
        $afastados++;
        $categoria = 'afastado';
    } else {
        $semLancamento++;
    }

    if ($selectedSecao !== 'TODAS' && $secNome !== $selectedSecao) {
        continue;
    }
    if ($selectedFilter === 'PRESENTES' && $categoria !== 'presente') {
        continue;
    }
    if ($selectedFilter === 'AUSENTES_AFASTADOS' && !in_array($categoria, ['ausente', 'afastado'], true)) {
        continue;
    }
    if ($selectedFilter === 'PENDENTES' && $categoria !== 'pendente') {
        continue;
    }

    $m['_categoria'] = $categoria;
    $secoes[$secNome][] = $m;
}

$secoesDisponiveis = array_keys($secoesDisponiveis);
sort($secoesDisponiveis);

function badgeClassParaStatus($status) {
    $val = strtolower((string)$status);
    if (in_array($val, ['p', 'ea', 'ho', 'o'], true)) return 'p';
    if (in_array($val, ['a', 'pa', 'pb'], true)) return 'a';
    if ($val === 'f') return 'f';
    if (in_array($val, ['dm', 'ins', 'lpm', 'd', 'dp'], true)) return 'dm';
    if (in_array($val, ['sv', 'ssv', 'fs'], true)) return 'sv';
    if (in_array($val, ['c', 'm'], true)) return 'c';
    return '';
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
    <title>Controle do Efetivo - DTCEA-SJ</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 18px 20px;
            box-shadow: var(--shadow);
            border-left: 5px solid var(--primary);
        }
        .stat-card.presentes { border-left-color: #38A169; }
        .stat-card.ausentes { border-left-color: #E53E3E; }
        .stat-card.afastados { border-left-color: #DD6B20; }
        .stat-card.pendentes { border-left-color: #718096; }
        .stat-label {
            font-size: 0.82rem;
            color: var(--text-muted);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .stat-value {
            font-size: 1.9rem;
            font-weight: 700;
            color: var(--primary-dark);
            margin-top: 4px;
        }
        .filter-bar {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 24px;
            box-shadow: var(--shadow);
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: flex-end;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 180px;
            flex: 1;
        }
        .filter-group label {
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--primary);
        }
        .filter-group select,
        .filter-group input {
            padding: 9px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.92rem;
        }
        .status-pill {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.82rem;
            font-weight: 700;
        }
        .status-pill.p { background: #C6F6D5; color: #22543D; }
        .status-pill.a { background: #FED7D7; color: #822727; }
        .status-pill.f { background: #BEE3F8; color: #2A4365; }
        .status-pill.dm { background: #FEEBC8; color: #7B341E; }
        .status-pill.sv { background: #E9D8FD; color: #44337A; }
        .status-pill.c { background: #B2F5EA; color: #234E52; }
        .status-pill.empty { background: #EDF2F7; color: #4A5568; font-weight: 600; }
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
            <a href="controle_efetivo.php" class="nav-link active">
                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                Controle do Efetivo
            </a>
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
        <div class="page-header">
            <div class="page-title">
                <h2>Controle do Efetivo — DTCEA-SJ</h2>
                <p>Visualização consolidada de presença de todo o efetivo do expediente por seção (somente leitura).</p>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Efetivo Expediente</div>
                <div class="stat-value"><?= $totalEfetivo ?></div>
            </div>
            <div class="stat-card presentes">
                <div class="stat-label">Presentes (P/EA/HO/O)</div>
                <div class="stat-value" style="color: #2F855A;"><?= $presentes ?></div>
            </div>
            <div class="stat-card afastados">
                <div class="stat-label">Férias / Dispensas / Outros</div>
                <div class="stat-value" style="color: #C05621;"><?= $afastados ?></div>
            </div>
            <div class="stat-card ausentes">
                <div class="stat-label">Ausentes (A/PA/PB)</div>
                <div class="stat-value" style="color: #C53030;"><?= $ausentes ?></div>
            </div>
            <div class="stat-card pendentes">
                <div class="stat-label">Sem Lançamento</div>
                <div class="stat-value" style="color: #4A5568;"><?= $semLancamento ?></div>
            </div>
        </div>

        <form method="GET" action="controle_efetivo.php" class="filter-bar">
            <div class="filter-group">
                <label for="date">Data</label>
                <input type="date" id="date" name="date" value="<?= $selectedDate ?>" onchange="this.form.submit()">
            </div>
            <div class="filter-group">
                <label for="secao">Seção</label>
                <select id="secao" name="secao" onchange="this.form.submit()">
                    <option value="TODAS" <?= $selectedSecao === 'TODAS' ? 'selected' : '' ?>>Todas as Seções</option>
                    <?php foreach ($secoesDisponiveis as $secNome): ?>
                        <option value="<?= sanitize($secNome) ?>" <?= $selectedSecao === $secNome ? 'selected' : '' ?>><?= sanitize($secNome) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label for="situacao">Situação</label>
                <select id="situacao" name="situacao" onchange="this.form.submit()">
                    <option value="TODOS" <?= $selectedFilter === 'TODOS' ? 'selected' : '' ?>>Todos os Militares</option>
                    <option value="PRESENTES" <?= $selectedFilter === 'PRESENTES' ? 'selected' : '' ?>>Somente Presentes</option>
                    <option value="AUSENTES_AFASTADOS" <?= $selectedFilter === 'AUSENTES_AFASTADOS' ? 'selected' : '' ?>>Ausentes / Afastados</option>
                    <option value="PENDENTES" <?= $selectedFilter === 'PENDENTES' ? 'selected' : '' ?>>Sem Lançamento</option>
                </select>
            </div>
            <div class="filter-group">
                <label for="buscaNome">Buscar Militar</label>
                <input type="text" id="buscaNome" placeholder="Nome ou SARAM..." oninput="filtrarMilitaresLocal()">
            </div>
        </form>

        <?php if (empty($secoes)): ?>
            <div class="section-card" style="padding: 32px; text-align: center; color: var(--text-muted);">
                Nenhum militar encontrado para os filtros selecionados em <?= date('d/m/Y', strtotime($selectedDate)) ?>.
            </div>
        <?php else: ?>
            <?php foreach ($secoes as $secNome => $membros): ?>
                <div class="section-card secao-bloco">
                    <div class="section-title">
                        <span>Seção: <?= sanitize($secNome) ?></span>
                        <span class="section-badge"><?= count($membros) ?> Militares</span>
                    </div>
                    <div class="table-responsive">
                        <table class="efetivo-table">
                            <thead>
                                <tr>
                                    <th style="width: 70px;">Nº</th>
                                    <th>Posto / Graduação / Nome</th>
                                    <th style="width: 260px;">Situação em <?= date('d/m/Y', strtotime($selectedDate)) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($membros as $idx => $m):
                                    $st = $m['status'] ?? '';
                                    $cls = badgeClassParaStatus($st);
                                    $desc = $st !== '' ? ($st . ' - ' . ($statusList[$st] ?? $st)) : 'Sem lançamento';
                                ?>
                                    <tr class="militar-row">
                                        <td><?= $idx + 1 ?></td>
                                        <td>
                                            <strong><?= formatarNomeMilitar($m) ?></strong>
                                            <?php if (!empty($m['name']) && $m['name'] !== formatarNomeMilitar($m)): ?>
                                                <small style="color: var(--text-muted); display: block; font-size: 0.78rem;"><?= sanitize($m['name']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-pill <?= $cls ?: 'empty' ?>"><?= sanitize($desc) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <script>
        function filtrarMilitaresLocal() {
            const termo = document.getElementById('buscaNome').value.toUpperCase().trim();
            document.querySelectorAll('.secao-bloco').forEach(bloco => {
                let visiveis = 0;
                bloco.querySelectorAll('.militar-row').forEach(row => {
                    const match = row.innerText.toUpperCase().includes(termo);
                    row.style.display = match ? '' : 'none';
                    if (match) visiveis++;
                });
                bloco.style.display = visiveis > 0 ? '' : 'none';
            });
        }
    </script>
</body>
</html>

<?php
// relatorio_chamada_print.php
// Relatório Mensal de Presença do Efetivo para Impressão e Entrega ao Comandante (Apenas Admin)

require_once __DIR__ . '/auth.php';
requireAdmin();

$user = getCurrentUser();

$mes = sanitize($_GET['mes'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) {
    $mes = date('Y-m');
}
$secaoId = isset($_GET['secao_id']) ? (int)$_GET['secao_id'] : 0;
$incluirMatriz = !isset($_GET['matriz']) || $_GET['matriz'] === '1';

$dataInicio = $mes . '-01';
$diasNoMes = (int)date('t', strtotime($dataInicio));
$dataFim = $mes . '-' . str_pad((string)$diasNoMes, 2, '0', STR_PAD_LEFT);

$statusGrupos = [
    'presentes' => ['P', 'EA', 'HO', 'O', 'PA', 'PB'],
    'ausentes'  => ['A', 'FA', 'FB'],
    'ferias'    => ['F'],
    'saude'     => ['DM', 'INS', 'LPM', 'D', 'DP'],
    'afastados' => ['C', 'M'],
    'servico'   => ['SV', 'SSV', 'FR', 'FM', 'FS', 'TWR'],
];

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

    $secoesList = $db->query("
        SELECT DISTINCT s.id, s.`$secCol` as nome
        FROM `$secTable` s
        JOIN users u ON u.section_id = s.id
        WHERE u.deleted_at IS NULL $filterExpediente
        ORDER BY nome ASC
    ")->fetchAll();

    $whereMilitar = "WHERE u.deleted_at IS NULL $filterExpediente";
    $paramsMilitar = [];
    $secaoFiltroNome = 'Todas as Seções (Expediente)';

    if ($secaoId > 0) {
        $whereMilitar .= " AND u.section_id = ?";
        $paramsMilitar[] = $secaoId;
        foreach ($secoesList as $sItem) {
            if ((int)$sItem['id'] === $secaoId) {
                $secaoFiltroNome = $sItem['nome'];
                break;
            }
        }
    }

    $stmtMil = $db->prepare("
        SELECT u.id, u.name, u.war_name, u.grade, u.saram, u.section_id, s.`$secCol` as secao
        FROM users u
        JOIN `$secTable` s ON u.section_id = s.id
        $whereMilitar
        ORDER BY secao ASC, u.name ASC
    ");
    $stmtMil->execute($paramsMilitar);
    $militares = $stmtMil->fetchAll();

    $stmtPres = $db->prepare("
        SELECT p.militar_id, p.data, p.status
        FROM presencas p
        JOIN users u ON p.militar_id = u.id
        JOIN `$secTable` s ON u.section_id = s.id
        $whereMilitar
          AND p.data BETWEEN ? AND ?
    ");
    $stmtPres->execute(array_merge($paramsMilitar, [$dataInicio, $dataFim]));
    $presencasRaw = $stmtPres->fetchAll();

    $matriz = [];
    foreach ($presencasRaw as $pr) {
        $matriz[(int)$pr['militar_id']][$pr['data']] = $pr['status'];
    }

    $porPessoa = [];
    $porSecao = [];
    $totaisGerais = [
        'efetivo' => count($militares),
        'total' => 0,
        'presentes' => 0,
        'ausentes' => 0,
        'ferias' => 0,
        'saude' => 0,
        'afastados' => 0,
        'servico' => 0,
    ];

    foreach ($militares as $m) {
        $mid = (int)$m['id'];
        $sid = (int)$m['section_id'];

        if (!isset($porSecao[$sid])) {
            $porSecao[$sid] = [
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

        $counts = [
            'total' => 0,
            'presentes' => 0,
            'ausentes' => 0,
            'ferias' => 0,
            'saude' => 0,
            'afastados' => 0,
            'servico' => 0,
        ];

        if (!empty($matriz[$mid])) {
            foreach ($matriz[$mid] as $dt => $st) {
                $counts['total']++;
                $totaisGerais['total']++;
                $porSecao[$sid]['total']++;

                $cat = 'servico';
                if (in_array($st, $statusGrupos['presentes'], true)) $cat = 'presentes';
                elseif (in_array($st, $statusGrupos['ausentes'], true)) $cat = 'ausentes';
                elseif (in_array($st, $statusGrupos['ferias'], true)) $cat = 'ferias';
                elseif (in_array($st, $statusGrupos['saude'], true)) $cat = 'saude';
                elseif (in_array($st, $statusGrupos['afastados'], true)) $cat = 'afastados';

                $counts[$cat]++;
                $totaisGerais[$cat]++;
                $porSecao[$sid][$cat]++;
            }
        }

        $porPessoa[$mid] = [
            'militar' => $m,
            'counts' => $counts,
        ];
    }

} catch (PDOException $e) {
    die("Erro ao gerar relatório para impressão: " . $e->getMessage());
}

$mesesPt = [
    '01' => 'JANEIRO', '02' => 'FEVEREIRO', '03' => 'MARÇO', '04' => 'ABRIL',
    '05' => 'MAIO', '06' => 'JUNHO', '07' => 'JULHO', '08' => 'AGOSTO',
    '09' => 'SETEMBRO', '10' => 'OUTUBRO', '11' => 'NOVEMBRO', '12' => 'DEZEMBRO'
];
$mesParts = explode('-', $mes);
$mesTitulo = ($mesesPt[$mesParts[1]] ?? $mesParts[1]) . ' / ' . $mesParts[0];
$taxaGeral = $totaisGerais['total'] > 0 ? round(($totaisGerais['presentes'] / $totaisGerais['total']) * 100, 1) : 0;

function printStatusBg($st) {
    if (in_array($st, ['P', 'EA', 'HO', 'O', 'PA', 'PB'], true)) return 'st-p';
    if (in_array($st, ['A', 'FA', 'FB'], true)) return 'st-a';
    if ($st === 'F') return 'st-f';
    if (in_array($st, ['DM', 'INS', 'LPM', 'D', 'DP'], true)) return 'st-dm';
    if (in_array($st, ['SV', 'SSV', 'FR', 'FM', 'FS', 'TWR'], true)) return 'st-sv';
    if (in_array($st, ['C', 'M'], true)) return 'st-c';
    return '';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Relatório Mensal de Presença - <?= sanitize($mesTitulo) ?> - DTCEA-SJ</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #CBD5E1;
            color: #111827;
            font-size: 8.5pt;
            line-height: 1.3;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar-print {
            background: #002F6C;
            color: #FFFFFF;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            position: sticky;
            top: 0;
            z-index: 50;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }
        .toolbar-form {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .toolbar-form label {
            font-size: 0.85rem;
            font-weight: 600;
        }
        .toolbar-form input, .toolbar-form select {
            padding: 6px 10px;
            border-radius: 6px;
            border: 1px solid #94A3B8;
            font-size: 0.85rem;
        }
        .toolbar-btns {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .btn-tb {
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 0.88rem;
            cursor: pointer;
            text-decoration: none;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-tb-print {
            background: #FEC111;
            color: #001F4C;
        }
        .btn-tb-print:hover {
            background: #E5AE0F;
        }
        .btn-tb-back {
            background: rgba(255,255,255,0.15);
            color: #FFFFFF;
            border: 1px solid rgba(255,255,255,0.35);
        }
        .btn-tb-apply {
            background: #1E4E8C;
            color: #FFFFFF;
            border: 1px solid #60A5FA;
        }

        .sheet {
            width: 277mm;
            min-height: 190mm;
            margin: 16px auto;
            background: #FFFFFF;
            padding: 10mm 12mm;
            box-shadow: 0 4px 16px rgba(0,0,0,0.15);
        }

        /* Cabeçalho Oficial */
        .doc-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 2px solid #002F6C;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .doc-header-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .doc-logo {
            height: 46px;
            width: auto;
        }
        .doc-org p {
            font-size: 8pt;
            font-weight: 700;
            color: #002F6C;
            text-transform: uppercase;
        }
        .doc-org h1 {
            font-size: 11.5pt;
            color: #001F4C;
            margin-top: 2px;
        }
        .doc-meta {
            text-align: right;
            font-size: 8pt;
            color: #374151;
        }
        .doc-meta strong {
            color: #002F6C;
        }

        .section-heading {
            background: #002F6C;
            color: #FFFFFF;
            font-size: 8.5pt;
            font-weight: 700;
            padding: 4px 8px;
            text-transform: uppercase;
            margin-top: 10px;
            margin-bottom: 4px;
            border-radius: 2px;
        }

        table.rep-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.rep-table th, table.rep-table td {
            border: 1px solid #94A3B8;
            padding: 3px 5px;
            text-align: center;
        }
        table.rep-table th {
            background: #E2E8F0;
            color: #001F4C;
            font-weight: 700;
            font-size: 7.5pt;
        }
        table.rep-table td.left, table.rep-table th.left {
            text-align: left;
        }
        table.rep-table tr.total-row td {
            background: #F1F5F9;
            font-weight: 700;
        }

        /* Matriz Compacta A4 Paisagem */
        table.mat-print {
            width: 100%;
            border-collapse: collapse;
            font-size: 6.8pt;
            margin-bottom: 8px;
        }
        table.mat-print th, table.mat-print td {
            border: 1px solid #CBD5E1;
            padding: 2px 1px;
            text-align: center;
        }
        table.mat-print th {
            background: #E2E8F0;
            color: #001F4C;
            font-weight: 700;
        }
        table.mat-print td.col-mil, table.mat-print th.col-mil {
            text-align: left;
            padding: 2px 4px;
            white-space: nowrap;
            max-width: 145px;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        table.mat-print th.wknd, table.mat-print td.wknd {
            background-color: #F1F5F9;
        }
        .st-p { background: #DCFCE7; color: #166534; font-weight: 700; }
        .st-a { background: #FEE2E2; color: #991B1B; font-weight: 700; }
        .st-f { background: #FEF9C3; color: #854D0E; font-weight: 700; }
        .st-dm { background: #F3E8FF; color: #6B21A8; font-weight: 700; }
        .st-sv { background: #DBEAFE; color: #1E40AF; font-weight: 700; }
        .st-c { background: #FFEDD5; color: #9A3412; font-weight: 700; }

        .legend-print {
            font-size: 7.2pt;
            color: #334155;
            border: 1px solid #CBD5E1;
            background: #F8FAFC;
            padding: 5px 8px;
            margin-bottom: 14px;
        }

        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: 22px;
            padding: 0 25mm;
            page-break-inside: avoid;
        }
        .sig-box {
            width: 85mm;
            text-align: center;
            font-size: 8.5pt;
        }
        .sig-line {
            border-top: 1px solid #111827;
            margin-bottom: 4px;
            padding-top: 4px;
            font-weight: 700;
        }

        @media print {
            body {
                background: #FFFFFF;
            }
            .toolbar-print {
                display: none !important;
            }
            .sheet {
                width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <!-- Barra de Ferramentas (não impressa) -->
    <div class="toolbar-print">
        <form action="relatorio_chamada_print.php" method="GET" class="toolbar-form">
            <label for="mesPrint">Mês:</label>
            <input type="month" id="mesPrint" name="mes" value="<?= sanitize($mes) ?>">

            <label for="secPrint">Seção:</label>
            <select id="secPrint" name="secao_id">
                <option value="0">Todas as Seções</option>
                <?php foreach ($secoesList as $secItem): ?>
                    <option value="<?= (int)$secItem['id'] ?>" <?= $secaoId === (int)$secItem['id'] ? 'selected' : '' ?>>
                        <?= sanitize($secItem['nome']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label style="display:flex; align-items:center; gap:5px; cursor:pointer;">
                <input type="checkbox" name="matriz" value="1" <?= $incluirMatriz ? 'checked' : '' ?>>
                Incluir Mapa Diário (01 a <?= $diasNoMes ?>)
            </label>
            <input type="hidden" name="matriz" value="<?= $incluirMatriz ? '1' : '0' ?>" id="matrizHidden" disabled>

            <button type="submit" class="btn-tb btn-tb-apply">Atualizar Prévia</button>
        </form>

        <div class="toolbar-btns">
            <a href="relatorio_chamada.php?mes=<?= urlencode($mes) ?>&secao_id=<?= (int)$secaoId ?>" class="btn-tb btn-tb-back">Voltar aos Relatórios</a>
            <button type="button" onclick="window.print()" class="btn-tb btn-tb-print">
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg>
                Imprimir / Salvar PDF
            </button>
        </div>
    </div>

    <div class="sheet">
        <!-- Cabeçalho Oficial -->
        <div class="doc-header">
            <div class="doc-header-left">
                <img src="dtcea_sj_logo.png" alt="DTCEA-SJ" class="doc-logo">
                <div class="doc-org">
                    <p>Ministério da Defesa • Comando da Aeronáutica • DTCEA-SJ</p>
                    <h1>RELATÓRIO MENSAL DE CONTROLE DE PRESENÇA DO EFETIVO</h1>
                </div>
            </div>
            <div class="doc-meta">
                <div><strong>Mês de Referência:</strong> <?= sanitize($mesTitulo) ?></div>
                <div><strong>Escopo:</strong> <?= sanitize($secaoFiltroNome) ?></div>
                <div><strong>Emitido em:</strong> <?= date('d/m/Y H:i') ?> por <?= sanitize($user['nome']) ?></div>
            </div>
        </div>

        <!-- 1. Resumo Consolidado por Seção -->
        <div class="section-heading">1. Resumo Consolidado por Seção</div>
        <table class="rep-table">
            <thead>
                <tr>
                    <th class="left">Seção</th>
                    <th>Efetivo</th>
                    <th>Total Lançamentos</th>
                    <th>Presentes (P/EA/HO/PA/PB/O)</th>
                    <th>Ausentes (A/FA/FB)</th>
                    <th>Férias (F)</th>
                    <th>Saúde / Dispensas</th>
                    <th>Curso / Missão</th>
                    <th>Serviço / Outros</th>
                    <th>Taxa de Presença</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($porSecao as $sRow):
                    $pctSec = $sRow['total'] > 0 ? round(($sRow['presentes'] / $sRow['total']) * 100, 1) : 0;
                ?>
                    <tr>
                        <td class="left"><strong><?= sanitize($sRow['secao']) ?></strong></td>
                        <td><?= $sRow['efetivo'] ?></td>
                        <td><?= $sRow['total'] ?></td>
                        <td><?= $sRow['presentes'] ?></td>
                        <td><?= $sRow['ausentes'] ?></td>
                        <td><?= $sRow['ferias'] ?></td>
                        <td><?= $sRow['saude'] ?></td>
                        <td><?= $sRow['afastados'] ?></td>
                        <td><?= $sRow['servico'] ?></td>
                        <td><strong><?= $pctSec ?>%</strong></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td class="left">TOTAL GERAL</td>
                    <td><?= $totaisGerais['efetivo'] ?></td>
                    <td><?= $totaisGerais['total'] ?></td>
                    <td><?= $totaisGerais['presentes'] ?></td>
                    <td><?= $totaisGerais['ausentes'] ?></td>
                    <td><?= $totaisGerais['ferias'] ?></td>
                    <td><?= $totaisGerais['saude'] ?></td>
                    <td><?= $totaisGerais['afastados'] ?></td>
                    <td><?= $totaisGerais['servico'] ?></td>
                    <td><?= $taxaGeral ?>%</td>
                </tr>
            </tbody>
        </table>

        <!-- 2. Mapa Mensal Individual -->
        <?php if ($incluirMatriz): ?>
            <div class="section-heading">2. Mapa Mensal Individual de Presença (Dias 01 a <?= $diasNoMes ?>)</div>
            <table class="mat-print">
                <thead>
                    <tr>
                        <th style="width:22px;">Nº</th>
                        <th class="col-mil">Posto/Grad e Nome</th>
                        <?php if ($secaoId === 0): ?>
                            <th class="col-mil">Seção</th>
                        <?php endif; ?>
                        <?php for ($d = 1; $d <= $diasNoMes; $d++):
                            $dtStr = $mes . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                            $dow = (int)date('w', strtotime($dtStr));
                            $isWknd = ($dow === 0 || $dow === 6);
                        ?>
                            <th class="<?= $isWknd ? 'wknd' : '' ?>"><?= str_pad((string)$d, 2, '0', STR_PAD_LEFT) ?></th>
                        <?php endfor; ?>
                        <th>P</th>
                        <th>A</th>
                        <th>F</th>
                        <th>DM</th>
                        <th>Out</th>
                        <th>%</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idx = 1; foreach ($porPessoa as $mid => $pRow):
                        $m = $pRow['militar'];
                        $c = $pRow['counts'];
                        $outros = $c['afastados'] + $c['servico'];
                        $pctMil = $c['total'] > 0 ? round(($c['presentes'] / $c['total']) * 100, 0) : 0;
                    ?>
                        <tr>
                            <td><?= $idx++ ?></td>
                            <td class="col-mil"><strong><?= sanitize(formatarNomeMilitar($m)) ?></strong></td>
                            <?php if ($secaoId === 0): ?>
                                <td class="col-mil"><?= sanitize($m['secao']) ?></td>
                            <?php endif; ?>
                            <?php for ($d = 1; $d <= $diasNoMes; $d++):
                                $dtStr = $mes . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                                $dow = (int)date('w', strtotime($dtStr));
                                $isWknd = ($dow === 0 || $dow === 6);
                                $st = $matriz[$mid][$dtStr] ?? '';
                                $cls = $st !== '' ? printStatusBg($st) : '';
                            ?>
                                <td class="<?= trim(($isWknd ? 'wknd ' : '') . $cls) ?>">
                                    <?= $st !== '' ? sanitize($st) : '-' ?>
                                </td>
                            <?php endfor; ?>
                            <td><strong><?= $c['presentes'] ?></strong></td>
                            <td><?= $c['ausentes'] ?></td>
                            <td><?= $c['ferias'] ?></td>
                            <td><?= $c['saude'] ?></td>
                            <td><?= $outros ?></td>
                            <td><strong><?= $pctMil ?>%</strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- Legenda -->
        <div class="legend-print">
            <strong>Legenda:</strong>
            P = Presente | EA = Expediente Admin | HO = Home Office | PA/PB = Falert A/B (Presente) |
            A = Ausente | FA/FB = Falert A/B (Ausente) | F = Férias | DM = Dispensa Médica | LPM = Licença |
            INS = Instalação | D/DP = Dispensa | C = Curso | M = Missão | SV/SSV = Serviço / Saindo de Serviço | TWR = Escala TWR
        </div>

        <!-- Assinaturas -->
        <div class="signatures">
            <div class="sig-box">
                <div class="sig-line"><?= sanitize($user['nome']) ?></div>
                <div>Responsável pelo Controle de Efetivo</div>
            </div>
            <div class="sig-box">
                <div class="sig-line">Comandante do DTCEA-SJ</div>
                <div>Ciente / Despacho</div>
            </div>
        </div>
    </div>

    <script>
        // Garante que desmarcar o checkbox envie matriz=0
        document.querySelector('.toolbar-form').addEventListener('submit', function() {
            const chk = this.querySelector('input[type="checkbox"][name="matriz"]');
            const hid = document.getElementById('matrizHidden');
            if (!chk.checked) {
                hid.disabled = false;
                hid.value = '0';
            } else {
                hid.disabled = true;
            }
        });
    </script>
</body>
</html>

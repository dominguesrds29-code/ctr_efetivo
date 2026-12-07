<?php
// ficha_apresentacao_pdf.php
// Versão oficial A4 da Ficha de Dados Pessoais de Apresentação para geração de PDF

require_once __DIR__ . '/auth.php';
requireSecretariaOrAdmin();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die("Ficha não especificada.");
}

$stmt = $db->prepare("SELECT * FROM fichas_apresentacao WHERE id = ?");
$stmt->execute([$id]);
$ficha = $stmt->fetch();

if (!$ficha) {
    die("Ficha de apresentação não encontrada.");
}

$dependentes = [];
if (!empty($ficha['dependentes'])) {
    $decoded = json_decode($ficha['dependentes'], true);
    if (is_array($decoded)) {
        $dependentes = $decoded;
    }
}

function pdfVal($val) {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

function pdfDate($val) {
    $val = trim((string)$val);
    if ($val === '' || $val === '0000-00-00') return '_____ / _____ / _________';
    $ts = strtotime($val);
    if (!$ts) return pdfVal($val);
    return date('d / m / Y', $ts);
}

$vacSim = ($ficha['vacina_covid'] === 'Sim') ? 'X' : '&nbsp;&nbsp;';
$vacNao = ($ficha['vacina_covid'] === 'Não') ? 'X' : '&nbsp;&nbsp;';
$arrSim = ($ficha['arranchado'] === 'Sim') ? 'X' : '';
$arrNao = ($ficha['arranchado'] === 'Não') ? 'X' : '';
$restSim = ($ficha['restricao_medicamento'] === 'Sim') ? 'X' : '';
$restNao = ($ficha['restricao_medicamento'] === 'Não') ? 'X' : '';

$depRowsCount = max(4, count($dependentes));
$fileTitle = 'Ficha_Apresentacao_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $ficha['nome_guerra'] ?: $ficha['nome_completo']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title><?= pdfVal($fileTitle) ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 14mm;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: "Times New Roman", Times, serif;
            background: #E2E8F0;
            color: #000;
            font-size: 11pt;
            line-height: 1.25;
        }
        .toolbar-print {
            background: #002F6C;
            color: #fff;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-family: 'Segoe UI', Arial, sans-serif;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            border-bottom: 3px solid #FEC111;
        }
        .toolbar-print .info {
            font-size: 0.92rem;
        }
        .toolbar-print .actions {
            display: flex;
            gap: 10px;
        }
        .btn-tool {
            padding: 9px 18px;
            border-radius: 6px;
            border: none;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-print { background: #FEC111; color: #001F4C; }
        .btn-back { background: rgba(255,255,255,0.16); color: #fff; }

        .a4-page {
            width: 210mm;
            min-height: 297mm;
            margin: 20px auto;
            background: #fff;
            padding: 12mm 14mm;
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }
        .doc-header {
            text-align: center;
            margin-bottom: 12px;
        }
        .doc-header p {
            font-size: 10.5pt;
            font-weight: normal;
            letter-spacing: 0.2px;
        }
        .doc-header .om-underline {
            text-decoration: underline;
        }
        .doc-title {
            text-align: center;
            font-size: 11.5pt;
            font-weight: bold;
            text-decoration: underline;
            margin: 10px 0 12px;
        }

        table.ficha-grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.ficha-grid td {
            border: 1px solid #000;
            padding: 3px 6px;
            vertical-align: middle;
            font-size: 9.5pt;
            height: 21px;
            word-wrap: break-word;
        }
        .lbl {
            font-weight: bold;
            font-style: italic;
            text-align: center;
            background: #fff;
        }
        .lbl-left {
            font-weight: bold;
            font-style: italic;
            text-align: left;
        }
        .val {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9.5pt;
            color: #111;
        }
        .val-center {
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9.5pt;
        }
        .check-line {
            display: inline-block;
            min-width: 28px;
            border-bottom: 1px solid #000;
            text-align: center;
            font-weight: bold;
            font-family: Arial, sans-serif;
        }
        .signature-section {
            margin-top: 24px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 26px;
            font-size: 10pt;
            page-break-inside: avoid;
        }
        .signature-date {
            width: 100%;
            text-align: right;
        }
        .signature-line-box {
            width: 340px;
            text-align: center;
        }
        .signature-line {
            border-top: 1px solid #000;
            padding-top: 5px;
            font-weight: bold;
        }
        .signature-sub {
            font-size: 9pt;
            font-style: italic;
        }

        @media print {
            body {
                background: #fff;
            }
            .toolbar-print {
                display: none !important;
            }
            .a4-page {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>

<div class="toolbar-print">
    <div class="info">
        <strong>Pré-visualização Oficial (A4)</strong> — Use o botão ao lado e selecione <em>"Salvar como PDF"</em> ou imprima diretamente.
    </div>
    <div class="actions">
        <a href="ficha_apresentacao.php" class="btn-tool btn-back">← Painel da Secretaria</a>
        <button type="button" onclick="window.print()" class="btn-tool btn-print">🖨️ Imprimir / Salvar PDF</button>
    </div>
</div>

<div class="a4-page">
    <div class="doc-header">
        <p>COMANDO DA AERONÁUTICA</p>
        <p>CENTRO REGIONAL DE CONTROLE DO ESPAÇO AÉREO SUDESTE</p>
        <p class="om-underline">DESTACAMENTO DE CONTROLE DO ESPAÇO AÉREO DE SÃO JOSÉ DOS CAMPOS</p>
    </div>

    <div class="doc-title">DADOS PESSOAIS DE APRESENTAÇÃO</div>

    <table class="ficha-grid">
        <colgroup>
            <col style="width: 19%;">
            <col style="width: 15%;">
            <col style="width: 16%;">
            <col style="width: 17%;">
            <col style="width: 16%;">
            <col style="width: 17%;">
        </colgroup>

        <tr>
            <td colspan="2" class="lbl">Data de Apresentação na OM</td>
            <td colspan="4" class="val-center"><?= pdfDate($ficha['data_apresentacao']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Nome Completo</td>
            <td colspan="5" class="val"><?= pdfVal($ficha['nome_completo']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Nome de Guerra</td>
            <td colspan="5" class="val"><?= pdfVal($ficha['nome_guerra']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Posto/Grad.</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['posto_grad']) ?></td>
            <td class="lbl">Especialidade</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['especialidade']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Endereço</td>
            <td colspan="5" class="val"><?= pdfVal($ficha['endereco']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Cidade</td>
            <td colspan="3" class="val"><?= pdfVal($ficha['cidade']) ?></td>
            <td class="lbl">CEP</td>
            <td class="val"><?= pdfVal($ficha['cep']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Tel. Fixo</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['tel_fixo']) ?></td>
            <td class="lbl">Tel. Celular</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['tel_celular']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Tel. P/ Recado</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['tel_recado']) ?></td>
            <td class="lbl">Responsável</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['responsavel_recado']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Identidade</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['identidade']) ?></td>
            <td class="lbl">CPF</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['cpf']) ?></td>
        </tr>
        <tr>
            <td class="lbl">E-mails</td>
            <td colspan="5" class="val"><?= pdfVal($ficha['emails']) ?></td>
        </tr>
        <tr>
            <td class="lbl">SARAM</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['saram']) ?></td>
            <td class="lbl">Banco Nome</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['banco_nome']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Banco nº</td>
            <td class="val"><?= pdfVal($ficha['banco_numero']) ?></td>
            <td class="lbl">Agência</td>
            <td class="val"><?= pdfVal($ficha['agencia']) ?></td>
            <td class="lbl">C/C</td>
            <td class="val"><?= pdfVal($ficha['conta_corrente']) ?></td>
        </tr>

        <?php for ($i = 0; $i < $depRowsCount; $i++): ?>
            <?php
                $dep = $dependentes[$i] ?? null;
                $depStr = '';
                if ($dep) {
                    $parts = array_filter([
                        $dep['nome'] ?? '',
                        $dep['parentesco'] ?? '',
                        !empty($dep['data_nascimento']) ? date('d/m/Y', strtotime($dep['data_nascimento'])) : ''
                    ], fn($x) => trim((string)$x) !== '');
                    $depStr = implode('  —  ', $parts);
                }
            ?>
            <tr>
                <?php if ($i === 0): ?>
                    <td rowspan="<?= $depRowsCount ?>" class="lbl" style="line-height:1.35;">
                        Dependentes /<br>Parentesco /<br>Data Nascimento
                    </td>
                <?php endif; ?>
                <td colspan="5" class="val"><?= pdfVal($depStr) ?></td>
            </tr>
        <?php endfor; ?>

        <tr>
            <td class="lbl">RC/RA</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['rc_ra']) ?></td>
            <td class="lbl">Vacina COVID</td>
            <td class="val-center" style="font-family: 'Times New Roman', serif;">
                Sim (<?= $vacSim ?>) Não (<?= $vacNao ?>)
            </td>
            <td class="val" style="vertical-align:top; font-size:8.5pt;">
                <span style="font-family:'Times New Roman', serif;">Quantas doses?</span><br>
                <strong><?= pdfVal($ficha['vacina_covid_doses']) ?></strong>
            </td>
        </tr>
        <tr>
            <td class="lbl">PIS/PASEP</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['pis_pasep']) ?></td>
            <td class="lbl">T. Sanguíneo</td>
            <td colspan="2" class="val-center"><strong><?= pdfVal($ficha['tipo_sanguineo']) ?></strong></td>
        </tr>
        <tr>
            <td class="lbl">Antiga OM</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['antiga_om']) ?></td>
            <td class="lbl">Arranchado</td>
            <td class="val-center" style="font-family:'Times New Roman', serif;">
                Sim: <span class="check-line"><?= $arrSim ?></span>
            </td>
            <td class="val-center" style="font-family:'Times New Roman', serif;">
                Não: <span class="check-line"><?= $arrNao ?></span>
            </td>
        </tr>
        <tr>
            <td class="lbl">Telefone</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['telefone_antiga_om']) ?></td>
            <td class="lbl">Data Nasc.</td>
            <td colspan="2" class="val-center"><?= pdfDate($ficha['data_nascimento']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Data de Praça</td>
            <td colspan="2" class="val-center"><?= pdfDate($ficha['data_praca']) ?></td>
            <td class="lbl">Ult. Promoção</td>
            <td colspan="2" class="val-center"><?= pdfDate($ficha['ult_promocao']) ?></td>
        </tr>

        <tr>
            <td colspan="3" class="lbl">Em caso de ACIDENTE avisar a (nome)</td>
            <td colspan="3" class="val"><?= pdfVal($ficha['acidente_avisar_nome']) ?></td>
        </tr>
        <tr>
            <td colspan="2" class="lbl">Grau de Parentesco</td>
            <td colspan="4" class="val"><?= pdfVal($ficha['acidente_parentesco']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Endereço</td>
            <td colspan="5" class="val"><?= pdfVal($ficha['acidente_endereco']) ?></td>
        </tr>
        <tr>
            <td class="lbl">Telefone Fixo</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['acidente_tel_fixo']) ?></td>
            <td class="lbl">Tel. Celular</td>
            <td colspan="2" class="val"><?= pdfVal($ficha['acidente_tel_celular']) ?></td>
        </tr>
        <tr>
            <td colspan="4" class="lbl">Possui alguma restrição a medicamentos</td>
            <td class="val-center" style="font-family:'Times New Roman', serif;">
                Sim: <span class="check-line"><?= $restSim ?></span>
            </td>
            <td class="val-center" style="font-family:'Times New Roman', serif;">
                Não: <span class="check-line"><?= $restNao ?></span>
            </td>
        </tr>
        <tr>
            <td class="lbl">Qual?</td>
            <td colspan="5" class="val"><?= pdfVal($ficha['restricao_medicamento_qual']) ?></td>
        </tr>
    </table>

    <div class="signature-section">
        <div class="signature-date">
            São José dos Campos, _____ de ________________________ de _________.
        </div>
        <div class="signature-line-box">
            <div class="signature-line">
                <?= pdfVal(trim(($ficha['posto_grad'] ? $ficha['posto_grad'] . ' ' : '') . $ficha['nome_completo'])) ?>
            </div>
            <div class="signature-sub">Assinatura do Militar</div>
        </div>
    </div>
</div>

<?php if (!empty($_GET['print'])): ?>
<script>
    window.addEventListener('load', function() {
        setTimeout(function() { window.print(); }, 250);
    });
</script>
<?php endif; ?>

</body>
</html>

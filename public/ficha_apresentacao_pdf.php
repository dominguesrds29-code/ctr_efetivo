<?php
// ficha_apresentacao_pdf.php
// Versão oficial A4 da Ficha de Dados Pessoais de Apresentação para arquivamento e impressão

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
    return date('d/m/Y', $ts);
}

function renderCheckBox($checked) {
    return $checked
        ? '<span class="chk-box checked">X</span>'
        : '<span class="chk-box">&nbsp;</span>';
}

$depRowsCount = max(4, count($dependentes));
$fileTitle = 'Ficha_Apresentacao_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $ficha['nome_guerra'] ?: $ficha['nome_completo']);
$nomeAssinatura = trim(($ficha['posto_grad'] ? $ficha['posto_grad'] . ' ' : '') . $ficha['nome_completo']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title><?= pdfVal($fileTitle) ?></title>
    <style>
        /* @page com margin 0 oculta cabeçalho/rodapé automático (URL/data) do navegador na impressão */
        @page {
            size: A4 portrait;
            margin: 0;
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
            font-size: 9.2pt;
            line-height: 1.25;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar-print {
            background: #002F6C;
            color: #fff;
            padding: 12px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            border-bottom: 3px solid #FEC111;
        }
        .toolbar-print .info {
            font-size: 0.9rem;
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
            margin: 18px auto;
            background: #fff;
            padding: 12mm 14mm 11mm;
            box-shadow: 0 6px 24px rgba(0,0,0,0.18);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* Cabeçalho Institucional */
        .doc-header {
            display: flex;
            align-items: center;
            gap: 14px;
            border-bottom: 2px solid #002F6C;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }
        .doc-header img {
            width: 50px;
            height: auto;
            object-fit: contain;
        }
        .doc-header-text {
            flex: 1;
            text-align: center;
            padding-right: 50px; /* Compensa a largura do brasão para centralizar perfeitamente o texto */
        }
        .doc-header-text p {
            font-family: "Times New Roman", Times, serif;
            font-size: 9.8pt;
            font-weight: 700;
            color: #111;
            letter-spacing: 0.3px;
            line-height: 1.3;
        }
        .doc-header-text .om-name {
            font-size: 10.2pt;
            color: #002F6C;
        }

        .doc-title-bar {
            background: #002F6C;
            color: #fff;
            text-align: center;
            font-size: 10.5pt;
            font-weight: 700;
            letter-spacing: 0.8px;
            padding: 5px 10px;
            margin-bottom: 8px;
            border-radius: 2px;
        }

        /* Tabela Estruturada */
        table.ficha-grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            border: 1.5px solid #1E293B;
        }
        table.ficha-grid td,
        table.ficha-grid th {
            border: 1px solid #475569;
            padding: 4px 7px;
            vertical-align: middle;
            font-size: 8.8pt;
            height: 22px;
            word-wrap: break-word;
        }
        .sec-row td {
            background: #E2E8F0;
            color: #0F172A;
            font-weight: 700;
            font-size: 8.2pt;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            padding: 4px 8px;
            height: 20px;
            border-top: 1.5px solid #1E293B;
            border-bottom: 1.5px solid #1E293B;
        }
        .lbl {
            background: #F8FAFC;
            font-weight: 700;
            color: #334155;
            font-size: 8.2pt;
        }
        .val {
            color: #0F172A;
            font-size: 9pt;
            font-weight: 500;
        }
        .val-strong {
            color: #0F172A;
            font-size: 9.2pt;
            font-weight: 700;
        }
        .val-center {
            text-align: center;
            color: #0F172A;
            font-size: 9pt;
        }
        .sub-th {
            background: #F1F5F9;
            font-weight: 700;
            font-size: 7.8pt;
            color: #334155;
            text-align: center;
            height: 18px !important;
            padding: 2px 6px !important;
        }

        .chk-group {
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .chk-item {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 8.6pt;
        }
        .chk-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 12px;
            height: 12px;
            border: 1px solid #0F172A;
            font-size: 8pt;
            font-weight: 700;
            line-height: 1;
            background: #fff;
        }
        .chk-box.checked {
            background: #E2E8F0;
        }

        /* Rodapé e Assinatura */
        .doc-footer-block {
            margin-top: 10px;
            page-break-inside: avoid;
        }
        .declaration-text {
            font-size: 8pt;
            color: #334155;
            font-style: italic;
            text-align: justify;
            margin-bottom: 10px;
        }
        .signature-date {
            text-align: right;
            font-size: 9pt;
            margin-bottom: 24px;
        }
        .signature-area {
            display: flex;
            justify-content: center;
        }
        .signature-line-box {
            width: 360px;
            text-align: center;
        }
        .signature-line {
            border-top: 1px solid #0F172A;
            padding-top: 4px;
            font-weight: 700;
            font-size: 9pt;
            color: #0F172A;
        }
        .signature-sub {
            font-size: 8pt;
            color: #475569;
        }
        .archival-meta {
            margin-top: 10px;
            padding-top: 5px;
            border-top: 1px dashed #94A3B8;
            display: flex;
            justify-content: space-between;
            font-size: 7.4pt;
            color: #64748B;
        }

        @media print {
            body {
                background: #fff;
            }
            .toolbar-print {
                display: none !important;
            }
            .a4-page {
                width: 210mm;
                height: 297mm;
                min-height: 297mm;
                margin: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>

<div class="toolbar-print">
    <div class="info">
        <strong>Documento Oficial (A4)</strong> — Pronto para impressão e arquivamento na pasta de alterações do militar.
    </div>
    <div class="actions">
        <a href="ficha_apresentacao.php" class="btn-tool btn-back">← Painel da Secretaria</a>
        <button type="button" onclick="window.print()" class="btn-tool btn-print">🖨️ Imprimir / Salvar PDF</button>
    </div>
</div>

<div class="a4-page">
    <div>
        <div class="doc-header">
            <img src="dtcea_sj_logo.png" alt="Brasão DTCEA-SJ">
            <div class="doc-header-text">
                <p>COMANDO DA AERONÁUTICA</p>
                <p>CENTRO REGIONAL DE CONTROLE DO ESPAÇO AÉREO SUDESTE</p>
                <p class="om-name">DESTACAMENTO DE CONTROLE DO ESPAÇO AÉREO DE SÃO JOSÉ DOS CAMPOS</p>
            </div>
        </div>

        <div class="doc-title-bar">DADOS PESSOAIS DE APRESENTAÇÃO</div>

        <table class="ficha-grid">
            <colgroup>
                <col style="width: 17%;">
                <col style="width: 16%;">
                <col style="width: 17%;">
                <col style="width: 17%;">
                <col style="width: 16%;">
                <col style="width: 17%;">
            </colgroup>

            <!-- Seção 1 -->
            <tr class="sec-row">
                <td colspan="6">1. Identificação e Dados Militares</td>
            </tr>
            <tr>
                <td class="lbl">Data Apres. na OM</td>
                <td class="val-center"><?= pdfDate($ficha['data_apresentacao']) ?></td>
                <td class="lbl">Posto / Grad.</td>
                <td class="val-strong"><?= pdfVal($ficha['posto_grad']) ?></td>
                <td class="lbl">Especialidade</td>
                <td class="val-strong"><?= pdfVal($ficha['especialidade']) ?></td>
            </tr>
            <tr>
                <td class="lbl">Nome Completo</td>
                <td colspan="3" class="val-strong"><?= pdfVal($ficha['nome_completo']) ?></td>
                <td class="lbl">Nome de Guerra</td>
                <td class="val-strong"><?= pdfVal($ficha['nome_guerra']) ?></td>
            </tr>
            <tr>
                <td class="lbl">SARAM</td>
                <td class="val"><?= pdfVal($ficha['saram']) ?></td>
                <td class="lbl">Data de Nascimento</td>
                <td class="val-center"><?= pdfDate($ficha['data_nascimento']) ?></td>
                <td class="lbl">Arranchado</td>
                <td class="val-center">
                    <span class="chk-group">
                        <span class="chk-item"><?= renderCheckBox($ficha['arranchado'] === 'Sim') ?> Sim</span>
                        <span class="chk-item"><?= renderCheckBox($ficha['arranchado'] === 'Não') ?> Não</span>
                    </span>
                </td>
            </tr>
            <tr>
                <td class="lbl">Antiga OM</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['antiga_om']) ?></td>
                <td class="lbl">Tel. Antiga OM</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['telefone_antiga_om']) ?></td>
            </tr>
            <tr>
                <td class="lbl">Data de Praça</td>
                <td colspan="2" class="val-center"><?= pdfDate($ficha['data_praca']) ?></td>
                <td class="lbl">Última Promoção</td>
                <td colspan="2" class="val-center"><?= pdfDate($ficha['ult_promocao']) ?></td>
            </tr>

            <!-- Seção 2 -->
            <tr class="sec-row">
                <td colspan="6">2. Endereço Residencial e Contatos</td>
            </tr>
            <tr>
                <td class="lbl">Endereço</td>
                <td colspan="5" class="val"><?= pdfVal($ficha['endereco']) ?></td>
            </tr>
            <tr>
                <td class="lbl">Cidade / UF</td>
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
                <td class="lbl">E-mails</td>
                <td colspan="5" class="val"><?= pdfVal($ficha['emails']) ?></td>
            </tr>

            <!-- Seção 3 -->
            <tr class="sec-row">
                <td colspan="6">3. Documentos, Dados Bancários e Saúde</td>
            </tr>
            <tr>
                <td class="lbl">Identidade</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['identidade']) ?></td>
                <td class="lbl">CPF</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['cpf']) ?></td>
            </tr>
            <tr>
                <td class="lbl">PIS / PASEP</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['pis_pasep']) ?></td>
                <td class="lbl">RC / RA</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['rc_ra']) ?></td>
            </tr>
            <tr>
                <td class="lbl">Banco Nome</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['banco_nome']) ?></td>
                <td class="lbl">Banco nº / Ag. / C/C</td>
                <td colspan="2" class="val">
                    <?php
                        $bankParts = array_filter([
                            $ficha['banco_numero'] ? 'Nº ' . $ficha['banco_numero'] : '',
                            $ficha['agencia'] ? 'Ag: ' . $ficha['agencia'] : '',
                            $ficha['conta_corrente'] ? 'C/C: ' . $ficha['conta_corrente'] : '',
                        ]);
                        echo pdfVal(implode('  |  ', $bankParts));
                    ?>
                </td>
            </tr>
            <tr>
                <td class="lbl">Tipo Sanguíneo</td>
                <td class="val-center"><strong><?= pdfVal($ficha['tipo_sanguineo']) ?></strong></td>
                <td class="lbl">Vacina COVID</td>
                <td class="val-center">
                    <span class="chk-group">
                        <span class="chk-item"><?= renderCheckBox($ficha['vacina_covid'] === 'Sim') ?> Sim</span>
                        <span class="chk-item"><?= renderCheckBox($ficha['vacina_covid'] === 'Não') ?> Não</span>
                    </span>
                </td>
                <td class="lbl">Quantas doses?</td>
                <td class="val-center"><?= pdfVal($ficha['vacina_covid_doses']) ?></td>
            </tr>
            <tr>
                <td colspan="2" class="lbl">Restrição a medicamentos?</td>
                <td class="val-center">
                    <span class="chk-group">
                        <span class="chk-item"><?= renderCheckBox($ficha['restricao_medicamento'] === 'Sim') ?> Sim</span>
                        <span class="chk-item"><?= renderCheckBox($ficha['restricao_medicamento'] === 'Não') ?> Não</span>
                    </span>
                </td>
                <td class="lbl">Qual(is)?</td>
                <td colspan="2" class="val"><?= pdfVal($ficha['restricao_medicamento_qual']) ?></td>
            </tr>

            <!-- Seção 4 -->
            <tr class="sec-row">
                <td colspan="6">4. Dependentes</td>
            </tr>
            <tr>
                <th colspan="3" class="sub-th">Nome Completo</th>
                <th colspan="2" class="sub-th">Parentesco</th>
                <th class="sub-th">Data de Nascimento</th>
            </tr>
            <?php for ($i = 0; $i < $depRowsCount; $i++): ?>
                <?php
                    $dep = $dependentes[$i] ?? null;
                    $dNome = $dep['nome'] ?? '';
                    $dPar  = $dep['parentesco'] ?? '';
                    $dNasc = !empty($dep['data_nascimento']) ? date('d/m/Y', strtotime($dep['data_nascimento'])) : '';
                ?>
                <tr>
                    <td colspan="3" class="val"><?= pdfVal($dNome) ?></td>
                    <td colspan="2" class="val-center"><?= pdfVal($dPar) ?></td>
                    <td class="val-center"><?= pdfVal($dNasc) ?></td>
                </tr>
            <?php endfor; ?>

            <!-- Seção 5 -->
            <tr class="sec-row">
                <td colspan="6">5. Em Caso de Acidente Avisar a</td>
            </tr>
            <tr>
                <td class="lbl">Nome</td>
                <td colspan="3" class="val"><?= pdfVal($ficha['acidente_avisar_nome']) ?></td>
                <td class="lbl">Parentesco</td>
                <td class="val"><?= pdfVal($ficha['acidente_parentesco']) ?></td>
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
        </table>
    </div>

    <div class="doc-footer-block">
        <p class="declaration-text">
            Declaro serem verdadeiras as informações acima prestadas, comprometendo-me a comunicar prontamente à Secretaria do DTCEA-SJ qualquer alteração cadastral posterior.
        </p>
        <div class="signature-date">
            São José dos Campos - SP, ______ de ________________________ de _________.
        </div>
        <div class="signature-area">
            <div class="signature-line-box">
                <div class="signature-line"><?= pdfVal($nomeAssinatura) ?></div>
                <div class="signature-sub">Assinatura do Militar</div>
            </div>
        </div>
        <div class="archival-meta">
            <span>DTCEA-SJ &bull; Documento para arquivamento na Pasta de Alterações</span>
            <span>Ficha nº <?= (int)$ficha['id'] ?> &bull; Emitido em <?= date('d/m/Y H:i') ?></span>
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

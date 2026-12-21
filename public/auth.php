<?php
// auth.php
// Funções auxiliares de autenticação e sessão com controle de perfis

require_once __DIR__ . '/config.php';

function isLoggedIn() {
    if (!isset($_SESSION['user_id'])) {
        return false;
    }

    $timeout = defined('SESSION_TIMEOUT_SECONDS') ? (int)SESSION_TIMEOUT_SECONDS : 7200;
    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity']) > $timeout) {
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                $now - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }
        session_destroy();
        return false;
    }

    $_SESSION['last_activity'] = $now;
    return true;
}

function isAuxiliarSecretaria() {
    $secId = (int)($_SESSION['user_secao_id'] ?? 0);
    $secNome = $_SESSION['user_secao'] ?? '';
    $secCode = $_SESSION['user_secao_code'] ?? '';
    return in_array($secId, [4, 9], true)
        || stripos($secNome, 'SECRETARIA') !== false
        || stripos($secCode, 'SEC_') !== false
        || stripos($secCode, 'SECSO') !== false;
}

function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit;
    }

    if (isset($_SESSION['user_perfil']) && $_SESSION['user_perfil'] === 'auxiliar') {
        if (isAuxiliarSecretaria()) {
            header("Location: ficha_apresentacao.php");
            exit;
        }
        session_unset();
        session_destroy();
        header("Location: login.php?error=" . urlencode("O perfil de Auxiliar não possui acesso ao sistema de Controle de Efetivo."));
        exit;
    }
}

function requireSecretariaOrAdmin() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit;
    }

    $perfil = $_SESSION['user_perfil'] ?? '';
    if ($perfil === 'admin') {
        return;
    }
    if ($perfil === 'auxiliar' && isAuxiliarSecretaria()) {
        return;
    }
    if ($perfil === 'chefia') {
        header("Location: dashboard.php?error=" . urlencode("Acesso restrito à Secretaria ou Administração."));
        exit;
    }
    if ($perfil === 'encarregado') {
        header("Location: index.php?error=" . urlencode("Acesso restrito à Secretaria ou Administração."));
        exit;
    }

    session_unset();
    session_destroy();
    header("Location: login.php?error=" . urlencode("Acesso restrito à Secretaria ou perfil autorizado."));
    exit;
}

function requireChefia() {
    requireLogin();
    if (!in_array($_SESSION['user_perfil'], ['chefia', 'admin'])) {
        header("Location: index.php?error=" . urlencode("Acesso restrito à Chefia ou Administração."));
        exit;
    }
}

function requireAdmin() {
    requireLogin();
    if ($_SESSION['user_perfil'] !== 'admin') {
        if ($_SESSION['user_perfil'] === 'chefia') {
            header("Location: dashboard.php?error=" . urlencode("Acesso restrito à Administração."));
        } else {
            header("Location: index.php?error=" . urlencode("Acesso restrito à Administração."));
        }
        exit;
    }
}

function requireChamada() {
    requireLogin();
    if (!in_array($_SESSION['user_perfil'], ['encarregado', 'admin'])) {
        if ($_SESSION['user_perfil'] === 'chefia') {
            header("Location: dashboard.php");
        } else {
            header("Location: login.php?error=" . urlencode("Acesso não autorizado."));
        }
        exit;
    }
}

function getCurrentUser() {
    if (!isLoggedIn()) return null;
    return [
        'id' => $_SESSION['user_id'],
        'saram' => $_SESSION['user_saram'] ?? '',
        'email' => $_SESSION['user_email'] ?? '',
        'nome' => $_SESSION['user_nome'] ?? '',
        'perfil' => $_SESSION['user_perfil'] ?? 'encarregado',
        'secao_id' => $_SESSION['user_secao_id'] ?? null,
        'secao' => $_SESSION['user_secao'] ?? null,
        'secao_code' => $_SESSION['user_secao_code'] ?? null
    ];
}


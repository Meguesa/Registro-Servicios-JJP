<?php
declare(strict_types=1);

$root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
require_once $root . '/includes/bootstrap.php';
portal_require_authentication();

$user = portal_user();
$name = htmlspecialchars((string)($user['name'] ?? 'Usuario'), ENT_QUOTES, 'UTF-8');
$email = htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="es-MX">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Registro de Servicios | Jardines de Juan Pablo</title>
  <link rel="stylesheet" href="assets/css/styles.css?v=20261207-jdjp-ui-v3">
<link rel="stylesheet" href="/assets/css/account-menu.css">
</head>
<body>
<header class="solicitud-topbar">
  <div class="solicitud-topbar-inner">
    <div class="solicitud-topbar-left">
      <img class="solicitud-topbar-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo">
      <div class="solicitud-topbar-title">
        <strong>Registro de Servicios</strong>
        <span>Portal Interno JdJP · Jardines de Juan Pablo</span>
      </div>
    </div>

    <div class="solicitud-topbar-context">Captura y seguimiento de servicios operativos</div>

    <div class="solicitud-topbar-actions">
      <a class="solicitud-topbar-back jdjp-portal-link" href="/" aria-label="Regresar al portal" title="Regresar al portal"><svg class="jdjp-portal-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 10.5 12 3l9 7.5M5.5 9.5V21h13V9.5M9.5 21v-7h5v7"></path></svg><span class="jdjp-portal-label" aria-hidden="true">Portal</span></a>
      <details class="account-menu">
        <summary class="account-trigger" aria-label="Abrir menú de usuario">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4" fill="currentColor"/><path d="M4 20c0-4.1 3.6-6 8-6s8 1.9 8 6v1H4z" fill="currentColor"/></svg>
        </summary>
        <div class="account-menu-panel">
          <div class="account-menu-info"><strong><?= htmlspecialchars((string)(portal_user()['name'] ?? 'Usuario'), ENT_QUOTES, 'UTF-8') ?></strong><span><?= htmlspecialchars((string)(portal_user()['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></div>
          <a class="account-menu-logout" href="/logout.php">Cerrar sesión</a>
        </div>
      </details>
    </div>
  </div>
</header>

<main class="page-shell selector-home">
  <section class="form-banner selector-banner">
    <div>
      <span class="status-pill">REGISTRO DE SERVICIOS</span>
      <h1>Selecciona el área</h1>
      <p>Elige el módulo operativo que deseas utilizar.</p>
    </div>
    <div class="selector-banner-meta">
      <span class="preview-pill">Producción · conectado a SharePoint</span>
    </div>
  </section>

  <section class="selector-notice">
    <strong>Conexión a procesos operativos reales</strong>
    <span>Los servicios de Capillas y Parque pueden registrar información en SharePoint y activar las automatizaciones operativas asociadas. Verifica la información antes de publicar.</span>
  </section>

  <section class="selector-grid" aria-label="Áreas de Registro de Servicios">
    <article class="selector-card">
      <div class="selector-card-top">
        <span class="selector-card-kicker">CAPTURA ACTUAL</span>
        <span class="selector-card-status available">Disponible</span>
      </div>
      <div class="selector-card-icon">▤</div>
      <h2>Capillas</h2>
      <p>Captura nuevos servicios, continúa borradores y consulta los servicios publicados desde este módulo.</p>
      <a class="primary-button selector-action" href="mis-servicios.php">Seleccionar Capillas</a>
    </article>

    <article class="selector-card">
      <div class="selector-card-top">
        <span class="selector-card-kicker">CAPTURA ACTUAL</span>
        <span class="selector-card-status available">Disponible</span>
      </div>
      <div class="selector-card-icon">⌖</div>
      <h2>Parque</h2>
      <p>Captura nuevos servicios, continúa borradores y consulta los servicios publicados de Parque desde este módulo.</p>
      <a class="primary-button selector-action" href="mis-servicios.php?area=parque">Seleccionar Parque</a>
    </article>
  </section>

  <p class="selector-account-note">Sesión activa: <?= $email !== '' ? $email : 'Usuario autenticado' ?>.</p>
</main>
</body>
</html>

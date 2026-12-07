<?php
declare(strict_types=1);
$root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
require_once $root . '/includes/bootstrap.php';
portal_require_authentication();
$user = portal_user();
$name = htmlspecialchars((string)($user['name'] ?? 'Usuario'), ENT_QUOTES, 'UTF-8');
$email = htmlspecialchars((string)($user['email'] ?? ''), ENT_QUOTES, 'UTF-8');
$areaRaw = mb_strtolower(trim((string)($_GET['area'] ?? 'capillas')), 'UTF-8');
$area = $areaRaw === 'parque' ? 'parque' : 'capillas';
$areaLabel = $area === 'parque' ? 'PARQUE' : 'CAPILLAS';
$newServiceHref = $area === 'parque' ? 'parque.php?nuevo=1' : 'capillas.php?nuevo=1';
$servicesCssVersion = is_file(__DIR__ . '/assets/css/mis-servicios.css') ? (string)filemtime(__DIR__ . '/assets/css/mis-servicios.css') : '1';
$servicesJsVersion = is_file(__DIR__ . '/assets/js/mis-servicios.js') ? (string)filemtime(__DIR__ . '/assets/js/mis-servicios.js') : '1';
?><!doctype html>
<html lang="es-MX">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mis Servicios | Jardines de Juan Pablo</title>
<link rel="stylesheet" href="assets/css/styles.css?v=20261207-jdjp-ui-v3">
<link rel="stylesheet" href="assets/css/mis-servicios.css?v=<?= htmlspecialchars($servicesCssVersion, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="/assets/css/account-menu.css">
</head>
<body>
<header class="solicitud-topbar">
  <div class="solicitud-topbar-inner">
    <div class="solicitud-topbar-left">
      <img class="solicitud-topbar-logo" src="/mapa/assets/logo.jpg" alt="Jardines de Juan Pablo">
      <div class="solicitud-topbar-title"><strong>Registro de Servicios</strong><span>Portal Interno JdJP · Jardines de Juan Pablo</span></div>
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

<main class="page-shell services-home">
  <nav class="area-return" aria-label="Navegación de la herramienta"><a class="solicitud-topbar-back" href="./">← Regresar a selección de área</a></nav>
  <section class="form-banner">
    <div><span class="status-pill"><?= $areaLabel ?></span><h1>Mis servicios</h1><p>Continúa borradores y consulta los servicios publicados desde este módulo.</p></div>
    <a class="primary-button button-link" href="<?= $newServiceHref ?>">＋ Nuevo servicio</a>
  </section>

  <section class="service-menu-grid">
    <button type="button" class="service-menu-card active" data-view="drafts"><span>✎</span><div><strong>Borradores</strong><small><b id="countDrafts">0</b> guardado(s)</small></div></button>
    <button type="button" class="service-menu-card" data-view="published"><span>✓</span><div><strong>Publicados</strong><small><b id="countPublished">0</b> publicado(s)</small></div></button>
  </section>

  <div id="servicesMessage" class="service-message" role="status"></div>
  <section class="services-panel">
    <div class="services-panel-heading"><div><h2 id="servicesTitle">Borradores</h2><p id="servicesSubtitle">Cargando...</p></div><button id="refreshServices" class="secondary-button" type="button">Actualizar</button></div>
    <div id="servicesList" class="services-list-cards"></div>
    <div id="servicesEmpty" class="empty-state" hidden>No hay registros en esta sección.</div>
  </section>
</main>
<script>window.JDJP_SERVICES_AREA = <?= json_encode($area, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="assets/js/mis-servicios.js?v=<?= htmlspecialchars($servicesJsVersion, ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>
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
  <link rel="stylesheet" href="assets/css/styles.css?v=cal-20261221-prod3">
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

<?php if (($_GET['vista'] ?? '') === 'calendario'): ?>
<?php require_once __DIR__ . '/includes/registro-disponibilidad.php'; ?>
<main class="page-shell">
  <nav class="area-return" aria-label="Navegación"><a class="solicitud-topbar-back" href="/">← Regresar al portal</a></nav>
  <section class="form-banner"><div><span class="status-pill">OPERACIONES</span><h1>Calendario de servicios y eventos</h1><p>Consulta de horarios registrados en SharePoint.</p></div></section>

  <section class="form-shell agenda-shell" aria-label="Calendario" id="agendaCalendar">
    <div class="agenda-toolbar">
      <label>Fecha<input type="date" id="agendaDate" value="<?= (rc_day(is_string($_GET['fecha'] ?? null) ? $_GET['fecha'] : '') ?? new DateTimeImmutable('now', rc_tz()))->format('Y-m-d') ?>"></label>
      <label>Vista<select id="agendaView"><option value="day">Día</option><option value="week" selected>Semana</option><option value="month">Mes</option></select></label>
      <label>Recurso<select id="agendaResource"><option value="">Todos los recursos y eventos</option><?php foreach(rc_resources() as $key=>$label): ?><option value="<?= htmlspecialchars($key,ENT_QUOTES,'UTF-8') ?>" <?= ($_GET['recurso'] ?? '') === $key ? 'selected' : '' ?>><?= htmlspecialchars($label,ENT_QUOTES,'UTF-8') ?></option><?php endforeach; ?><option value="info">Eventos informativos</option></select></label>
      <div class="agenda-actions"><button type="button" class="secondary-button" id="agendaPrev">← Anterior</button><button type="button" class="secondary-button" id="agendaNext">Siguiente →</button><button type="button" class="primary-button" id="agendaReload">Actualizar</button></div>
    </div>
    <p class="agenda-note">Hora de Monterrey · Las salas incluyen 1 hora de limpieza. Cada cremación ocupa 2 horas.</p>
    <div id="agendaOutput" aria-live="polite"></div>
  </section>
</main>
<script src="assets/js/disponibilidad.js?v=prod7"></script>
<?php else: ?>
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
    <article class="selector-card">
      <div class="selector-card-top">
        <span class="selector-card-kicker">CONSULTA</span>
        <span class="selector-card-status available">Disponible</span>
      </div>
      <div class="selector-card-icon" aria-hidden="true"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M7 14h2m3 0h2m3 0h1M7 17h2m3 0h2"/></svg></div>
      <h2>Calendario de servicios y eventos</h2>
      <p>Revisa los horarios ocupados, los tiempos de limpieza y los eventos informativos por día, semana o mes.</p>
      <a class="primary-button selector-action" href="index.php?vista=calendario">Consultar calendario</a>
    </article>
    <article class="selector-card">
      <div class="selector-card-top">
        <span class="selector-card-kicker">CAPTURA</span>
        <span class="selector-card-status available">Disponible</span>
      </div>
      <div class="selector-card-icon" aria-hidden="true">▦</div>
      <h2>Eventos empresariales</h2>
      <p>Registra eventos internos y reserva recursos en SharePoint.</p>
      <a class="primary-button selector-action" href="eventos-empresariales.php">Registrar evento empresarial</a>
    </article>
  </section>

  <p class="selector-account-note">Sesión activa: <?= $email !== '' ? $email : 'Usuario autenticado' ?>.</p>
</main>
<?php endif; ?>
</body>
</html>

<?php
declare(strict_types=1);

$root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
require_once $root.'/includes/bootstrap.php';
portal_require_authentication();
require_once __DIR__.'/includes/registro-eventos-empresariales.php';
header('Cache-Control: private, no-store');

function ee_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
function ee_value(array $values, string $name): string {
    return is_string($values[$name] ?? null) ? $values[$name] : '';
}
function ee_field(array $schema, array $values, string $name, string $label): void {
    $value = ee_value($values, $name);
    $choices = ee_choices($schema, $name);
    $required = in_array($name, ['Title','TipoEvento','Ubicacion','Estatus'], true) || !empty($schema[$name]['Required']);
    echo '<label>'.ee_h($label);
    if ($choices || $schema[$name]['TypeAsString'] === 'Choice') {
        echo '<select name="'.ee_h($name).'"'.($required ? ' required' : '').'><option value="">Seleccionar</option>';
        foreach ($choices as $choice) {
            echo '<option value="'.ee_h($choice).'"'.($choice === $value ? ' selected' : '').'>'.ee_h($choice).'</option>';
        }
        echo '</select>';
    } elseif ($schema[$name]['TypeAsString'] === 'Note') {
        echo '<textarea name="'.ee_h($name).'" rows="3" maxlength="4000"'.($required ? ' required' : '').'>'.ee_h($value).'</textarea>';
    } else {
        echo '<input name="'.ee_h($name).'" maxlength="255" value="'.ee_h($value).'"'.($required ? ' required' : '').'>';
    }
    echo '</label>';
}

$_SESSION['ee_csrf'] ??= bin2hex(random_bytes(32));
$values = [];
$schema = [];
$error = '';
$flash = $_SESSION['ee_created'] ?? null;
unset($_SESSION['ee_created']);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if (!in_array($method, ['GET','POST'], true)) {
        http_response_code(405);
        exit;
    }
    if ($method === 'POST') {
        $values = $_POST;
        if (!hash_equals($_SESSION['ee_csrf'], ee_value($values, 'csrf'))) {
            http_response_code(403);
            throw new DomainException('La sesión del formulario cambió. Recarga la página antes de registrar.');
        }
    }
    $token = rs_sharepoint_token(rs_sharepoint_config(), 'meguesajdjp.sharepoint.com');
    $schema = ee_schema($token);
    if ($method === 'POST') {
        $payload = ee_payload($values, $schema);
        $id = ee_create($payload, $token);
        $_SESSION['ee_created'] = ['id'=>$id, 'date'=>rc_dt($payload['FechaHoraInicio'])->format('Y-m-d')];
        $_SESSION['ee_csrf'] = bin2hex(random_bytes(32));
        header('Location: eventos-empresariales.php', true, 303);
        exit;
    }
    $statuses = ee_choices($schema, 'Estatus');
    $values['Estatus'] = in_array('Programado', $statuses, true) ? 'Programado' : ($statuses[0] ?? '');
} catch (DomainException $e) {
    if (http_response_code() !== 403) http_response_code(422);
    $error = $e->getMessage();
} catch (Throwable $e) {
    http_response_code(503);
    error_log('Eventos Empresariales: '.$e->getMessage());
    $error = $method === 'POST'
        ? 'No se pudo confirmar el registro. Consulta el calendario antes de volver a guardar.'
        : 'No fue posible consultar la configuración de Eventos Empresariales. Intenta nuevamente.';
}
$cssVersion = (string)(filemtime(__DIR__.'/assets/css/styles.css') ?: 1);
$blocked = ee_value($values, 'BloqueaHorario') === '1';
$selected = is_array($values['RecursosBloqueados'] ?? null) ? $values['RecursosBloqueados'] : [];
?><!doctype html>
<html lang="es-MX">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Eventos Empresariales | Registro de Servicios JdJP</title>
  <link rel="stylesheet" href="assets/css/styles.css?v=<?= ee_h($cssVersion) ?>-jdjp-ui-v3">
  <link rel="stylesheet" href="/assets/css/account-menu.css">
  <style>
    .ee-options label{flex-direction:row;align-items:center;padding:10px 12px;border:1px solid var(--jp-border);border-radius:8px}
    .ee-options input{width:18px;min-height:18px;flex:0 0 18px}
    .ee-field textarea{width:100%;padding:9px 11px;color:var(--jp-text);border:1px solid #d9d2ca;border-radius:8px;font:inherit;resize:vertical}
    .ee-form [hidden]{display:none!important}
    .ee-feedback{margin-top:16px}
  </style>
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


<main class="page-shell">
  <nav class="area-return" aria-label="Navegación de la herramienta">
    <a class="solicitud-topbar-back" href="index.php">← Regresar a Registro de Servicios</a>
    <a class="solicitud-topbar-back" href="index.php?vista=calendario" target="_blank" rel="noopener">Consultar calendario ↗</a>
  </nav>
  <section class="form-banner">
    <div><span class="status-pill">Eventos empresariales</span><h1>Registro de evento empresarial</h1><p>Captura el evento y reserva los recursos necesarios.</p></div>
  </section>
  <?php if (is_array($flash)): ?>
    <section class="form-section active ee-feedback" role="status">
      <div class="section-title"><span>✓</span><div><h2>Evento registrado correctamente</h2><p>Folio de SharePoint <?= (int)$flash['id'] ?>.</p></div></div>
      <a class="primary-button selector-action" href="index.php?vista=calendario&amp;fecha=<?= ee_h($flash['date']) ?>">Consultar evento en calendario</a>
    </section>
  <?php endif; ?>
  <?php if ($error !== ''): ?>
    <div class="selector-notice ee-feedback" role="alert"><strong>Revisa el registro</strong><span><?= ee_h($error) ?></span></div>
  <?php endif; ?>
  <?php if ($schema): ?>
  <form method="post" action="eventos-empresariales.php" class="form-shell ee-form" id="eeForm">
    <input type="hidden" name="csrf" value="<?= ee_h($_SESSION['ee_csrf']) ?>">
    <section class="form-section active ee-field">
      <div class="section-title"><span>1</span><div><h2>Información del evento</h2><p>Datos que se mostrarán en el calendario de la empresa.</p></div></div>
      <div class="form-grid grid-2">
        <?php ee_field($schema, $values, 'Title', 'Nombre del evento'); ?>
        <?php ee_field($schema, $values, 'TipoEvento', 'Tipo de evento'); ?>
        <?php ee_field($schema, $values, 'Ubicacion', 'Ubicación'); ?>
        <?php ee_field($schema, $values, 'Estatus', 'Estatus'); ?>
        <label>Fecha y hora de inicio<input type="datetime-local" name="FechaHoraInicio" id="eeStart" required value="<?= ee_h(ee_value($values, 'FechaHoraInicio')) ?>"></label>
        <label>Fecha y hora de término<input type="datetime-local" name="FechaHoraFin" id="eeEnd" required value="<?= ee_h(ee_value($values, 'FechaHoraFin')) ?>"></label>
      </div>
      <div class="form-grid grid-2">
        <?php foreach (['Responsable'=>'Responsable','Descripcion'=>'Descripción','Observaciones'=>'Observaciones'] as $key=>$label):
            if (isset($schema[$key])) ee_field($schema, $values, $key, $label);
        endforeach; ?>
      </div>
    </section>
    <section class="form-section active">
      <div class="section-title"><span>2</span><div><h2>Disponibilidad y recursos</h2><p>Los eventos informativos aparecen en el calendario sin bloquear horarios.</p></div></div>
      <div class="form-grid grid-2 ee-options">
        <label><input type="checkbox" name="BloqueaHorario" value="1" id="eeBlock" <?= $blocked ? 'checked' : '' ?>> Bloquear horario para este evento</label>
      </div>
      <div id="eeResources">
        <p><a href="index.php?vista=calendario&amp;recurso=apodaca-oratorio" target="_blank" rel="noopener">Consultar disponibilidad del Oratorio de Apodaca ↗</a></p>
        <p>Selecciona los recursos que ocupará el evento.</p>
        <div class="form-grid grid-2 ee-options">
          <?php foreach (ee_choices($schema, 'RecursosBloqueados') as $resource):
              $single = $schema['RecursosBloqueados']['TypeAsString'] !== 'MultiChoice'; ?>
          <label><input type="<?= $single ? 'radio' : 'checkbox' ?>" name="RecursosBloqueados[]" value="<?= ee_h($resource) ?>" data-room="<?= str_contains((string)rc_enterprise_resource($resource), '-sala-') ? '1' : '0' ?>" <?= in_array($resource, $selected, true) ? 'checked' : '' ?>> <?= ee_h($resource) ?></label>
          <?php endforeach; ?>
        </div>
        <div class="form-grid grid-2 ee-options" id="eeCleanup"><label><input type="checkbox" name="RequiereLimpieza" id="eeClean" value="1" <?= ee_value($values, 'RequiereLimpieza') === '1' ? 'checked' : '' ?>> Reservar una hora de limpieza de sala</label></div>
      </div>
    </section>
    <div class="wizard-actions">
      <div><a class="secondary-button selector-action" href="eventos-empresariales.php">Limpiar formulario</a></div>
      <div><button type="submit" class="primary-button" id="eeSubmit">Registrar evento</button></div>
    </div>
    <p class="status" id="eeStatus">El registro se guardará en SharePoint · horario de Monterrey.</p>
  </form>
  <?php endif; ?>
</main>
<script>
(() => {
  const form = document.getElementById('eeForm');
  if (!form) return;
  const block = document.getElementById('eeBlock');
  const group = document.getElementById('eeResources');
  const resources = [...group.querySelectorAll('[data-room]')];
  const cleanup = document.getElementById('eeCleanup');
  const clean = document.getElementById('eeClean');
  const start = document.getElementById('eeStart');
  const end = document.getElementById('eeEnd');
  function update() {
    group.hidden = !block.checked;
    resources.forEach(input => { input.disabled = !block.checked; });
    const hasRoom = block.checked && resources.some(input => input.checked && input.dataset.room === '1');
    cleanup.hidden = !hasRoom;
    clean.disabled = !hasRoom;
    if (!hasRoom) clean.checked = false;
  }
  block.addEventListener('change', update);
  resources.forEach(input => input.addEventListener('change', update));
  start.addEventListener('change', () => { end.min = start.value; });
  end.min = start.value;
  update();
  form.addEventListener('submit', event => {
    if (end.value <= start.value || (block.checked && !resources.some(input => input.checked))) {
      event.preventDefault();
      document.getElementById('eeStatus').textContent = 'Revisa las fechas y selecciona al menos un recurso si deseas bloquear horarios.';
      return;
    }
    document.getElementById('eeSubmit').disabled = true;
    document.getElementById('eeStatus').textContent = 'Registrando evento…';
  });
})();
</script>
</body>
</html>

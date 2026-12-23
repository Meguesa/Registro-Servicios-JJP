
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

const src = fs.readFileSync(
  'assets/js/disponibilidad.js',
  'utf8'
);

class Element {
  constructor() {
    this.children = [];
    this.style = {
      setProperty(name, value) {
        this[name] = String(value);
      },
      getPropertyValue(name) {
        return this[name] || '';
      }
    };
    this.listeners = {};
    this.value = '';
    this.hidden = false;
    this.disabled = false;
    this.parentElement = null;
  }

  setAttribute(k, v) {
    this[k] = v;
  }

  addEventListener(key, fn) {
    this.listeners[key] = fn;
  }

  append(...kids) {
    for (const kid of kids) {
      if (kid && typeof kid === 'object') {
        kid.parentElement = this;
      }

      this.children.push(kid);
    }
  }

  replaceChildren(...kids) {
    this.children = [];
    this.append(...kids);
  }

  closest(selector) {
    let current = this;

    while (current) {
      if (
        selector.startsWith('.') &&
        String(current.className || '')
          .split(/\s+/)
          .includes(selector.slice(1))
      ) {
        return current;
      }

      if (
        selector.startsWith('#') &&
        current.id === selector.slice(1)
      ) {
        return current;
      }

      current = current.parentElement;
    }

    return null;
  }

  get output() {
    return [
      this.textContent,
      ...this.children.map(k =>
        typeof k === 'string'
          ? k
          : k?.output || ''
      )
    ].join(' ');
  }
}

async function test(
  park,
  values,
  target,
  pattern,
  fail = false
) {
  const fields = {};

  const ids = park
    ? [
        'parqueForm',
        'checkParqueFechas',
        'checkParqueTipo'
      ]
    : [
        'capillasForm',
        'checkSala',
        'checkCrematorio'
      ];

  for (const key of ids) {
    fields[key] = new Element();
    fields[key].id = key;
  }

  for (const [key, value] of Object.entries(values)) {
    fields[key] = new Element();
    fields[key].id = key;
    fields[key].value = value;
  }

  const events = [
    'churubusco-sala-1',
    'crematorio',
    'parque-cenizas'
  ].map(resource => ({
    resource,
    start: '2026-12-18T10:00:00',
    end: '2026-12-18T12:00:00',
    blockedUntil: resource.startsWith('churu')
      ? '2026-12-18T13:00:00'
      : '2026-12-18T12:00:00'
  }));

  vm.runInNewContext(src, {
    document: {
      getElementById: id => fields[id],
      createElement: () => new Element()
    },
    URLSearchParams,
    AbortController,
    Intl,
    Event,
    clearTimeout,
    setTimeout,
    fetch: async url => {
      assert.match(
        url,
        /^api\/disponibilidad.php\?/
      );

      return {
        ok: !fail,
        json: async () => ({
          events,
          issues: [],
          resources: {}
        })
      };
    }
  });

  await new Promise(resolve =>
    setImmediate(resolve)
  );

  assert.match(
    fields[target].output,
    pattern
  );

  if (park) {
    assert.equal(
      fields.checkParqueTipo.hidden,
      true
    );
  }
}

async function checkCapture() {
  const cap = {
    ubicacion: 'Churubusco',
    sala: 'Sala 1',
    servicio: 'Cremación',
    inicio__date: '18/12/2026',
    termino__date: '18/12/2026',
    inicio__time: '12:59',
    termino__time: '17:00',
    inicioCrematorio__date: '18/12/2026',
    inicioCrematorio__time: '11:59'
  };

  await test(
    false,
    cap,
    'checkSala',
    /HORARIO BLOQUEADO/
  );

  await test(
    false,
    {...cap, inicio__time: '13:00'},
    'checkSala',
    /Sin traslapes/
  );

  await test(
    false,
    {
      ...cap,
      inicio__time: '07:00',
      termino__time: '09:01'
    },
    'checkSala',
    /HORARIO BLOQUEADO/
  );

  await test(
    false,
    {...cap, sala: 'Sala 2'},
    'checkSala',
    /Sin traslapes/
  );

  await test(
    false,
    cap,
    'checkCrematorio',
    /No es obligatorio ni reserva horarios/
  );

  await test(
    false,
    {
      ...cap,
      inicioCrematorio__date: '',
      inicioCrematorio__time: ''
    },
    'checkCrematorio',
    /No es obligatorio ni reserva horarios/,
    true
  );

  await test(
    false,
    cap,
    'checkSala',
    /No se pudo consultar/,
    true
  );

  const par = {
    fechaInicio: '18/12/2026',
    fechaFin: '18/12/2026',
    horaInicio: '10:00',
    horaFin: '11:00',
    servicioParque: 'Total Service'
  };

  for (const tipoServicio of [
    'Resguardo de Cenizas',
    'Deposito de Cenizas',
    'Inhumación'
  ]) {
    await test(
      true,
      {...par, tipoServicio},
      'checkParqueFechas',
      tipoServicio === 'Inhumación'
        ? /Sin traslapes/
        : /HORARIO BLOQUEADO/
    );
  }

  console.log(
    '10 pruebas de captura satisfactorias'
  );
}

function descendants(n) {
  return [
    n,
    ...n.children.flatMap(descendants)
  ];
}

async function checkViews() {
  const fields = {};

  for (const id of [
    'agendaCalendar',
    'agendaOutput',
    'agendaDate',
    'agendaView',
    'agendaResource',
    'agendaPrev',
    'agendaNext',
    'agendaReload'
  ]) {
    fields[id] = new Element();
    fields[id].id = id;
  }

  fields.agendaDate.value = '2026-12-18';
  fields.agendaView.value = 'day';

  const data = {
    events: [{
      resource: 'sala',
      start: '2026-12-18T23:00:00',
      end: '2026-12-19T00:00:00',
      blockedUntil: '2026-12-19T01:00:00',
      type: 'Velación'
    }],
    resources: {
      sala: 'Sala 1'
    },
    warnings: ['Aviso interno'],
    issues: []
  };

  vm.runInNewContext(src, {
    document: {
      getElementById: id => fields[id],
      createElement: () => new Element()
    },
    URLSearchParams,
    AbortController,
    Intl,
    Event,
    clearTimeout,
    setTimeout,
    fetch: async () => ({
      ok: true,
      json: async () => data
    })
  });

  for (const view of [
    'day',
    'week',
    'month'
  ]) {
    fields.agendaView.value = view;

    await fields.agendaView.listeners.change();

    const all = descendants(
      fields.agendaOutput
    );

    const classes = all.map(
      n => n.className
    );

    assert.ok(
      classes.includes('av-calendar') &&
      classes.indexOf('av-calendar') <
      classes.indexOf('agenda-table-wrap')
    );

    assert.ok(
      classes.includes('av-block av-busy')
    );

    if (view !== 'day') {
      assert.ok(
        classes.includes('av-block av-clean')
      );
    }

    if (view === 'month') {
      assert.equal(
        classes.filter(
          c => c === 'av-cell'
        ).length,
        31
      );
    }
  }

  fields.agendaView.value = 'day';
  fields.agendaDate.value = '2026-12-19';

  await fields.agendaView.listeners.change();

  const clean = descendants(
    fields.agendaOutput
  ).find(
    n => n.className === 'av-block av-clean'
  );

  assert.equal(
    clean.style.left,
    '0%'
  );

  assert.ok(
    Math.abs(
      parseFloat(clean.style.width) - 100 / 24
    ) < 0.001
  );

  console.log(
    'Día, semana, mes y limpieza a medianoche: OK'
  );
}

async function checkPicker() {
  const fields = {
    capillasForm: new Element(),
    checkSala: new Element(),
    servicio: {
      value: 'Inhumación'
    },
    ubicacion: {
      value: 'Churubusco'
    },
    sala: {
      value: 'Sala 1'
    }
  };

  for (const id of [
    'inicio__date',
    'inicio__time',
    'termino__date',
    'termino__time'
  ]) {
    fields[id] = {
      id,
      value: '',
      dispatchEvent(e) {
        fields.capillasForm.listeners[e.type]({
          target: this
        });
      }
    };
  }

  fields.inicio__date.value = '18/12/2026';

  const data = {
    events: [{
      resource: 'churubusco-sala-1',
      start: '2026-12-18T10:00:00',
      end: '2026-12-18T12:00:00',
      blockedUntil: '2026-12-18T13:00:00',
      type: 'Velación'
    }],
    resources: {},
    warnings: ['Aviso interno'],
    issues: []
  };

  vm.runInNewContext(src, {
    document: {
      getElementById: id => fields[id],
      createElement: () => new Element()
    },
    URLSearchParams,
    AbortController,
    Intl,
    Event,
    clearTimeout,
    setTimeout: fn => setTimeout(fn, 1),
    fetch: async () => ({
      ok: true,
      json: async () => data
    })
  });

  const wait = () =>
    new Promise(resolve =>
      setTimeout(resolve, 15)
    );

  await wait();

  const slot = time =>
    descendants(fields.checkSala).find(
      n =>
        n.className?.includes('av-slot') &&
        n.textContent === time
    );

  assert.ok(
    slot('10:00').disabled &&
    slot('12:30').disabled &&
    !slot('13:00').disabled
  );

  assert.doesNotMatch(
    fields.checkSala.output,
    /Aviso interno/
  );

  slot('08:00').listeners.click();

  await wait();

  assert.equal(
    fields.inicio__time.value,
    '08:00'
  );

  assert.ok(
    !slot('09:00').disabled &&
    slot('09:30').disabled
  );

  slot('09:00').listeners.click();

  await wait();

  assert.equal(
    fields.termino__date.value,
    '18/12/2026'
  );

  assert.equal(
    fields.termino__time.value,
    '09:00'
  );

  assert.match(
    fields.checkSala.output,
    /Sin traslapes/
  );

  console.log(
    'Selección de inicio, término y margen de limpieza: OK'
  );
}

async function checkHover() {
  const fields = {};

  for (const id of [
    'agendaCalendar',
    'agendaOutput',
    'agendaDate',
    'agendaView',
    'agendaResource',
    'agendaPrev',
    'agendaNext',
    'agendaReload'
  ]) {
    fields[id] = new Element();
    fields[id].id = id;
  }

  fields.agendaDate.value = '2026-12-18';
  fields.agendaView.value = 'day';

  const event = {
    resource: 'sala',
    kind: 'Uso de sala',
    start: '2026-12-18T08:00:00',
    end: '2026-12-18T12:00:00',
    blockedUntil: '2026-12-18T13:00:00',
    reference: 'QA-100',
    type: 'Inhumación'
  };

  const data = {
    events: [
      event,
      {
        ...event,
        resource: null,
        kind: 'Exequia',
        blockedUntil: event.end
      }
    ],
    resources: {
      sala: 'Sala 1'
    },
    issues: []
  };

  const doc = new Element();
  const win = new Element();

  doc.body = new Element();
  doc.createElement = () => new Element();
  doc.getElementById = id => fields[id];

  win.innerWidth = 900;
  win.innerHeight = 600;

  vm.runInNewContext(src, {
    document: doc,
    window: win,
    URLSearchParams,
    AbortController,
    Intl,
    Event,
    clearTimeout,
    setTimeout,
    fetch: async () => ({
      ok: true,
      json: async () => data
    })
  });

  await new Promise(resolve =>
    setImmediate(resolve)
  );

  for (const kind of [
    'busy',
    'clean',
    'info'
  ]) {
    const block = descendants(
      fields.agendaOutput
    ).find(
      e => e.className === 'av-block av-' + kind
    );

    block.getBoundingClientRect = () => ({
      left: 100,
      width: 50,
      bottom: 180
    });

    block.listeners.mouseenter({
      clientX: 130,
      clientY: 170
    });

    const tip = doc.body.children[0];

    assert.equal(
      tip.hidden,
      false
    );

    assert.match(
      tip.output,
      /QA-100/
    );

    assert.match(
      tip.output,
      kind === 'info'
        ? /sin bloqueo/
        : /Bloqueado hasta 18\/12 13:00/
    );

    if (kind === 'clean') {
      assert.match(
        tip.output,
        /Limpieza/
      );
    }

    block.listeners.mouseleave();

    assert.ok(tip.hidden);

    block.listeners.focus({});

    assert.equal(
      tip.hidden,
      false
    );

    doc.listeners.keydown({
      key: 'Escape'
    });

    assert.ok(tip.hidden);
  }

  console.log(
    'Resumen de evento, limpieza e informativo con puntero y teclado: OK'
  );
}

async function main() {
  await checkCapture();
  await checkViews();
  await checkPicker();
  await checkHover();

  console.log(
    'Todas las pruebas automatizadas de disponibilidad: OK'
  );
}

main().catch(error => {
  console.error(error);
  process.exitCode = 1;
});

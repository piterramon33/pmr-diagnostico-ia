/* Diagnóstico IA para pymes · PMR-Studio
 * JS sin dependencias. Formulario en 4 pasos y pantalla de resultado.
 * Todo el contenido que viene del servidor o del modelo se inserta con textContent
 * (nunca innerHTML), para que no pueda inyectar HTML ni scripts.
 */
(function () {
  'use strict';

  var API_CONFIG = 'api/preguntas.php';
  var API_DIAG = 'api/diagnostico.php';
  var API_EVENT = 'api/evento.php';
  var VERSION = 9; // igual que ?v= en index.html
  var CONFIG_TIMEOUT_MS = 10000;
  var CONFIG_TRIES = 3;
  var FETCH_TIMEOUT_MS = 70000;
  var TURNSTILE_JS = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
  var CAPTCHA_SLOW_MS = 15000;
  var CAPTCHA_STATUS = {
    loading: 'Cargando la verificación anti-spam…',
    slow: 'La verificación anti-spam está tardando más de lo normal. Podés esperar o reintentar: no perdés tus respuestas.',
    error: 'No pudimos cargar la verificación anti-spam. Si usás un bloqueador, desactivalo para este sitio y reintentá: no perdés tus respuestas.',
    ready: 'Falta un paso: tocá la casilla del recuadro de arriba para confirmar que sos una persona.',
    ok: 'Verificación lista. Todavía no se envió nada: para terminar, tocá el botón «Generar mi diagnóstico».'
  };
  var CAPTCHA_ERROR = {
    loading: 'La verificación anti-spam todavía está cargando. Esperá unos segundos y volvé a probar.',
    slow: 'Falta la verificación anti-spam. Esperá a que cargue o tocá Reintentar.',
    error: 'Falta la verificación anti-spam. Tocá Reintentar.',
    ready: 'Falta tocar la casilla de la verificación anti-spam, en el recuadro de arriba.'
  };
  // Si Turnstile no anda, el servidor acepta el envío con otros controles y un tope diario.
  var CAPTCHA_SKIP = {
    slow: 'La verificación anti-spam está tardando. No hace falta esperarla: completá tus datos y tocá «Generar mi diagnóstico».',
    error: 'No pudimos cargar la verificación anti-spam, pero podés seguir igual: completá tus datos y tocá «Generar mi diagnóstico».'
  };
  var CAPTCHA_READY_SKIP = ' ¿No aparece o no te deja? Tocá «Generar mi diagnóstico» y lo enviamos igual.';

  // Tocaron el botón y solo falta la verificación: el envío queda en espera y sale solo.
  var SEND_WAIT = {
    ready: 'Ya casi: tocá la casilla de la verificación, arriba. Si no podés, esperá unos segundos y se envía solo.',
    required: 'Ya casi: tocá la casilla de la verificación, arriba, y se envía solo.',
    other: 'Estamos terminando la verificación. Esperá unos segundos: se envía solo, no hace falta volver a tocar.'
  };

  var STEPS = [
    { label: 'Empresa', title: 'Contanos sobre tu empresa', fields: ['rubro', 'empleados'], extra: ['rubro_otro'] },
    { label: 'Hoy', title: 'Cómo trabajan hoy', fields: ['herramientas', 'proceso_repetitivo', 'horas_perdidas'], extra: [] },
    { label: 'Objetivos', title: 'Qué les gustaría lograr', fields: ['objetivo', 'presupuesto'], extra: [] },
    { label: 'Contacto', title: 'Cómo te contactamos', fields: ['canal_contacto'],
      extra: ['nombre', 'email', 'whatsapp', 'empresa', 'consentimiento_datos', 'consentimiento_contacto', 'captcha'] }
  ];
  var LOADING = [
    'Leyendo tus respuestas…',
    'Mapeando las tareas del día a día…',
    'Viendo qué conviene delegar y qué no…',
    'Armando tus tres oportunidades…',
    'Preparando el PDF…'
  ];

  var cfg = null;
  var current = 0;
  var widgetId = null;
  var captchaState = 'loading';
  var captchaWanted = false;
  var captchaScript = null;
  var captchaTimer = null;
  var captchaLate = false;   // pasaron CAPTCHA_SLOW_MS sin completar la verificación actual
  var sendPending = false;   // tocaron el botón y estamos esperando la verificación
  var loadingTimer = null;

  var openedAt = Date.now();
  var visit = (Math.random().toString(36).slice(2) + '00000000').slice(0, 8);

  var $ = function (sel) { return document.querySelector(sel); };

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        if (k === 'text') node.textContent = attrs[k];
        else if (k === 'className') node.className = attrs[k];
        else node.setAttribute(k, attrs[k]);
      });
    }
    (children || []).forEach(function (c) { if (c) node.appendChild(c); });
    return node;
  }

  // Registro técnico anónimo: en qué paso se frena el formulario. Nunca lleva respuestas ni datos personales,
  // y si falla no afecta a la página.
  function track(name, extra) {
    try {
      var ev = { evento: name, visita: visit, v: VERSION, paso: cfg ? current + 1 : 0, seg: Math.round((Date.now() - openedAt) / 1000), captcha: captchaState };
      Object.keys(extra || {}).forEach(function (k) { ev[k] = extra[k]; });
      var body = JSON.stringify(ev);
      if (navigator.sendBeacon && navigator.sendBeacon(API_EVENT, new Blob([body], { type: 'application/json' }))) return;
      fetch(API_EVENT, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true }).catch(function () {});
    } catch (e) { /* sin registro */ }
  }

  // ---------- Construcción del formulario ----------

  function optionCard(type, name, value, text, onChange) {
    var input = el('input', { type: type, name: name, value: value });
    if (onChange) input.addEventListener('change', onChange);
    return el('label', { className: 'opt' + (type === 'checkbox' ? ' checkbox' : '') }, [
      input, el('span', { className: 'mark', 'aria-hidden': 'true' }), el('span', { text: text })
    ]);
  }

  function renderQuestion(key, q) {
    var wrap;
    if (q.type === 'text') {
      wrap = el('div', { className: 'question' });
      var ta = el('textarea', { id: key, name: key, rows: '3', maxlength: '400' });
      var counter = el('p', { className: 'counter', text: '0 / 400' });
      ta.addEventListener('input', function () { counter.textContent = ta.value.length + ' / 400'; });
      wrap.appendChild(el('label', { className: 'q-label', for: key, text: q.label }));
      if (q.help) wrap.appendChild(el('p', { className: 'q-help', text: q.help }));
      wrap.appendChild(ta);
      wrap.appendChild(counter);
    } else {
      var multi = q.type === 'multi';
      wrap = el('fieldset', { className: 'question' });
      wrap.appendChild(el('legend', { className: 'q-label', text: q.label }));
      var keys = Object.keys(q.options);
      var grid = el('div', { className: 'options' + (keys.length <= 6 && !multi ? ' wide' : '') });
      keys.forEach(function (v) {
        grid.appendChild(optionCard(multi ? 'checkbox' : 'radio', key, v, q.options[v], multi ? onToolChange : null));
      });
      wrap.appendChild(grid);
      if (key === 'rubro') {
        var otro = el('input', { id: 'rubro_otro', name: 'rubro_otro', type: 'text', maxlength: '60', placeholder: '¿A qué rubro?', className: 'other', 'aria-label': 'Rubro' });
        otro.hidden = true;
        grid.addEventListener('change', function () {
          var sel = $('#form').querySelector('input[name="rubro"]:checked');
          otro.hidden = !sel || sel.value !== 'otro';
          if (!otro.hidden) otro.focus();
        });
        wrap.appendChild(otro);
        wrap.appendChild(el('p', { className: 'error', 'data-error-for': 'rubro_otro' }));
      }
    }
    wrap.appendChild(el('p', { className: 'error', 'data-error-for': key }));
    return wrap;
  }

  // "Ninguna herramienta digital" no se combina con las demás.
  function onToolChange(ev) {
    var changed = ev.target;
    if (!changed.checked) return;
    document.querySelectorAll('input[name="herramientas"]').forEach(function (cb) {
      if (cb === changed) return;
      if (changed.value === 'ninguna' || cb.value === 'ninguna') cb.checked = false;
    });
  }

  function buildSteps(questions) {
    var box = $('#steps');
    var labels = $('#stepper-labels');
    STEPS.forEach(function (step, i) {
      var div = el('div', { className: 'step', 'data-step': String(i) });
      step.fields.forEach(function (key) { div.appendChild(renderQuestion(key, questions[key])); });
      if (i === STEPS.length - 1) div.appendChild($('#tpl-contact').content.cloneNode(true));
      div.hidden = true;
      box.appendChild(div);
      labels.appendChild(el('li', { text: step.label }));
    });
  }

  function showStep(i, focus) {
    current = i;
    sendPending = false;
    document.querySelectorAll('.step').forEach(function (s) { s.hidden = s.getAttribute('data-step') !== String(i); });
    $('#step-count').textContent = 'Paso ' + (i + 1) + ' de ' + STEPS.length;
    $('#step-title').textContent = STEPS[i].title;
    $('#stepper-fill').style.setProperty('width', ((i + 1) / STEPS.length * 100) + '%');
    document.querySelectorAll('#stepper-labels li').forEach(function (li, n) {
      li.className = n < i ? 'done' : (n === i ? 'current' : '');
    });
    var last = i === STEPS.length - 1;
    $('#back').hidden = i === 0;
    $('#next').hidden = last;
    $('#submit').hidden = !last;
    if (last) startCaptcha();
    formAlert('');
    if (focus) {
      $('#form').scrollIntoView({ behavior: 'smooth', block: 'start' });
      $('#step-title').focus({ preventScroll: true });
    }
  }

  // ---------- Datos y validación ----------

  function value(name) {
    var form = $('#form');
    var checked = form.querySelector('input[name="' + name + '"]:checked');
    if (checked && checked.type === 'radio') return checked.value;
    var input = form.elements[name];
    return input && input.value !== undefined ? input.value : '';
  }

  function collect() {
    var data = {};
    Object.keys(cfg.questions).forEach(function (key) {
      if (cfg.questions[key].type === 'multi') {
        data[key] = Array.prototype.map.call(document.querySelectorAll('input[name="' + key + '"]:checked'), function (c) { return c.value; });
      } else {
        data[key] = value(key);
      }
    });
    ['rubro_otro', 'nombre', 'email', 'whatsapp', 'empresa'].forEach(function (k) {
      var input = document.getElementById(k);
      data[k] = input ? input.value : '';
    });
    var cd = document.getElementById('consentimiento_datos');
    var cc = document.getElementById('consentimiento_contacto');
    data.consentimiento_datos = !!(cd && cd.checked);
    data.consentimiento_contacto = !!(cc && cc.checked);
    data.turnstile_token = captchaToken();
    data.sin_verificar = !data.turnstile_token && canSkipCaptcha();
    data.inicio = cfg.inicio || '';
    var trap = document.getElementById('detalle_extra');
    data.detalle_extra = trap ? trap.value : '';
    return data;
  }

  // Un fallo del script de Cloudflare no puede cortar el envío sin avisar.
  function captchaToken() {
    try {
      return (window.turnstile && widgetId !== null) ? window.turnstile.getResponse(widgetId) || '' : '';
    } catch (e) {
      return '';
    }
  }

  function canSkipCaptcha() {
    return !!cfg.permite_sin_verificar && (captchaLate || captchaState === 'slow' || captchaState === 'error');
  }

  function captchaText(state) {
    var skip = cfg.permite_sin_verificar;
    if (state === 'ready' && captchaLate && skip) return CAPTCHA_STATUS.ready + CAPTCHA_READY_SKIP;
    return (skip && CAPTCHA_SKIP[state]) || CAPTCHA_STATUS[state] || '';
  }

  // Validación rápida en el navegador (el servidor vuelve a validar todo).
  function check(d) {
    var e = {};
    ['rubro', 'empleados', 'horas_perdidas', 'objetivo', 'presupuesto', 'canal_contacto'].forEach(function (k) {
      if (!d[k]) e[k] = 'Elegí una opción.';
    });
    if (!d.herramientas || !d.herramientas.length) e.herramientas = 'Marcá al menos una opción.';
    if ((d.proceso_repetitivo || '').trim().length < 10) e.proceso_repetitivo = 'Contanos un poco más (mínimo 10 caracteres).';
    if (d.rubro === 'otro' && (d.rubro_otro || '').trim().length < 2) e.rubro_otro = 'Contanos el rubro.';
    if ((d.nombre || '').trim().length < 2) e.nombre = 'Ingresá tu nombre.';
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.email || '')) e.email = 'Ingresá un email válido.';
    if ((d.canal_contacto === 'whatsapp' || d.canal_contacto === 'llamada') && !(d.whatsapp || '').trim()) {
      e.whatsapp = 'Para ese canal necesitamos un número.';
    }
    if (!d.consentimiento_datos) e.consentimiento_datos = 'Necesitamos tu consentimiento para tratar los datos.';
    if (!d.consentimiento_contacto) e.consentimiento_contacto = 'Necesitamos tu autorización para contactarte.';
    if (!d.turnstile_token && !d.sin_verificar) e.captcha = CAPTCHA_ERROR[captchaState] || 'Completá la verificación anti-spam.';
    return e;
  }

  function fieldsOf(i) { return STEPS[i].fields.concat(STEPS[i].extra); }

  function only(errors, fields) {
    var out = {};
    fields.forEach(function (f) { if (errors[f]) out[f] = errors[f]; });
    return out;
  }

  function stepOf(field) {
    for (var i = 0; i < STEPS.length; i++) if (fieldsOf(i).indexOf(field) !== -1) return i;
    return STEPS.length - 1;
  }

  function showErrors(errors) {
    document.querySelectorAll('[data-error-for]').forEach(function (p) { p.textContent = ''; });
    var first = null;
    Object.keys(errors || {}).forEach(function (k) {
      var p = document.querySelector('[data-error-for="' + k + '"]');
      if (p) { p.textContent = errors[k]; if (!first) first = p; }
    });
    // Se centra el mensaje y no la pregunta: las listas largas no entran en la pantalla del celular.
    if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
    return !!first;
  }

  function formAlert(msg, waiting) {
    var a = $('#form-alert');
    a.textContent = msg || '';
    a.className = 'alert' + (waiting ? ' waiting' : '');
    a.hidden = !msg;
  }

  // ---------- Turnstile ----------

  // El script de Cloudflare puede tardar mucho (red lenta, equipo saturado). Nunca dejamos
  // de esperarlo: avisamos qué está pasando y ofrecemos reintentar sin perder las respuestas.

  function setCaptcha(state) {
    captchaState = state;
    var box = $('#captcha-status');
    if (!box) return;
    $('#captcha-msg').textContent = captchaText(state);
    $('#captcha-retry').hidden = state !== 'slow' && state !== 'error';
    box.hidden = !CAPTCHA_STATUS[state];
    // El error anterior ya no corresponde al estado nuevo.
    document.querySelector('[data-error-for="captcha"]').textContent = '';
    resumeSend();
  }

  function watchCaptcha() {
    clearTimeout(captchaTimer);
    captchaLate = false;
    captchaTimer = setTimeout(function () {
      captchaLate = true;
      if (captchaState === 'loading') setCaptcha('slow');
      else if (captchaState === 'ready') setCaptcha('ready'); // agrega que se puede enviar igual
      else resumeSend();
    }, CAPTCHA_SLOW_MS);
  }

  // Ojo: ningún elemento puede llamarse id="turnstile": el navegador lo expone como window.turnstile
  // y parece que el script ya cargó, aunque haya fallado (Reintentar no hacía nada).
  function loadTurnstile() {
    if (window.turnstile) return;
    if (captchaScript) captchaScript.remove();
    var s = el('script', { src: TURNSTILE_JS });
    captchaScript = s;
    s.async = true;
    s.onload = mountTurnstile;
    s.onerror = function () { if (s === captchaScript) setCaptcha('error'); };
    document.head.appendChild(s);
  }

  function mountTurnstile() {
    if (widgetId !== null || !captchaWanted || !cfg || !cfg.turnstile_site_key) return;
    if (!window.turnstile || typeof window.turnstile.render !== 'function') return;
    widgetId = window.turnstile.render('#captcha-box', {
      sitekey: cfg.turnstile_site_key,
      language: 'es',
      // El recuadro normal mide 300px: en celulares angostos quedaba cortado.
      size: $('#captcha-box').clientWidth < 300 ? 'compact' : 'normal',
      callback: function () { setCaptcha('ok'); },
      'before-interactive-callback': function () { setCaptcha('ready'); },
      'expired-callback': function () { setCaptcha('loading'); watchCaptcha(); },
      'timeout-callback': function () { setCaptcha('ready'); },
      'error-callback': function () { setCaptcha('error'); return true; }
    });
  }

  function startCaptcha() {
    if (captchaWanted) return;
    captchaWanted = true;
    if (captchaState === 'error') { retryCaptcha(); return; }
    setCaptcha('loading');
    watchCaptcha();
    mountTurnstile();
  }

  function retryCaptcha() {
    setCaptcha('loading');
    watchCaptcha();
    if (window.turnstile) {
      if (widgetId !== null) { window.turnstile.remove(widgetId); widgetId = null; }
      mountTurnstile();
    } else {
      loadTurnstile();
    }
  }

  function resetCaptcha() {
    if (!window.turnstile || widgetId === null) return;
    setCaptcha('loading');
    watchCaptcha();
    window.turnstile.reset(widgetId);
  }

  // ---------- Envío ----------

  function trySend() {
    sendPending = false;
    formAlert('');
    var data = collect();
    var errors = check(data);
    var keys = Object.keys(errors);
    if (!keys.length) { submit(data); return; }
    track(keys.length === 1 && keys[0] === 'captcha' ? 'espera' : 'traba', { campos: keys });
    if (keys.length === 1 && keys[0] === 'captcha') {
      showErrors({});
      // Con la verificación caída y obligatoria no hay nada que esperar: hay que reintentar.
      if (captchaState === 'error' || captchaState === 'slow') { formAlert(errors.captcha); return; }
      sendPending = true;
      showSendWait();
      return;
    }
    var step = stepOf(keys[0]);
    if (step !== current) showStep(step, true);
    formAlert('Todavía no se envió: falta completar lo que está marcado en rojo.');
    showErrors(only(errors, fieldsOf(step)));
  }

  function showSendWait() {
    var key = captchaState !== 'ready' ? 'other' : (cfg.permite_sin_verificar ? 'ready' : 'required');
    formAlert(SEND_WAIT[key], true);
    $('#form-alert').scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  // La verificación cambió de estado: si había un envío en espera, sale o se actualiza el aviso.
  function resumeSend() {
    if (!sendPending) return;
    if (captchaToken() || canSkipCaptcha() || captchaState === 'error' || captchaState === 'slow') {
      setTimeout(function () { if (sendPending) trySend(); }, 0);
    } else {
      showSendWait();
    }
  }

  function startLoading() {
    var i = 0;
    var msg = $('#loading-msg');
    msg.textContent = LOADING[0];
    loadingTimer = setInterval(function () {
      i = Math.min(i + 1, LOADING.length - 1);
      msg.textContent = LOADING[i];
    }, 2600);
  }

  function stopLoading() {
    clearInterval(loadingTimer);
    $('#loading').hidden = true;
  }

  function submit(payload) {
    $('#form').hidden = true;
    $('#result').hidden = true;
    $('#loading').hidden = false;
    track('envio');
    $('#loading').scrollIntoView({ behavior: 'smooth', block: 'center' });
    startLoading();

    var status = 0;
    var ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, FETCH_TIMEOUT_MS) : null;

    fetch(API_DIAG, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
      signal: ctrl ? ctrl.signal : undefined
    })
      .then(function (r) { status = r.status; return r.json().catch(function () { return { ok: false, message: '' }; }); })
      .then(function (res) {
        if (timer) clearTimeout(timer);
        stopLoading();
        if (res && res.ok && isValidResult(res)) { track('resultado', { estado: status }); renderResult(res); }
        else { track('rechazo', { estado: status, campos: Object.keys((res && res.fields) || {}) }); backToForm(res); }
      })
      .catch(function () {
        if (timer) clearTimeout(timer);
        stopLoading();
        track('sin_conexion', { estado: status });
        backToForm({ message: 'No pudimos conectarnos. Revisá tu conexión y probá de nuevo.' });
      });
  }

  function isValidResult(res) {
    var d = res.diagnostico;
    return d && typeof d.resumen === 'string' && d.nivel_madurez && Array.isArray(d.oportunidades) &&
      d.oportunidades.length === 3 && Array.isArray(d.riesgos) && d.proximo_paso;
  }

  function backToForm(res) {
    $('#form').hidden = false;
    resetCaptcha();
    var step = STEPS.length - 1;
    if (res && res.fields) {
      var keys = Object.keys(res.fields);
      if (keys.length) step = stepOf(keys[0]);
    }
    showStep(step, false);
    formAlert((res && res.message) || 'No pudimos generar el diagnóstico en este momento. Probá de nuevo en unos minutos.');
    // El motivo tiene que quedar a la vista: en el celular, el aviso está lejos del inicio del formulario.
    if (!showErrors((res && res.fields) || {})) $('#form-alert').scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  // ---------- Resultado ----------

  var DELEGACION = {
    ia_sola: ['La IA puede hacerlo sola', 'ia'],
    ia_con_revision: ['IA con revisión de una persona', 'rev'],
    humano: ['Conviene que lo haga una persona', 'hum']
  };
  var AREA = {
    atencion_cliente: 'Atención al cliente',
    administracion: 'Administración',
    stock_logistica: 'Stock, compras y logística',
    direccion: 'Dirección'
  };

  function list(items, className) {
    return el('ul', { className: className || '' }, items.map(function (t) { return el('li', { text: t }); }));
  }

  function renderResult(res) {
    var d = res.diagnostico;
    var box = $('#result');
    box.textContent = '';
    box.className = 'result reveal';
    var nivel = d.nivel_madurez.nivel;

    var bars = el('div', { className: 'gauge-bars', 'aria-hidden': 'true' }, [1, 2, 3, 4].map(function () { return el('i'); }));
    var num = el('div', { className: 'gauge-num' }, [document.createTextNode(String(nivel)), el('small', { text: ' / 4' })]);
    box.appendChild(el('div', { className: 'panel result-head' }, [
      el('div', { className: 'gauge', role: 'img', 'aria-label': 'Nivel de madurez digital ' + nivel + ' de 4: ' + d.nivel_madurez.etiqueta }, [
        num, bars, el('div', { className: 'gauge-label', text: d.nivel_madurez.etiqueta })
      ]),
      el('div', null, [
        el('p', { className: 'result-kicker', text: 'Diagnóstico preliminar' }),
        el('h2', { text: 'Tu nivel de madurez digital' }),
        el('p', { className: 'muted', text: d.nivel_madurez.justificacion }),
        el('p', { className: 'summary', text: d.resumen })
      ])
    ]));

    var ops = el('div', { className: 'ops' });
    d.oportunidades.forEach(function (o) {
      var del = DELEGACION[o.delegacion] || [o.delegacion, 'hum'];
      ops.appendChild(el('article', { className: 'op ' + del[1] }, [
        el('p', { className: 'op-area', text: AREA[o.area] || o.area }),
        el('h3', { text: o.titulo }),
        el('p', { text: o.descripcion }),
        el('div', { className: 'op-tags' }, [
          el('span', { className: 'tag d-' + del[1], text: del[0] }),
          el('span', { className: 'tag', text: 'Impacto ' + o.impacto }),
          el('span', { className: 'tag', text: 'Esfuerzo ' + o.esfuerzo })
        ]),
        el('p', { className: 'op-sub', text: 'Qué necesita' }),
        list(o.que_necesita),
        el('p', { className: 'op-sub', text: 'Cómo se revisa' }),
        el('p', { text: o.como_se_revisa }),
        el('p', { className: 'estim', text: o.estimacion })
      ]));
    });
    box.appendChild(el('section', null, [el('h2', { className: 'section-title', text: 'Tres oportunidades para empezar' }), ops]));

    box.appendChild(el('div', { className: 'two' }, [
      el('div', { className: 'panel' }, [
        el('h3', { text: 'Riesgos y cómo cuidarlos' }),
        el('ul', { className: 'risks' }, d.riesgos.map(function (r) {
          return el('li', null, [el('strong', { text: r.riesgo }), el('span', { className: 'muted', text: r.mitigacion })]);
        }))
      ]),
      el('div', { className: 'panel' }, [
        el('h3', { text: 'Qué queda siempre en manos de una persona' }),
        list(d.queda_en_manos_humanas, 'plain')
      ])
    ]));

    var actions = el('div', { className: 'actions' });
    if (res.pdf_url) actions.appendChild(el('a', { className: 'btn btn-ghost', href: res.pdf_url, text: 'Descargar PDF' }));
    if (res.booking_url) {
      var isMail = res.booking_url.indexOf('mailto:') === 0;
      var a = el('a', { className: 'btn btn-primary', href: res.booking_url, text: isMail ? 'Escribinos para coordinar' : 'Agendar una reunión' });
      if (!isMail) { a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener noreferrer'); }
      actions.appendChild(a);
    }
    box.appendChild(el('div', { className: 'next' }, [
      el('div', null, [
        el('p', { className: 'result-kicker', text: 'Próximo paso sugerido' }),
        el('h2', { text: d.proximo_paso.titulo }),
        el('p', { text: d.proximo_paso.descripcion })
      ]),
      actions
    ]));

    box.appendChild(el('p', { className: 'disclaimer', text: d.aviso + ' ' + (res.aviso_fijo || '') }));

    box.hidden = false;
    box.scrollIntoView({ behavior: 'smooth', block: 'start' });
    // Única animación del resultado: el medidor se llena barra por barra.
    bars.querySelectorAll('i').forEach(function (b, n) {
      if (n < nivel) setTimeout(function () { b.className = 'on'; }, 450 + n * 220);
    });
  }

  // ---------- Arranque ----------

  function applyBrand(brand) {
    document.querySelectorAll('.js-brand').forEach(function (n) { n.textContent = brand.name || 'PMR-Studio'; });
    if (brand.contact_email) {
      document.querySelectorAll('.js-contact').forEach(function (n) { n.textContent = brand.contact_email; });
    }
  }

  // Con mala señal el pedido puede quedar colgado para siempre: se corta y se reintenta solo.
  function fetchConfig() {
    return new Promise(function (resolve, reject) {
      var ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      var timer = setTimeout(function () { if (ctrl) ctrl.abort(); reject(new Error('timeout')); }, CONFIG_TIMEOUT_MS);
      fetch(API_CONFIG, { headers: { Accept: 'application/json' }, signal: ctrl ? ctrl.signal : undefined })
        .then(function (r) { if (!r.ok) throw new Error('config'); return r.json(); })
        .then(function (c) { clearTimeout(timer); resolve(c); }, function (e) { clearTimeout(timer); reject(e); });
    });
  }

  function loadForm(attempt) {
    $('#boot-error').hidden = true;
    $('#form-loading').hidden = false;
    $('#form-loading').textContent = attempt > 1 ? 'La conexión está lenta. Seguimos cargando las preguntas…' : 'Cargando las preguntas…';
    fetchConfig().then(function (c) {
      cfg = c;
      buildSteps(c.questions);
      $('#captcha-retry').addEventListener('click', retryCaptcha);
      applyBrand(c.brand || {});
      $('#form-loading').hidden = true;
      $('#form').hidden = false;
      showStep(0, false);
      track('form_ok');
    }, function () {
      if (attempt < CONFIG_TRIES) {
        track('form_reintento');
        setTimeout(function () { loadForm(attempt + 1); }, 1500);
        return;
      }
      track('form_error');
      $('#form-loading').hidden = true;
      $('#boot-error').hidden = false;
    });
  }

  function boot() {
    window.addEventListener('error', function (ev) {
      if (/app\.js/.test(ev.filename || '')) track('error_js', { linea: ev.lineno || 0 });
    });
    track('abre');
    loadTurnstile();
    $('#boot-retry').addEventListener('click', function () { loadForm(1); });
    loadForm(1);

    $('#next').addEventListener('click', function () {
      var errors = only(check(collect()), fieldsOf(current));
      if (showErrors(errors)) { track('traba', { campos: Object.keys(errors) }); return; }
      showStep(current + 1, true);
      track('paso');
    });
    $('#back').addEventListener('click', function () { showStep(current - 1, true); });

    $('#form').addEventListener('submit', function (ev) {
      ev.preventDefault();
      trySend();
    });

    // Enter en un campo de texto avanza de paso en vez de enviar.
    $('#form').addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && ev.target.tagName === 'INPUT' && current < STEPS.length - 1) {
        ev.preventDefault();
        $('#next').click();
      }
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();

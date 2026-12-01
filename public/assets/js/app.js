/* Diagnóstico IA para pymes · PMR-Studio
 * JS sin dependencias. Todo el contenido que viene del servidor o del modelo se inserta
 * con textContent (nunca innerHTML), para que no pueda inyectar HTML ni scripts.
 */
(function () {
  'use strict';

  var API_CONFIG = 'api/preguntas.php';
  var API_DIAG = 'api/diagnostico.php';
  var FETCH_TIMEOUT_MS = 70000;

  var cfg = null;
  var widgetId = null;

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

  // ---------- Formulario ----------

  function renderQuestions(questions) {
    var box = $('#questions');
    var n = 0;
    Object.keys(questions).forEach(function (key) {
      var q = questions[key];
      n += 1;
      var field = el('div', { className: 'field question' });
      var label = el('label', { className: 'q-label', text: n + '. ' + q.label });

      if (q.type === 'select') {
        label.setAttribute('for', key);
        var select = el('select', { id: key, name: key, required: 'required' });
        select.appendChild(el('option', { value: '', text: 'Elegí una opción' }));
        Object.keys(q.options).forEach(function (v) {
          select.appendChild(el('option', { value: v, text: q.options[v] }));
        });
        field.appendChild(label);
        field.appendChild(select);
        if (key === 'rubro') {
          var otro = el('input', { id: 'rubro_otro', name: 'rubro_otro', type: 'text', maxlength: '60', placeholder: '¿Cuál?', className: 'mt' });
          otro.hidden = true;
          select.addEventListener('change', function () { otro.hidden = select.value !== 'otro'; });
          field.appendChild(otro);
          field.appendChild(el('p', { className: 'error', 'data-error-for': 'rubro_otro' }));
        }
      } else if (q.type === 'multi') {
        var group = el('fieldset', { className: 'checks' });
        group.appendChild(el('legend', { className: 'q-label', text: n + '. ' + q.label }));
        Object.keys(q.options).forEach(function (v) {
          var cb = el('input', { type: 'checkbox', name: key, value: v });
          cb.addEventListener('change', function () { exclusiveNone(group, cb); });
          group.appendChild(el('label', { className: 'check' }, [cb, el('span', { text: q.options[v] })]));
        });
        field.appendChild(group);
      } else {
        label.setAttribute('for', key);
        var ta = el('textarea', { id: key, name: key, rows: '3', maxlength: '400', required: 'required' });
        field.appendChild(label);
        if (q.help) field.appendChild(el('p', { className: 'hint', text: q.help }));
        field.appendChild(ta);
      }
      field.appendChild(el('p', { className: 'error', 'data-error-for': key }));
      box.appendChild(field);
    });
  }

  // "Ninguna herramienta digital" no se combina con las demás.
  function exclusiveNone(group, changed) {
    if (!changed.checked) return;
    group.querySelectorAll('input[type=checkbox]').forEach(function (cb) {
      if (cb === changed) return;
      if (changed.value === 'ninguna' || cb.value === 'ninguna') cb.checked = false;
    });
  }

  function collect() {
    var form = $('#form');
    var data = {};
    Object.keys(cfg.questions).forEach(function (key) {
      var q = cfg.questions[key];
      if (q.type === 'multi') {
        data[key] = Array.prototype.map.call(form.querySelectorAll('input[name="' + key + '"]:checked'), function (c) { return c.value; });
      } else {
        data[key] = form.elements[key].value;
      }
    });
    ['rubro_otro', 'nombre', 'email', 'whatsapp', 'empresa'].forEach(function (k) {
      data[k] = form.elements[k] ? form.elements[k].value : '';
    });
    data.consentimiento_datos = $('#consentimiento_datos').checked;
    data.consentimiento_contacto = $('#consentimiento_contacto').checked;
    data.turnstile_token = (window.turnstile && widgetId !== null) ? window.turnstile.getResponse(widgetId) : '';
    return data;
  }

  // Validación rápida en el navegador (el servidor vuelve a validar todo).
  function quickCheck(d) {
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
    if (!d.turnstile_token) e.captcha = 'Completá la verificación anti-spam.';
    return e;
  }

  function showErrors(errors) {
    document.querySelectorAll('[data-error-for]').forEach(function (p) { p.textContent = ''; });
    var first = null;
    Object.keys(errors || {}).forEach(function (k) {
      var p = document.querySelector('[data-error-for="' + k + '"]');
      if (p) {
        p.textContent = errors[k];
        if (!first) first = p;
      }
    });
    if (first) first.parentNode.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  function formAlert(msg) {
    var a = $('#form-alert');
    a.textContent = msg || '';
    a.hidden = !msg;
  }

  function resetCaptcha() {
    if (window.turnstile && widgetId !== null) window.turnstile.reset(widgetId);
  }

  // ---------- Envío ----------

  function submit(payload) {
    $('#form').hidden = true;
    $('#result').hidden = true;
    $('#loading').hidden = false;

    var ctrl = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, FETCH_TIMEOUT_MS) : null;

    fetch(API_DIAG, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
      signal: ctrl ? ctrl.signal : undefined
    })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: '' }; }); })
      .then(function (res) {
        if (timer) clearTimeout(timer);
        $('#loading').hidden = true;
        if (res && res.ok && isValidResult(res)) {
          renderResult(res);
        } else {
          backToForm(res);
        }
      })
      .catch(function () {
        if (timer) clearTimeout(timer);
        $('#loading').hidden = true;
        backToForm({ message: 'No pudimos conectarnos. Revisá tu conexión y probá de nuevo.' });
      });
  }

  // El servidor ya valida el esquema; este chequeo evita dibujar algo incompleto si algo raro pasó.
  function isValidResult(res) {
    var d = res.diagnostico;
    return d && typeof d.resumen === 'string' && d.nivel_madurez && Array.isArray(d.oportunidades) &&
      d.oportunidades.length === 3 && Array.isArray(d.riesgos) && d.proximo_paso;
  }

  function backToForm(res) {
    $('#form').hidden = false;
    resetCaptcha();
    if (res && res.fields) showErrors(res.fields);
    formAlert((res && res.message) || 'No pudimos generar el diagnóstico en este momento. Probá de nuevo en unos minutos.');
    $('#form-alert').scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  // ---------- Resultado ----------

  var DELEGACION = {
    ia_sola: 'La IA puede hacerlo sola',
    ia_con_revision: 'IA con revisión de una persona',
    humano: 'Conviene que lo haga una persona'
  };
  var AREA = {
    atencion_cliente: 'Atención al cliente',
    administracion: 'Administración',
    stock_logistica: 'Stock, compras y logística',
    direccion: 'Dirección'
  };

  function badge(label, value) {
    return el('span', { className: 'badge badge-' + value, text: label + ': ' + value });
  }

  function list(items) {
    return el('ul', null, items.map(function (t) { return el('li', { text: t }); }));
  }

  function renderResult(res) {
    var d = res.diagnostico;
    var box = $('#result');
    box.textContent = '';

    box.appendChild(el('div', { className: 'card result-head' }, [
      el('p', { className: 'eyebrow', text: 'Diagnóstico preliminar' }),
      el('h2', { text: 'Nivel de madurez digital: ' + d.nivel_madurez.nivel + ' de 4 · ' + d.nivel_madurez.etiqueta }),
      el('div', { className: 'meter', 'aria-hidden': 'true' }, [1, 2, 3, 4].map(function (i) {
        return el('span', { className: i <= d.nivel_madurez.nivel ? 'on' : '' });
      })),
      el('p', { className: 'muted', text: d.nivel_madurez.justificacion }),
      el('p', { className: 'lead', text: d.resumen })
    ]));

    box.appendChild(el('h3', { text: '3 oportunidades' }));
    var grid = el('div', { className: 'grid' });
    d.oportunidades.forEach(function (o, i) {
      grid.appendChild(el('article', { className: 'card opp' }, [
        el('p', { className: 'eyebrow', text: (i + 1) + ' · ' + (AREA[o.area] || o.area) }),
        el('h4', { text: o.titulo }),
        el('p', { text: o.descripcion }),
        el('div', { className: 'badges' }, [badge('Impacto', o.impacto), badge('Esfuerzo', o.esfuerzo)]),
        el('p', { className: 'deleg', text: DELEGACION[o.delegacion] || o.delegacion }),
        el('p', { className: 'sub', text: 'Qué necesita' }),
        list(o.que_necesita),
        el('p', { className: 'sub', text: 'Cómo se revisa' }),
        el('p', { text: o.como_se_revisa }),
        el('p', { className: 'estim', text: o.estimacion })
      ]));
    });
    box.appendChild(grid);

    box.appendChild(el('div', { className: 'grid two' }, [
      el('div', { className: 'card' }, [
        el('h3', { text: 'Riesgos y cómo cuidarlos' }),
        el('ul', null, d.riesgos.map(function (r) {
          return el('li', null, [el('strong', { text: r.riesgo + ' ' }), el('span', { text: r.mitigacion })]);
        }))
      ]),
      el('div', { className: 'card' }, [
        el('h3', { text: 'Qué queda siempre en manos de una persona' }),
        list(d.queda_en_manos_humanas)
      ])
    ]));

    var actions = el('div', { className: 'actions' });
    if (res.pdf_url) {
      actions.appendChild(el('a', { className: 'btn btn-secondary', href: res.pdf_url, text: 'Descargar PDF' }));
    }
    if (res.booking_url) {
      actions.appendChild(el('a', { className: 'btn btn-primary', href: res.booking_url, target: '_blank', rel: 'noopener noreferrer', text: 'Agendar una reunión' }));
    }

    box.appendChild(el('div', { className: 'card next' }, [
      el('p', { className: 'eyebrow', text: 'Próximo paso sugerido' }),
      el('h3', { text: d.proximo_paso.titulo }),
      el('p', { text: d.proximo_paso.descripcion }),
      actions
    ]));

    box.appendChild(el('p', { className: 'disclaimer', text: d.aviso + ' ' + (res.aviso_fijo || '') }));

    box.hidden = false;
    box.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ---------- Arranque ----------

  function mountTurnstile(tries) {
    if (!cfg.turnstile_site_key) return;
    if (window.turnstile && typeof window.turnstile.render === 'function') {
      widgetId = window.turnstile.render('#turnstile', { sitekey: cfg.turnstile_site_key, language: 'es' });
      return;
    }
    if (tries > 100) {
      $('[data-error-for="captcha"]').textContent = 'No cargó la verificación anti-spam. Desactivá bloqueadores para este sitio y recargá.';
      return;
    }
    setTimeout(function () { mountTurnstile(tries + 1); }, 100);
  }

  function applyBrand(brand) {
    document.querySelectorAll('.js-brand').forEach(function (n) { n.textContent = brand.name || 'PMR-Studio'; });
    if (brand.contact_email) {
      document.querySelectorAll('.js-contact').forEach(function (n) { n.textContent = brand.contact_email; });
    }
  }

  function boot() {
    fetch(API_CONFIG, { headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error('config'); return r.json(); })
      .then(function (c) {
        cfg = c;
        renderQuestions(c.questions);
        applyBrand(c.brand || {});
        $('#form').hidden = false;
        mountTurnstile(0);
      })
      .catch(function () { $('#boot-error').hidden = false; });

    $('#form').addEventListener('submit', function (ev) {
      ev.preventDefault();
      formAlert('');
      var data = collect();
      var errors = quickCheck(data);
      showErrors(errors);
      if (Object.keys(errors).length) return;
      submit(data);
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();

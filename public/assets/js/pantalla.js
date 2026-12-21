(() => {
  'use strict';

  const contenedor = document.getElementById('pantalla-contenido');
  const avisoConexion = document.getElementById('estado-conexion');
  const botonSonido = document.getElementById('btn-sonido');
  if (!contenedor) return;

  const ENDPOINT = contenedor.dataset.endpoint || 'pantalla-estado.php';
  const INTERVALO_MS = Number(contenedor.dataset.intervalo) || 3000;
  const TIMEOUT_MS = 4000;

  const vistos = new Set(
    (contenedor.dataset.ids || '').split(',').filter(Boolean).map(Number)
  );

  let ultimoResumen = null;
  let temporizador = null;
  let enCurso = false;
  let sonidoActivo = false;
  let audioCtx = null;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }

  function mostrarConexion(enLinea) {
    if (avisoConexion) avisoConexion.classList.toggle('hidden', enLinea);
  }

  const AudioCtx = window.AudioContext || window.webkitAudioContext;
  const CLASES_ON = ['bg-indigo-600', 'text-white', 'border-indigo-600'];
  const CLASES_OFF = ['bg-white', 'text-slate-600', 'border-slate-200', 'hover:border-indigo-300'];

  function pintarBoton() {
    if (!botonSonido) return;
    botonSonido.textContent = sonidoActivo ? '🔔' : '🔕';
    botonSonido.setAttribute('aria-pressed', String(sonidoActivo));
    botonSonido.classList.remove(...(sonidoActivo ? CLASES_OFF : CLASES_ON));
    botonSonido.classList.add(...(sonidoActivo ? CLASES_ON : CLASES_OFF));
  }

  function campana() {
    if (!audioCtx) return;
    if (audioCtx.state === 'suspended') audioCtx.resume();

    const t0 = audioCtx.currentTime;
    [[880, 0], [659.25, 0.45]].forEach(([frecuencia, desfase]) => {
      const osc = audioCtx.createOscillator();
      const ganancia = audioCtx.createGain();
      osc.type = 'sine';
      osc.frequency.value = frecuencia;
      ganancia.gain.setValueAtTime(0.0001, t0 + desfase);
      ganancia.gain.exponentialRampToValueAtTime(0.4, t0 + desfase + 0.02);
      ganancia.gain.exponentialRampToValueAtTime(0.0001, t0 + desfase + 1.2);
      osc.connect(ganancia).connect(audioCtx.destination);
      osc.start(t0 + desfase);
      osc.stop(t0 + desfase + 1.3);
    });
  }

  if (botonSonido) {
    if (!AudioCtx) {
      botonSonido.disabled = true;
      botonSonido.textContent = 'Sonido no disponible';
    } else {
      botonSonido.addEventListener('click', () => {
        sonidoActivo = !sonidoActivo;
        if (sonidoActivo) {
          audioCtx = audioCtx || new AudioCtx();
          campana();
        }
        pintarBoton();
      });
    }
  }

  function renderizar(datos) {
    const frag = document.createDocumentFragment();
    const total = Number(datos.total_espera) || 0;
    frag.appendChild(
      el(
        'p',
        'text-slate-500 font-medium mb-4',
        `${total} ${total === 1 ? 'persona en espera' : 'personas en espera'}`
      )
    );

    if (!datos.actual) {
      const empty = el('section', 'bg-white rounded-2xl shadow-sm border border-slate-200 p-12 text-center mb-8');
      empty.appendChild(el('p', 'text-slate-500 font-semibold text-2xl md:text-3xl', 'Sin llamados por ahora'));
      empty.appendChild(el('p', 'text-slate-400 mt-2', 'Cuando se llame un turno aparecerá aquí.'));
      frag.appendChild(empty);
    } else {
      const grid = el('section', 'grid lg:grid-cols-3 gap-5 mb-8');

      const main = el('article', 'lg:col-span-2 bg-indigo-600 text-white rounded-2xl shadow-sm p-8 md:p-12 flex flex-col justify-between gap-6');
      const top = el('div');
      top.appendChild(el('span', 'inline-block rounded-lg bg-white/15 font-bold text-xs px-2.5 py-1 mb-4', datos.actual.servicio_nombre));
      top.appendChild(el('p', 'text-indigo-100 font-semibold', 'Folio'));
      top.appendChild(el('p', 'text-7xl md:text-9xl font-extrabold tracking-tight leading-none mt-1', datos.actual.folio));
      main.appendChild(top);

      const bottom = el('div');
      bottom.appendChild(el('p', 'text-indigo-100 font-semibold', 'Pasa a'));
      bottom.appendChild(
        el('p', 'text-4xl md:text-6xl font-extrabold leading-tight', `Ventanilla ${datos.actual.ventanilla ?? '—'}`)
      );
      main.appendChild(bottom);
      grid.appendChild(main);

      const aside = el('aside', 'bg-white rounded-2xl shadow-sm border border-slate-200 p-6');
      aside.appendChild(el('h2', 'text-lg font-bold text-slate-800 mb-4', 'Otros llamados'));
      if (!Array.isArray(datos.otros) || datos.otros.length === 0) {
        aside.appendChild(el('p', 'text-slate-400 text-sm', 'No hay otros turnos llamados.'));
      } else {
        const ul = el('ul', 'divide-y divide-slate-100');
        datos.otros.forEach((turno) => {
          const li = el('li', 'py-3 flex items-center justify-between gap-3');
          const info = el('div');
          info.appendChild(el('p', 'text-2xl font-extrabold text-slate-800', turno.folio));
          info.appendChild(el('p', 'text-slate-400 text-xs', `${turno.servicio_nombre} · ${turno.llamado_hora || ''}`));
          li.appendChild(info);
          li.appendChild(
            el('span', 'rounded-lg bg-indigo-50 text-indigo-700 font-bold text-sm px-3 py-1.5 whitespace-nowrap', `Ventanilla ${turno.ventanilla ?? '—'}`)
          );
          ul.appendChild(li);
        });
        aside.appendChild(ul);
      }
      grid.appendChild(aside);
      frag.appendChild(grid);
    }

    const secEspera = el('section');
    secEspera.appendChild(el('h2', 'text-xl font-bold text-slate-800 mb-4', 'Espera por servicio'));
    if (!Array.isArray(datos.espera) || datos.espera.length === 0) {
      const box = el('div', 'bg-white rounded-2xl shadow-sm border border-slate-200 p-8 text-center');
      box.appendChild(el('p', 'text-slate-500 font-medium', 'No hay servicios disponibles por el momento.'));
      secEspera.appendChild(box);
    } else {
      const grid = el('div', 'grid sm:grid-cols-2 lg:grid-cols-4 gap-5');
      datos.espera.forEach((servicio) => {
        const pendientes = Number(servicio.pendientes) || 0;
        const card = el('article', 'bg-white rounded-2xl shadow-sm border border-slate-200 p-6');
        card.appendChild(el('span', 'inline-block rounded-lg bg-indigo-50 text-indigo-700 font-bold text-xs px-2.5 py-1 mb-3', servicio.prefijo));
        card.appendChild(el('h3', 'text-base font-bold text-slate-800', servicio.nombre));
        card.appendChild(
          el('p', `mt-3 text-5xl font-extrabold ${pendientes === 0 ? 'text-slate-300' : 'text-slate-800'}`, String(pendientes))
        );
        card.appendChild(el('p', 'text-slate-400 text-sm font-medium', 'en espera'));
        grid.appendChild(card);
      });
      secEspera.appendChild(grid);
    }
    frag.appendChild(secEspera);

    contenedor.replaceChildren(frag);
  }

  function aplicar(datos) {
    if (!Array.isArray(datos.ids) || !Array.isArray(datos.espera)) {
      throw new Error('Respuesta inválida');
    }

    const firma = JSON.stringify({
      actual: datos.actual,
      otros: datos.otros,
      espera: datos.espera,
      total_espera: datos.total_espera,
    });
    if (firma !== ultimoResumen) {
      renderizar(datos);
      ultimoResumen = firma;
    }

    const hayTurnoNuevo = datos.actual_id !== null && !vistos.has(datos.actual_id);
    datos.ids.forEach((id) => vistos.add(id));

    if (hayTurnoNuevo && sonidoActivo) campana();
  }

  async function consultar() {
    if (enCurso) return;
    enCurso = true;

    const control = new AbortController();
    const limite = setTimeout(() => control.abort(), TIMEOUT_MS);

    try {
      const respuesta = await fetch(ENDPOINT, {
        cache: 'no-store',
        headers: { Accept: 'application/json' },
        signal: control.signal,
      });
      if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);

      aplicar(await respuesta.json());
      mostrarConexion(true);
    } catch (error) {
      mostrarConexion(false);
    } finally {
      clearTimeout(limite);
      enCurso = false;
      programar();
    }
  }

  function programar() {
    clearTimeout(temporizador);
    temporizador = setTimeout(consultar, INTERVALO_MS);
  }

  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      clearTimeout(temporizador);
      consultar();
    }
  });

  programar();
})();

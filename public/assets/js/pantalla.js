(() => {
  'use strict';

  const contenedor = document.getElementById('pantalla-contenido');
  const avisoConexion = document.getElementById('estado-conexion');
  const botonSonido = document.getElementById('btn-sonido');
  if (!contenedor) return;

  const ENDPOINT = contenedor.dataset.endpoint || 'pantalla-estado.php';
  const INTERVALO_MS = Number(contenedor.dataset.intervalo) || 3000;
  const TIMEOUT_MS = 4000;
  const SVG_NS = 'http://www.w3.org/2000/svg';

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

  function iconSvg(pathD) {
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('xmlns', SVG_NS);
    svg.setAttribute('fill', 'none');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('stroke-width', '1.8');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('class', 'w-5 h-5 shrink-0');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS(SVG_NS, 'path');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    path.setAttribute('d', pathD);
    svg.appendChild(path);
    return svg;
  }

  function mostrarConexion(enLinea) {
    if (avisoConexion) avisoConexion.classList.toggle('hidden', enLinea);
  }

  const AudioCtx = window.AudioContext || window.webkitAudioContext;
  const CLASES_ON = ['bg-brand', 'text-white', 'border-brand'];
  const CLASES_OFF = ['bg-surface', 'text-ink', 'border-line', 'hover:border-brand'];
  const ICONO_ON = 'M19.114 5.636a9 9 0 0 1 0 12.728M16.463 8.288a5.25 5.25 0 0 1 0 7.424M6.75 8.25l4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z';
  const ICONO_OFF = 'M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z';

  function pintarBoton() {
    if (!botonSonido) return;
    botonSonido.replaceChildren(
      iconSvg(sonidoActivo ? ICONO_ON : ICONO_OFF),
      el('span', '', sonidoActivo ? 'Sonido activo' : 'Sonido apagado')
    );
    botonSonido.setAttribute('aria-pressed', String(sonidoActivo));
    botonSonido.setAttribute(
      'aria-label',
      sonidoActivo ? 'Silenciar aviso sonoro' : 'Activar aviso sonoro'
    );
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
        'text-sm font-medium text-muted mb-4 tabular-nums',
        `${total} ${total === 1 ? 'persona en espera en sala' : 'personas en espera en sala'}`
      )
    );

    if (!datos.actual) {
      const empty = el('section', 'bg-board text-white rounded-xl p-10 sm:p-14 text-center mb-8');
      empty.appendChild(el('p', 'text-xs font-semibold uppercase tracking-widest text-white/60', 'Tablero de llamados'));
      empty.appendChild(el('p', 'text-2xl sm:text-4xl font-extrabold mt-3', 'Sin llamados en este momento'));
      empty.appendChild(el('p', 'text-white/70 text-sm sm:text-base mt-2', 'En cuanto una ventanilla llame al siguiente folio aparecerá aquí.'));
      frag.appendChild(empty);
    } else {
      const grid = el('section', 'grid lg:grid-cols-3 gap-5 mb-8');

      const main = el('article', 'lg:col-span-2 bg-board text-white rounded-xl p-8 md:p-12 flex flex-col justify-between gap-8');
      const top = el('div');
      top.appendChild(el('span', 'inline-block rounded-md bg-brand px-3 py-1 text-xs font-bold text-white mb-5', datos.actual.servicio_nombre));
      top.appendChild(el('p', 'text-sm font-semibold uppercase tracking-wider text-white/65', 'Turno actual'));
      top.appendChild(el('p', 'text-6xl sm:text-8xl md:text-9xl font-extrabold tracking-tight leading-none mt-2 tabular-nums', datos.actual.folio));
      main.appendChild(top);

      const bottom = el('div', 'pt-6 border-t border-white/15 flex flex-wrap items-baseline justify-between gap-3');
      bottom.appendChild(el('p', 'text-sm font-semibold uppercase tracking-wider text-white/65', 'Pasa a'));
      bottom.appendChild(
        el('p', 'text-3xl sm:text-5xl font-extrabold leading-tight tabular-nums text-emerald-300', `Ventanilla ${datos.actual.ventanilla ?? 'S/N'}`)
      );
      main.appendChild(bottom);
      grid.appendChild(main);

      const aside = el('aside', 'bg-surface rounded-xl border border-line p-6');
      aside.appendChild(el('h2', 'text-base font-bold text-ink mb-4', 'Otros en ventanilla'));
      if (!Array.isArray(datos.otros) || datos.otros.length === 0) {
        aside.appendChild(el('p', 'text-muted text-sm', 'No hay otros turnos llamados en este momento.'));
      } else {
        const ul = el('ul', 'divide-y divide-line');
        datos.otros.forEach((turno) => {
          const li = el('li', 'py-3 flex items-center justify-between gap-3');
          const info = el('div', 'min-w-0');
          info.appendChild(el('p', 'text-2xl font-extrabold text-ink tabular-nums', turno.folio));
          info.appendChild(el('p', 'text-muted text-xs truncate', `${turno.servicio_nombre} · ${turno.llamado_hora || ''}`));
          li.appendChild(info);
          li.appendChild(
            el('span', 'rounded-md bg-brand-soft text-brand font-bold text-xs px-3 py-1.5 whitespace-nowrap tabular-nums', `Vent. ${turno.ventanilla ?? 'S/N'}`)
          );
          ul.appendChild(li);
        });
        aside.appendChild(ul);
      }
      grid.appendChild(aside);
      frag.appendChild(grid);
    }

    const secEspera = el('section');
    secEspera.appendChild(el('h2', 'text-lg font-bold text-ink mb-4', 'Espera por servicio'));
    if (!Array.isArray(datos.espera) || datos.espera.length === 0) {
      const box = el('div', 'bg-surface rounded-xl border border-line p-8 text-center');
      box.appendChild(el('p', 'text-muted font-medium', 'No hay servicios activos en este momento.'));
      secEspera.appendChild(box);
    } else {
      const grid = el('div', 'grid sm:grid-cols-2 lg:grid-cols-4 gap-4');
      datos.espera.forEach((servicio) => {
        const pendientes = Number(servicio.pendientes) || 0;
        const card = el('article', 'bg-surface rounded-xl border border-line p-5');
        const badgeRow = el('div', 'flex items-center justify-between gap-2 mb-3');
        badgeRow.appendChild(el('span', 'inline-block rounded-md bg-brand-soft text-brand font-bold text-xs px-2.5 py-1', servicio.prefijo));
        card.appendChild(badgeRow);
        card.appendChild(el('h3', 'text-sm font-bold text-ink leading-snug', servicio.nombre));
        card.appendChild(
          el('p', `mt-3 text-4xl font-extrabold tabular-nums ${pendientes === 0 ? 'text-muted/50' : 'text-ink'}`, String(pendientes))
        );
        card.appendChild(el('p', 'text-muted text-xs font-medium mt-0.5', 'en espera'));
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

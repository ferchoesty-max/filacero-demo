<?php
$valores = $valores ?? [];
$errores = $errores ?? [];
$botonTexto = $botonTexto ?? 'Guardar servicio';
$disabled = !empty($soloLectura);

$inputBase = 'w-full min-h-11 rounded-lg border bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted/70 transition';
$inputNormal = $inputBase . ' border-line focus:border-brand';
$inputError = $inputBase . ' border-rose-500 focus:border-rose-600';
?>
<form method="post" action="<?= e($formAction) ?>" class="bg-surface rounded-xl border border-line p-6 space-y-5" novalidate>
  <?php if (!empty($formTitulo)): ?>
    <h2 class="text-base font-bold text-ink"><?= e($formTitulo) ?></h2>
  <?php endif; ?>
  <?= csrf_field() ?>
  <?php if (!empty($servicioId)): ?>
    <input type="hidden" name="id" value="<?= e($servicioId) ?>">
  <?php endif; ?>

  <div>
    <label class="block font-semibold text-sm text-ink mb-1.5" for="prefijo">Prefijo</label>
    <input id="prefijo" name="prefijo" maxlength="4"
           class="<?= isset($errores['prefijo']) ? $inputError : $inputNormal ?> uppercase"
           value="<?= e($valores['prefijo'] ?? '') ?>"
           <?= isset($errores['prefijo']) ? 'aria-invalid="true" aria-describedby="error-prefijo"' : '' ?>
           <?= $disabled ? 'disabled' : '' ?>
           required>
    <?php if (isset($errores['prefijo'])): ?>
      <p id="error-prefijo" class="text-xs text-rose-800 font-semibold mt-1.5"><?= e($errores['prefijo']) ?></p>
    <?php else: ?>
      <p class="text-xs text-muted mt-1.5">De 2 a 4 letras. Inicio del folio, por ejemplo ASE-001.</p>
    <?php endif; ?>
  </div>

  <div>
    <label class="block font-semibold text-sm text-ink mb-1.5" for="nombre">Nombre</label>
    <input id="nombre" name="nombre" maxlength="60"
           class="<?= isset($errores['nombre']) ? $inputError : $inputNormal ?>"
           value="<?= e($valores['nombre'] ?? '') ?>"
           <?= isset($errores['nombre']) ? 'aria-invalid="true" aria-describedby="error-nombre"' : '' ?>
           <?= $disabled ? 'disabled' : '' ?>
           required>
    <?php if (isset($errores['nombre'])): ?>
      <p id="error-nombre" class="text-xs text-rose-800 font-semibold mt-1.5"><?= e($errores['nombre']) ?></p>
    <?php endif; ?>
  </div>

  <div>
    <label class="block font-semibold text-sm text-ink mb-1.5" for="descripcion">Descripción <span class="font-normal text-muted">(opcional)</span></label>
    <textarea id="descripcion" name="descripcion" maxlength="160" rows="3"
              class="<?= isset($errores['descripcion']) ? $inputError : $inputNormal ?> resize-none"
              <?= isset($errores['descripcion']) ? 'aria-invalid="true" aria-describedby="error-descripcion"' : '' ?>
              <?= $disabled ? 'disabled' : '' ?>><?= e($valores['descripcion'] ?? '') ?></textarea>
    <?php if (isset($errores['descripcion'])): ?>
      <p id="error-descripcion" class="text-xs text-rose-800 font-semibold mt-1.5"><?= e($errores['descripcion']) ?></p>
    <?php endif; ?>
  </div>

  <div class="flex flex-wrap gap-2.5">
    <button
      type="submit"
      <?= $disabled ? 'disabled' : '' ?>
      class="min-h-11 px-4 rounded-lg bg-brand hover:bg-brand-hover disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-semibold transition cursor-pointer">
      <?= e($botonTexto) ?>
    </button>
    <?php if (!empty($cancelarUrl)): ?>
      <a
        href="<?= e($cancelarUrl) ?>"
        class="inline-flex items-center justify-center min-h-11 px-4 rounded-lg border border-line bg-surface hover:bg-canvas text-ink text-sm font-medium transition">
        Cancelar
      </a>
    <?php endif; ?>
  </div>
</form>

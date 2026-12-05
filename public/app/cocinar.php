<?php

/**
 * Modo cocina: la receta paso a paso, con letra grande, temporizadores y lo que ya hiciste guardado en tu cuenta.
 *   POST accion=iniciar   receta, porciones   → empieza (o sigue) y abre cocinar.php?sesion=N
 *   POST accion=iniciar   receta_ia           → lo mismo con una receta de la IA (con sus porciones)
 *   GET  sesion=N                             → la receta que estás cocinando
 *   POST accion=paso      sesion, paso, hecho, confirmado → marca o desmarca un paso (cocina-modo.js lo hace sin
 *                                               recargar). Si al marcarlo falta un paso anterior, pregunta antes:
 *                                               confirmado=solo (marca este) o todos (también los anteriores)
 *   GET  sesion=N&saltea=P                    → sin JavaScript, la pregunta de arriba en el paso P
 *   POST accion=terminar  sesion, descontar[] → termina y descuenta de la despensa lo que quedó tildado
 *   POST accion=abandonar sesion              → deja de cocinar sin descontar nada
 * El progreso vive en la base (sesion_cocina y paso_completado, o paso_ia_completado si la receta es de la IA):
 * sobrevive a recargar la página.
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cooki\Db;
use Cooki\Dominio\Pasos;
use Cooki\Dominio\Porciones;
use Cooki\Repositorios\CocinaRepositorio;
use Cooki\Repositorios\DespensaRepositorio;
use Cooki\Repositorios\IaRepositorio;
use Cooki\Repositorios\RecetaRepositorio;
use Cooki\Sesion;

Sesion::requiereLogin();

$db = Db::conexion();
$cocina = new CocinaRepositorio($db);
$idUsuario = Sesion::idUsuario();

/**
 * La receta de una sesión, del recetario o de la IA, con la misma forma (RecetaRepositorio::obtener()):
 * en las de la IA, cada paso tiene como id su número (1 = el primero) y el temporizador sale de sus minutos.
 * @param array<string, mixed> $sesion
 * @return array<string, mixed>|null
 */
$recetaDeLaSesion = function (array $sesion) use ($db, $idUsuario): ?array {
    if ($sesion['receta_ia_id'] === null) {
        return (new RecetaRepositorio($db))->obtener((int) $sesion['receta_id'], $idUsuario);
    }
    $recetaIa = (new IaRepositorio($db))->receta($idUsuario, (int) $sesion['receta_ia_id']);
    if ($recetaIa === null) {
        return null;
    }
    $contenido = $recetaIa['contenido'];
    $pasos = [];
    foreach ($contenido['pasos'] as $n => $paso) {
        $pasos[] = [
            'id' => $n + 1,
            'instruccion' => $paso['texto'],
            'segundos_timer' => $paso['minutos'] === null ? null : (int) $paso['minutos'] * 60,
        ];
    }
    return [
        'id' => (int) $recetaIa['id'],
        'titulo' => $recetaIa['titulo'],
        'porciones_base' => (int) $contenido['porciones'],
        'ingredientes' => array_map(fn (array $ing) => [
            'nombre' => $ing['nombre'],
            'cantidad' => $ing['cantidad'],
            'unidad' => $ing['unidad'] === '' ? null : $ing['unidad'],
            'es_opcional' => false,
        ], $contenido['ingredientes']),
        'pasos' => $pasos,
        'es_ia' => true,
    ];
};
/** Adónde se vuelve: la receta del recetario o la de la IA. */
$paginaReceta = fn (array $sesion): string => $sesion['receta_ia_id'] === null
    ? 'app/receta.php?id=' . $sesion['receta_id']
    : 'app/receta-ia.php?id=' . $sesion['receta_ia_id'];

if (esPost()) {
    Sesion::verificarCsrf();
    $accion = campo('accion');
    $sesionId = (int) ($_POST['sesion'] ?? 0);

    if ($accion === 'iniciar' && (int) ($_POST['receta_ia'] ?? 0) > 0) {
        // Una receta de la IA de esta persona, con las porciones con las que se armó
        $recetaIa = (new IaRepositorio($db))->receta($idUsuario, (int) $_POST['receta_ia']);
        if ($recetaIa === null) {
            redirigir('error.php?motivo=no-encontrado');
        }
        $porciones = max(1, (int) $recetaIa['contenido']['porciones']);
        redirigir('app/cocinar.php?sesion=' . $cocina->iniciarIa($idUsuario, (int) $recetaIa['id'], $porciones));
    }

    if ($accion === 'iniciar') {
        $recetaId = (int) ($_POST['receta'] ?? 0);
        $receta = (new RecetaRepositorio($db))->obtener($recetaId);
        if ($receta === null) {
            redirigir('error.php?motivo=no-encontrado');
        }
        $porciones = max(Porciones::MINIMO, min(Porciones::MAXIMO, (int) ($_POST['porciones'] ?? $receta['porciones_base'])));
        redirigir('app/cocinar.php?sesion=' . $cocina->iniciar($idUsuario, $recetaId, $porciones));
    }

    if ($accion === 'paso') {
        $pasoId = (int) ($_POST['paso'] ?? 0);
        $hecho = ($_POST['hecho'] ?? '') === '1';
        // Si falta un paso anterior, primero se pregunta: '' = todavía no se preguntó (sin JavaScript),
        // 'solo' = marcar solo este, 'todos' = marcar también los anteriores que faltaban
        $confirmado = (string) ($_POST['confirmado'] ?? '');
        $ok = true;
        $sesionPaso = $cocina->obtener($idUsuario, $sesionId);
        if ($hecho && $confirmado !== 'solo' && $sesionPaso !== null) {
            $recetaPaso = $recetaDeLaSesion($sesionPaso);
            $orden = array_map(fn ($p) => (int) $p['id'], $recetaPaso['pasos'] ?? []);
            $faltan = Pasos::faltanAntes($orden, $sesionPaso['hechos'], $pasoId);
            if ($faltan !== [] && $confirmado !== 'todos') {
                redirigir('app/cocinar.php?sesion=' . $sesionId . '&saltea=' . $pasoId . '#paso-' . $pasoId);
            }
            foreach ($faltan as $anterior) {
                $ok = $cocina->marcarPaso($idUsuario, $sesionId, $anterior, true) && $ok;
            }
        }
        $ok = $cocina->marcarPaso($idUsuario, $sesionId, $pasoId, $hecho) && $ok;
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
            http_response_code($ok ? 204 : 400);
            exit;
        }
        redirigir('app/cocinar.php?sesion=' . $sesionId . '#paso-' . (int) ($_POST['paso'] ?? 0));
    }

    if ($accion === 'terminar') {
        $descontar = array_map('intval', (array) ($_POST['descontar'] ?? []));
        $descontados = $cocina->terminar($idUsuario, $sesionId, $descontar);
        if ($descontados === null) {
            Sesion::avisar('info', 'Esa receta ya estaba terminada: no se descontó nada de nuevo.');
        } elseif ($descontados === []) {
            Sesion::avisar('exito', '¡Buen provecho! No se descontó nada de tu despensa.');
        } else {
            Sesion::avisar('exito', '¡Buen provecho! Actualizamos tu despensa: '
                . mb_strtolower(implode(', ', $descontados)) . '.');
        }
        redirigir('app/index.php');
    }

    if ($accion === 'abandonar') {
        $sesion = $cocina->obtener($idUsuario, $sesionId);
        $cocina->abandonar($idUsuario, $sesionId);
        redirigir($sesion ? $paginaReceta($sesion) : 'app/index.php');
    }
    redirigir('app/index.php');
}

$sesion = $cocina->obtener($idUsuario, (int) ($_GET['sesion'] ?? 0));
if ($sesion === null) {
    redirigir('error.php?motivo=no-encontrado');
}
if ($sesion['estado'] !== 'en_curso') {
    // Ya terminada o abandonada: se vuelve a la receta, desde donde se puede empezar otra vez
    redirigir($paginaReceta($sesion));
}
$receta = $recetaDeLaSesion($sesion);
if ($receta === null) {
    redirigir('error.php?motivo=no-encontrado');
}

$porciones = (int) $sesion['porciones'];
$factor = Porciones::factor((int) $receta['porciones_base'], $porciones);
$porSlug = [];
foreach ($receta['ingredientes'] as $ing) {
    $porSlug[Porciones::slug($ing['nombre'])] = [
        'nombre' => $ing['nombre'],
        'cantidad' => $ing['cantidad'] === null ? null : (float) $ing['cantidad'],
        'unidad' => $ing['unidad'],
    ];
}
$pasos = $receta['pasos'];
$hechos = array_fill_keys($sesion['hechos'], true);
$actual = null;
foreach ($pasos as $paso) {
    if (!isset($hechos[(int) $paso['id']])) {
        $actual = (int) $paso['id'];
        break;
    }
}
$cuantosHechos = count(array_filter($pasos, fn ($p) => isset($hechos[(int) $p['id']])));
// Sin JavaScript, después de tocar "Listo" en un paso con otro anterior sin hacer: la pregunta va en ese paso
$saltea = (int) ($_GET['saltea'] ?? 0);
$faltanAntes = isset($hechos[$saltea]) ? []
    : Pasos::faltanAntes(array_map(fn ($p) => (int) $p['id'], $pasos), $sesion['hechos'], $saltea);
$numeroDe = array_flip(array_map(fn ($p) => (int) $p['id'], $pasos));   // id → posición (0 = el primero)
$listaNumeros = function (array $ids) use ($numeroDe): string {
    $numeros = array_map(fn ($id) => (string) ($numeroDe[$id] + 1), $ids);
    $ultimo = array_pop($numeros);
    return $numeros === [] ? (string) $ultimo : implode(', ', $numeros) . ' y ' . $ultimo;
};
$paraDescontar = $cocina->paraDescontar($idUsuario, (int) $sesion['id']);
$nivelTexto = fn (array $estado): string => $estado['cantidad'] !== null
    ? DespensaRepositorio::textoCantidad($estado['cantidad'], $estado['unidad'])
    : DespensaRepositorio::NIVELES[(int) $estado['nivel']];
$minutos = fn (int $segundos): string => sprintf('%d:%02d', intdiv($segundos, 60), $segundos % 60);

$titulo = 'Cocinando: ' . $receta['titulo'];
require parcial('encabezado');
?>
<?php $enlaceReceta = isset($receta['es_ia']) ? $paginaReceta($sesion) : 'app/receta.php?id=' . $receta['id'] . '&porciones=' . $porciones; ?>
<?= enlaceVolver($enlaceReceta, 'Volver a la receta', [[$enlaceReceta, 'La receta']]) ?>
<div class="cocinar" data-sesion="<?= e($sesion['id']) ?>" data-csrf="<?= e($_SESSION['csrf']) ?>"
     data-accion="<?= e(url('app/cocinar.php')) ?>">
  <header class="cocinar__cabeza">
    <h1><?= e($receta['titulo']) ?></h1>
    <?php if (isset($receta['es_ia'])) : ?>
      <p class="sello-ia"><img src="<?= e(url('img/ia.svg')) ?>" alt="" width="36" height="36">
        <span>Sugerida por IA · <strong>revisala antes de cocinar</strong></span></p>
    <?php endif; ?>
    <p class="cocinar__datos">
      <span class="etiqueta"><?= $porciones ?> porci<?= $porciones === 1 ? 'ón' : 'ones' ?></span>
      <span class="cocinar__cuenta" aria-live="polite"><strong data-hechos><?= $cuantosHechos ?></strong> de <?= count($pasos) ?> pasos</span>
    </p>
    <div class="cocinar__barra" aria-hidden="true"><span style="width: <?= count($pasos) ? round(100 * $cuantosHechos / count($pasos)) : 0 ?>%"></span></div>
  </header>

  <details class="cocinar__ingredientes">
    <summary>Ingredientes para <?= $porciones ?> porci<?= $porciones === 1 ? 'ón' : 'ones' ?></summary>
    <ul>
      <?php foreach ($receta['ingredientes'] as $ing) : ?>
        <li><img class="icono-chico" src="<?= e(iconoIngrediente($ing['nombre'])) ?>" alt="" width="30" height="30">
          <strong><?= e($ing['nombre']) ?></strong>
          <?= e(Porciones::texto($ing['cantidad'] === null ? null : (float) $ing['cantidad'], $ing['unidad'], $factor)) ?>
          <?php if ($ing['es_opcional']) : ?><span class="texto-suave">(opcional)</span><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </details>

  <ol class="cocinar__pasos">
    <?php foreach ($pasos as $i => $paso) : ?>
      <?php
      $id = (int) $paso['id'];
      $hecho = isset($hechos[$id]);
      $segundos = (int) ($paso['segundos_timer'] ?? 0);
      ?>
      <li class="tarjeta paso-cocina<?= $hecho ? ' paso-cocina--hecho' : '' ?><?= $id === $actual ? ' paso-cocina--actual' : '' ?>"
          id="paso-<?= $id ?>" data-paso="<?= $id ?>">
        <p class="paso-cocina__numero">Paso <?= $i + 1 ?></p>
        <p class="paso-cocina__texto"><?= e(Porciones::pasoConCantidades($paso['instruccion'], $porSlug, $factor)) ?></p>
        <div class="paso-cocina__acciones">
          <?php if ($segundos > 0) : ?>
            <?php /* Temporizador: lo maneja cocina-modo.js; sin JavaScript queda el tiempo como dato */ ?>
            <div class="temporizador" data-segundos="<?= $segundos ?>" data-clave="<?= e($sesion['id'] . '-' . $id) ?>">
              <span class="temporizador__reloj" role="timer" aria-live="off"><?= $minutos($segundos) ?></span>
              <button class="boton boton--secundario boton--chico temporizador__boton" type="button" hidden>▶ Empezar</button>
              <button class="boton boton--secundario boton--chico temporizador__cancelar" type="button" hidden>Cancelar</button>
            </div>
          <?php endif; ?>
          <form method="post" class="paso-cocina__form">
            <?= Sesion::campoCsrf() ?>
            <input type="hidden" name="accion" value="paso">
            <input type="hidden" name="sesion" value="<?= e($sesion['id']) ?>">
            <input type="hidden" name="paso" value="<?= $id ?>">
            <input type="hidden" name="hecho" value="<?= $hecho ? '0' : '1' ?>">
            <input type="hidden" name="confirmado" value="">
            <button class="boton paso-cocina__listo" type="submit" aria-pressed="<?= $hecho ? 'true' : 'false' ?>">
              <span class="paso-cocina__tilde" aria-hidden="true">✓</span>
              <span class="paso-cocina__etiqueta"><?= $hecho ? 'Hecho' : 'Listo' ?></span>
            </button>
          </form>
        </div>
        <?php if ($id === $saltea && $faltanAntes !== []) : ?>
          <?php /* Sin JavaScript: "Listo" en un paso con otros anteriores sin hacer (con JavaScript es una nota) */ ?>
          <div class="saltea" role="alert">
            <p><strong><?= count($faltanAntes) === 1 ? 'Te falta el paso ' : 'Te faltan los pasos ' ?><?= e($listaNumeros($faltanAntes)) ?>.</strong>
              ¿Marcás el paso <?= $i + 1 ?> igual?</p>
            <div class="saltea__botones">
              <?php foreach (['todos' => 'Marcar también los anteriores', 'solo' => 'Marcar solo el paso ' . ($i + 1)] as $valor => $texto) : ?>
                <form method="post">
                  <?= Sesion::campoCsrf() ?>
                  <input type="hidden" name="accion" value="paso">
                  <input type="hidden" name="sesion" value="<?= e($sesion['id']) ?>">
                  <input type="hidden" name="paso" value="<?= $id ?>">
                  <input type="hidden" name="hecho" value="1">
                  <input type="hidden" name="confirmado" value="<?= e($valor) ?>">
                  <button class="boton<?= $valor === 'solo' ? ' boton--secundario' : '' ?>" type="submit"><?= e($texto) ?></button>
                </form>
              <?php endforeach; ?>
              <a class="boton boton--secundario" href="<?= e(url('app/cocinar.php?sesion=' . $sesion['id'])) ?>#paso-<?= $id ?>">Cancelar</a>
            </div>
          </div>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>

  <p class="cocinar__aviso-tiempo solo-lectores" aria-live="assertive"></p>

  <section class="tarjeta cocinar__fin" id="terminar">
    <h2>¿Terminaste?</h2>
    <form method="post">
      <?= Sesion::campoCsrf() ?>
      <input type="hidden" name="accion" value="terminar">
      <input type="hidden" name="sesion" value="<?= e($sesion['id']) ?>">
      <?php if ($paraDescontar === []) : ?>
        <p>No hay nada para descontar de tu despensa: no tenías cargados estos ingredientes (o son básicos).</p>
      <?php else : ?>
        <p>Vamos a actualizar tu despensa así. Destildá lo que no usaste.</p>
        <ul class="descontar">
          <?php foreach ($paraDescontar as $fila) : ?>
            <li>
              <label>
                <input type="checkbox" name="descontar[]" value="<?= e($fila['ingrediente_id']) ?>" checked>
                <img class="icono-chico" src="<?= e(iconoIngrediente($fila['nombre'])) ?>" alt="" width="28" height="28">
                <strong><?= e($fila['nombre']) ?>:</strong>
                <?= e($nivelTexto($fila['item'])) ?> → <?= e($nivelTexto($fila['despues'])) ?>
              </label>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <p class="acciones">
        <button class="boton" type="submit">Terminé<?= $paraDescontar === [] ? '' : ': actualizar mi despensa' ?></button>
      </p>
    </form>
    <form method="post" class="cocinar__abandonar">
      <?= Sesion::campoCsrf() ?>
      <input type="hidden" name="accion" value="abandonar">
      <input type="hidden" name="sesion" value="<?= e($sesion['id']) ?>">
      <button class="boton boton--secundario boton--chico" type="submit">Dejar de cocinar sin descontar</button>
    </form>
  </section>
</div>
<script src="<?= e(recurso('js/cocina-modo.js')) ?>" defer></script>
<?php require parcial('pie'); ?>

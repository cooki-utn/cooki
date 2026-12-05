<?php

/**
 * Catálogo de recetas con buscador (contenido principal para el usuario general).
 * Busca por título, descripción o ingrediente, y filtra por dificultad, etiqueta
 * y "solo lo que puedo hacer con mi despensa". Por defecto se ordena "por lo que tengo" (primero las que tenés
 * todo, después "Te falta 1", "pocas" y "muchas", con un título por grupo; adentro, por puntaje), y si no
 * alfabéticamente o por tiempo.
 *   POST accion=sugerir_tipo tipo=<texto>  → "¿Falta algún tipo?": queda como consulta de Contacto con el asunto
 *                                            "Sugerencia de tipo" (el administrador la ve y la responde en Consultas)
 */

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use Cooki\Db;
use Cooki\Dominio\Paginacion;
use Cooki\Dominio\Puntaje;
use Cooki\Dominio\RecetaIa;
use Cooki\Dominio\Tipos;
use Cooki\Ia\Ia;
use Cooki\Repositorios\ContactoRepositorio;
use Cooki\Repositorios\IaRepositorio;
use Cooki\Repositorios\PreferenciasRepositorio;
use Cooki\Repositorios\RecetaRepositorio;
use Cooki\Sesion;

Sesion::requiereLogin();

$db = Db::conexion();
$repo = new RecetaRepositorio($db);

// "¿Falta algún tipo?" (al final de la página)
$errorTipo = '';
$tipoSugerido = '';
if (esPost() && campo('accion') === 'sugerir_tipo') {
    Sesion::verificarCsrf();
    $tipoSugerido = trim((string) preg_replace('/\s+/u', ' ', campo('tipo')));
    $contacto = new ContactoRepositorio($db);
    $usuario = Sesion::usuario() ?? [];
    if (mb_strlen($tipoSugerido) < 3 || mb_strlen($tipoSugerido) > 60) {
        $errorTipo = 'Escribí el tipo que falta (de 3 a 60 letras).';
    } elseif ($contacto->contarDeHoy(Sesion::idUsuario(), ContactoRepositorio::ASUNTO_TIPO) >= ContactoRepositorio::TIPOS_POR_DIA) {
        $errorTipo = 'Ya mandaste ' . ContactoRepositorio::TIPOS_POR_DIA . ' sugerencias hoy. ¡Gracias! Probá mañana.';
    } else {
        $contacto->crear([
            'nombre' => (string) ($usuario['nombre'] ?? ''),
            'email' => (string) ($usuario['email'] ?? ''),
            'asunto' => ContactoRepositorio::ASUNTO_TIPO,
            'mensaje' => 'Me gustaría que haya recetas del tipo: ' . $tipoSugerido,
        ], Sesion::idUsuario());
        redirigir('app/recetas.php?sugerido=1#falta-tipo');
    }
}
// La dieta de la bienvenida: el filtro viene puesto y se puede sacar. "dieta_enviada" dice que el formulario
// ya se mandó (si no, cualquier enlace con ?orden=… la apagaría sin querer).
$misDietas = (new PreferenciasRepositorio($db))->perfil(Sesion::idUsuario())['dietas'];
$filtros = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'dificultad' => (int) ($_GET['dificultad'] ?? 0),
    'etiqueta' => (int) ($_GET['etiqueta'] ?? 0),
    'puedo' => isset($_GET['puedo']),
    'favoritas' => isset($_GET['favoritas']),
    'dieta' => $misDietas !== [] && (isset($_GET['dieta']) || !isset($_GET['dieta_enviada'])),
];
$recetas = $repo->buscar($filtros, Sesion::idUsuario());
$ordenes = ['recomendadas' => 'Por lo que tengo', 'az' => 'A a la Z', 'rapidas' => 'Más rápidas primero'];
// Por defecto, "Por lo que tengo": primero las que tenés todo y después a medida que falta más (como en Mi cocina)
$orden = isset($ordenes[$_GET['orden'] ?? '']) ? $_GET['orden'] : 'recomendadas';
if ($orden === 'recomendadas') {
    // En cada grupo (Puntaje::CUANTO_FALTA), primero las de más puntaje (lo que vence, tus gustos...)
    $puntajes = [];
    foreach ($repo->recomendadas(Sesion::idUsuario(), 1000) as $fila) {
        $puntajes[(int) $fila['id']] = $fila;
    }
    $recetas = array_map(
        fn ($r) => ($puntajes[(int) $r['id']] ?? []) + $r + ['faltan' => (int) $r['total'] - (int) $r['tengo']],
        $recetas
    );
    usort($recetas, fn ($a, $b) => Puntaje::compararPorLoQueTengo(
        ['faltan' => $a['faltan'], 'puntaje' => $a['puntaje'] ?? null, 'titulo' => $a['titulo']],
        ['faltan' => $b['faltan'], 'puntaje' => $b['puntaje'] ?? null, 'titulo' => $b['titulo']]
    ));
} elseif ($orden === 'rapidas') {
    usort($recetas, fn ($a, $b) => [(int) $a['minutos'], $a['titulo']] <=> [(int) $b['minutos'], $b['titulo']]);
}
// De a 12 recetas por página (recetas.php?pagina=2), conservando la búsqueda y los filtros
$paginacion = new Paginacion(count($recetas), 12, (int) ($_GET['pagina'] ?? 1));
$enlace = fn (int $pagina): string => enlacePagina('app/recetas.php', $pagina);
$etiquetas = $repo->etiquetas();
$hayFiltros = $filtros['q'] !== '' || $filtros['dificultad'] || $filtros['etiqueta'] || $filtros['puedo']
    || $filtros['favoritas'] || $orden !== 'recomendadas';

// La IA en Recetas: con lo que se buscó (si es un ingrediente del catálogo) y el tipo filtrado. Va arriba de los
// resultados si se buscó o filtró algo; si no, abajo. Sin IA_CLAVE no aparece.
$iaRestantes = null;
if (Ia::disponible()) {
    $ia = new Ia($db);
    $iaRestantes = $ia->restantesHoy(Sesion::idUsuario());
    $iaCon = $ia->ingredienteBuscado(Sesion::idUsuario(), $filtros['q']);
    $iaNoBusca = $iaCon === null ? $filtros['q'] : '';
    $tipoFiltrado = '';
    foreach ($etiquetas as $etiqueta) {
        if ((int) $etiqueta['id'] === $filtros['etiqueta']) {
            $tipoFiltrado = $etiqueta['nombre'];
        }
    }
    $iaEstilo = isset(RecetaIa::ESTILOS[$tipoFiltrado]) ? $tipoFiltrado : null;
    $iaTipo = match ($tipoFiltrado) {
        'dulce' => 'dulce',
        Tipos::RAPIDA => 'rapida',
        default => 'almuerzo_cena',
    };
    $consulta = (string) ($_SERVER['QUERY_STRING'] ?? '');
    $iaVolver = 'app/recetas.php' . ($consulta !== '' ? '?' . $consulta : '');
}
$iaArriba = $filtros['q'] !== '' || $filtros['etiqueta'] !== 0;
$cuantasIa = count((new IaRepositorio($db))->guardadas(Sesion::idUsuario()));

$titulo = 'Recetas';
require parcial('encabezado');
?>
<?php /* En la disposición panorámica, a la derecha del título queda una franja vacía: lleva dibujos sueltos */ ?>
<div class="titulo-con-sueltos titulo-con-sueltos--panoramica">
  <h1>Recetas</h1>
  <?php $sueltos = [[36, 6, 66, -8], [56, 30, 58, 10], [75, 0, 70, 6], [91, 12, 60, -12]]; ?>
  <?php require parcial('dibujos-sueltos'); ?>
</div>

<?php /* En la disposición panorámica, los filtros quedan en una columna a la izquierda */ ?>
<div class="catalogo">
<form class="tarjeta buscador" method="get" role="search">
  <div class="campo">
    <label for="q">Buscar receta o ingrediente</label>
    <input id="q" name="q" type="search" placeholder="Ej.: tarta, pollo, zapallo" value="<?= e($filtros['q']) ?>">
  </div>
  <?php
  /* Dificultad, tipo y orden: listas desplegables con dibujo (desplegable() en src/ayudas.php), todas iguales */
  $dibujo = fn (string $ruta): string => '<img src="' . e(url($ruta)) . '" alt="" width="30" height="30">';
  $opcionesDificultad = [0 => ['Todas', '<span class="semaforo-todas"><i></i><i></i><i></i></span>']];
  foreach (RecetaRepositorio::DIFICULTADES as $valor => $texto) {
      $opcionesDificultad[$valor] = [$texto, '<span class="dificultad dificultad--' . $valor . '"><span class="dificultad__luz"></span></span>'];
  }
  $opcionesTipo = [0 => ['Todos', $dibujo('img/tipos/todo.svg')]];
  foreach ($etiquetas as $etiqueta) {
      $clave = $etiqueta['nombre'];
      $opcionesTipo[(int) $etiqueta['id']] = [
          Tipos::nombre($clave) . ($clave === 'sin_tacc' ? ' (apta celíacos)' : ''),
          $dibujo(Tipos::dibujo($clave) ?? 'img/tipos/todo.svg'),
      ];
  }
  $dibujosOrden = ['az' => 'img/menu/recetas.svg', 'recomendadas' => 'img/menu/horno.svg', 'rapidas' => 'img/tipos/rapida.svg'];
  $opcionesOrden = [];
  foreach ($ordenes as $valor => $texto) {
      $opcionesOrden[$valor] = [$texto, $dibujo($dibujosOrden[$valor])];
  }
  ?>
  <div class="campo"><?= desplegable('dificultad', 'Dificultad', $opcionesDificultad, $filtros['dificultad']) ?></div>
  <div class="campo"><?= desplegable('etiqueta', 'Tipo', $opcionesTipo, $filtros['etiqueta']) ?></div>
  <div class="campo"><?= desplegable('orden', 'Ordenar', $opcionesOrden, $orden) ?></div>
  <div class="campo casillas">
    <label><input type="checkbox" name="puedo" value="1"<?= $filtros['puedo'] ? ' checked' : '' ?>> Solo las que puedo hacer ya</label>
    <label><input type="checkbox" name="favoritas" value="1"<?= $filtros['favoritas'] ? ' checked' : '' ?>> Solo mis favoritas ♥</label>
    <?php if ($misDietas !== []) : ?>
      <input type="hidden" name="dieta_enviada" value="1">
      <label><input type="checkbox" name="dieta" value="1"<?= $filtros['dieta'] ? ' checked' : '' ?>>
        Solo de mi dieta (<?= e(implode(', ', array_map([Tipos::class, 'nombre'], Tipos::ordenar($misDietas)))) ?>)</label>
    <?php endif; ?>
  </div>
  <button class="boton" type="submit">Buscar</button>
  <?php if ($hayFiltros) : ?>
    <a class="boton boton--secundario" href="<?= e(url('app/recetas.php')) ?>">Limpiar</a>
  <?php endif; ?>
  <?php /* Lo que sobra de la línea del botón (la hoja ocupa todo el ancho) se llena con dibujos sueltos */ ?>
  <div class="buscador__relleno">
    <?php $sueltos = [[14, -10, 50, -10], [50, 18, 38, 12], [80, -22, 58, 6]]; ?>
    <?php require parcial('dibujos-sueltos'); ?>
  </div>
</form>

<div class="catalogo__resultados">
<div class="catalogo__arriba">
  <p class="texto-suave" role="status"><?= count($recetas) ?> receta<?= count($recetas) === 1 ? '' : 's' ?><?= $hayFiltros ? ' encontrada' . (count($recetas) === 1 ? '' : 's') : '' ?></p>
  <?php /* Las recetas de la IA que guardaste, además de en Mi cocina */ ?>
  <a class="boton boton--secundario boton--chico catalogo__mis-ia" href="<?= e(url('app/mis-recetas-ia.php')) ?>">
    <img src="<?= e(url('img/ia.svg')) ?>" alt="" width="26" height="26">
    Ver mis recetas de IA<?= $cuantasIa > 0 ? ' (' . $cuantasIa . ')' : '' ?>
  </a>
</div>

<?php if ($iaRestantes !== null && $iaArriba) : ?>
  <?php require parcial('nota-ia'); ?>
<?php endif; ?>

<?php if ($recetas === []) : ?>
  <p class="vacio">No encontramos recetas con esos filtros. Probá con otra palabra o sacá algún filtro.</p>
<?php else : ?>
  <?php
  /* Ordenadas por lo que tenés, van en grupos con título (como en Mi cocina); si no, una sola grilla */
  $porGrupo = [];
  foreach ($paginacion->cortar($recetas) as $receta) {
      $grupo = $orden === 'recomendadas' ? Puntaje::cuantoFalta((int) $receta['total'] - (int) $receta['tengo']) : '';
      $porGrupo[$grupo][] = $receta;
  }
  ?>
  <?php foreach ($porGrupo as $grupo => $delGrupo) : ?>
    <?php if ($grupo !== '') : ?>
      <h2 class="grupo-recetas__titulo grupo-recetas__titulo--<?= e($grupo) ?>"><?= e(Puntaje::CUANTO_FALTA[$grupo]) ?></h2>
    <?php endif; ?>
    <div class="grilla">
      <?php foreach ($delGrupo as $receta) : ?>
        <?php require parcial('tarjeta-receta'); ?>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <?php require parcial('paginacion'); ?>
<?php endif; ?>

<?php if ($iaRestantes !== null && !$iaArriba) : ?>
  <?php require parcial('nota-ia'); ?>
<?php endif; ?>

<?php /* ¿Falta algún tipo? Le llega al administrador como una consulta (ver arriba). La nota va centrada y a los
         costados, dibujos sueltos (en pantallas angostas no se muestran) */ ?>
<div class="falta-tipo-zona">
<?php $sueltos = [[2, 6, 66, -10], [13, 46, 54, 12], [4, 72, 46, 8], [84, 4, 62, 9], [93, 42, 50, -12], [82, 68, 46, -6]]; ?>
<?php require parcial('dibujos-sueltos'); ?>
<form class="postit falta-tipo" id="falta-tipo" method="post" action="<?= e(url('app/recetas.php')) ?>#falta-tipo">
  <span class="postit__chinche" aria-hidden="true"></span>
  <?= Sesion::campoCsrf() ?>
  <input type="hidden" name="accion" value="sugerir_tipo">
  <h2>¿Falta algún tipo?</h2>
  <p>Contanos cuál y se lo pasamos al administrador. La respuesta te llega en <a href="<?= e(url('contacto.php')) ?>">Contacto</a>.</p>
  <div class="falta-tipo__fila">
    <label class="solo-lectores" for="tipo-que-falta">Tipo que falta</label>
    <input id="tipo-que-falta" name="tipo" type="text" required minlength="3" maxlength="60" value="<?= e($tipoSugerido) ?>"
           placeholder="Ej.: sin azúcar, para chicos, picante…"<?= $errorTipo !== '' ? ' aria-invalid="true" aria-describedby="error-tipo"' : '' ?>>
    <button class="boton" type="submit">Mandar</button>
  </div>
  <?php if ($errorTipo !== '') : ?>
    <p class="error-campo" id="error-tipo" role="alert"><?= e($errorTipo) ?></p>
  <?php elseif (isset($_GET['sugerido'])) : ?>
    <p class="falta-tipo__ok" role="status">¡Gracias! Se lo pasamos al administrador.</p>
  <?php endif; ?>
</form>
</div>
</div>
</div>
<script src="<?= e(recurso('js/desplegable.js')) ?>" defer></script>
<?php if ($iaRestantes !== null) : ?>
  <script src="<?= e(recurso('js/ia.js')) ?>" defer></script>
<?php endif; ?>
<?php require parcial('pie'); ?>

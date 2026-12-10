<?php

declare(strict_types=1);

namespace Cooki\Tests\Integracion;

use Cooki\Db;
use Cooki\Repositorios\IaRepositorio;
use Cooki\Repositorios\UsuarioRepositorio;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Modo cocina (incremento 2 · P4): empezar, marcar pasos (quedan guardados), terminar y descontar
 * de la despensa una sola vez. Usa una cuenta nueva con una despensa armada para la tortilla de papas.
 */
final class CocinaTest extends TestCase
{
    private int $usuario = 0;
    private string $email = '';

    protected function setUp(): void
    {
        try {
            $db = Db::conexion();
        } catch (PDOException $e) {
            $this->markTestSkipped('Sin base de datos disponible: ' . $e->getMessage());
        }
        $email = 'cocina-' . uniqid() . '@cooki.test';
        $this->usuario = (new UsuarioRepositorio($db))->crear('Cocinera', $email, 'Usuario1234');
        // Papa 1 kg (se resta 600 g → 0,4 kg), huevos "mucho" sin cantidad (baja a "normal"), cebolla 1 u (se agota)
        $db->prepare(
            "INSERT INTO despensa_item (usuario_id, ingrediente_id, nivel, cantidad, unidad, ubicacion) VALUES
             (:u1, 1, 2, 1, 'kg', 'alacena'), (:u2, 15, 3, NULL, NULL, 'heladera'), (:u3, 2, 2, 1, 'u', 'alacena')"
        )->execute(['u1' => $this->usuario, 'u2' => $this->usuario, 'u3' => $this->usuario]);
        $this->email = $email;
    }

    protected function tearDown(): void
    {
        if ($this->usuario) {
            Db::conexion()->prepare('DELETE FROM usuario WHERE id = ?')->execute([$this->usuario]);
        }
    }

    private function despensa(): array
    {
        $consulta = Db::conexion()->prepare(
            'SELECT ingrediente_id, nivel, cantidad, unidad FROM despensa_item
             WHERE usuario_id = ? ORDER BY ingrediente_id'
        );
        $consulta->execute([$this->usuario]);
        return $consulta->fetchAll(\PDO::FETCH_UNIQUE);
    }

    public function testCocinarPasoAPasoYDescontarUnaSolaVez(): void
    {
        $web = new Navegador();
        $web->ingresar($this->email, 'Usuario1234');
        [, $html] = $web->get('app/receta.php?id=1');
        $this->assertStringContainsString('Cocinar paso a paso', $html);

        [$estado, , $destino] = $web->post('app/cocinar.php', ['accion' => 'iniciar', 'receta' => 1, 'porciones' => 4]);
        $this->assertSame(302, $estado);
        $this->assertMatchesRegularExpression('#app/cocinar\.php\?sesion=(\d+)$#', $destino);
        preg_match('#sesion=(\d+)#', $destino, $m);
        $sesion = (int) $m[1];

        [, $html] = $web->get('app/cocinar.php?sesion=' . $sesion);
        $this->assertStringContainsString('<strong data-hechos>0</strong> de 5 pasos', $html);
        $this->assertStringContainsString('data-segundos="900"', $html, 'El paso 2 tiene temporizador de 15 minutos');

        $web->post('app/cocinar.php', ['accion' => 'paso', 'sesion' => $sesion, 'paso' => 1, 'hecho' => '1']);
        // El progreso queda en la cuenta: otra visita (u otro dispositivo) lo ve igual
        [, $html] = $web->get('app/cocinar.php?sesion=' . $sesion);
        $this->assertStringContainsString('<strong data-hechos>1</strong> de 5 pasos', $html);
        [, $cocina] = $web->get('app/index.php');
        $this->assertStringContainsString('Estás cocinando <strong>Tortilla de papas</strong>', $cocina);

        // Antes de terminar muestra cómo queda la despensa (la sal y el aceite son básicos: no se descuentan)
        [, $html] = $web->get('app/cocinar.php?sesion=' . $sesion);
        $this->assertStringContainsString('Papa:</strong>', $html);
        $this->assertStringNotContainsString('Sal:</strong>', $html);

        $web->post('app/cocinar.php', ['accion' => 'terminar', 'sesion' => $sesion, 'descontar' => [1, 15, 2]]);
        $despensa = $this->despensa();
        $this->assertSame('0.40', $despensa[1]['cantidad']);
        $this->assertSame(2, (int) $despensa[15]['nivel']);
        $this->assertSame(0, (int) $despensa[2]['nivel'], 'La cebolla se usó entera: queda agotada');

        // Reenviar el formulario no descuenta otra vez
        $web->post('app/cocinar.php', ['accion' => 'terminar', 'sesion' => $sesion, 'descontar' => [1, 15, 2]]);
        $this->assertSame($despensa, $this->despensa());
    }

    public function testNoSePuedeMarcarLaSesionDeOtro(): void
    {
        $web = new Navegador();
        $web->ingresar($this->email, 'Usuario1234');
        [, , $destino] = $web->post('app/cocinar.php', ['accion' => 'iniciar', 'receta' => 1, 'porciones' => 2]);
        preg_match('#sesion=(\d+)#', $destino, $m);

        $otra = new Navegador();
        $otra->ingresar('juan@cooki.test', 'Usuario1234');
        [$estado, , $aDonde] = $otra->get('app/cocinar.php?sesion=' . $m[1]);
        $this->assertStringContainsString('error.php?motivo=no-encontrado', $aDonde);
        $otra->post('app/cocinar.php', ['accion' => 'paso', 'sesion' => $m[1], 'paso' => 1, 'hecho' => '1']);
        $hechos = Db::conexion()->query('SELECT COUNT(*) FROM paso_completado WHERE sesion_id = ' . (int) $m[1]);
        $this->assertSame(0, (int) $hechos->fetchColumn());
        $this->assertSame(302, $estado);
    }

    /** "Listo" en un paso; devuelve adónde redirige. */
    private static function marcar(Navegador $web, int $sesion, int $paso, string $confirmado = ''): string
    {
        $campos = ['accion' => 'paso', 'sesion' => $sesion, 'paso' => $paso, 'hecho' => '1'];
        if ($confirmado !== '') {
            $campos['confirmado'] = $confirmado;
        }
        [, , $aDonde] = $web->post('app/cocinar.php', $campos);
        return (string) $aDonde;
    }

    /** @return int la sesión que abrió "Cocinar paso a paso" */
    private static function sesion(string $destino): int
    {
        preg_match('#sesion=(\d+)#', $destino, $m);
        return (int) ($m[1] ?? 0);
    }

    public function testSiSalteaUnPasoPreguntaAntesDeMarcarlo(): void
    {
        $web = new Navegador();
        $web->ingresar($this->email, 'Usuario1234');
        [, , $destino] = $web->post('app/cocinar.php', ['accion' => 'iniciar', 'receta' => 1, 'porciones' => 4]);
        $sesion = self::sesion($destino);
        $pasos = Db::conexion()->query('SELECT id FROM paso WHERE receta_id = 1 ORDER BY numero')
            ->fetchAll(\PDO::FETCH_COLUMN);
        $tercero = (int) $pasos[2];

        // Sin decir qué hacer (sin JavaScript): no lo marca y la página pregunta en ese paso
        $aDonde = self::marcar($web, $sesion, $tercero);
        $this->assertStringContainsString("saltea={$tercero}", $aDonde);
        [, $html] = $web->get("app/cocinar.php?sesion={$sesion}&saltea={$tercero}");
        $this->assertStringContainsString('Te faltan los pasos 1 y 2.', $html);
        $this->assertStringContainsString('<strong data-hechos>0</strong>', $html);

        // "Marcar solo este"
        self::marcar($web, $sesion, $tercero, 'solo');
        [, $html] = $web->get("app/cocinar.php?sesion={$sesion}");
        $this->assertStringContainsString('<strong data-hechos>1</strong>', $html);

        // "Marcar también los anteriores": el 5 con el 1, 2 y 4 sin hacer
        self::marcar($web, $sesion, (int) $pasos[4], 'todos');
        [, $html] = $web->get("app/cocinar.php?sesion={$sesion}");
        $this->assertStringContainsString('<strong data-hechos>5</strong>', $html);
    }

    public function testCocinarUnaRecetaDeLaIaYDescontar(): void
    {
        // Una receta de la IA como queda guardada (RecetaIa::validar): papa del catálogo, cebolla y sal (básico)
        $id = (new IaRepositorio(Db::conexion()))->crearReceta($this->usuario, 'nueva', null, [
            'titulo' => 'Papas con cebolla de la IA', 'descripcion' => '', 'porciones' => 2,
            'minutos_prep' => 10, 'minutos_coccion' => 20, 'dificultad' => 1, 'etiquetas' => [],
            'ingredientes' => [
                ['id' => 1, 'nombre' => 'Papa', 'categoria_id' => 1, 'cantidad' => 500.0, 'unidad' => 'g'],
                ['id' => 2, 'nombre' => 'Cebolla', 'categoria_id' => 1, 'cantidad' => 1.0, 'unidad' => 'u'],
                ['id' => null, 'nombre' => 'Romero fresco', 'categoria_id' => null, 'cantidad' => null, 'unidad' => ''],
            ],
            'pasos' => [['texto' => 'Cortar todo.', 'minutos' => null], ['texto' => 'Hornear.', 'minutos' => 20]],
            'por_que' => '', 'cambios' => [],
        ]);
        $web = new Navegador();
        $web->ingresar($this->email, 'Usuario1234');
        [, $html] = $web->get("app/receta-ia.php?id={$id}");
        $this->assertStringContainsString('name="receta_ia" value="' . $id . '"', $html, 'Tiene "Cocinar paso a paso"');
        $this->assertStringContainsString('class="paso__check"', $html, 'Los pasos se pueden tildar');

        [, , $destino] = $web->post('app/cocinar.php', ['accion' => 'iniciar', 'receta_ia' => $id]);
        $sesion = self::sesion($destino);
        $this->assertGreaterThan(0, $sesion);
        [, $html] = $web->get("app/cocinar.php?sesion={$sesion}");
        $this->assertStringContainsString('Papas con cebolla de la IA', $html);
        $this->assertStringContainsString('<strong data-hechos>0</strong> de 2 pasos', $html);
        $this->assertStringContainsString('data-segundos="1200"', $html, 'El paso 2 tiene temporizador');
        $this->assertStringContainsString('Papa:</strong>', $html, 'Se descuenta lo que está en el catálogo');

        // Los pasos van por número; el 2 sin el 1 pregunta antes
        $aDonde = self::marcar($web, $sesion, 2);
        $this->assertStringContainsString('saltea=2', $aDonde);
        self::marcar($web, $sesion, 1);
        self::marcar($web, $sesion, 9, 'solo');
        [, $cocina] = $web->get('app/index.php');
        $this->assertStringContainsString('Estás cocinando <strong>Papas con cebolla de la IA</strong>', $cocina);
        $this->assertStringContainsString('(1 de 2 pasos)', $cocina, 'El paso 9 no existe: no se marca');

        $web->post('app/cocinar.php', ['accion' => 'terminar', 'sesion' => $sesion, 'descontar' => [1, 2]]);
        $despensa = $this->despensa();
        $this->assertSame('0.50', $despensa[1]['cantidad'], '1 kg de papa menos 500 g');
        $this->assertSame(0, (int) $despensa[2]['nivel'], 'La cebolla se usó entera');
        [, , $aDonde] = $web->get("app/cocinar.php?sesion={$sesion}");
        $this->assertStringContainsString("receta-ia.php?id={$id}", $aDonde, 'Terminada, vuelve a la receta de la IA');
    }
}

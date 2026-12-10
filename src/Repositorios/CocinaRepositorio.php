<?php

declare(strict_types=1);

namespace Cooki\Repositorios;

use Cooki\Dominio\Descuento;
use PDO;

/**
 * Modo cocina: la receta que el usuario está cocinando (sesion_cocina), los pasos que ya hizo
 * (paso_completado) y el descuento de la despensa al terminar. También con una receta de la IA: la sesión
 * apunta a receta_ia y los pasos hechos van por número en paso_ia_completado.
 *
 * El progreso queda en la base: si recarga la página, cambia de dispositivo o vuelve mañana,
 * sigue en el mismo paso. Cada usuario cocina una receta a la vez.
 */
final class CocinaRepositorio
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * Empieza a cocinar una receta. Si ya la estaba cocinando, sigue esa misma sesión (con las porciones nuevas);
     * si estaba cocinando otra, esa queda abandonada.
     */
    public function iniciar(int $usuarioId, int $recetaId, int $porciones): int
    {
        return $this->empezar($usuarioId, 'receta_id', $recetaId, $porciones);
    }

    /**
     * Lo mismo con una receta de la IA (la página ya revisó que sea de la persona). Las porciones son las de la
     * receta de la IA: no se recalculan.
     */
    public function iniciarIa(int $usuarioId, int $recetaIaId, int $porciones): int
    {
        return $this->empezar($usuarioId, 'receta_ia_id', $recetaIaId, $porciones);
    }

    /** @param 'receta_id'|'receta_ia_id' $columna */
    private function empezar(int $usuarioId, string $columna, int $id, int $porciones): int
    {
        $actual = $this->enCurso($usuarioId);
        if ($actual !== null && (int) $actual[$columna] === $id) {
            $this->db->prepare('UPDATE sesion_cocina SET porciones = :porciones WHERE id = :id')
                ->execute(['porciones' => $porciones, 'id' => $actual['id']]);
            return (int) $actual['id'];
        }
        $this->db->prepare(
            "UPDATE sesion_cocina SET estado = 'abandonada', finalizada_en = NOW()
             WHERE usuario_id = :usuario AND estado = 'en_curso'"
        )->execute(['usuario' => $usuarioId]);
        $this->db->prepare(
            "INSERT INTO sesion_cocina (usuario_id, {$columna}, porciones) VALUES (:usuario, :receta, :porciones)"
        )->execute(['usuario' => $usuarioId, 'receta' => $id, 'porciones' => $porciones]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * La receta que el usuario está cocinando ahora (del recetario o de la IA), con el título, cuántos pasos tiene
     * y cuántos hizo.
     * @return array<string, mixed>|null
     */
    public function enCurso(int $usuarioId): ?array
    {
        $consulta = $this->db->prepare(
            "SELECT s.id, s.receta_id, s.receta_ia_id, s.porciones, s.iniciada_en,
                    COALESCE(r.titulo, ria.titulo) AS titulo, ria.contenido AS contenido_ia,
                    (SELECT COUNT(*) FROM paso p WHERE p.receta_id = s.receta_id) AS pasos,
                    (SELECT COUNT(*) FROM paso_completado pc WHERE pc.sesion_id = s.id)
                    + (SELECT COUNT(*) FROM paso_ia_completado pic WHERE pic.sesion_id = s.id) AS hechos
             FROM sesion_cocina s
             LEFT JOIN receta r ON r.id = s.receta_id
             LEFT JOIN receta_ia ria ON ria.id = s.receta_ia_id
             WHERE s.usuario_id = :usuario AND s.estado = 'en_curso'
             ORDER BY s.iniciada_en DESC LIMIT 1"
        );
        $consulta->execute(['usuario' => $usuarioId]);
        $sesion = $consulta->fetch();
        if (!$sesion) {
            return null;
        }
        if ($sesion['receta_ia_id'] !== null) {
            $sesion['pasos'] = count(self::contenido($sesion['contenido_ia'])['pasos'] ?? []);
        }
        unset($sesion['contenido_ia']);
        return $sesion;
    }

    /**
     * Una sesión del usuario (de otro usuario no se puede ver) con los pasos hechos: ids de paso o, si es una receta
     * de la IA, números de paso (1 = el primero).
     * @return array<string, mixed>|null
     */
    public function obtener(int $usuarioId, int $sesionId): ?array
    {
        $consulta = $this->db->prepare(
            'SELECT * FROM sesion_cocina WHERE id = :id AND usuario_id = :usuario'
        );
        $consulta->execute(['id' => $sesionId, 'usuario' => $usuarioId]);
        $sesion = $consulta->fetch();
        if (!$sesion) {
            return null;
        }
        $consulta = $this->db->prepare($sesion['receta_ia_id'] === null
            ? 'SELECT paso_id FROM paso_completado WHERE sesion_id = :id'
            : 'SELECT numero FROM paso_ia_completado WHERE sesion_id = :id');
        $consulta->execute(['id' => $sesionId]);
        $sesion['hechos'] = array_map('intval', $consulta->fetchAll(PDO::FETCH_COLUMN));
        return $sesion;
    }

    /**
     * Marca o desmarca un paso. Solo si la sesión es del usuario, está en curso y el paso es de esa receta.
     * En una receta de la IA, $pasoId es el número de paso (1 = el primero).
     */
    public function marcarPaso(int $usuarioId, int $sesionId, int $pasoId, bool $hecho): bool
    {
        $consulta = $this->db->prepare(
            "SELECT s.receta_ia_id, ria.contenido,
                    EXISTS (SELECT 1 FROM paso p WHERE p.receta_id = s.receta_id AND p.id = :paso) AS es_de_la_receta
             FROM sesion_cocina s LEFT JOIN receta_ia ria ON ria.id = s.receta_ia_id
             WHERE s.id = :sesion AND s.usuario_id = :usuario AND s.estado = 'en_curso'"
        );
        $consulta->execute(['sesion' => $sesionId, 'usuario' => $usuarioId, 'paso' => $pasoId]);
        $sesion = $consulta->fetch();
        if (!$sesion) {
            return false;
        }
        $esIa = $sesion['receta_ia_id'] !== null;
        $valido = $esIa
            ? $pasoId >= 1 && $pasoId <= count(self::contenido($sesion['contenido'])['pasos'] ?? [])
            : (bool) $sesion['es_de_la_receta'];
        if (!$valido) {
            return false;
        }
        [$tabla, $columna] = $esIa ? ['paso_ia_completado', 'numero'] : ['paso_completado', 'paso_id'];
        $sql = $hecho
            ? "INSERT IGNORE INTO {$tabla} (sesion_id, {$columna}) VALUES (:sesion, :paso)"
            : "DELETE FROM {$tabla} WHERE sesion_id = :sesion AND {$columna} = :paso";
        $this->db->prepare($sql)->execute(['sesion' => $sesionId, 'paso' => $pasoId]);
        return true;
    }

    /** Deja de cocinar sin descontar nada. */
    public function abandonar(int $usuarioId, int $sesionId): void
    {
        $this->db->prepare(
            "UPDATE sesion_cocina SET estado = 'abandonada', finalizada_en = NOW()
             WHERE id = :id AND usuario_id = :usuario AND estado = 'en_curso'"
        )->execute(['id' => $sesionId, 'usuario' => $usuarioId]);
    }

    /**
     * Lo que se descontaría de la despensa al terminar: cada ingrediente obligatorio de la receta que el usuario
     * tiene (sin vencer y con algo), salvo los básicos (sal, aceite... y los que marcó como "siempre tengo").
     * Si lo tiene en más de un lugar, se usa primero el que vence antes.
     * Cada fila trae cómo queda ("antes" y "despues") para mostrarlo antes de confirmar.
     * @return list<array<string, mixed>>
     */
    public function paraDescontar(int $usuarioId, int $sesionId): array
    {
        $sesion = $this->obtener($usuarioId, $sesionId);
        if ($sesion === null) {
            return [];
        }
        if ($sesion['receta_ia_id'] !== null) {
            return $this->paraDescontarIa($usuarioId, $sesion);
        }
        $consulta = $this->db->prepare(
            "SELECT ri.ingrediente_id, i.nombre, i.gramos_por_unidad, ri.cantidad AS receta_cantidad,
                    ri.unidad AS receta_unidad,
                    r.porciones_base, s.porciones,
                    (SELECT d.id FROM despensa_item d
                      WHERE d.usuario_id = s.usuario_id AND d.ingrediente_id = ri.ingrediente_id AND d.nivel > 0
                        AND (d.fecha_vencimiento IS NULL OR d.fecha_vencimiento >= CURDATE())
                      ORDER BY d.fecha_vencimiento IS NULL, d.fecha_vencimiento, d.id LIMIT 1) AS item_id
             FROM sesion_cocina s
             JOIN receta r ON r.id = s.receta_id
             JOIN receta_ingrediente ri ON ri.receta_id = s.receta_id AND ri.es_opcional = 0
             JOIN ingrediente i ON i.id = ri.ingrediente_id
             WHERE s.id = :sesion AND s.usuario_id = :usuario AND i.es_basico = 0
               AND NOT EXISTS (SELECT 1 FROM usuario_basico ub
                                WHERE ub.usuario_id = s.usuario_id AND ub.ingrediente_id = ri.ingrediente_id)
             ORDER BY ri.peso DESC, i.nombre"
        );
        $consulta->execute(['sesion' => $sesionId, 'usuario' => $usuarioId]);
        $resultado = [];
        foreach ($consulta->fetchAll() as $fila) {
            $usado = $fila['receta_cantidad'] === null ? null
                : (float) $fila['receta_cantidad'] * (int) $fila['porciones'] / max(1, (int) $fila['porciones_base']);
            $descuento = $this->descuento($fila, $usado, $fila['receta_unidad']);
            if ($descuento !== null) {
                $resultado[] = $descuento;
            }
        }
        return $resultado;
    }

    /**
     * paraDescontar() de una receta de la IA: sus ingredientes están en el JSON (los que la IA cruzó con el catálogo
     * tienen id; los demás no se pueden descontar). Las cantidades ya son para sus porciones.
     * @param array<string, mixed> $sesion
     * @return list<array<string, mixed>>
     */
    private function paraDescontarIa(int $usuarioId, array $sesion): array
    {
        $consulta = $this->db->prepare('SELECT contenido FROM receta_ia WHERE id = :id AND usuario_id = :usuario');
        $consulta->execute(['id' => $sesion['receta_ia_id'], 'usuario' => $usuarioId]);
        $contenido = self::contenido((string) $consulta->fetchColumn());
        $ingrediente = $this->db->prepare(
            "SELECT i.id AS ingrediente_id, i.nombre, i.gramos_por_unidad,
                    (SELECT d.id FROM despensa_item d
                      WHERE d.usuario_id = :usuario AND d.ingrediente_id = i.id AND d.nivel > 0
                        AND (d.fecha_vencimiento IS NULL OR d.fecha_vencimiento >= CURDATE())
                      ORDER BY d.fecha_vencimiento IS NULL, d.fecha_vencimiento, d.id LIMIT 1) AS item_id
             FROM ingrediente i
             WHERE i.id = :id AND i.es_basico = 0
               AND NOT EXISTS (SELECT 1 FROM usuario_basico ub
                                WHERE ub.usuario_id = :usuario2 AND ub.ingrediente_id = i.id)"
        );
        $resultado = [];
        $vistos = [];
        foreach ($contenido['ingredientes'] ?? [] as $ing) {
            $id = isset($ing['id']) ? (int) $ing['id'] : 0;
            if ($id === 0 || isset($vistos[$id])) {
                continue;
            }
            $vistos[$id] = true;
            $ingrediente->execute(['id' => $id, 'usuario' => $usuarioId, 'usuario2' => $usuarioId]);
            $fila = $ingrediente->fetch();
            if (!$fila) {
                continue;   // es un básico o no está en el catálogo
            }
            $usado = isset($ing['cantidad']) ? (float) $ing['cantidad'] : null;
            $unidad = ($ing['unidad'] ?? '') === '' ? null : (string) $ing['unidad'];
            $descuento = $this->descuento($fila, $usado, $unidad);
            if ($descuento !== null) {
                $resultado[] = $descuento;
            }
        }
        return $resultado;
    }

    /**
     * Cómo queda lo que tiene en la despensa después de usar $usado: null si no lo tiene (no hay nada que descontar).
     * @param array<string, mixed> $fila ingrediente_id, nombre, gramos_por_unidad e item_id
     * @return array<string, mixed>|null
     */
    private function descuento(array $fila, ?float $usado, ?string $unidad): ?array
    {
        if ($fila['item_id'] === null) {
            return null;
        }
        $items = $this->db->prepare('SELECT * FROM despensa_item WHERE id = :id');
        $items->execute(['id' => $fila['item_id']]);
        $item = $items->fetch();
        $gramos = $fila['gramos_por_unidad'] === null ? null : (float) $fila['gramos_por_unidad'];
        return [
            'ingrediente_id' => (int) $fila['ingrediente_id'],
            'nombre' => $fila['nombre'],
            'item' => $item,
            'despues' => Descuento::aplicar($item, $usado, $unidad, $gramos),
        ];
    }

    /** @return array<string, mixed> el JSON de receta_ia.contenido */
    private static function contenido(?string $json): array
    {
        $datos = json_decode((string) $json, true);
        return is_array($datos) ? $datos : [];
    }

    /**
     * Termina de cocinar: marca la sesión como completada y descuenta de la despensa los ingredientes elegidos.
     * Todo en una transacción. stock_descontado evita descontar dos veces (doble clic, volver atrás y reenviar):
     * si la sesión ya estaba terminada, no hace nada y devuelve null.
     *
     * @param list<int> $ingredientes ids de ingrediente a descontar (los que el usuario dejó tildados)
     * @return list<string>|null nombres de lo que se descontó
     */
    public function terminar(int $usuarioId, int $sesionId, array $ingredientes): ?array
    {
        $this->db->beginTransaction();
        try {
            $marcar = $this->db->prepare(
                "UPDATE sesion_cocina SET estado = 'completada', finalizada_en = NOW(), stock_descontado = TRUE
                 WHERE id = :id AND usuario_id = :usuario AND estado = 'en_curso' AND stock_descontado = FALSE"
            );
            $marcar->execute(['id' => $sesionId, 'usuario' => $usuarioId]);
            if ($marcar->rowCount() === 0) {
                $this->db->rollBack();
                return null;
            }
            $elegidos = array_fill_keys(array_map('intval', $ingredientes), true);
            $actualizar = $this->db->prepare(
                'UPDATE despensa_item SET nivel = :nivel, cantidad = :cantidad, unidad = :unidad
                 WHERE id = :id AND usuario_id = :usuario'
            );
            $descontados = [];
            foreach ($this->paraDescontar($usuarioId, $sesionId) as $fila) {
                if (!isset($elegidos[$fila['ingrediente_id']])) {
                    continue;
                }
                $actualizar->execute([
                    'nivel' => $fila['despues']['nivel'],
                    'cantidad' => $fila['despues']['cantidad'],
                    'unidad' => $fila['despues']['unidad'],
                    'id' => $fila['item']['id'],
                    'usuario' => $usuarioId,
                ]);
                $descontados[] = $fila['nombre'];
            }
            $this->db->commit();
            return $descontados;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}

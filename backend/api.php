<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'use_strict_mode' => true,
]);

require_once __DIR__ . '/db.php';

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function input(): array
{
    $body = file_get_contents('php://input');
    $json = $body ? json_decode($body, true) : [];
    if (!is_array($json)) {
        $json = [];
    }
    return array_merge($_POST, $_GET, $json);
}

function requireLogin(): array
{
    if (empty($_SESSION['usuario'])) {
        respond(['ok' => false, 'error' => 'Debes iniciar sesion'], 401);
    }
    return $_SESSION['usuario'];
}

function requireAdmin(): array
{
    $usuario = requireLogin();
    if ($usuario['rol'] !== 'admin') {
        respond(['ok' => false, 'error' => 'No tienes permisos para esta accion'], 403);
    }
    return $usuario;
}

function decimalValue(mixed $value, string $field, float $min = 0): float
{
    if (!is_numeric($value) || (float) $value < $min) {
        respond(['ok' => false, 'error' => "$field invalido"], 422);
    }
    return round((float) $value, 2);
}

function integerValue(mixed $value, string $field, int $min = 0): int
{
    if (filter_var($value, FILTER_VALIDATE_INT) === false) {
        respond(['ok' => false, 'error' => "$field invalido"], 422);
    }
    $value = (int) $value;
    if ($value < $min) {
        respond(['ok' => false, 'error' => "$field invalido"], 422);
    }
    return $value;
}

$action = (string) (input()['action'] ?? '');

try {
    $pdo = database();

    switch ($action) {
        case 'status':
            respond(['ok' => true, 'database' => DB_NAME]);

        case 'login':
            $data = input();
            $nombre = trim((string) ($data['nombre_usuario'] ?? ''));
            $password = (string) ($data['contrasenia'] ?? '');
            if ($nombre === '' || $password === '') {
                respond(['ok' => false, 'error' => 'Complete todos los campos'], 422);
            }

            $stmt = $pdo->prepare(
                'SELECT id, nombre_usuario, contrasenia, nombre_completo, rol
                 FROM usuarios WHERE nombre_usuario = ?'
            );
            $stmt->execute([$nombre]);
            $usuario = $stmt->fetch();

            if (!$usuario || !password_verify($password, $usuario['contrasenia'])) {
                respond(['ok' => false, 'error' => 'Usuario o contrasenia incorrectos'], 401);
            }

            session_regenerate_id(true);
            $_SESSION['usuario'] = [
                'id' => (int) $usuario['id'],
                'nombre_usuario' => $usuario['nombre_usuario'],
                'nombre_completo' => $usuario['nombre_completo'],
                'rol' => $usuario['rol'],
            ];
            respond(['ok' => true, 'usuario' => $_SESSION['usuario']]);

        case 'session':
            respond(['ok' => true, 'usuario' => $_SESSION['usuario'] ?? null]);

        case 'logout':
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
            }
            session_destroy();
            respond(['ok' => true]);

        case 'products.list':
            requireLogin();
            $stmt = $pdo->query(
                'SELECT id, nombre, categoria, precio, stock, stock_minimo, fecha_creacion
                 FROM productos ORDER BY nombre'
            );
            respond(['ok' => true, 'productos' => $stmt->fetchAll()]);

        case 'products.create':
            requireAdmin();
            $data = input();
            $nombre = trim((string) ($data['nombre'] ?? ''));
            $categoria = trim((string) ($data['categoria'] ?? 'General')) ?: 'General';
            $precio = decimalValue($data['precio'] ?? null, 'Precio');
            $stock = integerValue($data['stock'] ?? null, 'Stock');
            $stockMinimo = integerValue($data['stock_minimo'] ?? ($data['stockMinimo'] ?? 5), 'Stock minimo', 0);
            if ($nombre === '') {
                respond(['ok' => false, 'error' => 'El nombre es obligatorio'], 422);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO productos (nombre, categoria, precio, stock, stock_minimo)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$nombre, $categoria, $precio, $stock, $stockMinimo]);
            respond(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);

        case 'products.update':
            requireAdmin();
            $data = input();
            $id = integerValue($data['id'] ?? null, 'Producto', 1);
            $nombre = trim((string) ($data['nombre'] ?? ''));
            $categoria = trim((string) ($data['categoria'] ?? 'General')) ?: 'General';
            $precio = decimalValue($data['precio'] ?? null, 'Precio');
            $stock = integerValue($data['stock'] ?? null, 'Stock');
            $stockMinimo = integerValue($data['stock_minimo'] ?? 5, 'Stock minimo', 0);
            if ($nombre === '') {
                respond(['ok' => false, 'error' => 'El nombre es obligatorio'], 422);
            }

            $stmt = $pdo->prepare(
                'UPDATE productos SET nombre = ?, categoria = ?, precio = ?, stock = ?, stock_minimo = ?
                 WHERE id = ?'
            );
            $stmt->execute([$nombre, $categoria, $precio, $stock, $stockMinimo, $id]);
            respond(['ok' => true]);

        case 'products.delete':
            requireAdmin();
            $id = integerValue(input()['id'] ?? null, 'Producto', 1);
            $stmt = $pdo->prepare('DELETE FROM productos WHERE id = ?');
            $stmt->execute([$id]);
            respond(['ok' => true]);

        case 'sales.create':
            $usuario = requireLogin();
            $data = input();
            $items = $data['items'] ?? [];
            $metodo = (string) ($data['metodo_pago'] ?? 'efectivo');
            if (!in_array($metodo, ['efectivo', 'tarjeta', 'transferencia'], true)) {
                respond(['ok' => false, 'error' => 'Metodo de pago invalido'], 422);
            }
            if (!is_array($items) || count($items) === 0) {
                respond(['ok' => false, 'error' => 'No hay productos en la venta'], 422);
            }

            $pdo->beginTransaction();
            $subtotal = 0.0;
            $detalles = [];

            foreach ($items as $item) {
                $productoId = integerValue($item['id'] ?? null, 'Producto', 1);
                $cantidad = integerValue($item['cantidad'] ?? null, 'Cantidad', 1);

                $stmt = $pdo->prepare('SELECT id, nombre, precio, stock FROM productos WHERE id = ? FOR UPDATE');
                $stmt->execute([$productoId]);
                $producto = $stmt->fetch();
                if (!$producto) {
                    throw new InvalidArgumentException('El producto ya no existe');
                }
                if ((int) $producto['stock'] < $cantidad) {
                    throw new InvalidArgumentException('Stock insuficiente para ' . $producto['nombre']);
                }

                $precio = (float) $producto['precio'];
                $linea = round($precio * $cantidad, 2);
                $subtotal += $linea;
                $detalles[] = [$productoId, $cantidad, $precio, $linea];

                $stmt = $pdo->prepare('UPDATE productos SET stock = stock - ? WHERE id = ?');
                $stmt->execute([$cantidad, $productoId]);
            }

            $iva = 0.0;
            $total = round($subtotal + $iva, 2);
            $stmt = $pdo->prepare(
                'INSERT INTO ventas (usuario_id, subtotal, iva, total, metodo_pago)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$usuario['id'], $subtotal, $iva, $total, $metodo]);
            $ventaId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO detalle_ventas (venta_id, producto_id, cantidad, precio_unitario, subtotal)
                 VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($detalles as $detalle) {
                $stmt->execute([$ventaId, ...$detalle]);
            }

            $pdo->commit();
            respond(['ok' => true, 'id' => $ventaId, 'total' => $total]);

        case 'sales.list':
            requireLogin();
            $stmt = $pdo->query(
                'SELECT v.id, v.fecha, v.subtotal, v.iva, v.total, v.metodo_pago,
                        u.nombre_completo AS usuario
                 FROM ventas v
                 LEFT JOIN usuarios u ON u.id = v.usuario_id
                 ORDER BY v.fecha DESC'
            );
            $ventas = $stmt->fetchAll();

            $detalle = $pdo->prepare(
                'SELECT p.id, p.nombre, d.cantidad, d.precio_unitario, d.subtotal
                 FROM detalle_ventas d
                 JOIN productos p ON p.id = d.producto_id
                 WHERE d.venta_id = ?'
            );
            foreach ($ventas as &$venta) {
                $detalle->execute([(int) $venta['id']]);
                $venta['productos'] = $detalle->fetchAll();
            }
            respond(['ok' => true, 'ventas' => $ventas]);

        case 'providers.list':
            requireLogin();
            $stmt = $pdo->query('SELECT * FROM proveedores ORDER BY nombre');
            respond(['ok' => true, 'proveedores' => $stmt->fetchAll()]);

        case 'providers.save':
            requireAdmin();
            $data = input();
            $id = isset($data['id']) ? integerValue($data['id'], 'Proveedor', 1) : null;
            $nombre = trim((string) ($data['nombre'] ?? ''));
            if ($nombre === '') {
                respond(['ok' => false, 'error' => 'El nombre es obligatorio'], 422);
            }

            if ($id) {
                $stmt = $pdo->prepare(
                    'UPDATE proveedores SET nombre=?, telefono=?, direccion=?, email=? WHERE id=?'
                );
                $stmt->execute([$nombre, trim((string) ($data['telefono'] ?? '')), trim((string) ($data['direccion'] ?? '')), trim((string) ($data['email'] ?? '')), $id]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO proveedores (nombre, telefono, direccion, email) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$nombre, trim((string) ($data['telefono'] ?? '')), trim((string) ($data['direccion'] ?? '')), trim((string) ($data['email'] ?? ''))]);
                $id = (int) $pdo->lastInsertId();
            }
            respond(['ok' => true, 'id' => $id]);

        case 'providers.delete':
            requireAdmin();
            $id = integerValue(input()['id'] ?? null, 'Proveedor', 1);
            $stmt = $pdo->prepare('DELETE FROM proveedores WHERE id=?');
            $stmt->execute([$id]);
            respond(['ok' => true]);

        case 'orders.list':
            requireLogin();
            $stmt = $pdo->query(
                'SELECT p.id, p.fecha, p.total, p.estado, pr.nombre AS proveedor,
                        u.nombre_completo AS usuario
                 FROM pedidos p
                 JOIN proveedores pr ON pr.id = p.proveedor_id
                 LEFT JOIN usuarios u ON u.id = p.usuario_id
                 ORDER BY p.fecha DESC'
            );
            $pedidos = $stmt->fetchAll();
            $detalle = $pdo->prepare(
                'SELECT pr.id AS producto_id, pr.nombre, d.cantidad
                 FROM detalle_pedidos d
                 JOIN productos pr ON pr.id = d.producto_id
                 WHERE d.pedido_id = ?'
            );
            foreach ($pedidos as &$pedido) {
                $detalle->execute([(int) $pedido['id']]);
                $pedido['items'] = $detalle->fetchAll();
            }
            respond(['ok' => true, 'pedidos' => $pedidos]);

        case 'orders.create':
            requireAdmin();
            $usuario = $_SESSION['usuario'];
            $data = input();
            $proveedorId = integerValue($data['proveedor_id'] ?? null, 'Proveedor', 1);
            $total = decimalValue($data['total'] ?? null, 'Monto');
            $items = $data['items'] ?? [];
            if (!is_array($items) || count($items) === 0) {
                respond(['ok' => false, 'error' => 'Agregue al menos un producto'], 422);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id FROM proveedores WHERE id = ?');
            $stmt->execute([$proveedorId]);
            if (!$stmt->fetch()) {
                throw new InvalidArgumentException('Proveedor no encontrado');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO pedidos (proveedor_id, usuario_id, total, estado)
                 VALUES (?, ?, ?, "Pendiente")'
            );
            $stmt->execute([$proveedorId, $usuario['id'], $total]);
            $pedidoId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO detalle_pedidos (pedido_id, producto_id, cantidad)
                 VALUES (?, ?, ?)'
            );
            foreach ($items as $item) {
                $productoId = integerValue($item['producto_id'] ?? null, 'Producto', 1);
                $cantidad = integerValue($item['cantidad'] ?? null, 'Cantidad', 1);
                $stmt->execute([$pedidoId, $productoId, $cantidad]);
            }
            $pdo->commit();
            respond(['ok' => true, 'id' => $pedidoId]);

        case 'orders.status':
            requireAdmin();
            $data = input();
            $pedidoId = integerValue($data['id'] ?? null, 'Pedido', 1);
            $nuevoEstado = (string) ($data['estado'] ?? '');
            if (!in_array($nuevoEstado, ['Pendiente', 'Entregado', 'Devuelto'], true)) {
                respond(['ok' => false, 'error' => 'Estado invalido'], 422);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT estado FROM pedidos WHERE id = ? FOR UPDATE');
            $stmt->execute([$pedidoId]);
            $pedido = $stmt->fetch();
            if (!$pedido) {
                throw new InvalidArgumentException('Pedido no encontrado');
            }
            $estadoActual = $pedido['estado'];
            if ($estadoActual === $nuevoEstado) {
                $pdo->commit();
                respond(['ok' => true]);
            }

            $items = $pdo->prepare(
                'SELECT d.producto_id, d.cantidad, p.nombre, p.stock
                 FROM detalle_pedidos d
                 JOIN productos p ON p.id = d.producto_id
                 WHERE d.pedido_id = ?
                 ORDER BY d.producto_id
                 FOR UPDATE'
            );
            $items->execute([$pedidoId]);
            $detallesPedido = [];
            foreach ($items->fetchAll() as $item) {
                $productoId = (int) $item['producto_id'];
                if (!isset($detallesPedido[$productoId])) {
                    $detallesPedido[$productoId] = $item;
                    $detallesPedido[$productoId]['cantidad'] = 0;
                }
                $detallesPedido[$productoId]['cantidad'] += (int) $item['cantidad'];
            }

            $sumar = $nuevoEstado === 'Entregado';
            $restar = $estadoActual === 'Entregado' && $nuevoEstado !== 'Entregado';
            $stockStmt = $pdo->prepare('UPDATE productos SET stock = stock + ? WHERE id = ?');
            $stockRestarStmt = $pdo->prepare(
                'UPDATE productos SET stock = stock - ? WHERE id = ?'
            );

            foreach ($detallesPedido as $item) {
                if ($sumar) {
                    $stockStmt->execute([(int) $item['cantidad'], (int) $item['producto_id']]);
                } elseif ($restar) {
                    if ((int) $item['stock'] < (int) $item['cantidad']) {
                        throw new InvalidArgumentException(
                            'No se puede revertir el pedido: stock insuficiente para ' . $item['nombre']
                        );
                    }
                    $stockRestarStmt->execute([(int) $item['cantidad'], (int) $item['producto_id']]);
                }
            }

            $stmt = $pdo->prepare('UPDATE pedidos SET estado = ? WHERE id = ?');
            $stmt->execute([$nuevoEstado, $pedidoId]);
            $pdo->commit();
            respond(['ok' => true]);

        case 'cash.status':
            requireLogin();
            $stmt = $pdo->prepare(
                'SELECT * FROM movimientos_caja
                 WHERE estado = "abierta"
                 ORDER BY fecha DESC LIMIT 1'
            );
            $stmt->execute();
            $abierta = $stmt->fetch();
            $movimientos = $pdo->query(
                'SELECT m.*, u.nombre_completo AS usuario
                 FROM movimientos_caja m
                 LEFT JOIN usuarios u ON u.id = m.usuario_id
                 ORDER BY m.fecha DESC'
            )->fetchAll();
            respond(['ok' => true, 'abierta' => $abierta, 'movimientos' => $movimientos]);

        case 'cash.open':
            requireLogin();
            $usuario = $_SESSION['usuario'];
            $monto = decimalValue(input()['monto'] ?? null, 'Monto', 0.01);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT id FROM movimientos_caja WHERE estado = "abierta" FOR UPDATE'
            );
            $stmt->execute();
            if ($stmt->fetch()) {
                throw new InvalidArgumentException('Ya hay una caja abierta');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO movimientos_caja (usuario_id, tipo, monto, estado)
                 VALUES (?, "apertura", ?, "abierta")'
            );
            $stmt->execute([$usuario['id'], $monto]);
            $pdo->commit();
            respond(['ok' => true]);

        case 'cash.close':
            requireLogin();
            $usuario = $_SESSION['usuario'];
            $montoFinal = decimalValue(input()['monto'] ?? null, 'Monto', 0.01);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'SELECT * FROM movimientos_caja
                 WHERE estado = "abierta"
                 ORDER BY fecha DESC LIMIT 1 FOR UPDATE'
            );
            $stmt->execute();
            $apertura = $stmt->fetch();
            if (!$apertura) {
                throw new InvalidArgumentException('No hay una caja abierta');
            }

            $stmt = $pdo->prepare(
                'SELECT COALESCE(SUM(total), 0) FROM ventas
                 WHERE metodo_pago = "efectivo" AND fecha >= ?'
            );
            $stmt->execute([$apertura['fecha']]);
            $ventasDesdeApertura = (float) $stmt->fetchColumn();
            $esperado = round((float) $apertura['monto'] + $ventasDesdeApertura, 2);
            $diferencia = round($montoFinal - $esperado, 2);

            $stmt = $pdo->prepare(
                'UPDATE movimientos_caja SET estado = "cerrada" WHERE id = ?'
            );
            $stmt->execute([(int) $apertura['id']]);
            $stmt = $pdo->prepare(
                'INSERT INTO movimientos_caja
                 (usuario_id, tipo, monto, monto_esperado, diferencia, estado)
                 VALUES (?, "cierre", ?, ?, ?, "cerrada")'
            );
            $stmt->execute([$usuario['id'], $montoFinal, $esperado, $diferencia]);
            $pdo->commit();
            respond(['ok' => true, 'esperado' => $esperado, 'diferencia' => $diferencia]);

        case 'dashboard':
            requireLogin();
            $productos = $pdo->query(
                'SELECT COUNT(*) AS total,
                        SUM(stock = 0) AS sin_stock,
                        SUM(stock > 0 AND stock <= stock_minimo) AS stock_bajo
                 FROM productos'
            )->fetch();
            $ventas = $pdo->query(
                'SELECT COUNT(*) AS total, COALESCE(SUM(total), 0) AS ingresos
                 FROM ventas'
            )->fetch();
            $hoy = $pdo->query(
                'SELECT COUNT(*) AS total, COALESCE(SUM(total), 0) AS monto
                 FROM ventas WHERE DATE(fecha) = CURDATE()'
            )->fetch();
            respond([
                'ok' => true,
                'productos' => $productos,
                'ventas' => $ventas,
                'hoy' => $hoy,
            ]);

        default:
            respond(['ok' => false, 'error' => 'Accion no valida'], 404);
    }
} catch (InvalidArgumentException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(['ok' => false, 'error' => $error->getMessage()], 422);
} catch (PDOException $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(['ok' => false, 'error' => 'Error de base de datos'], 500);
}

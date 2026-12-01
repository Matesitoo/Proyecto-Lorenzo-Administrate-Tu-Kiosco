<?php

declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

require_once __DIR__ . '/config.php';

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT
    );
    $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $sql = file_get_contents(__DIR__ . '/../bd/kioscosys.sql');

    if ($sql === false) {
        throw new RuntimeException('No se pudo leer kioscosys.sql');
    }
    $pdo->exec($sql);
    $pdo->exec(
        'ALTER TABLE ventas MODIFY fecha DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6)'
    );
    $pdo->exec(
        'ALTER TABLE movimientos_caja MODIFY fecha DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6)'
    );

    $users = [
        ['admin', 'admin123', 'Administrador', 'admin'],
        ['vendedor', 'vendedor123', 'Vendedor Principal', 'vendedor'],
    ];

    $pdo->beginTransaction();
    foreach ($users as [$nombre, $password, $nombreCompleto, $rol]) {
        $stmt = $pdo->prepare(
            'SELECT id FROM usuarios WHERE nombre_usuario = ?'
        );
        $stmt->execute([$nombre]);

        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare(
                'INSERT INTO usuarios (nombre_usuario, contrasenia, nombre_completo, rol)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                $nombre,
                password_hash($password, PASSWORD_DEFAULT),
                $nombreCompleto,
                $rol,
            ]);
        }
    }
    $pdo->commit();

    echo "Base de datos configurada correctamente.\n";
    echo "Usuarios creados: admin / vendedor.\n";
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo 'Error de instalacion: ' . $error->getMessage();
}

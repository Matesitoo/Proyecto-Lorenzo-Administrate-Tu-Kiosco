-- Base de datos actualizada con nuevas tablas
CREATE DATABASE IF NOT EXISTS kioscosys;
USE kioscosys;

-- Tabla de usuarios (para múltiples usuarios)
CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_usuario VARCHAR(50) UNIQUE NOT NULL,
    contrasenia VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(100),
    rol ENUM('admin', 'vendedor') DEFAULT 'vendedor',
    fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Tabla de productos con categorías
CREATE TABLE IF NOT EXISTS productos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    categoria VARCHAR(50) DEFAULT 'General',
    precio DECIMAL(10,2) NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    stock_minimo INT DEFAULT 5,
    fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Tabla de ventas (facturación con IVA)
CREATE TABLE IF NOT EXISTS ventas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT,
    fecha DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6),
    subtotal DECIMAL(10,2) NOT NULL,
    iva DECIMAL(10,2) NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    metodo_pago ENUM('efectivo', 'tarjeta', 'transferencia') DEFAULT 'efectivo',
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

-- Tabla de detalle de ventas
CREATE TABLE IF NOT EXISTS detalle_ventas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venta_id INT,
    producto_id INT,
    cantidad INT NOT NULL,
    precio_unitario DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id)
);

-- Los usuarios predeterminados deben cargarse con backend/setup.php
-- porque las contrasenias deben almacenarse con password_hash de PHP.

-- Insertar productos de ejemplo
INSERT INTO productos (nombre, categoria, precio, stock, stock_minimo)
SELECT 'Coca Cola 2L', 'Bebidas', 250.00, 50, 10
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre = 'Coca Cola 2L');
INSERT INTO productos (nombre, categoria, precio, stock, stock_minimo)
SELECT 'Papas Fritas', 'Snacks', 180.00, 30, 5
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre = 'Papas Fritas');
INSERT INTO productos (nombre, categoria, precio, stock, stock_minimo)
SELECT 'Alfajor', 'Golosinas', 120.00, 80, 15
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre = 'Alfajor');
INSERT INTO productos (nombre, categoria, precio, stock, stock_minimo)
SELECT 'Agua Mineral 1L', 'Bebidas', 150.00, 40, 10
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre = 'Agua Mineral 1L');
INSERT INTO productos (nombre, categoria, precio, stock, stock_minimo)
SELECT 'Galletitas', 'Comestibles', 90.00, 60, 10
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre = 'Galletitas');

CREATE TABLE IF NOT EXISTS proveedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    telefono VARCHAR(50),
    direccion VARCHAR(255),
    email VARCHAR(150),
    fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pedidos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    proveedor_id INT NOT NULL,
    usuario_id INT,
    fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
    total DECIMAL(10,2) NOT NULL,
    estado ENUM('Pendiente', 'Entregado', 'Devuelto') DEFAULT 'Pendiente',
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);

CREATE TABLE IF NOT EXISTS detalle_pedidos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL,
    producto_id INT NOT NULL,
    cantidad INT NOT NULL,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id)
);

CREATE TABLE IF NOT EXISTS movimientos_caja (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT,
    fecha DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6),
    tipo ENUM('apertura', 'cierre') NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    monto_esperado DECIMAL(10,2),
    diferencia DECIMAL(10,2),
    estado ENUM('abierta', 'cerrada') DEFAULT 'abierta',
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
);
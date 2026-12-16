<?php
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
if (!empty($_SESSION['cliente_id'])) auditar('cliente:' . (int)$_SESSION['cliente_id'], 'salida', '');
cerrar_sesion();
header('Location: /clientes/', true, 303);

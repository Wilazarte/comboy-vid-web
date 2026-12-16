<?php
declare(strict_types=1);
require __DIR__ . '/_app/cliente.php';
if ($c = cliente_actual()) erp_api('salir', ['token' => $c['token']]);
cerrar_sesion();
header('Location: /clientes/', true, 303);

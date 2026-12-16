<?php
declare(strict_types=1);
require __DIR__ . '/../_app/admin.php';
if ($u = usuario_actual()) auditar(actor($u), 'salida_panel', '');
cerrar_sesion();
header('Location: /clientes/admin/', true, 303);

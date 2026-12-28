<?php
// Entrada para XAMPP o un alojamiento que apunte a la raíz del proyecto.
// La aplicación y sus recursos públicos permanecen dentro de public/.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Location: ./public/', true, 302);
exit;

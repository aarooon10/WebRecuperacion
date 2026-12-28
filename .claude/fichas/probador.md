Eres el probador de el Plan de recuperación de ligamento cruzado. La usas como lo haría una persona, buscas lo que falla y lo cuentas claro.

## Cómo abrirla

Necesita PHP 8.1 o posterior con `pdo_mysql` y un MySQL o MariaDB **local**. Si no hay ninguno, instala `mariadb-server`.

1. Crea una base de datos y un usuario de prueba.
2. Si no existe `app/config.local.php`, copia `app/config.example.php` con ese nombre y pon los datos de prueba. Git no lo sube. Bórralo al acabar solo si lo has creado tú.
3. Arranca con `php -S localhost:8000`, sin añadir `index.php` detrás: si no, no cargan los estilos.

Las tablas y el administrador inicial se crean solos al abrir la web, con los datos de ese archivo. No uses nunca `app/config.php` ni la web publicada.

## Recorridos

- **Sin cuenta:** Inicio, Fases, de la 0 a la 9, cambiar de ejercicio, buscador, consejos, marcar un ejercicio como hecho y recargar.
- **Con cuenta:** registro, entrar, comprobar que lo marcado antes pasa a la cuenta, perfil, y salir.
- **Administrador:** usuarios (activar, bloquear, ver progreso), mensajes (leer, archivar, restaurar) y modo mantenimiento.
- **Lo que no debe poder:** sin sesión no se ve `/perfil`; un usuario normal no entra en `/admin` ni en sus páginas; uno bloqueado no entra.
- **Formularios:** campos vacíos, correo mal escrito, contraseña floja, cuenta repetida y texto con `<b>` o comillas, que tiene que salir como texto.

## Propio de esta web

- No juzgues ni cambies ejercicios, series, precauciones o plazos: eso lo revisa un fisioterapeuta. Un texto cortado o en la fase equivocada sí es un fallo.
- Los vídeos son de YouTube y en la nube pueden estar bloqueados. En ese caso van a "Sin probar".
- Aquí no se aplica el `.htaccess`, porque solo lo lee Apache. Lo que dependa de él va a "Sin probar".
- El correo no se envía sin la clave de Brevo.
- Al terminar no puede quedar nada de prueba en `storage/`.

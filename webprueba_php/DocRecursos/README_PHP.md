# Plan de recuperacion en PHP

Esta carpeta contiene la version PHP limpia del proyecto Java/Spring.

## Requisitos

- PHP 8.1 o superior.
- Extension `pdo_mysql`.
- MySQL en marcha.

## Configuracion MySQL

La aplicacion usa estas variables si existen:

- `MYSQL_HOST` o `MYSQLHOST`, por defecto `localhost`.
- `MYSQL_PORT` o `MYSQLPORT`, por defecto `3306`.
- `MYSQL_DATABASE` o `MYSQLDATABASE`, por defecto `webprueba`.
- `MYSQL_USER` o `MYSQLUSER`, por defecto `root`.
- `MYSQL_PASSWORD` o `MYSQLPASSWORD`, por defecto vacio.

Tambien puedes configurar el administrador inicial:

- `ADMIN_EMAIL`, por defecto `admin@webprueba.local`.
- `ADMIN_PASSWORD`, por defecto `admin123`.

Al abrir la web por primera vez se crean las tablas necesarias.

## Acceso inicial

- Email: `admin@webprueba.local`
- Contrasena: `admin123`

Cambia esa contrasena desde el panel o usando una variable `ADMIN_PASSWORD` segura antes de publicar la web.

## Carpetas utiles

- `index.php`: entrada principal y rutas.
- `app/bootstrap.php`: conexion, tablas, sesiones y utilidades.
- `assets`, `images`, `DocRecursos`: recursos copiados del proyecto original.

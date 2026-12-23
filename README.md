Plan de recuperación — Aplicación web en PHP

- **Web en vivo:** https://web-recuperacion.infinityfree.me/index

Aplicación web para seguir un plan de recuperación por fases: cualquier visitante accede, sin registrarse, a un visor de ejercicios en vídeo organizados en fases (0–9),
con la ficha de cada ejercicio (objetivo, series y precauciones), los criterios para pasar de fase y su progreso.

Estado: en desarrollo 

Funcionalidades

Usuarios

Registro con validación de datos y contraseña segura
Confirmación de email y recuperación / restablecimiento de contraseña por correo
Contenido libre sin registrarse; la cuenta sirve para guardar el progreso (ejercicios hechos) en todos los dispositivos
Sin cuenta, el progreso se guarda en el navegador y se pasa a la cuenta al iniciar sesión
Perfil de usuario

Contenido

Visor de ejercicios en vídeo organizado por fases
Ficha de cada ejercicio: objetivo, series/repeticiones y precauciones
Criterios para avanzar a la siguiente fase y seguimiento del progreso
Secciones de consejos, recursos descargables y buscador
Presentación con preguntas frecuentes y formulario de contacto

Administración

Panel de administración protegido por rol
Gestión de usuarios (activar / bloquear) y progreso de cada usuario por fase
Bandeja de mensajes de contacto con archivado
Modo mantenimiento activable desde el panel
Tecnologías
Capa	Tecnología
Backend	PHP 8 (strict_types)
Base de datos	MySQL con PDO y consultas preparadas
Frontend	HTML, CSS, JavaScript, Font Awesome
Servidor	Apache (.htaccess)
Email	API de Brevo
Hosting	InfinityFree
Aspectos técnicos
Router propio en index.php con rutas públicas, solo con sesión y de administración
Progreso guardado en MySQL (tabla progreso) mediante peticiones fetch con token CSRF
Seguridad: protección CSRF, contraseñas con password_hash, consultas preparadas contra inyección SQL, límite de intentos de inicio de sesión y tokens aleatorios para confirmación de email y restablecimiento de contraseña
Configuración separada del código: las credenciales van en app/config.php, que no se sube al repositorio (se incluye config.example.php como plantilla)
Creación automática de tablas la primera vez que se abre la aplicación
Contenido editable sin tocar la lógica: fases, vídeos y recursos se definen en app/videos.php
Migración: versión rehecha en PHP a partir de un proyecto anterior en Java / Spring
Estructura
webprueba_php/
├── index.php            # Punto de entrada, rutas y páginas
├── app/
│   ├── bootstrap.php    # Conexión, tablas, sesiones y utilidades
│   ├── config.example.php
│   ├── videos.php       # Fases, ejercicios y recursos
│   └── historia.php     # Página /historia (oculta hasta poner 'publica' => true)
├── assets/              # CSS, JS e imágenes
├── DocRecursos/         # Documentos descargables
└── storage/sessions/    # Sesiones de PHP
Despliegue automático

Cada cambio que entra en la rama main se sube solo a InfinityFree por FTP (.github/workflows/desplegar.yml). Hace falta crear una vez los secretos FTP_SERVER, FTP_USERNAME y FTP_PASSWORD en Settings > Secrets and variables > Actions.

Instalación en local
Requisitos: PHP 8.1+ con la extensión pdo_mysql y un servidor MySQL.
Copia app/config.example.php como app/config.php y rellena los datos de MySQL, el administrador inicial y el email.
Sirve la carpeta webprueba_php con Apache (o php -S localhost:8000 para pruebas).
Abre la web: las tablas se crean solas y se genera el administrador con los datos de config.php.

Aarón Hernández — Estudiante de 2º de Desarrollo de Aplicaciones Web GitHub

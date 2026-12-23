<?php
// Pagina "Historia" (/historia): la historia de la persona que hace la recuperacion.
//
// PUBLICAR: mientras 'publica' sea false, la pagina y la foto de la portada solo
// las ve un administrador con la sesion iniciada (con un aviso de borrador).
// Cualquier otra persona recibe un 404, como si no existiera.
// Al ponerla a true, la ve todo el mundo (sin registrarse) y sale en el menu.
// Antes de publicarla, confirma con el protagonista que esta de acuerdo con el
// texto y la foto: es informacion de salud y queda a la vista de cualquiera.
//
// FOTO: sube la imagen a la ruta de 'foto' (JPG o WebP, unos 1200 px de ancho).
// Si no existe, se muestra un recuadro con el texto "Foto pendiente".
//
// 'fase_actual': numero de fase (0-9) en la que esta ahora, o null para no mostrarlo.
// Los textos entre [corchetes] son de ejemplo: cambialos por los reales.

return [
    'publica' => false,
    'nombre' => '[Nombre]',
    'foto' => '/assets/img/historia.jpg',
    'foto_alt' => '[Nombre] haciendo un ejercicio de su recuperación',
    'subtitulo' => '[Una frase sobre él: quién es y qué deporte practica.]',
    'fase_actual' => null,
    'secciones' => [
        [
            'titulo' => 'Quién es',
            'parrafos' => [
                '[Presentación breve: edad o etapa de su vida, deporte, equipo, a qué se dedica.]',
            ],
        ],
        [
            'titulo' => 'La lesión',
            'parrafos' => [
                '[Cómo y cuándo se lesionó, contado con sus palabras.]',
                '[Qué sintió en ese momento y cómo le llegó el diagnóstico.]',
            ],
        ],
        [
            'titulo' => 'El proceso',
            'parrafos' => [
                '[La operación, los primeros días y lo que más le está costando.]',
            ],
        ],
        [
            'titulo' => 'Por qué esta web',
            'parrafos' => [
                '[Para ordenar su recuperación y ayudar a otras personas que pasen por lo mismo.]',
            ],
        ],
    ],
];

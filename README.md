# GeneratePress-PHL
Tema hijo de WordPress con estructura organizada de resources.
Versión 1.0

## Instalación
1. Descargar e instalar tema GeneratePress
2. Descargar e instalar este tema hijo en `/wp-content/themes/`
3. Activar el tema desde el administrador de WordPress

## Uso
Agrega tus archivos personalizados en las carpetas correspondientes dentro de `/resources/`,
    se incluirán de manera automática (salvo imágenes). En producción los CSS y los JS se **combinan** en un único fichero cada uno, sin minimizar;
    el combinado se regenera solo cuando cambia la fecha o el tamaño de algún archivo y se guarda en `/wp-content/uploads/PHL-cache/`.
Mantener sin tocar los archivos `PHL-*` porque podrían ser cambiados en la siguiente versión.

Activa o desactiva el debug desde `theme.config.php` usando `assets.debug_mode`.

La configuracion general del tema esta en `theme.config.php`.
Desde ahi puedes activar/desactivar la combinacion de assets, el modo debug,
la limpieza de cache y los estilos base que se eliminan de WordPress, GeneratePress y Elementor.

Utiliza `/assets/` y el resto de estructura del tema padre de generatepress para sobrescribirle.

Hay algunos recursos en `/examples/` que puedes utilizar para copiarlos a `/resources/`

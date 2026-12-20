<?php

// FUNCIONES GENERALES
// ===========================
function phl_theme_config($key = null, $default = null) {
    static $config = null;

    if ($config === null) {
        $config_file = get_stylesheet_directory() . '/theme.config.php';
        $config = file_exists($config_file) ? require $config_file : array();

        if (!is_array($config)) {
            $config = array();
        }

        $config = apply_filters('phl_theme_config', $config);
    }

    if ($key === null) {
        return $config;
    }

    $value = $config;

    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }

        $value = $value[$part];
    }

    return $value;
}

function phl_is_development_mode() {
    $debug_mode = phl_theme_config('assets.debug_mode', false);

    return $debug_mode ||
        (defined('WP_DEBUG') && WP_DEBUG) ||
        (defined('WP_ENV') && WP_ENV !== 'production');
}

// Funcion para comprobar si un plugin esta activo.
function phl_plugin_activo($plugin) {
    return in_array($plugin, apply_filters('active_plugins', (array) get_option('active_plugins', array())), true) ||
        (is_multisite() && array_key_exists($plugin, (array) get_site_option('active_sitewide_plugins', array())));
}

// Limpiar archivos combinados antiguos periodicamente en /uploads/PHL-cache/.
function phl_clean_old_combined_cache() {
    $upload_dir = wp_upload_dir();
    $base_cache_dir = trailingslashit($upload_dir['basedir']) . 'PHL-cache/';

    if (!is_dir($base_cache_dir)) {
        return;
    }

    $subdirectories = glob($base_cache_dir . '*', GLOB_ONLYDIR);

    foreach ($subdirectories as $directory) {
        $files = glob($directory . '/PHL-combined-*');
        // Solo combinados terminados (.css/.js), nunca los temporales de una escritura en curso.
        $files = array_filter($files, function($file) {
            return is_file($file) && preg_match('/\\.(css|js)$/', $file);
        });

        $max_files = (int) phl_theme_config('cache.max_combined_files', 5);

        // Temporales de escrituras que no terminaron (más de una hora).
        foreach (glob($directory . '/PHL-combined-*.tmp*') as $temp_file) {
            if (is_file($temp_file) && filemtime($temp_file) < time() - HOUR_IN_SECONDS) {
                @unlink($temp_file);
            }
        }

        if (count($files) > $max_files) {
            usort($files, function($a, $b) {
                return filemtime($a) - filemtime($b);
            });

            $files_to_delete = count($files) - $max_files;

            for ($i = 0; $i < $files_to_delete; $i++) {
                unlink($files[$i]);
            }

            error_log('PHL Cache: Limpiados ' . $files_to_delete . ' archivos antiguos en ' . basename($directory));
        }
    }
}

add_action('wp', function() {
    $probability = (int) phl_theme_config('cache.cleanup_probability', 1);

    if ($probability > 0 && mt_rand(1, 100) <= $probability) {
        phl_clean_old_combined_cache();
    }
});

// FUNCIONES AUXILIARES DE ASSETS
// ==============================
// Ruta y URL de la caché de combinados, sin tocar el disco.
function phl_combined_cache_location($type) {
    $upload_dir = wp_upload_dir(null, false);

    return array(
        'path' => trailingslashit($upload_dir['basedir']) . 'PHL-cache/' . $type . '/',
        'url'  => trailingslashit($upload_dir['baseurl']) . 'PHL-cache/' . $type . '/',
    );
}

// Crea el directorio de caché y sus ficheros de protección. Solo se llama al generar un combinado.
function phl_prepare_combined_cache_dir($type) {
    $cache = phl_combined_cache_location($type);
    $cache_dir = $cache['path'];

    wp_mkdir_p($cache_dir);

    if (!file_exists($cache_dir . 'index.php')) {
        file_put_contents($cache_dir . 'index.php', '<?php // Silence is golden');
    }

    $htaccess_path = $cache_dir . '.htaccess';
    $htaccess_content = "Options -Indexes\n";

    if (!file_exists($htaccess_path) || file_get_contents($htaccess_path) !== $htaccess_content) {
        file_put_contents($htaccess_path, $htaccess_content);
    }

    return $cache;
}

function phl_get_asset_files($directory, $extension) {
    if (!is_dir($directory)) {
        return array();
    }

    $files = array_filter(scandir($directory), function($file) use ($directory, $extension) {
        return is_file($directory . $file) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === $extension;
    });

    sort($files, SORT_NATURAL | SORT_FLAG_CASE);

    return $files;
}

// Combina en un único fichero todos los archivos de un tipo (sin minificar).
// En cada visita solo se consulta la fecha y el tamaño de los archivos: el contenido
// se lee y se escribe únicamente cuando alguno cambia (nueva huella => nuevo fichero).
function phl_combine_assets($directory, $extension) {
    $files = phl_get_asset_files($directory, $extension);

    if (empty($files)) {
        return false;
    }

    $fingerprint = '';
    foreach ($files as $file) {
        $path = $directory . $file;
        $fingerprint .= $file . '|' . filemtime($path) . '|' . filesize($path) . "\n";
    }

    $version = md5($fingerprint);
    $combined_filename = 'PHL-combined-' . $version . '.' . $extension;
    $cache = phl_combined_cache_location($extension);
    $combined_path = $cache['path'] . $combined_filename;

    if (!file_exists($combined_path)) {
        $combined_content = '';
        foreach ($files as $file) {
            $combined_content .= "/* === $file === */\n" . file_get_contents($directory . $file) . "\n";
        }

        $cache = phl_prepare_combined_cache_dir($extension);

        // Escritura atómica: se escribe en un temporal y se renombra, para que ninguna
        // visita simultánea reciba el fichero a medias.
        $temp_path = $combined_path . '.' . uniqid('tmp', true);
        if (file_put_contents($temp_path, $combined_content, LOCK_EX) === false) {
            return false;
        }
        if (!rename($temp_path, $combined_path)) {
            @unlink($temp_path);
            return false;
        }
    }

    return array(
        'url'     => $cache['url'] . $combined_filename,
        'version' => $version,
    );
}

// Se mantienen por compatibilidad.
function phl_combine_css($css_dir) {
    return phl_combine_assets($css_dir, 'css');
}

// FUNCIONES AUXILIARES de FUENTES
// ===============================
function phl_get_font_format($extension) {
    $formats = array(
        'woff'  => 'woff',
        'woff2' => 'woff2',
        'ttf'   => 'truetype',
        'otf'   => 'opentype',
        'eot'   => 'embedded-opentype',
    );

    return $formats[$extension] ?? 'truetype';
}

function phl_detect_font_weight_style($font_name) {
    $weight = 400;
    $style = 'normal';
    $lower_name = strtolower($font_name);

    if (strpos($lower_name, 'thin') !== false) {
        $weight = 100;
    } elseif (strpos($lower_name, 'extralight') !== false || strpos($lower_name, 'ultralight') !== false) {
        $weight = 200;
    } elseif (strpos($lower_name, 'light') !== false) {
        $weight = 300;
    } elseif (strpos($lower_name, 'regular') !== false || strpos($lower_name, 'normal') !== false || strpos($lower_name, 'book') !== false) {
        $weight = 400;
    } elseif (strpos($lower_name, 'medium') !== false) {
        $weight = 500;
    } elseif (strpos($lower_name, 'semibold') !== false || strpos($lower_name, 'demi') !== false) {
        $weight = 600;
    } elseif (strpos($lower_name, 'bold') !== false) {
        $weight = 700;
    } elseif (strpos($lower_name, 'extrabold') !== false || strpos($lower_name, 'ultrabold') !== false) {
        $weight = 800;
    } elseif (strpos($lower_name, 'black') !== false || strpos($lower_name, 'heavy') !== false) {
        $weight = 900;
    }

    if (strpos($lower_name, 'italic') !== false) {
        $style = 'italic';
    } elseif (strpos($lower_name, 'oblique') !== false) {
        $style = 'oblique';
    }

    return array(
        'weight' => $weight,
        'style'  => $style,
    );
}

// FUNCIONES AUXILIARES de JS
// ==========================
function phl_combine_js($js_dir) {
    return phl_combine_assets($js_dir, 'js');
}

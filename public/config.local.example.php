<?php
// Copia este archivo como config.local.php y llena los datos del hosting.
// En GitHub Actions este archivo se genera solo a partir de los secretos del repositorio.
return [
    'APP_ENV'     => 'production',
    'DB_HOST'     => 'sqlXXX.infinityfree.com',
    'DB_PORT'     => '3306',
    'DB_USER'     => 'if0_XXXXXXXX',
    'DB_PASS'     => 'contraseña-de-la-base',
    'DB_NAME'     => 'if0_XXXXXXXX_escudo',
    'APP_KEY'     => 'una-cadena-larga-y-aleatoria-de-al-menos-40-caracteres',
    'SETUP_TOKEN' => 'token-para-ejecutar-setup',
];

<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    | Disco de los archivos que cruzan entre el portal ciudadano (nube) y el panel
    | del personal (servidor de la municipalidad): los sustentos que sube el
    | ciudadano y los documentos firmados ya publicados. En desarrollo y en las
    | pruebas es el disco local; en el despliegue es "azure" (Blob Storage).
    */
    'compartido' => env('ARCHIVOS_COMPARTIDOS_DISCO', 'local'),

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Azure Blob Storage, contenedor privado. Solo se usa con ARCHIVOS_COMPARTIDOS_DISCO=azure.
        'azure' => [
            'driver' => 'azure-storage-blob',
            'connection_string' => env('AZURE_STORAGE_CONNECTION_STRING'),
            'container' => env('AZURE_STORAGE_CONTAINER', 'documentos'),
            'throw' => true,
        ],
    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],
];

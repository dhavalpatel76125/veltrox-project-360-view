<?php

return [
    // Public address of client projects. Must be a different host from the admin panel (APP_URL).
    'projects_url' => rtrim(env('PROJECTS_URL', 'http://127.0.0.1:8001'), '/'),

    // Holds live/ (what the web server shows), versions/ and uploads/ (unfinished uploads).
    'sites_path' => env('SITES_PATH') ?: storage_path('sites'),

    'keep_versions' => (int) env('KEEP_VERSIONS', 5),

    'max_files' => 3000,
    'max_total_bytes' => (int) env('MAX_UPLOAD_MB', 500) * 1024 * 1024,

    // Files are sent in pieces of this size, so PHP and Nginx upload limits stay small.
    'chunk_bytes' => 4 * 1024 * 1024,

    'reserved_slugs' => ['admin', 'api', 'assets', 'login', 'www'],

    // Only these file types go online. Everything else in the folder is skipped.
    'allowed_extensions' => [
        'html', 'htm', 'css', 'js', 'mjs', 'json', 'map', 'xml', 'txt', 'csv', 'webmanifest', 'wasm',
        'svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'avif', 'ico', 'bmp',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
        'mp4', 'webm', 'mov', 'm4v', 'mp3', 'wav', 'ogg', 'm4a', 'vtt', 'srt',
        'pdf',
        'glb', 'gltf', 'bin', 'obj', 'mtl', 'fbx', 'stl', 'ply', 'drc', 'usdz', 'splat', 'hdr', 'exr', 'ktx2', 'basis',
    ],
];

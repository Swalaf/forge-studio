<?php

return [
    // Largest product/release ZIP that sellers can upload, in megabytes.
    // PHP (upload_max_filesize, post_max_size) and Nginx (client_max_body_size)
    // must allow at least this much too.
    'max_zip_mb' => (int) env('MAX_ZIP_UPLOAD_MB', 250),
];

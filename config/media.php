<?php

return [
    'disk' => env('MEDIA_DISK', 'public'),
    'image_max_kb' => (int) env('MEDIA_IMAGE_MAX_KB', 5120),
];

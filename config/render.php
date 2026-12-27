<?php

return [
    // Programs that turn marked floor plans into photos and 3D models. The website itself does not need them.
    'blender' => env('BLENDER_PATH', 'blender'),
    'node' => env('NODE_BINARY', 'node'),
];

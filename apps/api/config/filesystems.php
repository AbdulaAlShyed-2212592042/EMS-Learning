<?php

return [
    'default' => 'private',
    'disks' => [
        'private' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'throw' => true,
            'report' => true,
        ],
    ],
];

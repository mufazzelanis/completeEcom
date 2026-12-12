<?php

// Only what differs from the package defaults (vendor/maatwebsite/excel/config/excel.php).
return [
    'value_binder' => [
        'default' => App\Support\SafeValueBinder::class,
    ],
];

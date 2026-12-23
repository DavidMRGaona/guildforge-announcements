<?php

declare(strict_types=1);

return [
    'popup_views' => [
        'label' => 'Ventanas emergentes que has visto',
        'category' => 'Qué ventanas emergentes se te han mostrado y cuáles has cerrado, y cuándo',
        'purpose' => 'No volver a mostrarte en otro dispositivo una ventana que ya has visto',
        'fields' => [
            'last_shown_at' => 'Última vez que se mostró',
            'dismissed_at' => 'La cerraste',
        ],
    ],
];

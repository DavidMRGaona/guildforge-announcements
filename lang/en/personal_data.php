<?php

declare(strict_types=1);

return [
    'popup_views' => [
        'label' => 'Popup windows you have seen',
        'category' => 'Which popup windows you were shown and which you closed, and when',
        'purpose' => 'Not showing you again on another device a window you have already seen',
        'fields' => [
            'last_shown_at' => 'Last time it was shown',
            'dismissed_at' => 'You closed it',
        ],
    ],
];

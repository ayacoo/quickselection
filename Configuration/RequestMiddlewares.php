<?php

declare(strict_types=1);

use Ayacoo\Quickselection\Middleware\LegacyUserSettingRegistration;

return [
    'backend' => [
        // TYPO3 v13 only, after the ext_tables.php files are loaded (see the class)
        'ayacoo/quickselection/legacy-user-setting' => [
            'target' => LegacyUserSettingRegistration::class,
            'after' => [
                'typo3/cms-backend/backend-routing',
            ],
        ],
    ],
];

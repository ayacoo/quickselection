<?php

declare(strict_types=1);

use Ayacoo\Quickselection\Controller\QuickSelectionController;

return [
    'quickselection_items' => [
        'path' => '/quickselection/items',
        'target' => QuickSelectionController::class . '::itemsAction',
    ],
];

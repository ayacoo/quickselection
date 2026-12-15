<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Quick Selection',
    'description' => 'Quick selection in the record edit form: jump between content elements of a column or records of a folder via a list or previous/next buttons',
    'category' => 'be',
    'author' => 'Guido Schmechel',
    'author_email' => 'info@ayacoo.de',
    'state' => 'stable',
    'version' => '0.9.0',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.6.99',
            'typo3' => '13.4.0-14.3.99',
            'backend' => '13.4.0-14.3.99',
        ],
        'conflicts' => [],
    ],
];

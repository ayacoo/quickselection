<?php

declare(strict_types=1);

use Ayacoo\Quickselection\Form\TableItemsProvider;
use Ayacoo\Quickselection\Permission\TablePermission;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Tables that get the quick selection in addition to tt_content (see TablePermission)
ExtensionManagementUtility::addTCAcolumns('be_groups', [
    TablePermission::FIELD => [
        'label' => 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:permission.tables',
        'description' => 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:permission.tables.description',
        'config' => [
            'type' => 'select',
            'renderType' => 'selectCheckBox',
            'itemsProcFunc' => TableItemsProvider::class . '->addTables',
            'sortItems' => [
                'label' => 'asc',
            ],
        ],
    ],
]);
// Tab "Record Permissions", after the languages
ExtensionManagementUtility::addToAllTCAtypes('be_groups', TablePermission::FIELD, '', 'after:allowed_languages');

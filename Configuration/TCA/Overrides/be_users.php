<?php

declare(strict_types=1);

use Ayacoo\Quickselection\Form\TableItemsProvider;
use Ayacoo\Quickselection\Navigation\SiblingFinder;
use Ayacoo\Quickselection\Permission\TablePermission;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Tables that get the quick selection in addition to tt_content (see TablePermission)
ExtensionManagementUtility::addTCAcolumns('be_users', [
    TablePermission::FIELD => [
        'label' => 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:permission.tables',
        'description' => 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:permission.tables.description.user',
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
// Editors: tab "Record Permissions", after the languages
ExtensionManagementUtility::addToAllTCAtypes('be_users', TablePermission::FIELD, '0', 'after:allowed_languages');
// Administrators (no permission tabs): tab "Options", after the file mounts
ExtensionManagementUtility::addToAllTCAtypes('be_users', TablePermission::FIELD, '1', 'after:file_mountpoints');

// User setting (User Settings > Personalization): list and navigate the content elements of
// grids (EXT:container) together with the column of the grid. Off unless the user enables it.
// TYPO3 v14.2+; in v13 the middleware LegacyUserSettingRegistration adds it.
if (ExtensionManagementUtility::isLoaded('container') && method_exists(ExtensionManagementUtility::class, 'addUserSetting')) {
    ExtensionManagementUtility::addUserSetting(
        SiblingFinder::USER_SETTING_GRID_CONTENT,
        [
            'label' => 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:userSettings.includeGridContent',
            'description' => 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:userSettings.includeGridContent.description',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
            ],
        ],
        'after:titleLen'
    );
}

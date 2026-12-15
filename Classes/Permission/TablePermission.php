<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Permission;

use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Tables that get the quick selection for a backend user: content elements (tt_content) always,
 * further tables if they are enabled in the user record or in one of its groups (subgroups
 * included) in the field "tx_quickselection_tables". Like the other group permissions, the
 * values of the user and of all groups are merged.
 *
 * The permission "Tables (modify)" of the user still applies on top of this.
 */
final readonly class TablePermission
{
    /**
     * Field in be_users and be_groups
     */
    public const FIELD = 'tx_quickselection_tables';

    /**
     * Tables every backend user gets the quick selection for
     */
    public const DEFAULT_TABLES = ['tt_content'];

    public function isEnabled(BackendUserAuthentication $backendUser, string $table): bool
    {
        return in_array($table, $this->getEnabledTables($backendUser), true);
    }

    /**
     * @return list<string>
     */
    public function getEnabledTables(BackendUserAuthentication $backendUser): array
    {
        $values = [(string)($backendUser->user[self::FIELD] ?? '')];
        foreach ($backendUser->userGroups as $group) {
            $values[] = (string)($group[self::FIELD] ?? '');
        }
        $tables = self::DEFAULT_TABLES;
        foreach ($values as $value) {
            array_push($tables, ...GeneralUtility::trimExplode(',', $value, true));
        }
        return array_values(array_unique($tables));
    }
}

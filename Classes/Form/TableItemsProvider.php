<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Form;

use Ayacoo\Quickselection\Compatibility\Typo3Compatibility;
use Ayacoo\Quickselection\Permission\TablePermission;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Items of the field "tx_quickselection_tables" (be_users, be_groups): all tables an editor can
 * be given access to, like the core field "Tables (modify)" offers them. Left out are
 * "admin only" and read-only tables, tables hidden in the backend (e.g. inline child records
 * such as file references) and the tables that always get the quick selection (tt_content).
 */
final readonly class TableItemsProvider
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private IconFactory $iconFactory,
    ) {}

    /**
     * @param array{items?: list<array<string, mixed>>} $parameters
     */
    public function addTables(array &$parameters): void
    {
        foreach ($this->tcaSchemaFactory->all() as $table => $schema) {
            if (in_array($table, TablePermission::DEFAULT_TABLES, true)
                || $schema->hasCapability(TcaSchemaCapability::AccessAdminOnly)
                || $schema->hasCapability(TcaSchemaCapability::AccessReadOnly)
                || $schema->hasCapability(TcaSchemaCapability::HideInUi)
            ) {
                continue;
            }
            $parameters['items'][] = [
                'label' => $schema->getTitle() ?: $table,
                'value' => $table,
                'icon' => Typo3Compatibility::getTableIconIdentifier($this->iconFactory, $schema),
            ];
        }
    }
}

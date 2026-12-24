<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Form;

use Ayacoo\Quickselection\Form\TableItemsProvider;
use Ayacoo\Quickselection\Permission\TablePermission;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class TableItemsProviderTest extends AbstractQuickSelectionTestCase
{
    #[Test]
    public function tablesForEditorsAreOffered(): void
    {
        $tables = array_column($this->getItems(), 'value');

        self::assertContains('pages', $tables);
        self::assertContains('sys_category', $tables);
        self::assertContains('fe_groups', $tables);
    }

    /**
     * @return iterable<string, array{table: string}>
     */
    public static function excludedTablesDataProvider(): iterable
    {
        yield 'always enabled' => ['table' => 'tt_content'];
        yield 'admin only' => ['table' => 'be_users'];
        yield 'hidden in the backend' => ['table' => 'sys_file_reference'];
    }

    #[Test]
    #[DataProvider('excludedTablesDataProvider')]
    public function otherTablesAreNotOffered(string $table): void
    {
        self::assertNotContains($table, array_column($this->getItems(), 'value'));
    }

    #[Test]
    public function itemsHaveLabelAndIcon(): void
    {
        foreach ($this->getItems() as $item) {
            self::assertNotSame('', $item['label'], $item['value']);
            self::assertNotSame('', $item['icon'], $item['value']);
        }
    }

    #[Test]
    public function existingItemsAreKept(): void
    {
        $existing = ['label' => 'Existing', 'value' => 'existing'];

        self::assertSame($existing, $this->getItems([$existing])[0]);
    }

    #[Test]
    #[DataProvider('userTablesDataProvider')]
    public function fieldIsAvailableForUsersAndGroups(string $table): void
    {
        self::assertSame(
            TableItemsProvider::class . '->addTables',
            $GLOBALS['TCA'][$table]['columns'][TablePermission::FIELD]['config']['itemsProcFunc'] ?? null
        );
        foreach ($GLOBALS['TCA'][$table]['types'] as $type => $configuration) {
            self::assertStringContainsString(TablePermission::FIELD, $configuration['showitem'], $table . ', type ' . $type);
        }
    }

    /**
     * @return iterable<string, array{table: string}>
     */
    public static function userTablesDataProvider(): iterable
    {
        yield 'backend users' => ['table' => 'be_users'];
        yield 'backend user groups' => ['table' => 'be_groups'];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private function getItems(array $items = []): array
    {
        $parameters = ['items' => $items];
        $this->get(TableItemsProvider::class)->addTables($parameters);
        return $parameters['items'];
    }
}

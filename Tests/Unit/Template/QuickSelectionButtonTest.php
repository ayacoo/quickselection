<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Unit\Template;

use Ayacoo\Quickselection\Template\QuickSelectionButton;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class QuickSelectionButtonTest extends UnitTestCase
{
    #[Test]
    public function buttonIsValidWithLabel(): void
    {
        self::assertTrue((new QuickSelectionButton('3 / 12', '', []))->isValid());
    }

    #[Test]
    public function buttonIsInvalidWithoutLabel(): void
    {
        self::assertFalse((new QuickSelectionButton(' ', 'Title', []))->isValid());
    }

    /**
     * The JavaScript module depends on these classes and attributes
     */
    #[Test]
    public function renderReturnsDropdownToggleWithEmptyMenu(): void
    {
        $result = (new QuickSelectionButton('3 / 12', 'Content element 3 of 12', [
            'data-quickselection-items-url' => '/typo3/ajax/quickselection/items?uid=1',
        ]))->render();

        self::assertStringContainsString('t3js-quickselection-toggle', $result);
        self::assertStringContainsString('data-bs-toggle="dropdown"', $result);
        self::assertStringContainsString('title="Content element 3 of 12"', $result);
        self::assertStringContainsString('data-quickselection-items-url="/typo3/ajax/quickselection/items?uid=1"', $result);
        self::assertStringContainsString('>3 / 12</button>', $result);
        self::assertMatchesRegularExpression('#<div class="[^"]*quickselection-menu"></div>#', $result);
    }

    #[Test]
    public function renderEscapesLabelTitleAndAttributes(): void
    {
        $result = (new QuickSelectionButton('<b>label</b>', '"><b>title</b>', [
            'data-quickselection-url-template' => '"><b>data</b>',
        ]))->render();

        self::assertStringNotContainsString('<b>', $result);
        self::assertStringContainsString('&lt;b&gt;label&lt;/b&gt;', $result);
        self::assertStringContainsString('title="&quot;&gt;&lt;b&gt;title&lt;/b&gt;"', $result);
        self::assertStringContainsString('data-quickselection-url-template="&quot;&gt;&lt;b&gt;data&lt;/b&gt;"', $result);
    }

    #[Test]
    public function stringRepresentationIsTheRenderedButton(): void
    {
        $subject = new QuickSelectionButton('1 / 2', 'Title', []);

        self::assertSame($subject->render(), (string)$subject);
    }
}

<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Template;

use TYPO3\CMS\Backend\Template\Components\Buttons\ButtonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The position ("3 / 12") as dropdown toggle for the quick selection. Same markup as the
 * core DropDownButton, but with an empty menu: the JavaScript module loads the items when
 * the dropdown is opened.
 */
final readonly class QuickSelectionButton implements ButtonInterface
{
    /**
     * @param array<string, string> $dataAttributes
     */
    public function __construct(
        private string $label,
        private string $title,
        private array $dataAttributes,
    ) {}

    public function isValid(): bool
    {
        return trim($this->label) !== '';
    }

    public function getType(): string
    {
        return self::class;
    }

    public function render(): string
    {
        $attributes = [
            'type' => 'button',
            'class' => 'btn btn-sm btn-default dropdown-toggle t3js-quickselection-toggle',
            'data-bs-toggle' => 'dropdown',
            'data-bs-auto-close' => 'outside',
            'aria-expanded' => 'false',
            'aria-haspopup' => 'true',
            'title' => $this->title,
        ] + $this->dataAttributes;

        return '<div class="btn-group quickselection-dropdown">'
            . '<button ' . GeneralUtility::implodeAttributes($attributes, true) . '>' . htmlspecialchars($this->label) . '</button>'
            . '<div class="dropdown-menu dropdown-menu-end quickselection-menu"></div>'
            . '</div>';
    }

    public function __toString(): string
    {
        return $this->render();
    }
}

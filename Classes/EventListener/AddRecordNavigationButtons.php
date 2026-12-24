<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\EventListener;

use Ayacoo\Quickselection\Compatibility\Typo3Compatibility;
use Ayacoo\Quickselection\Navigation\NeighbourRecord;
use Ayacoo\Quickselection\Navigation\RecordNavigation;
use Ayacoo\Quickselection\Navigation\RecordNavigationResolver;
use Ayacoo\Quickselection\Template\QuickSelectionButton;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\ButtonInterface;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Adds "previous record", "position" and "next record" to the record edit views:
 *
 * - record_edit: the full edit form, buttons go into the doc header
 * - record_edit_contextual: the side panel of the page module (v14 only), which has no
 *   doc header; the JavaScript module renders the buttons into the panel header
 */
final readonly class AddRecordNavigationButtons
{
    private const LLL = 'LLL:EXT:quickselection/Resources/Private/Language/locallang.xlf:';

    private const ROUTE_FULL_FORM = 'record_edit';
    private const ROUTE_CONTEXTUAL = 'record_edit_contextual';

    private const JAVASCRIPT_MODULE = '@ayacoo/quickselection/quickselection.js';
    private const STYLESHEET = 'EXT:quickselection/Resources/Public/Css/quickselection.css';
    private const AJAX_ROUTE = 'ajax_quickselection_items';

    /**
     * Placeholder for the uid in the edit URL template used by the quick selection
     */
    private const UID_PLACEHOLDER = '___UID___';

    /**
     * Right-hand side, in front of the core buttons (history, info, ...)
     */
    private const BUTTON_POSITION = ButtonBar::BUTTON_POSITION_RIGHT;
    private const BUTTON_GROUP = 0;

    /**
     * Keyboard shortcuts handled by the JavaScript module, in aria-keyshortcuts notation
     */
    private const KEY_SHORTCUTS = [
        'previous' => 'Alt+PageUp',
        'next' => 'Alt+PageDown',
    ];

    public function __construct(
        private RecordNavigationResolver $resolver,
        private IconFactory $iconFactory,
        private UriBuilder $uriBuilder,
        private PageRenderer $pageRenderer,
    ) {}

    #[AsEventListener('quickselection/add-buttons')]
    public function __invoke(ModifyButtonBarEvent $event): void
    {
        $request = Typo3Compatibility::getRequest($event);
        if ($request === null) {
            return;
        }
        $routeName = $this->getRouteName($request);
        if ($routeName !== self::ROUTE_FULL_FORM && $routeName !== self::ROUTE_CONTEXTUAL) {
            return;
        }
        $record = $this->getSingleEditedRecord($request);
        if ($record === null) {
            return;
        }
        [$table, $uid] = $record;
        $navigation = $this->resolver->resolve($table, $uid, $this->getModule($request));
        if ($navigation === null) {
            return;
        }
        $this->pageRenderer->addCssFile(self::STYLESHEET);

        if ($routeName === self::ROUTE_CONTEXTUAL) {
            $this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction(
                JavaScriptModuleInstruction::create(self::JAVASCRIPT_MODULE)
                    ->invoke('initializeContextual', $this->getContextualConfiguration($request, $navigation, $table, $uid))
            );
            return;
        }

        $buttons = $event->getButtons();
        $buttons[self::BUTTON_POSITION][self::BUTTON_GROUP] = [
            $this->createNavigationButton($request, $navigation, $navigation->previous, 'previous'),
            $this->createQuickSelectionButton($request, $navigation, $uid),
            $this->createNavigationButton($request, $navigation, $navigation->next, 'next'),
        ];
        ksort($buttons[self::BUTTON_POSITION]);
        $event->setButtons($buttons);

        $this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction(
            JavaScriptModuleInstruction::create(self::JAVASCRIPT_MODULE)->invoke('initialize', $this->getJavaScriptLabels())
        );
    }

    /**
     * The module the editing was started from: decides e.g. whether hidden content elements count
     */
    private function getModule(ServerRequestInterface $request): string
    {
        return $this->getStringParameter($request, 'module');
    }

    /**
     * Query parameter as string, empty if it is missing or an array ("module[]=...")
     */
    private function getStringParameter(ServerRequestInterface $request, string $name): string
    {
        $value = $request->getQueryParams()[$name] ?? '';
        return is_array($value) ? '' : (string)$value;
    }

    private function getRouteName(ServerRequestInterface $request): ?string
    {
        $route = $request->getAttribute('route');
        return $route instanceof Route ? $route->getOption('_identifier') : null;
    }

    /**
     * Only a single, already persisted record qualifies: "edit[tt_content][123]=edit".
     * New records and multi-record editing are ignored.
     *
     * @return array{0: string, 1: int}|null
     */
    private function getSingleEditedRecord(ServerRequestInterface $request): ?array
    {
        $editConf = $request->getQueryParams()['edit'] ?? null;
        if (!is_array($editConf) || count($editConf) !== 1) {
            return null;
        }
        $table = (string)array_key_first($editConf);
        $commands = $editConf[$table];
        if (!is_array($commands) || count($commands) !== 1) {
            return null;
        }
        $uid = array_key_first($commands);
        if (($commands[$uid] ?? '') !== 'edit' || !MathUtility::canBeInterpretedAsInteger($uid)) {
            return null;
        }
        return [$table, (int)$uid];
    }

    private function createNavigationButton(
        ServerRequestInterface $request,
        RecordNavigation $navigation,
        ?NeighbourRecord $target,
        string $direction
    ): ButtonInterface {
        $button = Typo3Compatibility::createGenericButton()
            ->setTag('button')
            ->setLabel($this->translate('button.' . $direction))
            ->setShowLabelText(false)
            ->setIcon($this->iconFactory->getIcon($this->getIconIdentifier($direction), IconSize::SMALL));

        if ($target === null) {
            return Typo3Compatibility::disableButton(
                $button->setTitle($this->translate('button.' . $direction . '.none'))
            );
        }

        return $button
            ->setTitle($this->getButtonTitle($target, $direction))
            ->setClasses('t3js-quickselection')
            ->setAttributes([
                'data-quickselection-url' => $this->buildEditUrl($request, self::ROUTE_FULL_FORM, $navigation->table, $target->uid),
                'data-quickselection-direction' => $direction,
                'aria-keyshortcuts' => self::KEY_SHORTCUTS[$direction],
            ]);
    }

    private function createQuickSelectionButton(ServerRequestInterface $request, RecordNavigation $navigation, int $uid): ButtonInterface
    {
        $quickSelection = $this->getQuickSelectionConfiguration($request, $navigation, $uid, self::ROUTE_FULL_FORM);
        return new QuickSelectionButton(
            label: $this->getPositionLabel($navigation),
            title: $this->getQuickSelectionTitle($navigation),
            dataAttributes: [
                'data-quickselection-items-url' => $quickSelection['url'],
                'data-quickselection-url-template' => $quickSelection['urlTemplate'],
            ],
        );
    }

    /**
     * @return array{url: string, urlTemplate: string}
     */
    private function getQuickSelectionConfiguration(ServerRequestInterface $request, RecordNavigation $navigation, int $uid, string $routeName): array
    {
        return [
            'url' => (string)$this->uriBuilder->buildUriFromRoute(self::AJAX_ROUTE, [
                'table' => $navigation->table,
                'uid' => $uid,
                'module' => $this->getModule($request),
            ]),
            'urlTemplate' => $this->buildEditUrl($request, $routeName, $navigation->table, self::UID_PLACEHOLDER),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getContextualConfiguration(ServerRequestInterface $request, RecordNavigation $navigation, string $table, int $uid): array
    {
        $configuration = [
            'record' => $table . ':' . $uid,
            'labels' => $this->getJavaScriptLabels(),
            'position' => [
                'label' => $this->getPositionLabel($navigation),
                'title' => $this->getQuickSelectionTitle($navigation),
            ],
            'quick' => $this->getQuickSelectionConfiguration($request, $navigation, $uid, self::ROUTE_CONTEXTUAL),
        ];
        foreach (['previous' => $navigation->previous, 'next' => $navigation->next] as $direction => $target) {
            $configuration[$direction] = [
                'icon' => $this->getIconIdentifier($direction),
                'label' => $this->translate('button.' . $direction),
                'title' => $target === null ? $this->translate('button.' . $direction . '.none') : $this->getButtonTitle($target, $direction),
                'url' => $target === null ? null : $this->buildEditUrl($request, self::ROUTE_CONTEXTUAL, $navigation->table, $target->uid),
                'keyShortcut' => self::KEY_SHORTCUTS[$direction],
            ];
        }
        return $configuration;
    }

    /**
     * Keeps the context of the current form: where "Close" leads to, the module and a column selection.
     */
    private function buildEditUrl(ServerRequestInterface $request, string $routeName, string $table, int|string $uid): string
    {
        $parameters = [
            'edit' => [$table => [$uid => 'edit']],
        ];
        // The request argument exists since v14, v13 ignores it
        $returnUrl = GeneralUtility::sanitizeLocalUrl($this->getStringParameter($request, 'returnUrl'), $request);
        if ($returnUrl !== '') {
            $parameters['returnUrl'] = $returnUrl;
        }
        $module = $this->getModule($request);
        if ($module !== '') {
            $parameters['module'] = $module;
        }
        // Fields per table: "columnsOnly[tt_content][0]=header"
        $columnsOnly = $request->getQueryParams()['columnsOnly'] ?? null;
        if (!empty($columnsOnly)) {
            $parameters['columnsOnly'] = $columnsOnly;
        }
        return (string)$this->uriBuilder->buildUriFromRoute($routeName, $parameters);
    }

    /**
     * @return array<string, string>
     */
    private function getJavaScriptLabels(): array
    {
        $labels = [];
        foreach (['title', 'content', 'cancel', 'discard', 'save'] as $key) {
            $labels[$key] = $this->translate('modal.' . $key);
        }
        foreach (['loading', 'error', 'filter', 'filterAll', 'empty', 'hidden', 'noAccess', 'current', 'skippedBefore', 'skippedAfter', 'moreMatches'] as $key) {
            $labels['quick' . ucfirst($key)] = $this->translate('quick.' . $key);
        }
        return $labels;
    }

    private function getIconIdentifier(string $direction): string
    {
        return $direction === 'next' ? 'actions-chevron-end' : 'actions-chevron-start';
    }

    /**
     * "Next record: Teaser (Alt + Page Down)"
     */
    private function getButtonTitle(NeighbourRecord $target, string $direction): string
    {
        return sprintf($this->translate('button.' . $direction . '.title'), $target->title)
            . ' (' . $this->translate('shortcut.' . $direction) . ')';
    }

    private function getPositionLabel(RecordNavigation $navigation): string
    {
        return sprintf($this->translate('position.label'), $navigation->position, $navigation->total);
    }

    /**
     * "Content element 3 of 12 in this column. Click for the quick selection"
     */
    private function getQuickSelectionTitle(RecordNavigation $navigation): string
    {
        return sprintf(
            $this->translate($navigation->table === 'tt_content' ? 'position.title.content' : 'position.title.record'),
            $navigation->position,
            $navigation->total
        ) . '. ' . $this->translate('quick.hint');
    }

    private function translate(string $key): string
    {
        return $this->getLanguageService()->sL(self::LLL . $key);
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}

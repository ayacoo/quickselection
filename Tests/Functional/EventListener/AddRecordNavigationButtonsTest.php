<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\EventListener;

use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ModifyButtonBarEvent;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Dispatches the core event, so the registration of the listener is tested as well
 */
final class AddRecordNavigationButtonsTest extends AbstractQuickSelectionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
    }

    #[Test]
    public function buttonsAreAddedToTheEditForm(): void
    {
        $this->logIn(self::ADMIN);

        [$previous, $position, $next] = $this->dispatchAndRender(['edit' => ['tt_content' => [15 => 'edit']]]);

        self::assertStringContainsString($this->getEditParameter(11), $previous);
        self::assertStringContainsString('data-quickselection-direction="previous"', $previous);
        self::assertStringContainsString('Alpha', $previous);
        self::assertStringContainsString('>2 / 5</button>', $position);
        self::assertStringContainsString('/ajax/quickselection/items', $position);
        self::assertStringContainsString('___UID___', $position);
        self::assertStringContainsString($this->getEditParameter(12), $next);
        self::assertStringContainsString('data-quickselection-direction="next"', $next);
        self::assertStringContainsString('Gamma', $next);
    }

    #[Test]
    public function buttonIsDisabledWithoutNeighbour(): void
    {
        $this->logIn(self::ADMIN);

        [$previous, , $next] = $this->dispatchAndRender(['edit' => ['tt_content' => [11 => 'edit']]]);

        self::assertStringContainsString('disabled', $previous);
        self::assertStringNotContainsString('data-quickselection-url', $previous);
        self::assertStringNotContainsString('disabled', $next);
    }

    #[Test]
    public function contextOfTheEditFormIsKept(): void
    {
        $this->logIn(self::ADMIN);

        [, , $next] = $this->dispatchAndRender([
            'edit' => ['tt_content' => [15 => 'edit']],
            'returnUrl' => '/typo3/module/web/layout?id=10',
            'module' => 'web_layout',
        ]);

        $parameters = $this->getTargetParameters($next);
        self::assertSame(['tt_content' => ['12' => 'edit']], $parameters['edit']);
        self::assertSame('/typo3/module/web/layout?id=10', $parameters['returnUrl'] ?? null);
        self::assertSame('web_layout', $parameters['module'] ?? null);
    }

    #[Test]
    public function externalReturnUrlIsRemoved(): void
    {
        $this->logIn(self::ADMIN);

        [, , $next] = $this->dispatchAndRender([
            'edit' => ['tt_content' => [15 => 'edit']],
            'returnUrl' => 'https://malicious.example.org/',
        ]);

        self::assertArrayNotHasKey('returnUrl', $this->getTargetParameters($next));
    }

    #[Test]
    public function contextParametersAsArrayAreIgnored(): void
    {
        $this->logIn(self::ADMIN);

        [, , $next] = $this->dispatchAndRender([
            'edit' => ['tt_content' => [15 => 'edit']],
            'returnUrl' => ['/typo3/module/web/layout?id=10'],
            'module' => ['web_layout'],
        ]);

        self::assertSame(['edit'], array_keys(array_diff_key($this->getTargetParameters($next), ['token' => true])));
    }

    #[Test]
    public function buttonsOfOtherExtensionsAreKept(): void
    {
        $this->logIn(self::ADMIN);
        $existing = [
            ButtonBar::BUTTON_POSITION_LEFT => [1 => ['left']],
            ButtonBar::BUTTON_POSITION_RIGHT => [1 => ['right']],
        ];

        $buttons = $this->dispatch(['edit' => ['tt_content' => [15 => 'edit']]], buttons: $existing)->getButtons();

        self::assertSame(['left'], $buttons[ButtonBar::BUTTON_POSITION_LEFT][1]);
        self::assertSame(['right'], $buttons[ButtonBar::BUTTON_POSITION_RIGHT][1]);
        self::assertCount(3, $buttons[ButtonBar::BUTTON_POSITION_RIGHT][0]);
    }

    /**
     * @return iterable<string, array{queryParams: array<string, mixed>, routeName: string}>
     */
    public static function noButtonsDataProvider(): iterable
    {
        yield 'new record' => [
            'queryParams' => ['edit' => ['tt_content' => [10 => 'new']]],
            'routeName' => 'record_edit',
        ];
        yield 'several records' => [
            'queryParams' => ['edit' => ['tt_content' => [11 => 'edit', 15 => 'edit']]],
            'routeName' => 'record_edit',
        ];
        yield 'comma separated records' => [
            'queryParams' => ['edit' => ['tt_content' => ['11,15' => 'edit']]],
            'routeName' => 'record_edit',
        ];
        yield 'several tables' => [
            'queryParams' => ['edit' => ['tt_content' => [11 => 'edit'], 'pages' => [10 => 'edit']]],
            'routeName' => 'record_edit',
        ];
        yield 'no record' => [
            'queryParams' => [],
            'routeName' => 'record_edit',
        ];
        yield 'only record of the column' => [
            'queryParams' => ['edit' => ['tt_content' => [21 => 'edit']]],
            'routeName' => 'record_edit',
        ];
        yield 'other module' => [
            'queryParams' => ['edit' => ['tt_content' => [15 => 'edit']]],
            'routeName' => 'web_layout',
        ];
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    #[Test]
    #[DataProvider('noButtonsDataProvider')]
    public function noButtonsAreAdded(array $queryParams, string $routeName): void
    {
        $this->logIn(self::ADMIN);

        self::assertSame([], $this->dispatch($queryParams, $routeName)->getButtons());
    }

    /**
     * The side panel has no doc header, the JavaScript module renders the buttons
     */
    #[Test]
    public function sidePanelGetsItsConfigurationViaJavaScript(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('The side panel of the page module exists since TYPO3 v14.');
        }
        $this->logIn(self::ADMIN);

        $event = $this->dispatch(['edit' => ['tt_content' => [15 => 'edit']]], 'record_edit_contextual');

        self::assertSame([], $event->getButtons());
        $javaScript = json_encode($this->get(PageRenderer::class)->getJavaScriptRenderer()->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('@ayacoo/quickselection/quickselection.js', $javaScript);
        self::assertStringContainsString('"initializeContextual"', $javaScript);
        self::assertStringContainsString('"record":"tt_content:15"', $javaScript);
        self::assertStringContainsString('"label":"2 / 5"', $javaScript);
    }

    /**
     * @param array<string, mixed> $queryParams
     * @return list<string> HTML of the buttons: previous, position, next
     */
    private function dispatchAndRender(array $queryParams): array
    {
        $buttons = $this->dispatch($queryParams)->getButtons()[ButtonBar::BUTTON_POSITION_RIGHT][0] ?? [];
        self::assertCount(3, $buttons);
        return array_map(static fn(object $button): string => (string)$button, $buttons);
    }

    /**
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $buttons
     */
    private function dispatch(array $queryParams, string $routeName = 'record_edit', array $buttons = []): ModifyButtonBarEvent
    {
        $serverParams = [
            'HTTP_HOST' => 'example.com',
            'HTTPS' => 'on',
            'REQUEST_URI' => '/typo3/record/edit',
            'SCRIPT_NAME' => '/index.php',
        ];
        $request = (new ServerRequest('https://example.com/typo3/record/edit', 'GET', 'php://input', [], $serverParams))
            ->withQueryParams($queryParams)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/record/edit', ['_identifier' => $routeName]));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        // TYPO3 v13 has no request in the event and checks the return URL against $_SERVER
        $GLOBALS['TYPO3_REQUEST'] = $request;
        $_SERVER = array_replace($_SERVER, $serverParams);
        GeneralUtility::flushInternalRuntimeCaches();
        return $this->get(EventDispatcherInterface::class)->dispatch(
            new ModifyButtonBarEvent($buttons, GeneralUtility::makeInstance(ButtonBar::class), $request)
        );
    }

    /**
     * Query parameters of the edit URL the button leads to
     *
     * @return array<string, mixed>
     */
    private function getTargetParameters(string $button): array
    {
        self::assertSame(1, preg_match('/data-quickselection-url="([^"]+)"/', $button, $matches));
        parse_str((string)parse_url(html_entity_decode($matches[1]), PHP_URL_QUERY), $parameters);
        return $parameters;
    }

    /**
     * edit[tt_content][<uid>]=edit
     */
    private function getEditParameter(int $uid): string
    {
        return rawurlencode('edit[tt_content][' . $uid . ']') . '=edit';
    }
}

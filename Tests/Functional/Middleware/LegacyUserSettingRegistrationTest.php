<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Middleware;

use Ayacoo\Quickselection\Middleware\LegacyUserSettingRegistration;
use Ayacoo\Quickselection\Navigation\SiblingFinder;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The user setting "include the content of grids": TCA in TYPO3 v14, the middleware in v13
 */
final class LegacyUserSettingRegistrationTest extends FunctionalTestCase
{
    private const USER_SETTINGS = [
        'columns' => ['titleLen' => ['type' => 'number'], 'lang' => ['type' => 'language']],
        'showitem' => 'titleLen,lang',
    ];

    protected array $testExtensionsToLoad = ['b13/container', 'quickselection'];

    #[Test]
    public function settingIsAddedInTypo3V13(): void
    {
        if ((new Typo3Version())->getMajorVersion() > 13) {
            self::markTestSkipped('TYPO3 v14 adds the user setting with TCA.');
        }
        $GLOBALS['TYPO3_USER_SETTINGS'] = self::USER_SETTINGS;

        $this->process();

        self::assertSame('check', $GLOBALS['TYPO3_USER_SETTINGS']['columns'][SiblingFinder::USER_SETTING_GRID_CONTENT]['type'] ?? null);
        self::assertMatchesRegularExpression(
            '/^titleLen,\s*' . SiblingFinder::USER_SETTING_GRID_CONTENT . ',\s*lang$/',
            $GLOBALS['TYPO3_USER_SETTINGS']['showitem']
        );
    }

    #[Test]
    public function settingIsPartOfTheTcaInTypo3V14(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('TYPO3 v13 adds the user setting with the middleware.');
        }
        $GLOBALS['TYPO3_USER_SETTINGS'] = self::USER_SETTINGS;

        $this->process();

        self::assertSame(self::USER_SETTINGS, $GLOBALS['TYPO3_USER_SETTINGS']);
        self::assertArrayHasKey(
            SiblingFinder::USER_SETTING_GRID_CONTENT,
            $GLOBALS['TCA']['be_users']['columns']['user_settings']['columns']
        );
    }

    #[Test]
    public function requestIsPassedToTheNextHandler(): void
    {
        self::assertSame(204, $this->process()->getStatusCode());
    }

    private function process(): ResponseInterface
    {
        $handler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(null, 204);
            }
        };
        return (new LegacyUserSettingRegistration())->process(new ServerRequest('https://example.com/typo3/'), $handler);
    }
}

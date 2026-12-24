<?php

declare(strict_types=1);

namespace Ayacoo\Quickselection\Tests\Functional\Controller;

use Ayacoo\Quickselection\Controller\QuickSelectionController;
use Ayacoo\Quickselection\Tests\Functional\AbstractQuickSelectionTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;

final class QuickSelectionControllerTest extends AbstractQuickSelectionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content.csv');
    }

    #[Test]
    public function itemsAreReturnedAsJson(): void
    {
        $this->logIn(self::ADMIN);

        $response = $this->request(['table' => 'tt_content', 'uid' => '15']);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        $data = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(5, $data['total']);
        self::assertSame([11, 15, 12, 14, 13], array_column($data['items'], 'uid'));
    }

    /**
     * Without the module parameter the hidden element (uid 12) would be left out
     */
    #[Test]
    public function moduleIsRespected(): void
    {
        $this->setShowHidden($this->logIn(self::ADMIN), false);

        $data = json_decode((string)$this->request(['table' => 'tt_content', 'uid' => '15', 'module' => 'web_list'])->getBody(), true);

        self::assertSame([11, 15, 12, 14, 13], array_column($data['items'], 'uid'));
    }

    #[Test]
    public function accessIsDeniedWithoutPermission(): void
    {
        $this->logIn(self::EDITOR);

        $response = $this->request(['table' => 'tt_content', 'uid' => '31']);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['items' => []], json_decode((string)$response->getBody(), true));
    }

    #[Test]
    public function missingParametersAreHandled(): void
    {
        $this->logIn(self::ADMIN);

        self::assertSame(403, $this->request([])->getStatusCode());
    }

    /**
     * @return iterable<string, array{queryParams: array<string, mixed>}>
     */
    public static function invalidParametersDataProvider(): iterable
    {
        $valid = ['table' => 'tt_content', 'uid' => '15'];
        yield 'table as array' => ['queryParams' => ['table' => ['tt_content']] + $valid];
        yield 'uid as array' => ['queryParams' => ['uid' => ['15']] + $valid];
        yield 'uid with additional characters' => ['queryParams' => ['uid' => '15abc'] + $valid];
        yield 'module as array' => ['queryParams' => ['module' => ['web_layout']] + $valid];
        yield 'search as array' => ['queryParams' => ['search' => ['Alpha']] + $valid];
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    #[Test]
    #[DataProvider('invalidParametersDataProvider')]
    public function invalidParametersAreRejected(array $queryParams): void
    {
        $this->logIn(self::ADMIN);

        $response = $this->request($queryParams);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['items' => []], json_decode((string)$response->getBody(), true));
    }

    #[Test]
    public function ajaxRouteIsRegistered(): void
    {
        $this->logIn(self::ADMIN);

        self::assertStringContainsString(
            '/ajax/quickselection/items',
            (string)$this->get(UriBuilder::class)->buildUriFromRoute('ajax_quickselection_items')
        );
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    private function request(array $queryParams): ResponseInterface
    {
        return $this->get(QuickSelectionController::class)->itemsAction(
            (new ServerRequest('https://example.com/typo3/ajax/quickselection/items'))->withQueryParams($queryParams)
        );
    }
}

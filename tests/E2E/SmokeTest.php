<?php

declare(strict_types=1);

namespace FreezyBee\DataGridBundle\Tests\E2E;

use FreezyBee\DataGridBundle\DataGridBuilder;
use FreezyBee\DataGridBundle\DataSource\ArrayDataSource;
use FreezyBee\DataGridBundle\Exception\DataGridException;
use FreezyBee\DataGridBundle\Tests\App\BeeGridType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PropertyAccess\PropertyAccessor;

/**
 * @author Jakub Janata <jakubjanata@gmail.com>
 */
class SmokeTest extends WebTestCase
{
    private const array ROW_NAME9 = ['a' => 'name9', 'b' => '1.3.2019', 'c' => '1'];
    private const array ROW_NAME3 = ['a' => 'name3', 'b' => '1.1.2019', 'c' => '0'];
    private const array ROW_NAME2 = ['a' => 'name2', 'b' => '1.2.2019', 'c' => '9'];

    public function testDataWithDefaults(): void
    {
        // default sort: first sortable column, desc
        self::assertSame([
            'result' => [self::ROW_NAME9, self::ROW_NAME3, self::ROW_NAME2],
            'count' => 3,
            'totalCount' => 3,
        ], self::requestData([]));
    }

    public function testDataSort(): void
    {
        $data = self::requestData(['s' => ['name' => 'c', 'dir' => 'asc']]);
        self::assertSame([self::ROW_NAME3, self::ROW_NAME9, self::ROW_NAME2], $data['result']);

        // dir is optional
        $data = self::requestData(['s' => ['name' => 'a']]);
        self::assertSame([self::ROW_NAME2, self::ROW_NAME3, self::ROW_NAME9], $data['result']);

        // unknown, hidden and not sortable columns fall back to the default sort
        $data = self::requestData(['s' => ['name' => 'unknown', 'dir' => 'asc']]);
        self::assertSame([self::ROW_NAME9, self::ROW_NAME3, self::ROW_NAME2], $data['result']);

        $data = self::requestData(['s' => ['name' => 'd', 'dir' => 'asc']]);
        self::assertSame([self::ROW_NAME9, self::ROW_NAME3, self::ROW_NAME2], $data['result']);
    }

    public function testDataFilter(): void
    {
        self::assertSame([
            'result' => [self::ROW_NAME3],
            'count' => 1,
            'totalCount' => 3,
        ], self::requestData(['f' => [['name' => 'a', 'value' => 'ME3']]]));

        // hidden column cannot be filtered
        self::assertSame(3, self::requestData(['f' => [['name' => 'd', 'value' => '1']]])['count']);

        // more filters, empty values and unknown names are ignored
        $data = self::requestData([
            'f' => [
                ['name' => 'b', 'value' => '01.02.2019 to 31.03.2019'],
                ['name' => 'c', 'value' => '5 - 10'],
                ['name' => 'a', 'value' => ''],
                ['name' => 'unknown', 'value' => 'x'],
            ],
        ]);
        self::assertSame([self::ROW_NAME2], $data['result']);
        self::assertSame(1, $data['count']);
    }

    public function testDataPaging(): void
    {
        // perPage is capped by max per page (100)
        self::assertCount(3, self::requestData(['perPage' => (string) PHP_INT_MAX])['result']);
        self::assertCount(1, self::requestData(['perPage' => '0'])['result']);

        self::assertSame([
            'result' => [self::ROW_NAME2],
            'count' => 3,
            'totalCount' => 3,
        ], self::requestData(['page' => '1', 'perPage' => '2']));
    }

    /**
     * @param mixed[] $query
     */
    #[DataProvider('getInvalidQueries')]
    public function testDataInvalidQuery(array $query): void
    {
        $client = self::createClient();
        $client->request('GET', '/datagrid/' . BeeGridType::NAME, $query);
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{mixed[]}>
     */
    public static function getInvalidQueries(): iterable
    {
        yield 'sort dir' => [['s' => ['name' => 'a', 'dir' => 'a; DROP']]];
        yield 'sort without name' => [['s' => ['dir' => 'asc']]];
        yield 'sort as string' => [['s' => 'a']];
        yield 'filter array value' => [['f' => [['name' => 'a', 'value' => ['x']]]]];
        yield 'filter without name' => [['f' => [['value' => 'x']]]];
        yield 'filters as string' => [['f' => 'a']];
        yield 'negative page' => [['page' => '-1']];
        yield 'perPage is not a number' => [['perPage' => 'x']];
        yield 'page out of range' => [['page' => (string) PHP_INT_MAX, 'perPage' => '10']];
        yield 'invalid date filter' => [['f' => [['name' => 'b', 'value' => 'not a date']]]];
    }

    public function testDuplicateColumnName(): void
    {
        $builder = new DataGridBuilder();
        $builder->setDataSource(new ArrayDataSource(static fn () => [], new PropertyAccessor()));
        $builder->addText('a', 'A');
        $builder->addText('a', 'B');

        $this->expectException(DataGridException::class);
        $builder->generateConfig();
    }

    public function testRender(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $config = json_decode((string) $crawler->filter('.js-datagrid')->attr('data-config'), true);
        self::assertIsArray($config);
        self::assertSame('/datagrid/' . BeeGridType::NAME, $config['url']);
        self::assertSame(10, $config['perPage']);
        self::assertSame(100, $config['maxPerPage']);
        self::assertSame('en', $config['locale']);
        self::assertSame(['name' => 'a', 'dir' => 'desc'], $config['sort']);

        self::assertSame(
            ['/bundles/freezybeedatagrid/datagrid.js'],
            $crawler->filter('script[defer]')->extract(['src'])
        );
        self::assertFileExists(__DIR__ . '/../../public/datagrid.js');
        self::assertSame(
            ['/bundles/freezybeedatagrid/datagrid.css'],
            $crawler->filter('link[href*="datagrid"]')->extract(['href'])
        );
        self::assertFileExists(__DIR__ . '/../../public/datagrid.css');

        self::assertSame(['a', 'b', 'c'], $crawler->filter('thead th')->extract(['data-name']));
        self::assertSame(['a', 'b', 'c'], $crawler->filter('thead input')->extract(['name']));
        self::assertSame(
            '/datagrid/' . BeeGridType::NAME . '.csv',
            $crawler->filter('.js-datagrid-export')->attr('href')
        );
    }

    public function testExport(): void
    {
        $client = self::createClient();
        $client->request('GET', '/datagrid/' . BeeGridType::NAME . '.csv');

        $expected = "A;B;D\n";
        $expected .= "name9;1.3.2019;Yes\n";
        $expected .= "name3;1.1.2019;No\n";
        $expected .= 'name2;1.2.2019;Yes';

        $response = $client->getResponse();
        self::assertStringContainsString('text/csv', self::getHeader($response, 'Content-Type'));
        self::assertStringContainsString(
            'attachment; filename="export.csv"',
            self::getHeader($response, 'Content-Disposition')
        );
        self::assertStringContainsString($expected, $response->getContent() ?: '');
    }

    public function testExportInNotAllowedFormat(): void
    {
        // the grid allows only csv; item-grid allows no export at all
        $client = self::createClient();
        $client->request('GET', '/datagrid/' . BeeGridType::NAME . '.xlsx');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/datagrid/unmapped-grid.csv');
        self::assertResponseStatusCodeSame(404);
    }

    public function testExportWithSortAndFilter(): void
    {
        $client = self::createClient();
        $client->request('GET', '/datagrid/' . BeeGridType::NAME . '.csv', [
            'f' => [['name' => 'c', 'value' => '1 - 10']],
            's' => ['name' => 'a', 'dir' => 'asc'],
        ]);

        $expected = "A;B;D\nname2;1.2.2019;Yes\nname9;1.3.2019;Yes";
        self::assertStringContainsString($expected, $client->getResponse()->getContent() ?: '');
        self::assertStringNotContainsString('name3', $client->getResponse()->getContent() ?: '');
    }

    /**
     * @param mixed[] $query
     * @return mixed[]
     */
    private static function requestData(array $query): array
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('GET', '/datagrid/' . BeeGridType::NAME, $query);
        self::assertResponseIsSuccessful();

        $data = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($data);

        return $data;
    }

    private static function getHeader(Response $response, string $name): string
    {
        $header = $response->headers->get($name);

        if (is_string($header)) {
            return $header;
        }

        return '';
    }

    /**
     * @return array<string, mixed>
     */
}

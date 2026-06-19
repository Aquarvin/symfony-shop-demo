<?php
declare(strict_types=1);

namespace App\Tests\Functional;

class ProductControllerTest extends ApiWebTestCase
{
    public function testListProductsReturnsFixtureData(): void
    {
        $this->client->request('GET', '/api/products');

        self::assertResponseIsSuccessful();

        $data = json_decode($this->client->getResponse()->getContent(), true);

        self::assertCount(3, $data);
        self::assertSame('Wireless Mouse', $data[0]['name']);
    }

    public function testShowReturns404ForMissingProduct(): void
    {
        $this->client->request('GET', '/api/products/99999');

        self::assertResponseStatusCodeSame(404);
    }
}

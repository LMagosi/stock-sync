<?php

declare(strict_types=1);

namespace StockSync\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use StockSync\App;
use StockSync\Request;
use StockSync\Response;

final class OrdersApiTest extends DatabaseTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->shopToken('Shop A');
        $this->db->query("INSERT INTO products (sku, name) VALUES ('RT-10', 'Test router')");
        $this->stock->receive($this->productId, 5);
        $this->stock->receive((int) $this->productIdOf('RT-10'), 1);
    }

    public function testOrderSellsEveryLine(): void
    {
        $response = $this->order('A-1', ['SW-24' => 2, 'RT-10' => 1]);

        self::assertSame(201, $response->status);
        self::assertSame(['RT-10' => 0, 'SW-24' => 3], $this->quantities());
    }

    public function testNothingIsSoldWhenOneLineIsNotInStock(): void
    {
        $response = $this->order('A-1', ['SW-24' => 2, 'RT-10' => 2]);

        self::assertSame(409, $response->status);
        self::assertSame(['RT-10' => 1, 'SW-24' => 5], $this->quantities());
        self::assertSame(201, $this->order('A-1', ['SW-24' => 2])->status, 'A refused order can be corrected.');
    }

    public function testRepeatedOrderIsCountedOnce(): void
    {
        $this->order('A-1', ['SW-24' => 2, 'RT-10' => 1]);
        $second = $this->order('A-1', ['RT-10' => 1, 'SW-24' => 2]);

        self::assertSame(200, $second->status);
        self::assertSame(['RT-10' => 0, 'SW-24' => 3], $this->quantities());
    }

    public function testRepeatedOrderWithOtherLinesIsRefused(): void
    {
        $this->order('A-1', ['SW-24' => 2]);

        self::assertSame(409, $this->order('A-1', ['SW-24' => 2, 'RT-10' => 1])->status);
        self::assertSame(['RT-10' => 1, 'SW-24' => 3], $this->quantities());
    }

    public function testTwoShopsCanUseTheSameOrderNumber(): void
    {
        $this->order('A-1', ['SW-24' => 1]);
        $this->token = $this->shopToken('Shop B');

        self::assertSame(201, $this->order('A-1', ['SW-24' => 1])->status);
        self::assertSame(3, $this->quantities()['SW-24']);
    }

    public function testWrongTokenIsRefused(): void
    {
        $this->token = str_repeat('0', 64);

        self::assertSame(401, $this->order('A-1', ['SW-24' => 1])->status);
        self::assertSame(5, $this->quantities()['SW-24']);
    }

    #[DataProvider('badBodies')]
    public function testBadInputIsRefused(string $body, int $status): void
    {
        self::assertSame($status, $this->post($body)->status);
        self::assertSame(['RT-10' => 1, 'SW-24' => 5], $this->quantities());
    }

    /** @return array<string, array{string, int}> */
    public static function badBodies(): array
    {
        return [
            'not JSON' => ['{', 400],
            'not an object' => ['5', 422],
            'no lines' => ['{"order_number":"A-1","lines":[]}', 422],
            'text quantity' => ['{"order_number":"A-1","lines":[{"sku":"SW-24","quantity":"1"}]}', 422],
            'negative quantity' => ['{"order_number":"A-1","lines":[{"sku":"SW-24","quantity":-1}]}', 422],
            'unknown product' => ['{"order_number":"A-1","lines":[{"sku":"NOPE","quantity":1}]}', 422],
            'bad order number' => ['{"order_number":"A 1","lines":[{"sku":"SW-24","quantity":1}]}', 422],
        ];
    }

    private function shopToken(string $shop): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->execute_query("INSERT INTO shops (name, base_url) VALUES (?, 'http://shop.test')", [$shop]);
        $this->db->execute_query(
            'INSERT INTO api_tokens (shop_id, token_hash) VALUES (?, ?)',
            [$this->db->insert_id, hash('sha256', $token)],
        );

        return $token;
    }

    /** @param array<string, int> $quantities */
    private function order(string $number, array $quantities): Response
    {
        $lines = [];
        foreach ($quantities as $sku => $quantity) {
            $lines[] = ['sku' => $sku, 'quantity' => $quantity];
        }

        return $this->post((string) json_encode(['order_number' => $number, 'lines' => $lines]));
    }

    private function post(string $body): Response
    {
        $session = [];

        return (new App($this->db))->handle(
            new Request('POST', '/api/orders', body: $body, authorization: "Bearer {$this->token}"),
            $session,
        );
    }

    private function productIdOf(string $sku): string
    {
        return (string) $this->db->execute_query('SELECT id FROM products WHERE sku = ?', [$sku])->fetch_column();
    }

    /** @return array<string, int> */
    private function quantities(): array
    {
        $rows = $this->db->query('SELECT sku, quantity FROM products ORDER BY sku')->fetch_all(MYSQLI_ASSOC);

        return array_map('intval', array_column($rows, 'quantity', 'sku'));
    }
}

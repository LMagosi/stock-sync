<?php

declare(strict_types=1);

namespace StockSync\Tests;

use StockSync\App;
use StockSync\Request;
use StockSync\Response;

final class ScreensTest extends DatabaseTestCase
{
    private const PASSWORD = 'only-for-tests';

    /** @var array<string, mixed> */
    private array $session = [];

    public function testVisitorIsSentToLogin(): void
    {
        self::assertSame('/login', $this->get('/')->headers['Location']);
        self::assertSame('/login', $this->get("/products/{$this->productId}")->headers['Location']);
    }

    public function testWrongPasswordAndUnknownEmailGetTheSameAnswer(): void
    {
        $this->addUser('manager');
        $wrong = $this->post('/login', ['email' => 'user@example.com', 'password' => 'wrong']);
        $unknown = $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);

        self::assertSame(401, $wrong->status);
        self::assertSame($wrong->body, $unknown->body);
        self::assertArrayNotHasKey('user_id', $this->session);
    }

    public function testFiveWrongPasswordsBlockTheEmailFor15Minutes(): void
    {
        $this->addUser('manager');
        $right = ['email' => 'user@example.com', 'password' => self::PASSWORD];
        // Different spellings of one email must share the same limit.
        foreach (['user@example.com', 'USER@example.com', 'user@example.com ', 'User@Example.com', 'user@example.com'] as $email) {
            self::assertSame(401, $this->post('/login', ['email' => $email, 'password' => 'wrong'])->status);
        }

        self::assertSame(429, $this->post('/login', $right)->status);
        self::assertArrayNotHasKey('user_id', $this->session);

        $this->db->query('UPDATE login_failures SET failed_at = NOW() - INTERVAL 16 MINUTE');
        self::assertSame(303, $this->post('/login', $right)->status);
    }

    public function testManagerCanReceiveStockOnce(): void
    {
        $this->logIn('manager');
        $form = ['quantity' => '4', 'reference' => 'DELIVERY-1'];

        self::assertSame(303, $this->post("/products/{$this->productId}", $form)->status);
        self::assertSame(303, $this->post("/products/{$this->productId}", $form)->status);
        self::assertStringContainsString('In stock: <strong>4</strong>', $this->get("/products/{$this->productId}")->body);
    }

    public function testViewerCannotReceiveStock(): void
    {
        $this->logIn('viewer');

        $response = $this->post("/products/{$this->productId}", ['quantity' => '4', 'reference' => 'DELIVERY-1']);

        self::assertSame(403, $response->status);
        self::assertStringNotContainsString('Receive stock', $this->get("/products/{$this->productId}")->body);
    }

    public function testFormWithoutTheRightTokenIsRefused(): void
    {
        $this->logIn('manager');

        $form = ['quantity' => '4', 'reference' => 'DELIVERY-1', 'csrf' => 'wrong'];

        self::assertSame(403, $this->post("/products/{$this->productId}", $form)->status);
        self::assertStringContainsString('In stock: <strong>0</strong>', $this->get("/products/{$this->productId}")->body);
    }

    public function testNamesAreEscaped(): void
    {
        $this->logIn('viewer');
        $this->db->query("INSERT INTO products (sku, name) VALUES ('X-1', '<script>alert(1)</script>')");

        $body = $this->get('/')->body;

        self::assertStringNotContainsString('<script>', $body);
        self::assertStringContainsString('&lt;script&gt;', $body);
    }

    public function testSearchTreatsPercentAsNormalText(): void
    {
        $this->logIn('viewer');

        self::assertStringContainsString('SW-24', $this->get('/', ['q' => 'switch'])->body);
        self::assertStringContainsString('No products found', $this->get('/', ['q' => '%'])->body);
    }

    public function testLogOutEndsTheSession(): void
    {
        $this->logIn('viewer');
        $this->post('/logout', []);

        self::assertSame('/login', $this->get('/')->headers['Location']);
    }

    private function addUser(string $role): void
    {
        $this->db->execute_query(
            "INSERT INTO users (email, password_hash, role) VALUES ('user@example.com', ?, ?)",
            [password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]), $role],
        );
    }

    private function logIn(string $role): void
    {
        $this->addUser($role);
        $response = $this->post('/login', ['email' => 'user@example.com', 'password' => self::PASSWORD]);
        self::assertSame('/', $response->headers['Location'] ?? null);
    }

    /** @param array<string, string> $query */
    private function get(string $path, array $query = []): Response
    {
        return (new App($this->db))->handle(new Request('GET', $path, $query), $this->session);
    }

    /** @param array<string, string> $form */
    private function post(string $path, array $form): Response
    {
        $this->session['csrf'] ??= 'first-token';

        return (new App($this->db))->handle(
            new Request('POST', $path, form: $form + ['csrf' => $this->session['csrf']]),
            $this->session,
        );
    }
}

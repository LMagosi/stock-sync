<?php

declare(strict_types=1);

namespace StockSync;

use InvalidArgumentException;
use mysqli;

/** Chooses what to do for each address. The session is passed in, so tests need no browser. */
final class App
{
    private const PAGE_SIZE = 50;
    private const MAX_LOGIN_FAILURES = 5;
    // A real hash of a random text. Used so that an unknown email takes as long as a wrong password.
    private const NO_USER_HASH = '$2y$12$NA.rTBr5K47ZlmD6uiDFeeF9YBFN/mkPrnck19KHptwaH4BLNX7IC';

    private readonly StockService $stock;

    public function __construct(private readonly mysqli $db)
    {
        $this->stock = new StockService($db);
    }

    /** @param array<string, mixed> $session */
    public function handle(Request $request, array &$session): Response
    {
        $route = "{$request->method} {$request->path}";
        if ($route === 'GET /health') {
            $this->db->query('SELECT 1');

            return Response::json(['status' => 'ok']);
        }
        if ($route === 'POST /api/orders') {
            return (new OrdersApi($this->db, $this->stock))->create($request);
        }
        if (str_starts_with($request->path, '/api/')) {
            return Response::json(['error' => 'Not found.'], 404);
        }

        $session['csrf'] ??= bin2hex(random_bytes(32));
        if ($request->method === 'POST' && !hash_equals($session['csrf'], $request->form('csrf'))) {
            return $this->error('This form is too old. Go back, reload the page and try again.', 403);
        }

        if ($route === 'GET /login') {
            return Response::page('login', ['csrf' => $session['csrf'], 'error' => '']);
        }
        if ($route === 'POST /login') {
            return $this->login($request, $session);
        }

        // Read the user again each time, so a changed role works at once.
        $user = $this->db->execute_query(
            'SELECT id, email, role FROM users WHERE id = ?',
            [$session['user_id'] ?? 0],
        )->fetch_assoc();
        if ($user === null) {
            return Response::redirect('/login');
        }

        if ($route === 'POST /logout') {
            $session = [];

            return Response::redirect('/login');
        }
        if ($route === 'GET /') {
            return $this->products($request, $user, $session['csrf']);
        }
        if (preg_match('#^/products/(\d{1,9})$#D', $request->path, $match) === 1) {
            return $this->product((int) $match[1], $request, $user, $session['csrf']);
        }

        return $this->error('Page not found.', 404);
    }

    /** @param array<string, mixed> $session */
    private function login(Request $request, array &$session): Response
    {
        $user = $this->db->execute_query(
            'SELECT id, email, password_hash FROM users WHERE email = ?',
            [$request->form('email')],
        )->fetch_assoc();

        // The database sees "a@b.c" and "A@b.c " as the same email. Count the saved
        // spelling, so that changing the typed one does not give more tries.
        $emailHash = hash('sha256', $user['email'] ?? $request->form('email'));
        if ($this->hasTooManyFailures($emailHash)) {
            return Response::page(
                'login',
                ['csrf' => $session['csrf'], 'error' => 'Too many wrong tries. Wait 15 minutes and try again.'],
                429,
            );
        }

        $passwordIsRight = password_verify($request->form('password'), $user['password_hash'] ?? self::NO_USER_HASH);
        if ($user === null || !$passwordIsRight) {
            $this->db->execute_query('INSERT INTO login_failures (email_hash) VALUES (?)', [$emailHash]);

            return Response::page(
                'login',
                ['csrf' => $session['csrf'], 'error' => 'Wrong email or password.'],
                401,
            );
        }

        $this->db->execute_query('DELETE FROM login_failures WHERE email_hash = ?', [$emailHash]);
        $session = ['user_id' => (int) $user['id'], 'csrf' => bin2hex(random_bytes(32))];

        return Response::redirect('/');
    }

    private function hasTooManyFailures(string $emailHash): bool
    {
        // Old rows are no longer needed, so the table stays small.
        $this->db->query('DELETE FROM login_failures WHERE failed_at < NOW() - INTERVAL 15 MINUTE');
        $failures = $this->db->execute_query(
            'SELECT COUNT(*) FROM login_failures WHERE email_hash = ?',
            [$emailHash],
        )->fetch_column();

        return (int) $failures >= self::MAX_LOGIN_FAILURES;
    }

    /** @param array<string, mixed> $user */
    private function products(Request $request, array $user, string $csrf): Response
    {
        $search = trim($request->query('q'));
        $page = max(1, min(100_000, (int) $request->query('page')));

        // % and _ mean "anything" in LIKE, so they are escaped to search for the real sign.
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $products = $this->db->execute_query(
            'SELECT id, sku, name, quantity FROM products
             WHERE sku LIKE ? OR name LIKE ?
             ORDER BY sku LIMIT ? OFFSET ?',
            [$like, $like, self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE],
        )->fetch_all(MYSQLI_ASSOC);

        return Response::page('products', [
            'user' => $user,
            'csrf' => $csrf,
            'search' => $search,
            'page' => $page,
            'hasNext' => count($products) > self::PAGE_SIZE,
            'products' => array_slice($products, 0, self::PAGE_SIZE),
        ]);
    }

    /** @param array<string, mixed> $user */
    private function product(int $id, Request $request, array $user, string $csrf): Response
    {
        $error = '';
        if ($request->method === 'POST') {
            if ($user['role'] !== 'manager') {
                return $this->error('Only a manager can receive stock.', 403);
            }
            $error = $this->receive($id, $request);
            if ($error === '') {
                // Redirect, so that reloading the page does not add the stock again.
                return Response::redirect("/products/{$id}");
            }
        }

        $product = $this->db->execute_query(
            'SELECT id, sku, name, quantity FROM products WHERE id = ?',
            [$id],
        )->fetch_assoc();
        if ($product === null) {
            return $this->error('Product not found.', 404);
        }

        $movements = $this->db->execute_query(
            'SELECT created_at, reason, quantity_change, quantity_after, reference
             FROM stock_movements WHERE product_id = ? ORDER BY id DESC LIMIT ' . self::PAGE_SIZE,
            [$id],
        )->fetch_all(MYSQLI_ASSOC);

        return Response::page(
            'product',
            ['user' => $user, 'csrf' => $csrf, 'product' => $product, 'movements' => $movements, 'error' => $error],
            $error === '' ? 200 : 422,
        );
    }

    /** @return string the error, or an empty text if the stock was saved */
    private function receive(int $productId, Request $request): string
    {
        $quantity = filter_var(
            $request->form('quantity'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 100_000]],
        );
        $reference = trim($request->form('reference'));
        if ($quantity === false) {
            return 'Quantity must be a whole number from 1 to 100000.';
        }
        if ($reference === '' || mb_strlen($reference) > 100) {
            return 'Delivery number must have 1 to 100 characters.';
        }

        try {
            $this->stock->receive($productId, $quantity, $reference);
        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        }

        return '';
    }

    private function error(string $message, int $status): Response
    {
        return Response::page('error', ['message' => $message], $status);
    }
}

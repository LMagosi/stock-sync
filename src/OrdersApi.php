<?php

declare(strict_types=1);

namespace StockSync;

use InvalidArgumentException;
use JsonException;
use mysqli;

/** POST /api/orders: a shop tells us what it sold. */
final class OrdersApi
{
    private const MAX_LINES = 100;
    private const MAX_QUANTITY = 100_000;

    public function __construct(
        private readonly mysqli $db,
        private readonly StockService $stock,
    ) {
    }

    public function create(Request $request): Response
    {
        $shopId = $this->shopFor($request->authorization);
        if ($shopId === null) {
            return Response::json(['error' => 'Missing or wrong token.'], 401);
        }

        try {
            [$orderNumber, $lines] = self::read($request->body);
            $isNew = $this->stock->sellOrder($shopId, $orderNumber, $lines);
        } catch (JsonException) {
            return Response::json(['error' => 'The body is not valid JSON.'], 400);
        } catch (InvalidArgumentException $error) {
            return Response::json(['error' => $error->getMessage()], 422);
        } catch (NotEnoughStock | OrderConflict $error) {
            return Response::json(['error' => $error->getMessage()], 409);
        }

        // A repeated order is not an error: the shop only needs to know that it is saved.
        return Response::json(
            ['order_number' => $orderNumber, 'status' => $isNew ? 'saved' : 'already saved'],
            $isNew ? 201 : 200,
        );
    }

    private function shopFor(string $authorization): ?int
    {
        if (preg_match('/^Bearer ([a-f0-9]{64})$/', $authorization, $match) !== 1) {
            return null;
        }

        $shopId = $this->db->execute_query(
            'SELECT shop_id FROM api_tokens WHERE token_hash = ?',
            [hash('sha256', $match[1])],
        )->fetch_column();

        return $shopId === false ? null : (int) $shopId;
    }

    /** @return array{string, list<array{sku: string, quantity: int}>} */
    private static function read(string $body): array
    {
        $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);

        $orderNumber = is_array($data) ? ($data['order_number'] ?? null) : null;
        if (!is_string($orderNumber) || preg_match('/^[A-Za-z0-9._#-]{1,64}$/D', $orderNumber) !== 1) {
            throw new InvalidArgumentException('order_number must be 1 to 64 letters, numbers or . _ # -');
        }

        $input = $data['lines'] ?? null;
        if (!is_array($input) || $input === [] || count($input) > self::MAX_LINES) {
            throw new InvalidArgumentException('lines must be a list of 1 to ' . self::MAX_LINES . ' lines.');
        }

        $lines = [];
        foreach ($input as $line) {
            $sku = is_array($line) ? ($line['sku'] ?? null) : null;
            $quantity = is_array($line) ? ($line['quantity'] ?? null) : null;
            if (!is_string($sku) || !is_int($quantity) || $quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw new InvalidArgumentException(
                    'Each line needs a sku and a whole quantity from 1 to ' . self::MAX_QUANTITY . '.',
                );
            }
            $lines[] = ['sku' => $sku, 'quantity' => $quantity];
        }

        return [$orderNumber, $lines];
    }
}

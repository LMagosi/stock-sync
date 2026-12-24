<?php

declare(strict_types=1);

namespace StockSync;

final class HttpShopClient implements ShopClient
{
    /** Must stay well below SyncWorker::LEASE_SECONDS. */
    private const TIMEOUT_SECONDS = 10;

    public function setQuantity(string $baseUrl, string $shopSku, int $quantity): void
    {
        $request = curl_init(rtrim($baseUrl, '/') . '/listings/' . rawurlencode($shopSku));
        curl_setopt_array($request, [
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => json_encode(['quantity' => $quantity], JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
        ]);

        if (curl_exec($request) === false) {
            throw new ShopError('No answer: ' . curl_error($request));
        }

        $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        if ($status < 200 || $status > 299) {
            throw new ShopError("The shop answered with status {$status}.");
        }
    }
}

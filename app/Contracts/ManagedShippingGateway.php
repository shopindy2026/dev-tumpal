<?php

namespace App\Contracts;

interface ManagedShippingGateway
{
    /** @return list<array<string, mixed>> */
    public function searchDestinations(string $query): array;

    /** @param array<string, mixed> $request @return array{rates:list<array<string, mixed>>,request:array<string,mixed>,response:array<string,mixed>} */
    public function calculate(array $request): array;

    /** @param array<string, mixed> $request @return array<string, mixed> */
    public function createOrder(array $request): array;

    /** @return array<string, mixed> */
    public function orderDetail(string $providerOrderNumber): array;

    /** @return array<string, mixed> */
    public function cancelOrder(string $providerOrderNumber): array;

    /** @param array<string, mixed> $request @return array<string, mixed> */
    public function requestPickup(array $request): array;

    /** @param list<string> $providerOrderNumbers @return array<string, mixed> */
    public function generateLabel(array $providerOrderNumbers, string $pageFormat): array;

    /** @return array<string, mixed> */
    public function airwayBillHistory(string $courierCode, string $airwayBill): array;
}

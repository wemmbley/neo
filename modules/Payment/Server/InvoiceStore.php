<?php

declare(strict_types=1);

namespace Modules\Payment\Server;

/** Хранилище платежей песочницы в памяти процесса. После перезапуска сервера оно пустеет. */
final class InvoiceStore
{
    /** @var array<string, Invoice> */
    private array $invoices = [];

    public function __construct(private readonly int $limit = 500) {}

    public function put(Invoice $invoice): void
    {
        unset($this->invoices[$invoice->id]);
        $this->invoices[$invoice->id] = $invoice;

        # Песочница работает днями: старые платежи вытесняются, чтобы память не росла.
        while (count($this->invoices) > $this->limit) {
            unset($this->invoices[array_key_first($this->invoices)]);
        }
    }

    public function find(string $id): ?Invoice
    {
        return $this->invoices[$id] ?? null;
    }

    public function count(): int
    {
        return count($this->invoices);
    }
}

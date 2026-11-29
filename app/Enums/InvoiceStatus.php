<?php

namespace App\Enums;

/** Invoice status. Invoices are only created for confirmed payments. */
enum InvoiceStatus: string
{
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}

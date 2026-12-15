<?php

namespace App\Modules\Inventory\Domain\Enums;

final class StockMovementType
{
    public const OPENING_STOCK = 'opening_stock';
    public const STOCK_IN = 'stock_in';
    public const STOCK_OUT = 'stock_out';
    public const ADJUSTMENT_IN = 'adjustment_in';
    public const ADJUSTMENT_OUT = 'adjustment_out';
    public const TRANSFER_IN = 'transfer_in';
    public const TRANSFER_OUT = 'transfer_out';
    public const REVERSAL = 'reversal';

    public static function all(): array
    {
        return [
            self::OPENING_STOCK,
            self::STOCK_IN,
            self::STOCK_OUT,
            self::ADJUSTMENT_IN,
            self::ADJUSTMENT_OUT,
            self::TRANSFER_IN,
            self::TRANSFER_OUT,
            self::REVERSAL,
        ];
    }
}

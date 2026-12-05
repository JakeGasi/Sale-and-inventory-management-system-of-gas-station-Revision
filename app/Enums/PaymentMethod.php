<?php
namespace App\Enums;
enum PaymentMethod: string {
    case Cash = 'cash';
    case Card = 'card';
    case GCash = 'gcash';
    case Maya = 'maya';
    case PriceLOCQ = 'pricelocq';

    public function isCashless(): bool {
        return $this !== self::Cash;
    }
    public function label(): string {
        return match($this) {
            self::Cash => 'Cash', self::Card => 'Credit/Debit Card',
            self::GCash => 'GCash', self::Maya => 'Maya', self::PriceLOCQ => 'PriceLOCQ',
        };
    }
}

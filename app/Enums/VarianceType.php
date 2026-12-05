<?php
namespace App\Enums;
enum VarianceType: string {
    case FuelDip = 'fuel_dip';
    case Lubricant = 'lubricant';
    case Cash = 'cash';
    case Delivery = 'delivery';
}

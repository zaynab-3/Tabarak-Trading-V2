<?php

namespace App\Enums;

enum WeightUnit: string
{
    case Gram = 'g';
    case Kilogram = 'kg';
    case Millilitre = 'ml';
    case Litre = 'l';
    case Ounce = 'oz';
    case FluidOunce = 'fl oz';
    case Pound = 'lb';
}

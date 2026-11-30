<?php
const NUTRITION_STATUSES = [
    'Severely underweight' => 'attention',
    'Underweight' => 'review',
    'Normal' => 'normal',
    'Overweight' => 'review',
    'Obese' => 'attention',
];

const HEIGHT_UNITS = ['cm' => 1, 'in' => 2.54];
const WEIGHT_UNITS = ['kg' => 1, 'lb' => 0.45359237];

function metricMeasurement(string $value, string $unit, array $units): ?float
{
    if (!isset($units[$unit]) || !preg_match('/^\d{1,4}(\.\d{1,2})?$/D', $value)) {
        return null;
    }
    $converted = round((float) $value * $units[$unit], 2);
    return $converted >= 0.01 && $converted <= 999.99 ? $converted : null;
}

function measurementDisplay($value, array $units): string
{
    [$metricUnit, $alternateUnit] = array_keys($units);
    $alternate = number_format((float) $value / $units[$alternateUnit], 2, '.', '');
    return "$value $metricUnit ($alternate $alternateUnit)";
}

function statusBadge(string $status): void
{
    $class = NUTRITION_STATUSES[$status] ?? 'recorded';
    ?>
    <span class="status nutrition-<?= $class ?>"><?= e($status) ?></span>
    <?php
}

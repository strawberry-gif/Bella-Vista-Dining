<?php


require_once __DIR__ . '/functions.php';

const BV_BLOCK_MINUTES       = 120;     
const BV_GRACE_MINUTES       = 15;      
const BV_CANCEL_NOTICE_MIN   = 1440;    
const BV_OPEN_TIME           = '10:00:00';
const BV_CLOSE_TIME          = '22:00:00';
const BV_CLOSED_WEEKDAYS     = [1];     
const BV_MAX_PARTY           = 20;

const BV_STANDARD_MIN_ORDER  = 1000.00; 
const BV_FAMILY_FEE          = 500.00;  
const BV_VIP_FEE             = 2500.00; 
const BV_VIP_INCLUDED_GUESTS = 15;
const BV_VIP_EXTRA_GUEST_FEE = 300.00;  
const BV_DOWNPAYMENT_RATE    = 0.50;    

function table_type_rules(): array {
    return [
        'standard' => ['label' => 'Standard Table',     'min' => 2, 'max' => 4,  'fee' => 0.00],
        'family'   => ['label' => 'Family Table',       'min' => 5, 'max' => 8,  'fee' => BV_FAMILY_FEE],
        'vip'      => ['label' => 'VIP Function Room',  'min' => 2, 'max' => 20, 'fee' => BV_VIP_FEE],
    ];
}

function table_type_label(string $type): string {
    $r = table_type_rules();
    return $r[$type]['label'] ?? ucfirst($type);
}

function guests_fit_table_type(string $type, int $guests): bool {
    $r = table_type_rules();
    if (!isset($r[$type])) return false;
    return $guests >= $r[$type]['min'] && $guests <= $r[$type]['max'];
}

function guest_range_error(string $type, int $guests): ?string {
    $r = table_type_rules();
    if (!isset($r[$type])) return 'Unknown table type.';
    if ($guests >= $r[$type]['min'] && $guests <= $r[$type]['max']) return null;
    return $r[$type]['label'] . 's seat ' . $r[$type]['min'] . ' to ' . $r[$type]['max']
         . ' guests. Please choose a table that fits your party of ' . $guests . '.';
}

function table_type_range_label(string $type): string {
    $r = table_type_rules();
    if (!isset($r[$type])) return '';
    return $type === 'vip' ? 'up to ' . $r[$type]['max'] . ' guests' : $r[$type]['min'] . ' to ' . $r[$type]['max'] . ' guests';
}

function minimum_food_order(string $type): float {
    return $type === 'standard' ? BV_STANDARD_MIN_ORDER : 0.00;
}


function calculate_reservation_fee(int $guests, string $tableType): array {
    $base = 0.0; $extraGuests = 0; $extraFee = 0.0; $included = 0;
    if ($tableType === 'family') {
        $base = BV_FAMILY_FEE;
    } elseif ($tableType === 'vip') {
        $base        = BV_VIP_FEE;
        $included    = BV_VIP_INCLUDED_GUESTS;
        $extraGuests = max(0, min($guests, BV_MAX_PARTY) - BV_VIP_INCLUDED_GUESTS);
        $extraFee    = $extraGuests * BV_VIP_EXTRA_GUEST_FEE;
    }
    return [
        'base'           => round($base, 2),
        'included'       => $included,
        'extra_guests'   => $extraGuests,
        'extra_fee'      => round($extraFee, 2),
        'type_surcharge' => 0.0,
        'total'          => round($base + $extraFee, 2),
        'enabled'        => $tableType !== 'standard',
    ];
}


function payment_methods(): array {
    return [
        'online_downpayment' => 'Online - downpayment (50%)',
        'online_full'        => 'Online - full payment',
        'onsite_cash'        => 'Onsite - cash',
        'onsite_card'        => 'Onsite - card',
    ];
}

function payment_method_label(string $m): string {
    return payment_methods()[$m] ?? $m;
}


function payment_status_label(string $status): string {
    $map = [
        'pending'              => 'Unpaid (pay on site)',
        'pending_verification' => 'Pending verification (not paid yet)',
        'paid'                 => 'Paid (verified)',
        'failed'               => 'Rejected',
        'refund_due'           => 'Refund due',
        'refunded'             => 'Refunded',
    ];
    return $map[$status] ?? ucwords(str_replace('_', ' ', $status));
}

function is_online_method(string $m): bool {
    return $m === 'online_downpayment' || $m === 'online_full';
}



function reservation_bill_is_void(string $reservationStatus, bool $forfeited): bool {
    return !$forfeited && in_array($reservationStatus, ['cancelled', 'rejected', 'no_show'], true);
}

function compute_bill_amounts(string $type, float $food, float $fee, float $paid,
                              float $pendingVerification = 0.0, bool $forfeited = false,
                              string $reservationStatus = ''): array {
    if (reservation_bill_is_void($reservationStatus, $forfeited)) {
        return [
            'food_subtotal' => 0.0, 'minimum_order' => 0.0, 'minimum_adjustment' => 0.0,
            'billable_food' => 0.0, 'reservation_fee' => 0.0, 'fee_applied' => 0.0,
            'unused_fee' => 0.0, 'total_due' => 0.0, 'paid' => round($paid, 2),
            'pending_verification' => round($pendingVerification, 2),
            'balance_due' => 0.0, 'forfeited' => false, 'void' => true,
        ];
    }
    if ($forfeited) {
        $due = round($fee, 2);
        return [
            'food_subtotal' => 0.0, 'minimum_order' => 0.0, 'minimum_adjustment' => 0.0,
            'billable_food' => 0.0, 'reservation_fee' => round($fee, 2), 'fee_applied' => 0.0,
            'unused_fee' => 0.0, 'total_due' => $due, 'paid' => round($paid, 2),
            'pending_verification' => round($pendingVerification, 2),
            'balance_due' => round(max(0, $due - $paid), 2), 'forfeited' => true,
        ];
    }
    $minimum  = minimum_food_order($type);   
    $billable = max($food, $minimum);
    $feeApplied = min($fee, $billable);
    $total = max($billable, $fee);
    return [
        'food_subtotal'        => round($food, 2),
        'minimum_order'        => round($minimum, 2),
        'minimum_adjustment'   => round($billable - $food, 2),
        'billable_food'        => round($billable, 2),
        'reservation_fee'      => round($fee, 2),
        'fee_applied'          => round($feeApplied, 2),
        'unused_fee'           => round(max(0, $fee - $billable), 2),
        'total_due'            => round($total, 2),
        'paid'                 => round($paid, 2),
        'pending_verification' => round($pendingVerification, 2),
        'balance_due'          => round(max(0, $total - $paid), 2),
        'forfeited'            => false,
    ];
}

function payment_amount_for_method(string $method, float $totalDue): float {
    if ($method === 'online_downpayment') return round($totalDue * BV_DOWNPAYMENT_RATE, 2);
    return round($totalDue, 2);   
}

function peso(float $v): string {
    return '₱' . number_format($v, 2);
}

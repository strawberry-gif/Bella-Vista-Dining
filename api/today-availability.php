<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
if (!is_logged_in()) json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
$user = current_user();
if (($user['role'] ?? '') !== 'customer') json_response(['ok' => false, 'error' => 'Customer access only.'], 403);
try {
    $tz = new DateTimeZone('Asia/Manila');
    $now = new DateTimeImmutable('now', $tz);
    $today = $now->format('Y-m-d');
    if (!is_restaurant_open_on($today)) {
        json_response(['ok' => true, 'date' => $today, 'checked_slots' => 0, 'available_slots' => 0, 'fully_booked' => false, 'closed_today' => true]);
    }

    // Check every 30-minute start interval (not just the reservation engine's
    // configured default interval) because reservations support custom start times.
    $openMinute = time_to_minutes(get_opening_time());
    $closeMinute = time_to_minutes(get_closing_time());
    $duration = get_reservation_duration();
    $remaining = [];
    for ($minute = $openMinute; $minute + $duration <= $closeMinute; $minute += 30) {
        $slot = minutes_to_time($minute);
        $slotDateTime = new DateTimeImmutable($today . ' ' . $slot, $tz);
        if ($slotDateTime > $now) $remaining[] = $slot;
    }

    if (!$remaining) json_response(['ok' => true, 'date' => $today, 'checked_slots' => 0, 'available_slots' => 0, 'fully_booked' => false, 'no_remaining_slots' => true]);

    // Count free tables per type for every remaining start time, so Standard, Family and VIP are all considered.
    $types = ['standard' => 2, 'family' => 5, 'vip' => 2];
    $available = 0; $nextSlot = null; $nextCounts = []; $nextTotal = 0;
    foreach ($remaining as $slot) {
        $counts = []; $total = 0;
        foreach ($types as $type => $guests) {
            $n = count(get_available_tables($today, $slot, $guests, $type));
            $counts[$type] = $n; $total += $n;
        }
        if ($total > 0) {
            $available++;
            if ($nextSlot === null) { $nextSlot = $slot; $nextCounts = $counts; $nextTotal = $total; }
        }
    }
    json_response([
        'ok' => true,
        'date' => $today,
        'checked_slots' => count($remaining),
        'available_slots' => $available,
        'fully_booked' => $available === 0,
        'next_slot' => $nextSlot !== null ? format_time_display($nextSlot) : null,
        'next_slot_tables' => $nextTotal,
        'next_slot_by_type' => $nextCounts,
    ]);
} catch (Throwable $e) {
    error_log('api/today-availability failed: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Availability could not be checked.'], 500);
}

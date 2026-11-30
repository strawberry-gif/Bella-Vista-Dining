<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';

if (!is_logged_in()) json_response(['ok' => false, 'error' => 'Please sign in.'], 401);
$date = (string) get('date', '');
$party = (int) get('party', 2);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) json_response(['ok' => false, 'error' => 'Invalid date.'], 422);
if ($party < 2 || $party > get_max_party_size()) json_response(['ok' => false, 'error' => 'Invalid party size.'], 422);
$dateError = validate_reservation_date($date);
if ($dateError) json_response(['ok' => false, 'error' => $dateError, 'fully_booked' => false], 200);

try {
    $slots = get_valid_slots($date);
    $remaining = array_values(array_filter($slots, static fn($slot) => !is_slot_in_past($date, $slot)));
    if (!$remaining) {
        json_response(['ok' => true, 'date' => $date, 'party' => $party, 'checked_slots' => 0, 'available_slots' => 0, 'fully_booked' => false, 'no_remaining_slots' => true]);
    }
    $availableSlots = 0;
    foreach ($remaining as $slot) {
        if (get_available_tables($date, $slot, $party)) $availableSlots++;
    }
    json_response([
        'ok' => true, 'date' => $date, 'party' => $party,
        'checked_slots' => count($remaining), 'available_slots' => $availableSlots,
        'fully_booked' => $availableSlots === 0,
    ]);
} catch (Throwable $e) {
    error_log('api/day-availability failed: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Availability could not be checked.'], 500);
}

<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/reservation.php';

/**
 * True only when today still has remaining start times and none of them has a free table of ANY type
 * (Standard, Family or VIP). Closed days, past times and errors all return false (never a false notice).
 */
function bv_today_fully_booked(): bool {
    try {
        $tz    = new DateTimeZone('Asia/Manila');
        $now   = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        if (!is_restaurant_open_on($today)) return false;

        $open  = time_to_minutes(get_opening_time());
        $close = time_to_minutes(get_closing_time());
        $dur   = get_reservation_duration();
        $types = ['standard' => 2, 'family' => 5, 'vip' => 2];   // a party size that fits each type
        $checked = 0;

        for ($m = $open; $m + $dur <= $close; $m += 30) {
            $slot = minutes_to_time($m);
            if (new DateTimeImmutable($today . ' ' . $slot, $tz) <= $now) continue;
            $checked++;
            foreach ($types as $type => $guests) {
                if (get_available_tables($today, $slot, $guests, $type)) return false;
            }
        }
        return $checked > 0;
    } catch (Throwable $e) {
        error_log('[bv_today_fully_booked] ' . $e->getMessage());
        return false;
    }
}

<?php

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/business-rules.php';

function get_slot_interval(): int {
    return BV_BLOCK_MINUTES;   
}


function custom_start_times_enabled(): bool {
    return true;            
}

function get_reservation_duration(): int {
    return BV_BLOCK_MINUTES;
}

function get_turnover_buffer(): int {
    return 0;                  
}

function get_opening_time(): string {
    return BV_OPEN_TIME;
}

function get_closing_time(): string {
    return BV_CLOSE_TIME;
}

function get_closed_weekdays(): array {
    return BV_CLOSED_WEEKDAYS;   
}

function get_max_party_size(): int {
    return BV_MAX_PARTY;
}

function get_advance_booking_days(): int {
    return max(1, (int) get_setting('advance_booking_days', 30));
}

function get_cancellation_cutoff(): int {
    return BV_CANCEL_NOTICE_MIN;   
}

function get_max_upcoming_reservations(): int {
    return max(1, (int) get_setting('max_upcoming_reservations_per_customer', 3));
}

function get_checkin_grace_minutes(): int {
    return BV_GRACE_MINUTES;     
}

function get_checkin_early_minutes(): int {
    return max(0, (int) get_setting('checkin_early_minutes', 30));
}

function normalize_time(string $time): string {
    $time = trim($time);
    if (strlen($time) === 5) return $time . ':00';
    return $time;
}

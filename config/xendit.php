<?php

// Development scaffolding only. These switches are intentionally NOT mapped to
// environment variables: enabling them is not a deployment or production
// procedure. Test bookings write ordinary rental and finance records, so even
// test-mode credentials must never be used against a real operational database.
// Provider verification, isolated infrastructure, reconciliation and MariaDB
// concurrency proof are still required before a controlled activation path.
return [
    'internal_customer_enabled' => false,
    'internal_reservation_enabled' => false,
    'internal_dispatch_enabled' => false,
    'internal_webhook_enabled' => false,
    'internal_worker_enabled' => false,
    'internal_booking_enabled' => false,
    'internal_booking_worker_enabled' => false,
    'internal_business_id' => null,
    'internal_secret_key' => null,
    'internal_callback_token' => null,
];

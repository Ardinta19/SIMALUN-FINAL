<?php

// Test-mode Payment Session. Semua sakelar default tertutup (false) dan
// kredensial default kosong. Nilai hanya dibaca dari environment server
// (mis. berkas .env salinan uji terisolasi) — jangan pernah mengisinya di
// .env aplikasi operasional: pembukuan test menulis ke tabel pembayaran dan
// kas biasa, sehingga database operasional tidak boleh dipakai sekalipun
// dengan test key. Gerbang `XenditTestFeature` juga menolak key yang
// bentuknya bukan key pengembangan/test Xendit (`xnd_development_...`).
//
// Mengaktifkan fitur tetap mensyaratkan: database + storage khusus uji,
// backup yang dapat dipulihkan, HTTPS publik untuk webhook, scheduler yang
// hidup, dan verifikasi provider test-mode nyata. Lihat
// docs/RENCANA-XENDIT-TEST.md.
return [
    'internal_customer_enabled' => env('XENDIT_TEST_CUSTOMER_ENABLED', false),
    'internal_reservation_enabled' => env('XENDIT_TEST_RESERVATION_ENABLED', false),
    'internal_dispatch_enabled' => env('XENDIT_TEST_DISPATCH_ENABLED', false),
    'internal_webhook_enabled' => env('XENDIT_TEST_WEBHOOK_ENABLED', false),
    'internal_worker_enabled' => env('XENDIT_TEST_WORKER_ENABLED', false),
    'internal_booking_enabled' => env('XENDIT_TEST_BOOKING_ENABLED', false),
    'internal_booking_worker_enabled' => env('XENDIT_TEST_BOOKING_WORKER_ENABLED', false),
    'internal_business_id' => env('XENDIT_TEST_BUSINESS_ID'),
    'internal_secret_key' => env('XENDIT_TEST_SECRET_KEY'),
    'internal_callback_token' => env('XENDIT_TEST_CALLBACK_TOKEN'),
];

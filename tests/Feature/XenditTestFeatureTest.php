<?php

namespace Tests\Feature;

use App\Support\XenditTestFeature;
use Tests\TestCase;

/**
 * Gerbang test-mode: hanya secret key pengembangan/test Xendit yang boleh
 * membuka alur pelanggan. Key live atau bentuk lain harus selalu tertutup.
 */
class XenditTestFeatureTest extends TestCase
{
    private function enableAll(string $secret): void
    {
        config([
            'xendit.internal_customer_enabled' => true,
            'xendit.internal_reservation_enabled' => true,
            'xendit.internal_dispatch_enabled' => true,
            'xendit.internal_webhook_enabled' => true,
            'xendit.internal_worker_enabled' => true,
            'xendit.internal_booking_enabled' => true,
            'xendit.internal_booking_worker_enabled' => true,
            'xendit.internal_business_id' => 'biz-test',
            'xendit.internal_secret_key' => $secret,
            'xendit.internal_callback_token' => 'token-test',
        ]);
    }

    public function test_all_switches_with_a_real_shaped_test_key_enable_the_gate(): void
    {
        $this->enableAll('xnd_development_dummytestkey123456');

        $this->assertTrue(XenditTestFeature::enabled());
    }

    public function test_live_shaped_or_unknown_secret_keys_never_enable_the_gate(): void
    {
        foreach ([
            'xnd_production_dummytestkey123456',
            'dummy-test-key',
            'xnd_public_test_dummytestkey123',
            'xnd_development_short',
            'xnd_development_has space123456',
            '',
        ] as $secret) {
            $this->enableAll($secret);
            $this->assertFalse(XenditTestFeature::enabled(), 'Key tidak berbentuk test tidak boleh membuka gerbang: '.$secret);
            $this->assertFalse(XenditTestFeature::isTestSecretKey($secret));
        }
        $this->enableAll('xnd_development_dummytestkey123456');
        config(['xendit.internal_secret_key' => null]);
        $this->assertFalse(XenditTestFeature::enabled());
    }

    public function test_any_missing_switch_or_credential_keeps_the_gate_closed(): void
    {
        $this->enableAll('xnd_development_dummytestkey123456');
        config(['xendit.internal_booking_worker_enabled' => false]);
        $this->assertFalse(XenditTestFeature::enabled());

        $this->enableAll('xnd_development_dummytestkey123456');
        config(['xendit.internal_callback_token' => '']);
        $this->assertFalse(XenditTestFeature::enabled());

        $this->enableAll('xnd_development_dummytestkey123456');
        config(['xendit.internal_business_id' => null]);
        $this->assertFalse(XenditTestFeature::enabled());
    }
}

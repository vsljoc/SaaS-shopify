<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\ProductionMailConfiguration;
use RuntimeException;
use Tests\TestCase;

class ProductionMailConfigurationTest extends TestCase
{
    public function test_log_mailer_cannot_pass_production_check(): void
    {
        config(['mail.default' => 'log']);
        $this->expectException(RuntimeException::class);
        ProductionMailConfiguration::assertReady();
    }

    public function test_smtp_requires_tls_credentials_sender_and_https_links(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                'host' => 'smtp.mailvendor.com', 'port' => 587,
                'username' => 'sender', 'password' => 'secret-value',
                'scheme' => 'smtp', 'require_tls' => true, 'url' => null,
            ],
            'mail.from.address' => 'support@myplatform.com',
            'app.url' => 'https://myplatform.com',
        ]);
        ProductionMailConfiguration::assertReady();
        $this->assertTrue(true);

        config(['mail.mailers.smtp.require_tls' => false]);
        try {
            ProductionMailConfiguration::assertReady();
            $this->fail('Unencrypted SMTP must be rejected.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }
        config(['mail.mailers.smtp.require_tls' => true, 'app.url' => 'http://myplatform.com']);
        $this->expectException(RuntimeException::class);
        ProductionMailConfiguration::assertReady();
    }
}

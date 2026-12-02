<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Payment\PaymentEnvironmentResolver;
use App\Services\SystemSettingsService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('payments:check-configuration')]
#[Description('Check the deployment payment mode and GoTyme transfer details without displaying credentials')]
class CheckPaymentConfiguration extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PaymentEnvironmentResolver $resolver, SystemSettingsService $settings): int
    {
        $this->line('Payment mode: '.$resolver->mode());
        $this->line('Payment method: GoTyme QR transfer (staff verified)');

        $goTyme = $settings->section('gotyme');
        $checks = [
            'GoTyme account name is set' => filled($goTyme['account_name']),
            'GoTyme account number is set' => filled($goTyme['account_number']),
            'GoTyme QR image is available' => $goTyme['qr_image_path'] !== ''
                ? Storage::disk('public')->exists($goTyme['qr_image_path'])
                : file_exists(public_path(SystemSettingsService::DEFAULT_GOTYME_QR)),
            'Shared database or Redis cache is selected' => in_array(config('cache.default'), ['database', 'redis'], true),
        ];
        foreach ($checks as $label => $passed) {
            $this->line(($passed ? 'PASS: ' : 'MISSING: ').$label);
        }
        $this->line('Update GoTyme details in Admin → Settings → GoTyme payment details.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}

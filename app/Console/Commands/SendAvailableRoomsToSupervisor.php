<?php

namespace App\Console\Commands;

use App\Models\HotelSetting;
use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;

class SendAvailableRoomsToSupervisor extends Command
{
    protected $signature = 'cleaning:send-available-rooms';

    protected $description = 'Send the cleaning supervisor the list of empty, ready rooms over WhatsApp (daily at 08:00)';

    public function handle(WhatsAppCloudApiService $whatsapp): int
    {
        $settings = HotelSetting::first();
        if (!($settings->whatsapp_notifications_enabled ?? true)) {
            $this->info('WhatsApp notifications are disabled in settings — skipping.');
            return self::SUCCESS;
        }

        if (!$whatsapp->isConfigured()) {
            $this->error('WhatsApp Cloud API is not configured — skipping.');
            return self::FAILURE;
        }

        $result = $whatsapp->sendAvailableRoomsToSupervisor();
        $this->info("Available rooms sent to {$result['sent']} of {$result['recipients']} supervisor number(s).");

        return self::SUCCESS;
    }
}

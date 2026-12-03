<?php

namespace App\Console\Commands;

use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;

class CreateServiceRequestWhatsAppTemplate extends Command
{
    private const TEMPLATE_NAME = 'guest_service_request_staff';

    protected $signature = 'whatsapp:create-service-request-template';

    protected $description = 'Submit the guest_service_request_staff WhatsApp template to Meta for review';

    public function handle(WhatsAppCloudApiService $whatsapp): int
    {
        if (!$whatsapp->isConfigured()) {
            $this->error('WhatsApp Cloud API is not configured.');
            return 1;
        }

        $existing = $whatsapp->getTemplates();
        if (!$existing['success']) {
            $this->error('Failed to fetch existing templates: ' . ($existing['error'] ?? 'unknown error'));
            return 1;
        }

        $alreadyExists = collect($existing['data']['data'] ?? [])
            ->contains(fn ($template) => $template['name'] === self::TEMPLATE_NAME);

        if ($alreadyExists) {
            $this->info(self::TEMPLATE_NAME . ' already exists — skipping submission.');
            return 0;
        }

        $result = $whatsapp->createTemplate(
            self::TEMPLATE_NAME,
            'ar',
            [
                [
                    'type' => 'BODY',
                    'text' => "طلب خدمة جديد من الغرفة {{1}}\nالخدمة المطلوبة: {{2}}\nالوقت: {{3}}\nيرجى المتابعة مع النزيل.",
                    'example' => [
                        'body_text' => [['305', 'خدمات الغسيل', '14:32 2026-12-02']],
                    ],
                ],
            ],
            'UTILITY'
        );

        if (!$result['success']) {
            $this->error('Failed to submit template: ' . ($result['error'] ?? 'unknown error'));
            return 1;
        }

        $status = $result['data']['status'] ?? 'PENDING';
        $this->info(self::TEMPLATE_NAME . ": submitted, status {$status}");
        $this->info('Check Meta Business Manager / WhatsApp Manager for APPROVED status before relying on live sends.');

        return 0;
    }
}

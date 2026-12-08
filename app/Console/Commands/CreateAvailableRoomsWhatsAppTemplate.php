<?php

namespace App\Console\Commands;

use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;

/**
 * Submits the cleaning supervisor's morning template (available apartments) to Meta.
 * Variables: {{1}} date, {{2}} count, {{3}} apartment numbers — must match
 * WhatsAppCloudApiService::sendAvailableRoomsToSupervisor().
 */
class CreateAvailableRoomsWhatsAppTemplate extends Command
{
    private const TEMPLATE_NAME = 'available_rooms_supervisor';

    protected $signature = 'whatsapp:create-available-rooms-template';

    protected $description = 'Submit the available_rooms_supervisor WhatsApp template (Utility) to Meta for review';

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

        $template = collect($existing['data']['data'] ?? [])
            ->first(fn ($t) => $t['name'] === self::TEMPLATE_NAME);

        if ($template) {
            $this->info(self::TEMPLATE_NAME . ' already exists (status ' . ($template['status'] ?? '?') . ', category ' . ($template['category'] ?? '?') . ') — skipping submission.');
            return 0;
        }

        $result = $whatsapp->createTemplate(
            self::TEMPLATE_NAME,
            'ar',
            [
                [
                    'type' => 'BODY',
                    'text' => "🧹 *الشقق المتاحة اليوم {{1}}*\n\nعدد الشقق المتاحة: {{2}}\nأرقام الشقق: {{3}}\n\nيرجى متابعة جاهزية الشقق.\n*NOVA SUITES*",
                    'example' => [
                        'body_text' => [['08/12/2026', '3', '202، 302، 401']],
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
        $category = $result['data']['category'] ?? 'UTILITY';
        $this->info(self::TEMPLATE_NAME . ": submitted, status {$status}, category {$category}");
        $this->info('Check WhatsApp Manager for APPROVED status before relying on live sends.');

        return 0;
    }
}

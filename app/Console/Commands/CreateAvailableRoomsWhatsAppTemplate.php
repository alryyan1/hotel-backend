<?php

namespace App\Console\Commands;

use App\Services\WhatsAppCloudApiService;
use Illuminate\Console\Command;

/**
 * Submits the cleaning supervisor's morning template (available apartments) to Meta
 * and removes the legacy "available_rooms_supervisor" template, which Meta
 * reclassified as MARKETING. Worded as an operational task so it qualifies as UTILITY.
 * Variables: {{1}} date, {{2}} count, {{3}} apartment numbers — must match
 * WhatsAppCloudApiService::sendAvailableRoomsToSupervisor().
 */
class CreateAvailableRoomsWhatsAppTemplate extends Command
{
    private const LEGACY_TEMPLATE_NAME = 'available_rooms_supervisor';

    protected $signature = 'whatsapp:create-available-rooms-template';

    protected $description = 'Submit the cleaning_daily_report_staff WhatsApp template (Utility) to Meta and delete the legacy available_rooms_supervisor template';

    public function handle(WhatsAppCloudApiService $whatsapp): int
    {
        $name = WhatsAppCloudApiService::CLEANING_DAILY_REPORT_TEMPLATE;

        if (!$whatsapp->isConfigured()) {
            $this->error('WhatsApp Cloud API is not configured.');
            return 1;
        }

        $existing = $whatsapp->getTemplates();
        if (!$existing['success']) {
            $this->error('Failed to fetch existing templates: ' . ($existing['error'] ?? 'unknown error'));
            return 1;
        }

        $templates = collect($existing['data']['data'] ?? []);
        $template = $templates->first(fn ($t) => $t['name'] === $name);

        if ($template) {
            $this->info("{$name} already exists (status " . ($template['status'] ?? '?') . ', category ' . ($template['category'] ?? '?') . ') — skipping submission.');
        } else {
            $result = $whatsapp->createTemplate(
                $name,
                'ar',
                [
                    [
                        'type' => 'BODY',
                        'text' => "🔔 *تقرير النظافة اليومي | NOVA SUITES*\n\nالتاريخ: {{1}}\nالشقق الخالية حالياً ({{2}}): {{3}}\n\nيرجى مراجعة جاهزية هذه الشقق وتحديث حالتها في النظام.\n\n*شكراً لتعاونكم.*",
                        'example' => [
                            'body_text' => [['09/12/2026', '3', '202، 302، 401']],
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
            $this->info("{$name}: submitted, status {$status}, category {$category}");
        }

        if ($templates->contains(fn ($t) => $t['name'] === self::LEGACY_TEMPLATE_NAME)) {
            $deleted = $whatsapp->deleteTemplate(self::LEGACY_TEMPLATE_NAME);
            $deleted['success']
                ? $this->info(self::LEGACY_TEMPLATE_NAME . ': deleted.')
                : $this->warn('Could not delete ' . self::LEGACY_TEMPLATE_NAME . ': ' . ($deleted['error'] ?? 'unknown error'));
        }

        $this->info('Check WhatsApp Manager for APPROVED status before relying on live sends.');

        return 0;
    }
}

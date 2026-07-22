<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformSitePage;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlatformLandingPublishService
{
    public function __construct(
        private readonly PlatformLandingRegistryService $registry,
        private readonly PlatformLandingPayloadService $payloadService,
        private readonly PlatformAuditService $auditService,
    ) {
    }

    /**
     * @return array{changed:bool,page:PlatformSitePage}
     */
    public function publishPage(PlatformSitePage $page, User $actor): array
    {
        $page->loadMissing('sections');
        $this->validatePublishable($page);
        $payload = $this->payloadService->draftPagePayload($page);

        if ($page->published_payload_json === $payload && ! $page->has_unpublished_changes && $page->published_at !== null) {
            return ['changed' => false, 'page' => $page];
        }

        DB::transaction(function () use ($page, $actor, $payload): void {
            foreach ($page->sections as $section) {
                $section->forceFill([
                    'published_settings_json' => $section->draft_settings_json ?? [],
                ])->save();
            }

            $page->forceFill([
                'status' => 'published',
                'published_at' => now(),
                'published_by' => $actor->id,
                'published_payload_json' => $payload,
                'has_unpublished_changes' => false,
            ])->save();
        });

        $this->auditService->logCmsMutation($actor, 'cms.page.published', 'PlatformSitePage', (string) $page->id, [
            'page_key' => $page->page_key,
            'page_type' => $page->page_type,
        ]);

        return ['changed' => true, 'page' => $page->fresh('sections')];
    }

    private function validatePublishable(PlatformSitePage $page): void
    {
        $requiredSections = $this->registry->requiredSectionsForPageType($page->page_type);
        $enabledSectionTypes = $page->sections->where('is_enabled', true)->pluck('section_type')->all();

        foreach ($requiredSections as $requiredSection) {
            if (! in_array($requiredSection, $enabledSectionTypes, true)) {
                throw ValidationException::withMessages([
                    'publish' => 'Required sections must be present and enabled before publishing.',
                ]);
            }
        }
    }
}

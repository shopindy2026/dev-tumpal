<?php

namespace App\Filament\Platform\Pages;

class CmsTestimonials extends AbstractCmsLibraryManagerPage
{
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected static ?string $navigationLabel = 'Testimonials';

    protected static ?int $navigationSort = 25;

    protected static ?string $slug = 'cms/library/testimonials';

    public function getTitle(): string
    {
        return 'Testimonials';
    }

    public function getSubheading(): ?string
    {
        return 'Manage reusable testimonial and merchant story content.';
    }

    protected function libraryType(): string
    {
        return 'testimonials';
    }
}

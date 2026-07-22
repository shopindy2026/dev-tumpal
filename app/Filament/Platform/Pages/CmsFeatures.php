<?php

namespace App\Filament\Platform\Pages;

class CmsFeatures extends AbstractCmsLibraryManagerPage
{
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationLabel = 'Features library';

    protected static ?int $navigationSort = 27;

    protected static ?string $slug = 'cms/library/features';

    public function getTitle(): string
    {
        return 'Features library';
    }

    public function getSubheading(): ?string
    {
        return 'Manage reusable feature card content for future landing pages.';
    }

    protected function libraryType(): string
    {
        return 'features';
    }
}

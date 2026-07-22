<?php

namespace App\Filament\Platform\Pages;

class CmsLogos extends AbstractCmsLibraryManagerPage
{
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Logos';

    protected static ?int $navigationSort = 26;

    protected static ?string $slug = 'cms/library/logos';

    public function getTitle(): string
    {
        return 'Logos';
    }

    public function getSubheading(): ?string
    {
        return 'Manage reusable proof-strip and logo content.';
    }

    protected function libraryType(): string
    {
        return 'logos';
    }
}

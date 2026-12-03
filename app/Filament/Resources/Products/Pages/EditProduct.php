<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Marketing\Gemini;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('titleIdeas')
                ->label('AI title ideas')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:Product'))
                ->modalHeading('Marketplace title ideas (Gemini)')
                ->modalDescription(fn () => Gemini::enabled() ? 'Pick one to use as the SEO / marketplace title.' : 'Add GEMINI_API_KEY to .env to use this.')
                ->schema(fn (Product $record) => [
                    Radio::make('title')
                        ->options(function () use ($record) {
                            try {
                                $titles = Cache::remember("gemini.titles.{$record->id}.".md5($record->name.$record->focus_keyword), 600,
                                    fn () => app(Gemini::class)->titleVariants($record));

                                return array_combine($titles, $titles) ?: ['' => 'No ideas returned, try again'];
                            } catch (\RuntimeException $e) {
                                return ['' => $e->getMessage()];
                            }
                        })
                        ->required(),
                ])
                ->action(function (Product $record, array $data) {
                    if (filled($data['title'] ?? null)) {
                        $record->update(['seo_title' => mb_substr($data['title'], 0, 70)]);
                        $this->refreshFormData(['seo_title']);
                        Notification::make()->title('SEO title updated')->success()->send();
                    }
                }),
            Action::make('listingImages')
                ->label('Listing images')
                ->icon(Heroicon::OutlinedPhoto)
                ->color('gray')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:Product'))
                ->requiresConfirmation()
                ->modalHeading('Make 1:1 and 9:16 listing cards')
                ->modalDescription(fn () => 'Uses the first uploaded photo, the title, the price and the brand name.'
                    .(\App\Marketing\SceneGenerator::enabled() ? ' An AI background scene (no people, no text) is generated too.' : ''))
                ->action(function (Product $record) {
                    try {
                        $paths = app(\App\Marketing\ListingImage::class)->generate($record);
                    } catch (\RuntimeException $e) {
                        Notification::make()->danger()->title('Could not make images')->body($e->getMessage())->send();

                        return;
                    }
                    $disk = \Illuminate\Support\Facades\Storage::disk('public');
                    Notification::make()->success()->title('Listing images ready')->persistent()
                        ->body(new \Illuminate\Support\HtmlString(collect($paths)->map(fn ($p, $k) => '<a class="underline" target="_blank" href="'.e($disk->url($p)).'">'.e($k).'</a>')->implode(' · ')))
                        ->send();
                }),
            DeleteAction::make(),
        ];
    }
}

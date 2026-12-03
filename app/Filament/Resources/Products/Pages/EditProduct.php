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
            DeleteAction::make(),
        ];
    }
}

<?php

namespace App\Filament\Resources\PriceTableResource\Pages;

use App\Filament\Resources\PriceTableResource;
use App\Models\PriceTable;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EditPriceTable extends EditRecord
{
    protected static string $resource = PriceTableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('manage_items')
                ->label('Gerenciar Preços')
                ->icon('heroicon-o-table-cells')
                ->color('primary')
                ->url(fn () => PriceTableResource::getUrl('manage-items', ['record' => $this->record])),
            Actions\Action::make('revise')
                ->label('Criar revisão para editar')
                ->icon('heroicon-o-document-duplicate')
                ->color('warning')
                ->visible(fn () => $this->record->published_at && ! $this->record->superseded_at && PriceTableResource::canCreate())
                ->requiresConfirmation()
                ->action(function () {
                    Gate::authorize('update', $this->record);
                    Gate::authorize('create', PriceTable::class);

                    try {
                        $revision = $this->record->revisionForEditing((int) auth()->id());
                    } catch (ValidationException $e) {
                        $firstError = collect($e->errors())->flatten()->first() ?? 'Não foi possível criar a revisão.';
                        Notification::make()
                            ->title('Não foi possível criar a revisão')
                            ->body($firstError)
                            ->danger()
                            ->persistent()
                            ->send();

                        throw $e;
                    }

                    Notification::make()
                        ->title('Revisão criada em rascunho. Edite os preços e publique quando finalizar.')
                        ->success()
                        ->send();

                    return redirect(PriceTableResource::getUrl('manage-items', ['record' => $revision]));
                }),
            Actions\DeleteAction::make()
                ->visible(fn () => ! $this->record->published_at),
        ];
    }

    protected function getFormActions(): array
    {
        if ($this->record->published_at) {
            return [];
        }

        return parent::getFormActions();
    }

    protected function onValidationError(ValidationException $exception): void
    {
        $firstError = collect($exception->errors())->flatten()->first() ?? 'Confira os campos informados.';

        Notification::make()
            ->title('Não foi possível salvar as alterações')
            ->body($firstError)
            ->danger()
            ->persistent()
            ->send();

        parent::onValidationError($exception);
    }
}

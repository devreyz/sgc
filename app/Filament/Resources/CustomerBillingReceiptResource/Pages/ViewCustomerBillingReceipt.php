<?php

namespace App\Filament\Resources\CustomerBillingReceiptResource\Pages;

use App\Filament\Resources\CustomerBillingReceiptResource;
use App\Filament\Resources\CustomerBillingReceiptResource\Pages\Concerns\HasCustomerBillingIntegrityAction;
use App\Services\CustomerBillingReceiptService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewCustomerBillingReceipt extends ViewRecord
{
    use HasCustomerBillingIntegrityAction;

    protected static string $resource = CustomerBillingReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->integrityAction(),
            Actions\Action::make('reopenForCorrection')
                ->label('Voltar a rascunho')
                ->icon('heroicon-o-arrow-uturn-left')->color('warning')
                ->visible(fn (): bool => auth()->user()?->can('reopen', $this->record) ?? false)
                ->requiresConfirmation()
                ->modalHeading('Corrigir faturamento')
                ->modalDescription('As distribuições serão liberadas e o comprovante emitido será invalidado. Depois de corrigir as entregas, selecione novamente as distribuições no rascunho, emita o faturamento e atualize o PDF no Google Drive, se utilizado.')
                ->action(function (): void {
                    abort_unless(auth()->user()?->can('reopen', $this->record), 403);
                    try {
                        app(CustomerBillingReceiptService::class)->reopenForCorrection($this->record, auth()->user());
                        Notification::make()->success()->title('Faturamento voltou a rascunho')->send();
                        $this->redirect(CustomerBillingReceiptResource::getUrl('edit', ['record' => $this->record]));
                    } catch (\DomainException $exception) {
                        Notification::make()->danger()->title('Não foi possível reabrir')
                            ->body($exception->getMessage())->send();
                    }
                }),
            Actions\EditAction::make()
                ->visible(fn (): bool => $this->record->isEditable()),
        ];
    }
}

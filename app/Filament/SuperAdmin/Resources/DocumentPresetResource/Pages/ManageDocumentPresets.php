<?php

namespace App\Filament\SuperAdmin\Resources\DocumentPresetResource\Pages;

use App\Filament\SuperAdmin\Resources\DocumentPresetResource;
use App\Models\DocumentPreset;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageDocumentPresets extends ManageRecords
{
    protected static string $resource = DocumentPresetResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->mutateFormDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()])
            ->after(fn (DocumentPreset $record) => activity()->performedOn($record)->causedBy(auth()->user())->log('Modelo global criado'))];
    }
}

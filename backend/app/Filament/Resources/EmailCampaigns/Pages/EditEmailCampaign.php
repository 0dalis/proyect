<?php

namespace App\Filament\Resources\EmailCampaigns\Pages;

use App\Filament\Resources\EmailCampaigns\CampaignActions;
use App\Filament\Resources\EmailCampaigns\EmailCampaignResource;
use App\Models\EmailCampaign;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEmailCampaign extends EditRecord
{
    protected static string $resource = EmailCampaignResource::class;

    protected function getHeaderActions(): array
    {
        // Antes de probar o enviar se guarda lo que está en el editor
        $save = fn (self $livewire) => $this->isDraft() ? $livewire->save(shouldRedirect: false, shouldSendSavedNotification: false) : null;

        return [
            CampaignActions::test($save),
            CampaignActions::send($save),
            DeleteAction::make(),
        ];
    }

    // Ya enviada: solo se puede ver
    protected function getFormActions(): array
    {
        return $this->isDraft() ? parent::getFormActions() : [];
    }

    private function isDraft(): bool
    {
        $record = $this->getRecord();

        return $record instanceof EmailCampaign && $record->isDraft();
    }
}

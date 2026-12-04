<?php

namespace App\Filament\Resources\Players\Pages;

use App\Filament\Resources\Players\PlayerResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditPlayer extends EditRecord
{
    protected static string $resource = PlayerResource::class;
    protected static ?string $breadcrumb = 'Редактировать';

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make()
                ->label('Детали'),
            DeleteAction::make()
                ->label('Удалить')
                ->modalHeading('Удаление игрока')
                ->modalDescription('Вы уверены, что хотите удалить игрока?')
                ->modalSubmitActionLabel('Удалить')
                ->modalCancelActionLabel('Отмена')
                ->modalFooterActions(fn (DeleteAction $action): array => [
                    $action->getModalSubmitAction(),
                    $action->getModalCancelAction(),
                ]),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()
                ->label('Сохранить'),

            $this->getCancelFormAction()
                ->label('Отмена'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return PlayerResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    public function getTitle(): string
    {
        return $this->record->nickname;
    }
}

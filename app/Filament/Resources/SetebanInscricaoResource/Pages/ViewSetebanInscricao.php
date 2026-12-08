<?php

namespace App\Filament\Resources\SetebanInscricaoResource\Pages;

use App\Filament\Resources\SetebanInscricaoResource;
use App\Models\SetebanInscricao;
use App\Models\SetebanInscricaoAccessLog;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\IconPosition;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * @property SetebanInscricao $record
 */
class ViewSetebanInscricao extends ViewRecord
{
    protected static string $resource = SetebanInscricaoResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        /** @var User|null $user */
        $user = auth()->user();

        if ($user !== null) {
            SetebanInscricaoAccessLog::recordAccess(
                $this->record,
                $user,
                request()->ip(),
                request()->userAgent(),
            );
        }
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->nome;
    }

    public function getSubheading(): string
    {
        $unidade = SetebanInscricao::unidadeLabel($this->record->unidade);
        $data = $this->record->created_at->format('d/m/Y H:i');

        return "Pré-inscrição #{$this->record->id} · {$unidade} · {$data}";
    }

    protected function getHeaderActions(): array
    {
        $previousId = $this->getAdjacentRecordId('previous');
        $nextId = $this->getAdjacentRecordId('next');

        return [
            Actions\Action::make('previous')
                ->label('Anterior')
                ->icon('heroicon-o-chevron-left')
                ->color('gray')
                ->disabled($previousId === null)
                ->url($previousId !== null ? SetebanInscricaoResource::getUrl('view', ['record' => $previousId]) : null),

            Actions\Action::make('next')
                ->label('Próxima')
                ->icon('heroicon-o-chevron-right')
                ->iconPosition(IconPosition::After)
                ->color('gray')
                ->disabled($nextId === null)
                ->url($nextId !== null ? SetebanInscricaoResource::getUrl('view', ['record' => $nextId]) : null),

            Actions\Action::make('openWhatsapp')
                ->label('Abrir WhatsApp')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('success')
                ->visible(fn (): bool => filled($this->record->whatsappUrl()))
                ->url(fn (): ?string => $this->record->whatsappUrl())
                ->openUrlInNewTab(),

            Actions\Action::make('sendEmail')
                ->label('Enviar e-mail')
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->visible(fn (): bool => filled($this->record->mailtoUrl()))
                ->url(fn (): ?string => $this->record->mailtoUrl())
                ->openUrlInNewTab(),
        ];
    }

    /**
     * Localiza o registro imediatamente anterior (mais recente) ou próximo (mais antigo)
     * seguindo a ordenação padrão da lista (`created_at DESC, id DESC`) e os filtros/busca
     * salvos pela listagem na sessão.
     */
    private function getAdjacentRecordId(string $direction): ?int
    {
        /** @var array{filters?: array<string, mixed>, search?: ?string} $context */
        $context = session()->get(SetebanInscricaoResource::LIST_CONTEXT_SESSION_KEY, []);

        $filters = is_array($context['filters'] ?? null) ? $context['filters'] : [];
        $search = is_string($context['search'] ?? null) ? $context['search'] : null;

        /** @var Builder<SetebanInscricao> $query */
        $query = SetebanInscricaoResource::getEloquentQuery();
        SetebanInscricaoResource::applyListContext($query, $filters, $search);

        $currentTimestamp = $this->record->created_at->format('Y-m-d H:i:s');
        $currentId = $this->record->id;

        if ($direction === 'previous') {
            $id = $query
                ->where(function (Builder $q) use ($currentTimestamp, $currentId): void {
                    $q->where('seteban_inscricoes.created_at', '>', $currentTimestamp)
                        ->orWhere(function (Builder $tie) use ($currentTimestamp, $currentId): void {
                            $tie->where('seteban_inscricoes.created_at', '=', $currentTimestamp)
                                ->where('seteban_inscricoes.id', '>', $currentId);
                        });
                })
                ->orderBy('seteban_inscricoes.created_at', 'asc')
                ->orderBy('seteban_inscricoes.id', 'asc')
                ->value('seteban_inscricoes.id');
        } else {
            $id = $query
                ->where(function (Builder $q) use ($currentTimestamp, $currentId): void {
                    $q->where('seteban_inscricoes.created_at', '<', $currentTimestamp)
                        ->orWhere(function (Builder $tie) use ($currentTimestamp, $currentId): void {
                            $tie->where('seteban_inscricoes.created_at', '=', $currentTimestamp)
                                ->where('seteban_inscricoes.id', '<', $currentId);
                        });
                })
                ->orderBy('seteban_inscricoes.created_at', 'desc')
                ->orderBy('seteban_inscricoes.id', 'desc')
                ->value('seteban_inscricoes.id');
        }

        return $id !== null ? (int) $id : null;
    }
}

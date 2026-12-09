<?php

namespace App\Filament\Resources\SetebanUnidadeResource\Pages;

use App\Filament\Resources\SetebanUnidadeResource;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanUnidade;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ListSetebanUnidades extends ListRecords
{
    protected static string $resource = SetebanUnidadeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Nova unidade'),
        ];
    }

    /**
     * Sobrescreve o drag-and-drop padrão do Filament para garantir atualização de `updated_by`,
     * registro de auditoria e invalidação do cache do site (`seteban_conteudo_versao`).
     *
     * @param  array<int|string>  $order
     */
    public function reorderTable(array $order): void
    {
        parent::reorderTable($order);

        if ($order === []) {
            return;
        }

        $orderedIds = array_values(array_map('intval', $order));
        $userId = Auth::check() ? (int) Auth::id() : null;

        SetebanUnidade::query()
            ->whereIn('id', $orderedIds)
            ->update([
                'updated_by' => $userId,
                'updated_at' => now(),
            ]);

        $ip = null;
        $userAgent = null;

        if (app()->bound('request')) {
            $request = request();
            $ip = $request->ip();
            $rawAgent = $request->userAgent();
            $userAgent = is_string($rawAgent) && $rawAgent !== ''
                ? Str::limit($rawAgent, 255, '')
                : null;
        }

        SetebanConteudoAuditLog::query()->create([
            'recurso' => 'seteban_unidades',
            'registro_id' => $orderedIds[0],
            'acao' => 'reordered',
            'user_id' => $userId,
            'valores_anteriores' => null,
            'valores_novos' => ['ordem_ids' => $orderedIds],
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        SetebanConteudoVersao::bump('seteban_unidades', $userId);
    }
}

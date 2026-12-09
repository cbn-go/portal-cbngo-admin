<?php

namespace App\Filament\Resources\SetebanValorResource\Pages;

use App\Filament\Resources\SetebanValorResource;
use App\Models\SetebanConteudoAuditLog;
use App\Models\SetebanConteudoVersao;
use App\Models\SetebanValor;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ListSetebanValores extends ListRecords
{
    protected static string $resource = SetebanValorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Novo valor'),
        ];
    }

    /**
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

        SetebanValor::query()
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
            'recurso' => 'seteban_valores',
            'registro_id' => $orderedIds[0],
            'acao' => 'reordered',
            'user_id' => $userId,
            'valores_anteriores' => null,
            'valores_novos' => ['ordem_ids' => $orderedIds],
            'ip' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        SetebanConteudoVersao::bump('seteban_valores', $userId);
    }
}
